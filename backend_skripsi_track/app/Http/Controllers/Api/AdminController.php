<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Dosen;
use App\Models\Mahasiswa;
use App\Models\Notifikasi;
use App\Models\ProgressChecklist;
use App\Models\ReferensiFakultas;
use App\Models\ReferensiProgramStudi;
use App\Models\TemplateChecklist;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminController extends Controller
{
    public function index(Request $request)
    {
        if ($request->user()->role !== 'admin') {
            return response()->json(['message' => 'Hanya admin yang dapat mengelola akses mahasiswa.'], 403);
        }

        $students = Mahasiswa::query()
            ->with(['user:id,name,email,is_active', 'dosen:id,nama_lengkap,nip'])
            ->orderBy('nama_lengkap')
            ->get()
            ->map(function (Mahasiswa $student) {
                $student->refreshSemesterProgress();

                return [
                    'id' => $student->id,
                    'user_id' => $student->user_id,
                    'dosen_id' => $student->dosen_id,
                    'nim' => $student->nim,
                    'nama_lengkap' => $student->nama_lengkap,
                    'program_studi' => $student->program_studi,
                    'fakultas' => $student->fakultas,
                    'angkatan' => $student->angkatan,
                    'semester' => (int) $student->semester,
                    'semester_mulai_pada' => $student->semester_mulai_pada?->toDateString(),
                    'akses_skripsi_track' => (int) $student->semester >= 7,
                    'email' => $student->user?->email,
                    'is_active' => (bool) $student->user?->is_active,
                    'dosen_pembimbing' => $student->dosen?->nama_lengkap ?: $student->nama_dosen_pembimbing,
                    'nama_dosen_pembimbing' => $student->nama_dosen_pembimbing ?: $student->dosen?->nama_lengkap,
                    'nomor_telepon' => $student->nomor_telepon,
                ];
            })
            ->values();

        return response()->json(['data' => $students]);
    }

    /** Daftar pilihan program studi dan fakultas yang dikelola di database. */
    public function references(Request $request)
    {
        if ($request->user()->role !== 'admin') {
            return response()->json(['message' => 'Hanya admin yang dapat melihat referensi akademik.'], 403);
        }

        return response()->json([
            'data' => [
                'program_studi' => ReferensiProgramStudi::where('is_active', true)->with('fakultas:id,nama')->orderBy('nama')->get(['id', 'nama', 'fakultas_id'])->map(fn ($item) => ['id' => $item->id, 'nama' => $item->nama, 'fakultas' => $item->fakultas?->nama])->values(),
                'fakultas' => ReferensiFakultas::where('is_active', true)->orderBy('nama')->pluck('nama')->values(),
            ],
        ]);
    }

    /** Admin dapat menambahkan pilihan baru tanpa mengubah source code Flutter. */
    public function storeReference(Request $request, string $type)
    {
        if ($request->user()->role !== 'admin') {
            return response()->json(['message' => 'Hanya admin yang dapat menambah referensi akademik.'], 403);
        }

        $model = match ($type) {
            'program-studi' => ReferensiProgramStudi::class,
            'fakultas' => ReferensiFakultas::class,
            default => null,
        };
        if (!$model) {
            return response()->json(['message' => 'Jenis referensi tidak dikenal.'], 404);
        }

        $validated = $request->validate([
            'nama' => ['required', 'string', 'min:2', 'max:100'],
            'fakultas' => ['nullable', 'string', 'max:100', Rule::exists('referensi_fakultas', 'nama')->where('is_active', true)],
        ], [
            'nama.required' => 'Nama pilihan wajib diisi.',
            'nama.max' => 'Nama pilihan maksimal 100 karakter.',
        ]);

        $name = trim($validated['nama']);
        $record = $model::query()
            ->whereRaw('LOWER(nama) = ?', [strtolower($name)])
            ->first();

        if (!$record) {
            $record = $model::create(array_merge(['nama' => $name, 'is_active' => true], $type === 'program-studi' ? ['fakultas_id' => !empty($validated['fakultas']) ? ReferensiFakultas::where('nama', $validated['fakultas'])->value('id') : null] : []));
        } else {
            $updates = ['is_active' => true];
            if ($type === 'program-studi' && !empty($validated['fakultas'])) $updates['fakultas_id'] = ReferensiFakultas::where('nama', $validated['fakultas'])->value('id');
            $record->update($updates);
        }

        Notifikasi::create([
            'user_id' => $request->user()->id,
            'judul' => 'Pilihan akademik berhasil disimpan',
            'pesan' => ($type === 'program-studi' ? 'Program studi' : 'Fakultas').' "'.$record->nama.'" tersedia pada daftar pilihan mahasiswa.',
            'tipe' => 'sistem',
            'referensi_tabel' => $type === 'program-studi' ? 'referensi_program_studi' : 'referensi_fakultas',
            'referensi_id' => $record->id,
        ]);

        return response()->json([
            'message' => 'Pilihan berhasil disimpan ke database.',
            'data' => ['id' => $record->id, 'nama' => $record->nama],
        ], 201);
    }

    /** Daftar dosen aktif untuk dropdown dosen pembimbing. */
    public function lecturers(Request $request)
    {
        if ($request->user()->role !== 'admin') {
            return response()->json(['message' => 'Hanya admin yang dapat melihat daftar dosen.'], 403);
        }

        $lecturers = Dosen::query()
            ->whereHas('user', fn ($query) => $query
                ->where('role', 'dosen')
                ->where('is_active', true))
            ->orderBy('nama_lengkap')
            ->get(['id', 'nip', 'nama_lengkap', 'program_studi', 'fakultas'])
            ->map(fn (Dosen $lecturer) => [
                'id' => $lecturer->id,
                'nip' => $lecturer->nip,
                'nama_lengkap' => $lecturer->nama_lengkap,
                'program_studi' => $lecturer->program_studi,
                'fakultas' => $lecturer->fakultas,
            ])
            ->values();

        return response()->json(['data' => $lecturers]);
    }

    /** Admin dapat membuat akun dosen dan profil dosen langsung dari aplikasi. */
    public function storeLecturer(Request $request)
    {
        if ($request->user()->role !== 'admin') {
            return response()->json(['message' => 'Hanya admin yang dapat menambahkan dosen.'], 403);
        }

        $validated = $request->validate([
            'nip' => ['required', 'string', 'max:30', Rule::unique('dosen', 'nip')],
            'nama_lengkap' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8', 'max:100'],
            'program_studi' => ['required', 'string', 'max:100', Rule::exists('referensi_program_studi', 'nama')->where('is_active', true)],
            'fakultas' => ['required', 'string', 'max:100', Rule::exists('referensi_fakultas', 'nama')->where('is_active', true)],
            'bidang_keahlian' => ['nullable', 'string', 'max:150'],
            'nomor_telepon' => ['nullable', 'string', 'max:20'],
        ], [
            'nip.unique' => 'NIP tersebut sudah terdaftar.',
            'email.unique' => 'Email tersebut sudah digunakan.',
            'password.min' => 'Password minimal 8 karakter.',
            'program_studi.exists' => 'Pilih program studi dari daftar yang tersedia.',
            'fakultas.exists' => 'Pilih fakultas dari daftar yang tersedia.',
        ]);

        if (!empty($validated['program_studi'])) {
            if (empty($validated['fakultas'])) {
                throw ValidationException::withMessages([
                    'fakultas' => ['Pilih fakultas terlebih dahulu sebelum memilih program studi.'],
                ]);
            }

            $matchesFaculty = ReferensiProgramStudi::where('nama', $validated['program_studi'])
                ->whereHas('fakultas', fn ($query) => $query->where('nama', $validated['fakultas']))
                ->exists();

            if (!$matchesFaculty) {
                throw ValidationException::withMessages([
                    'program_studi' => ['Program studi yang dipilih tidak termasuk dalam fakultas tersebut.'],
                ]);
            }
        }

        $lecturer = DB::transaction(function () use ($validated) {
            $user = User::create([
                'name' => trim($validated['nama_lengkap']),
                'email' => strtolower(trim($validated['email'])),
                'role' => 'dosen',
                'is_active' => true,
                'password' => $validated['password'],
            ]);

            return Dosen::create([
                'user_id' => $user->id,
                'nip' => trim($validated['nip']),
                'nama_lengkap' => trim($validated['nama_lengkap']),
                'program_studi' => $validated['program_studi'] ?? null,
                'fakultas' => $validated['fakultas'] ?? null,
                'bidang_keahlian' => $validated['bidang_keahlian'] ?? null,
                'nomor_telepon' => $validated['nomor_telepon'] ?? null,
            ]);
        });

        return response()->json([
            'message' => 'Akun dosen berhasil dibuat.',
            'data' => ['id' => $lecturer->id, 'nip' => $lecturer->nip, 'nama_lengkap' => $lecturer->nama_lengkap],
        ], 201);
    }

    /** Membuat akun login sekaligus profil mahasiswa dalam satu transaksi. */
    public function store(Request $request)
    {
        if ($request->user()->role !== 'admin') {
            return response()->json(['message' => 'Hanya admin yang dapat menambahkan mahasiswa.'], 403);
        }

        $validated = $request->validate([
            'nim' => ['required', 'string', 'regex:/^[0-9]{1,10}$/', Rule::unique('mahasiswa', 'nim')],
            'nama_lengkap' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8', 'max:100'],
            'program_studi' => ['required', 'string', 'max:100', Rule::exists('referensi_program_studi', 'nama')->where('is_active', true)],
            'fakultas' => ['required', 'string', 'max:100', Rule::exists('referensi_fakultas', 'nama')->where('is_active', true)],
            'angkatan' => ['nullable', 'string', 'size:4'],
            'semester' => ['required', 'integer', 'between:1,14'],
            'dosen_id' => ['required', 'integer', 'exists:dosen,id'],
            'nama_dosen_pembimbing' => ['nullable', 'string', 'max:150'],
            'nomor_telepon' => ['nullable', 'string', 'max:20'],
        ], [
            'nim.unique' => 'NIM tersebut sudah terdaftar.',
            'nim.regex' => 'NIM/NPM harus berupa angka dan maksimal 10 digit.',
            'email.unique' => 'Email tersebut sudah digunakan akun lain.',
            'password.min' => 'Password minimal 8 karakter.',
            'program_studi.exists' => 'Pilih program studi dari daftar atau tambahkan pilihan baru terlebih dahulu.',
            'fakultas.exists' => 'Pilih fakultas dari daftar atau tambahkan pilihan baru terlebih dahulu.',
            'semester.between' => 'Semester harus berada pada rentang 1 sampai 14.',
            'dosen_id.exists' => 'Dosen pembimbing yang dipilih tidak ditemukan.',
        ]);

        if (!empty($validated['fakultas'])) {
            $matchesFaculty = ReferensiProgramStudi::where('nama', $validated['program_studi'])
                ->whereHas('fakultas', fn ($query) => $query->where('nama', $validated['fakultas']))
                ->exists();
            if (!$matchesFaculty) {
                throw ValidationException::withMessages([
                    'program_studi' => ['Program studi yang dipilih tidak termasuk dalam fakultas tersebut.'],
                ]);
            }
        }

        $supervisor = $this->resolveSupervisor($validated);
        if (!empty($validated['dosen_id']) && !$supervisor['dosen_id']) {
            throw ValidationException::withMessages([
                'dosen_id' => ['Dosen pembimbing harus aktif dan berasal dari program studi yang dipilih.'],
            ]);
        }
        $admin = $request->user();

        $student = DB::transaction(function () use ($validated, $supervisor, $admin) {
            $user = User::create([
                'name' => trim($validated['nama_lengkap']),
                'email' => strtolower(trim($validated['email'])),
                'role' => 'mahasiswa',
                'is_active' => true,
                'password' => $validated['password'],
            ]);

            $student = Mahasiswa::create([
                'user_id' => $user->id,
                'dosen_id' => $supervisor['dosen_id'],
                'nama_dosen_pembimbing' => $supervisor['nama_dosen_pembimbing'],
                'nim' => trim($validated['nim']),
                'nama_lengkap' => trim($validated['nama_lengkap']),
                'program_studi' => trim($validated['program_studi']),
                'fakultas' => $validated['fakultas'] ?? null,
                'angkatan' => $validated['angkatan'] ?? null,
                'semester' => (int) $validated['semester'],
                'semester_mulai_pada' => now()->toDateString(),
                'nomor_telepon' => $validated['nomor_telepon'] ?? null,
            ]);

            foreach (TemplateChecklist::where('is_active', true)->get() as $template) {
                ProgressChecklist::firstOrCreate([
                    'mahasiswa_id' => $student->id,
                    'template_checklist_id' => $template->id,
                ], ['status' => 'belum_mulai']);
            }

            Notifikasi::create([
                'user_id' => $admin->id,
                'judul' => 'Mahasiswa baru berhasil ditambahkan',
                'pesan' => $student->nama_lengkap.' ('.$student->nim.') berhasil dibuat sebagai akun mahasiswa.',
                'tipe' => 'sistem',
                'referensi_tabel' => 'mahasiswa',
                'referensi_id' => $student->id,
            ]);

            return $student;
        });

        $student->load(['user:id,name,email,is_active', 'dosen:id,nama_lengkap,nip']);

        return response()->json([
            'message' => 'Mahasiswa berhasil ditambahkan. Akun login sudah tersimpan di database.',
            'data' => $this->studentPayload($student),
        ], 201);
    }

    /** Memperbarui profil mahasiswa tanpa membuat akun baru. */
    public function update(Request $request, int $id)
    {
        if ($request->user()->role !== 'admin') {
            return response()->json(['message' => 'Hanya admin yang dapat mengubah data mahasiswa.'], 403);
        }

        $student = Mahasiswa::with(['user', 'dosen'])->find($id);
        if (!$student) {
            return response()->json(['message' => 'Data mahasiswa tidak ditemukan.'], 404);
        }
        if (!$student->user) {
            return response()->json(['message' => 'Akun login mahasiswa tidak ditemukan. Hubungi pengelola database.'], 422);
        }

        $validated = $request->validate([
            'nim' => ['required', 'string', 'regex:/^[0-9]{1,10}$/', Rule::unique('mahasiswa', 'nim')->ignore($student->id)],
            'nama_lengkap' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($student->user_id)],
            'password' => ['sometimes', 'nullable', 'string', 'min:8', 'max:100'],
            'program_studi' => ['required', 'string', 'max:100', Rule::exists('referensi_program_studi', 'nama')->where('is_active', true)],
            'fakultas' => ['required', 'string', 'max:100', Rule::exists('referensi_fakultas', 'nama')->where('is_active', true)],
            'angkatan' => ['nullable', 'string', 'size:4'],
            'semester' => ['required', 'integer', 'between:1,14'],
            'dosen_id' => ['required', 'integer', 'exists:dosen,id'],
            'nama_dosen_pembimbing' => ['nullable', 'string', 'max:150'],
            'nomor_telepon' => ['nullable', 'string', 'max:20'],
        ], [
            'nim.unique' => 'NIM tersebut sudah digunakan mahasiswa lain.',
            'nim.regex' => 'NIM/NPM harus berupa angka dan maksimal 10 digit.',
            'email.unique' => 'Email tersebut sudah digunakan akun lain.',
            'password.min' => 'Password baru minimal 8 karakter.',
            'program_studi.exists' => 'Pilih program studi dari daftar atau tambahkan pilihan baru terlebih dahulu.',
            'fakultas.exists' => 'Pilih fakultas dari daftar atau tambahkan pilihan baru terlebih dahulu.',
            'semester.between' => 'Semester harus berada pada rentang 1 sampai 14.',
            'dosen_id.exists' => 'Dosen pembimbing yang dipilih tidak ditemukan.',
        ]);

        if (!empty($validated['fakultas'])) {
            $matchesFaculty = ReferensiProgramStudi::where('nama', $validated['program_studi'])
                ->whereHas('fakultas', fn ($query) => $query->where('nama', $validated['fakultas']))
                ->exists();
            if (!$matchesFaculty) {
                throw ValidationException::withMessages([
                    'program_studi' => ['Program studi yang dipilih tidak termasuk dalam fakultas tersebut.'],
                ]);
            }
        }

        $supervisor = $this->resolveSupervisor($validated);
        if (!empty($validated['dosen_id']) && !$supervisor['dosen_id']) {
            throw ValidationException::withMessages([
                'dosen_id' => ['Dosen pembimbing harus aktif dan berasal dari program studi yang dipilih.'],
            ]);
        }
        $semesterChanged = (int) $validated['semester'] !== (int) $student->semester;
        $admin = $request->user();

        DB::transaction(function () use ($student, $validated, $supervisor, $semesterChanged, $admin) {
            $userData = [
                'name' => trim($validated['nama_lengkap']),
                'email' => strtolower(trim($validated['email'])),
            ];
            if (!empty($validated['password'])) {
                $userData['password'] = $validated['password'];
            }
            $student->user->update($userData);

            $studentData = [
                'dosen_id' => $supervisor['dosen_id'],
                'nama_dosen_pembimbing' => $supervisor['nama_dosen_pembimbing'],
                'nim' => trim($validated['nim']),
                'nama_lengkap' => trim($validated['nama_lengkap']),
                'program_studi' => trim($validated['program_studi']),
                'fakultas' => $validated['fakultas'] ?? null,
                'angkatan' => $validated['angkatan'] ?? null,
                'semester' => (int) $validated['semester'],
                'nomor_telepon' => $validated['nomor_telepon'] ?? null,
            ];
            if ($semesterChanged || !$student->semester_mulai_pada) {
                $studentData['semester_mulai_pada'] = now()->toDateString();
            }
            $student->update($studentData);

            Notifikasi::create([
                'user_id' => $admin->id,
                'judul' => 'Data mahasiswa berhasil diperbarui',
                'pesan' => 'Data '.$student->nama_lengkap.' ('.$student->nim.') berhasil diperbarui.',
                'tipe' => 'sistem',
                'referensi_tabel' => 'mahasiswa',
                'referensi_id' => $student->id,
            ]);
        });

        $student->refresh()->load(['user:id,name,email,is_active', 'dosen:id,nama_lengkap,nip']);

        return response()->json([
            'message' => 'Data mahasiswa berhasil diperbarui.',
            'data' => $this->studentPayload($student),
        ]);
    }

    public function updateSemester(Request $request, int $id)
    {
        if ($request->user()->role !== 'admin') {
            return response()->json(['message' => 'Hanya admin yang dapat mengubah semester mahasiswa.'], 403);
        }

        $validated = $request->validate([
            'semester' => ['required', 'integer', 'between:1,14'],
        ]);

        $student = Mahasiswa::with('user:id,name,email,is_active')->find($id);
        if (!$student) {
            return response()->json(['message' => 'Data mahasiswa tidak ditemukan.'], 404);
        }

        $student->update([
            'semester' => (int) $validated['semester'],
            'semester_mulai_pada' => now()->toDateString(),
        ]);

        Notifikasi::create([
            'user_id' => $request->user()->id,
            'judul' => 'Semester mahasiswa diperbarui',
            'pesan' => 'Semester '.$student->nama_lengkap.' diatur menjadi semester '.$student->semester.'. Semester berikutnya naik otomatis setiap empat bulan.',
            'tipe' => 'sistem',
            'referensi_tabel' => 'mahasiswa',
            'referensi_id' => $student->id,
        ]);

        return response()->json([
            'message' => 'Semester mahasiswa berhasil diperbarui. Kenaikan otomatis dihitung mulai hari ini.',
            'data' => [
                'id' => $student->id,
                'nim' => $student->nim,
                'nama_lengkap' => $student->nama_lengkap,
                'semester' => (int) $student->semester,
                'semester_mulai_pada' => $student->semester_mulai_pada?->toDateString(),
                'akses_skripsi_track' => (int) $student->semester >= 7,
            ],
        ]);
    }

    private function resolveSupervisor(array $validated): array
    {
        if (!empty($validated['dosen_id'])) {
            $lecturer = Dosen::query()
                ->whereKey($validated['dosen_id'])
                ->whereHas('user', fn ($query) => $query->where('role', 'dosen')->where('is_active', true))
                ->where('program_studi', trim((string) ($validated['program_studi'] ?? '')))
                ->when(!empty($validated['fakultas']), fn ($query) => $query->where('fakultas', trim((string) $validated['fakultas'])))
                ->first();

            return [
                'dosen_id' => $lecturer?->id,
                'nama_dosen_pembimbing' => $lecturer?->nama_lengkap,
            ];
        }

        // Kompatibilitas data lama yang masih mengirim nama pembimbing sebagai teks.
        $name = trim((string) ($validated['nama_dosen_pembimbing'] ?? ''));
        if ($name === '') {
            return ['dosen_id' => null, 'nama_dosen_pembimbing' => null];
        }

        $lecturer = Dosen::query()
            ->whereRaw('LOWER(nama_lengkap) = ?', [strtolower($name)])
            ->where('program_studi', trim((string) ($validated['program_studi'] ?? '')))
            ->whereHas('user', fn ($query) => $query->where('role', 'dosen')->where('is_active', true))
            ->first();

        return [
            'dosen_id' => $lecturer?->id,
            'nama_dosen_pembimbing' => $lecturer?->nama_lengkap ?? $name,
        ];
    }

    private function studentPayload(Mahasiswa $student): array
    {
        $student->refreshSemesterProgress();

        return [
            'id' => $student->id,
            'user_id' => $student->user_id,
            'dosen_id' => $student->dosen_id,
            'nim' => $student->nim,
            'nama_lengkap' => $student->nama_lengkap,
            'program_studi' => $student->program_studi,
            'fakultas' => $student->fakultas,
            'angkatan' => $student->angkatan,
            'semester' => (int) $student->semester,
            'semester_mulai_pada' => $student->semester_mulai_pada?->toDateString(),
            'akses_skripsi_track' => $student->canAccessSkripsiTrack(),
            'email' => $student->user?->email,
            'is_active' => (bool) $student->user?->is_active,
            'dosen_pembimbing' => $student->dosen?->nama_lengkap ?: $student->nama_dosen_pembimbing,
            'nama_dosen_pembimbing' => $student->nama_dosen_pembimbing ?: $student->dosen?->nama_lengkap,
            'nomor_telepon' => $student->nomor_telepon,
        ];
    }
}
