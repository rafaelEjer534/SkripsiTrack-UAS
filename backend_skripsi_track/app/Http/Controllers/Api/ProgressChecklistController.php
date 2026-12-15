<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Dosen;
use App\Models\Mahasiswa;
use App\Models\Notifikasi;
use App\Models\ProgressChecklist;
use App\Models\TemplateChecklist;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProgressChecklistController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $query = ProgressChecklist::with(['templateChecklist', 'mahasiswa:id,user_id,dosen_id,nim,nama_lengkap']);

        if ($user->role === 'mahasiswa') {
            $mahasiswa = Mahasiswa::where('user_id', $user->id)->first();
            if (!$mahasiswa) {
                return response()->json(['message' => 'Data mahasiswa tidak ditemukan.'], 404);
            }
            $templates = TemplateChecklist::where('is_active', true)->orderBy('urutan')->get();
            foreach ($templates as $template) {
                ProgressChecklist::firstOrCreate([
                    'mahasiswa_id' => $mahasiswa->id,
                    'template_checklist_id' => $template->id,
                ], ['status' => 'belum_mulai']);
            }
            $query->where('mahasiswa_id', $mahasiswa->id);
        } elseif ($user->role === 'dosen') {
            $dosen = Dosen::where('user_id', $user->id)->first();
            if (!$dosen) {
                return response()->json(['message' => 'Data dosen tidak ditemukan.'], 404);
            }
            // MahasiswaController menyiapkan checklist untuk semua mahasiswa bimbingan
            // sebelum halaman detail dibuka. Endpoint ini cukup membaca data milik dosen.
            $query->whereHas('mahasiswa', fn ($q) => $q->where('dosen_id', $dosen->id));
        } else {
            return response()->json(['message' => 'Akses tidak diizinkan.'], 403);
        }

        return response()->json(['data' => $query->get()->sortBy(fn ($item) => $item->templateChecklist?->urutan)->values()]);
    }

    public function update(Request $request, int $id)
    {
        if ($request->user()->role !== 'dosen') {
            return response()->json(['message' => 'Hanya dosen pembimbing yang dapat memperbarui progress skripsi.'], 403);
        }

        $dosen = Dosen::where('user_id', $request->user()->id)->first();
        if (!$dosen) {
            return response()->json(['message' => 'Data dosen tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'status' => ['required', Rule::in(['belum_mulai', 'sedang_dikerjakan', 'selesai'])],
            'catatan_mahasiswa' => ['nullable', 'string', 'max:5000'],
        ]);

        $progress = ProgressChecklist::with(['mahasiswa', 'templateChecklist'])
            ->whereKey($id)
            ->whereHas('mahasiswa', fn ($query) => $query->where('dosen_id', $dosen->id))
            ->first();

        if (!$progress) {
            return response()->json(['message' => 'Item progress tidak ditemukan atau bukan mahasiswa bimbingan Anda.'], 404);
        }

        $progress->update([
            'status' => $validated['status'],
            'catatan_mahasiswa' => $validated['catatan_mahasiswa'] ?? $progress->catatan_mahasiswa,
            'diverifikasi_oleh' => $dosen->id,
            'tanggal_mulai' => $validated['status'] === 'belum_mulai'
                ? null : ($progress->tanggal_mulai ?? now()),
            'tanggal_selesai' => $validated['status'] === 'selesai' ? now() : null,
            'tanggal_verifikasi' => now(),
        ]);

        $progress->refresh()->load(['mahasiswa', 'templateChecklist']);
        if ($progress->mahasiswa?->user_id) {
            Notifikasi::create([
                'user_id' => $progress->mahasiswa->user_id,
                'judul' => 'Progress skripsi diperbarui dosen',
                'pesan' => 'Dosen memperbarui checklist: '.$progress->templateChecklist?->nama_tahapan.'. Status: '.$validated['status'].'.',
                'tipe' => 'progress',
                'referensi_tabel' => 'progress_checklist',
                'referensi_id' => $progress->id,
            ]);
        }

        return response()->json([
            'message' => 'Checklist berhasil diperbarui dan tersimpan.',
            'data' => $progress,
        ]);
    }

}
