<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Mahasiswa;
use App\Models\Dosen;
use App\Models\JadwalBimbingan;
use App\Models\PengajuanSidang;
use App\Models\DokumenSkripsi;
use App\Models\ProgressChecklist;
use App\Models\Notifikasi;
use App\Models\TemplateChecklist;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        if ($user->role === 'mahasiswa') {
            return $this->dashboardMahasiswa($user->id);
        }

        if ($user->role === 'dosen') {
            return $this->dashboardDosen($user->id);
        }

        if ($user->role === 'admin') {
            Mahasiswa::query()->chunkById(100, function ($students) {
                foreach ($students as $student) $student->refreshSemesterProgress();
            });

            return response()->json([
                'role' => 'admin',
                'ringkasan' => [
                    'total_mahasiswa' => Mahasiswa::count(),
                    'mahasiswa_eligible' => Mahasiswa::where('semester', '>=', 7)->count(),
                    'mahasiswa_belum_eligible' => Mahasiswa::where('semester', '<', 7)->count(),
                ],
            ]);
        }

        return response()->json([
            'message' => 'Role pengguna tidak dikenali.',
        ], 403);
    }

    private function dashboardMahasiswa($userId)
    {
        $mahasiswa = Mahasiswa::with('dosen.user')
            ->where('user_id', $userId)
            ->first();

        if (!$mahasiswa) {
            return response()->json([
                'message' => 'Data mahasiswa tidak ditemukan.',
            ], 404);
        }
        $mahasiswa->refreshSemesterProgress();
        $siapSidang = $this->isReadyForSidang($mahasiswa);
        if ($siapSidang) {
            $notificationExists = Notifikasi::where('user_id', $mahasiswa->user_id)
                ->where('referensi_tabel', 'mahasiswa_sidang_ready')
                ->where('referensi_id', $mahasiswa->id)
                ->exists();
            if (!$notificationExists) {
                Notifikasi::create([
                    'user_id' => $mahasiswa->user_id,
                    'judul' => 'Anda siap mengajukan sidang skripsi',
                    'pesan' => 'Seluruh checklist wajib dan dokumen Bab 1 sampai Bab 5 telah disetujui. Anda dapat mengajukan sidang melalui menu Progress.',
                    'tipe' => 'sidang',
                    'referensi_tabel' => 'mahasiswa_sidang_ready',
                    'referensi_id' => $mahasiswa->id,
                ]);
            }
        }

        $jadwal = JadwalBimbingan::with('dosen')
            ->where('mahasiswa_id', $mahasiswa->id)
            ->orderByDesc('tanggal')
            ->orderByDesc('jam_mulai')
            ->limit(5)
            ->get();

        $pengajuanSidang = PengajuanSidang::with('sidang.antreanSidang')->where(
            'mahasiswa_id',
            $mahasiswa->id
        )->latest('tanggal_pengajuan')->first();

        return response()->json([
            'role' => 'mahasiswa',
            'profil' => [
                'nama' => $mahasiswa->nama_lengkap,
                'nim' => $mahasiswa->nim,
                'program_studi' => $mahasiswa->program_studi,
                'semester' => (int) $mahasiswa->semester,
                'judul_skripsi' => $mahasiswa->judul_skripsi,
                'dosen_pembimbing' => $mahasiswa->dosen?->nama_lengkap ?: $mahasiswa->nama_dosen_pembimbing,
            ],
            'ringkasan' => [
                'total_jadwal' => JadwalBimbingan::where(
                    'mahasiswa_id',
                    $mahasiswa->id
                )->count(),
                'jadwal_menunggu' => JadwalBimbingan::where(
                    'mahasiswa_id',
                    $mahasiswa->id
                )->where('status', 'menunggu')->count(),
                'total_dokumen' => DokumenSkripsi::where(
                    'mahasiswa_id',
                    $mahasiswa->id
                )->count(),
                'total_progress' => ProgressChecklist::where(
                    'mahasiswa_id',
                    $mahasiswa->id
                )->count(),
            ],
            'jadwal_terbaru' => $jadwal,
            'pengajuan_sidang_terakhir' => $pengajuanSidang,
            'siap_sidang' => $siapSidang,
        ]);
    }


    private function isReadyForSidang(Mahasiswa $mahasiswa): bool
    {
        $requiredTemplateIds = TemplateChecklist::where('is_active', true)
            ->where('wajib', true)
            ->pluck('id');
        if ($requiredTemplateIds->isEmpty()) return false;

        $completedCount = ProgressChecklist::where('mahasiswa_id', $mahasiswa->id)
            ->whereIn('template_checklist_id', $requiredTemplateIds)
            ->where('status', 'selesai')
            ->count();
        if ($completedCount !== $requiredTemplateIds->count()) return false;

        $requiredChapters = ['Bab 1', 'Bab 2', 'Bab 3', 'Bab 4', 'Bab 5'];
        $latestDocuments = DokumenSkripsi::where('mahasiswa_id', $mahasiswa->id)
            ->whereIn('nama_dokumen', $requiredChapters)
            ->orderByDesc('waktu_upload')
            ->orderByDesc('id')
            ->get()
            ->unique('nama_dokumen')
            ->keyBy('nama_dokumen');

        return collect($requiredChapters)->every(
            fn ($chapter) => ($latestDocuments->get($chapter)?->status ?? null) === 'disetujui'
        );
    }

    private function dashboardDosen($userId)
    {
        $dosen = Dosen::where('user_id', $userId)->first();

        if (!$dosen) {
            return response()->json([
                'message' => 'Data dosen tidak ditemukan.',
            ], 404);
        }

        $jadwal = JadwalBimbingan::with('mahasiswa')
            ->where('dosen_id', $dosen->id)
            ->orderByDesc('tanggal')
            ->orderByDesc('jam_mulai')
            ->limit(5)
            ->get();

        return response()->json([
            'role' => 'dosen',
            'profil' => [
                'nama' => $dosen->nama_lengkap,
                'nip' => $dosen->nip,
                'program_studi' => $dosen->program_studi,
            ],
            'ringkasan' => [
                'total_mahasiswa' => Mahasiswa::where(
                    'dosen_id',
                    $dosen->id
                )->count(),
                'total_jadwal' => JadwalBimbingan::where(
                    'dosen_id',
                    $dosen->id
                )->count(),
                'jadwal_menunggu' => JadwalBimbingan::where(
                    'dosen_id',
                    $dosen->id
                )->where('status', 'menunggu')->count(),
                'pengajuan_sidang' => PengajuanSidang::where(
                    'dosen_id',
                    $dosen->id
                )->count(),
            ],
            'mahasiswa_bimbingan' => Mahasiswa::where(
                'dosen_id',
                $dosen->id
            )->get([
                'id',
                'nim',
                'nama_lengkap',
                'program_studi',
                'judul_skripsi',
            ]),
            'jadwal_terbaru' => $jadwal,
        ]);
    }
}
