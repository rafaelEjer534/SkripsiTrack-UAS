<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Dosen;
use App\Models\Mahasiswa;
use App\Models\PasswordResetOtp;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $validated = $request->validate([
            'identifier' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $identifier = trim($validated['identifier']);
        [$user, $role] = $this->findUserByIdentifier($identifier);

        if (!$user) {
            throw ValidationException::withMessages([
                'identifier' => ['NIM, NIP, atau email admin tidak ditemukan.'],
            ]);
        }

        if ($user->role !== $role) {
            return response()->json(['message' => 'Data akun tidak sesuai.'], 403);
        }
        if (!$user->is_active) {
            return response()->json(['message' => 'Akun Anda sedang tidak aktif.'], 403);
        }
        if (!Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'password' => ['Password yang dimasukkan salah.'],
            ]);
        }

        // Hitung semester berjalan terlebih dahulu, termasuk untuk sesi login baru.
        if ($role === 'mahasiswa') {
            $user->mahasiswa?->refreshSemesterProgress();
        }

        $token = $user->createToken('flutter-app')->plainTextToken;

        return response()->json([
            'message' => 'Login berhasil.',
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'identifier' => $identifier,
                'role' => $role,
            ],
        ], 200);
    }

    /**
     * Kirim kode verifikasi ke alamat email akun yang terdaftar.
     * Respons dibuat sama agar endpoint tidak membocorkan apakah suatu NIM/NIP/email ada.
     */
    public function forgotPassword(Request $request)
    {
        $validated = $request->validate([
            'identifier' => ['required', 'string', 'max:255'],
        ]);

        [$user] = $this->findUserByIdentifier(trim($validated['identifier']));
        if (!$user || !$user->email) {
            return response()->json([
                'message' => 'Jika akun ditemukan dan memiliki email terdaftar, kode verifikasi akan dikirim ke email tersebut.',
            ]);
        }

        $code = (string) random_int(100000, 999999);

        PasswordResetOtp::updateOrCreate(
            ['user_id' => $user->id],
            [
                'otp_hash' => Hash::make($code),
                'expires_at' => now()->addMinutes(10),
                'attempts' => 0,
            ],
        );

        try {
            Mail::raw(
                "Halo {$user->name},\n\nKode verifikasi untuk mengatur ulang password SkripsiTrack Anda adalah: {$code}\n\nKode berlaku selama 10 menit dan hanya dapat digunakan satu kali. Jangan berikan kode ini kepada siapa pun.\n\nJika Anda tidak meminta pengaturan ulang password, abaikan email ini.",
                function ($message) use ($user) {
                    $message->to($user->email)
                        ->subject('Kode Reset Password SkripsiTrack');
                },
            );
        } catch (\Throwable $exception) {
            Log::warning('Gagal mengirim OTP reset password SkripsiTrack.', [
                'user_id' => $user->id,
                'error' => $exception->getMessage(),
            ]);
        }

        return response()->json([
            'message' => 'Jika akun ditemukan dan memiliki email terdaftar, kode verifikasi akan dikirim ke email tersebut.',
        ]);
    }

    public function resetPassword(Request $request)
    {
        $validated = $request->validate([
            'identifier' => ['required', 'string', 'max:255'],
            'otp' => ['required', 'digits:6'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'otp.digits' => 'Kode verifikasi harus terdiri dari 6 angka.',
            'password.min' => 'Password baru minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password baru tidak sama.',
        ]);

        [$user] = $this->findUserByIdentifier(trim($validated['identifier']));
        if (!$user) {
            return response()->json(['message' => 'Kode verifikasi atau data akun tidak sesuai.'], 422);
        }

        $reset = PasswordResetOtp::where('user_id', $user->id)->first();
        if (!$reset || $reset->expires_at->isPast() || $reset->attempts >= 5) {
            return response()->json(['message' => 'Kode verifikasi sudah kedaluwarsa atau tidak valid. Minta kode baru.'], 422);
        }

        if (!Hash::check($validated['otp'], $reset->otp_hash)) {
            $reset->increment('attempts');
            return response()->json(['message' => 'Kode verifikasi salah. Periksa kembali email Anda.'], 422);
        }

        DB::transaction(function () use ($user, $validated, $reset) {
            // Cast hashed pada model User mengamankan password sebelum disimpan.
            $user->update(['password' => $validated['password']]);
            $reset->delete();
            $user->tokens()->delete();
        });

        return response()->json([
            'message' => 'Password berhasil diperbarui. Silakan login menggunakan password baru.',
        ]);
    }

    private function findUserByIdentifier(string $identifier): array
    {
        $mahasiswa = Mahasiswa::with('user')->where('nim', $identifier)->first();
        if ($mahasiswa?->user) {
            return [$mahasiswa->user, 'mahasiswa'];
        }

        $dosen = Dosen::with('user')->where('nip', $identifier)->first();
        if ($dosen?->user) {
            return [$dosen->user, 'dosen'];
        }

        $admin = User::whereRaw('LOWER(email) = ?', [strtolower($identifier)])
            ->where('role', 'admin')
            ->first();
        if ($admin) {
            return [$admin, 'admin'];
        }

        return [null, null];
    }

    public function changePassword(Request $request)
    {
        $user = $request->user();
        if (!$user || $user->role !== 'mahasiswa') {
            return response()->json([
                'message' => 'Fitur ganti password lama hanya tersedia untuk akun mahasiswa.',
            ], 403);
        }

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'current_password.required' => 'Password saat ini wajib diisi.',
            'password.required' => 'Password baru wajib diisi.',
            'password.min' => 'Password baru minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password baru tidak sama.',
        ]);

        if (!Hash::check($validated['current_password'], $user->password)) {
            return response()->json(['message' => 'Password saat ini tidak sesuai.'], 422);
        }

        $user->update(['password' => $validated['password']]);

        return response()->json(['message' => 'Password berhasil diperbarui.']);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();
        return response()->json(['message' => 'Logout berhasil.']);
    }
}
