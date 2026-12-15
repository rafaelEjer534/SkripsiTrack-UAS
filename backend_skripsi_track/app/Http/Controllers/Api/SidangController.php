<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AntreanSidang;
use App\Models\DokumenSkripsi;
use App\Models\Dosen;
use App\Models\Mahasiswa;
use App\Models\Notifikasi;
use App\Models\PengajuanSidang;
use App\Models\ProgressChecklist;
use App\Models\Sidang;
use App\Models\TemplateChecklist;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SidangController extends Controller
{
    private const REQUIRED_CHAPTERS = ['Bab 1', 'Bab 2', 'Bab 3', 'Bab 4', 'Bab 5'];

    public function store(Request $request)
    {
        if ($request->user()->role !== 'mahasiswa') {
            return response()->json(['message' => 'Hanya mahasiswa yang dapat mengajukan sidang.'], 403);
        }

        $mahasiswa = Mahasiswa::with('dosen')->where('user_id', $request->user()->id)->first();
        if (!$mahasiswa || !$mahasiswa->dosen_id) {
            return response()->json(['message' => 'Data mahasiswa atau dosen pembimbing belum tersedia.'], 422);
        }

        if (!$mahasiswa->canAccessSkripsiTrack()) {
            return response()->json([
                'message' => 'Akses SkripsiTrack baru tersedia mulai semester 7. Silakan hubungi admin untuk memperbarui semester Anda.',
            ], 403);
        }

        $requiredTemplateIds = TemplateChecklist::where('is_active', true)
            ->where('wajib', true)
            ->pluck('id');
        $completedCount = ProgressChecklist::where('mahasiswa_id', $mahasiswa->id)
            ->whereIn('template_checklist_id', $requiredTemplateIds)
            ->where('status', 'selesai')
            ->count();

        $latestDocuments = DokumenSkripsi::where('mahasiswa_id', $mahasiswa->id)
            ->whereIn('nama_dokumen', self::REQUIRED_CHAPTERS)
            ->orderByDesc('waktu_upload')
            ->orderByDesc('id')
            ->get()
            ->unique('nama_dokumen')
            ->keyBy('nama_dokumen');

        $allChaptersApproved = collect(self::REQUIRED_CHAPTERS)->every(
            fn ($chapter) => ($latestDocuments->get($chapter)?->status ?? null) === 'disetujui'
        );

        if ($requiredTemplateIds->isEmpty() || $completedCount !== $requiredTemplateIds->count() || !$allChaptersApproved) {
            throw ValidationException::withMessages([
                'persyaratan' => ['Pengajuan sidang hanya dapat dilakukan setelah seluruh checklist wajib disetujui dosen dan dokumen Bab 1 sampai Bab 5 berstatus disetujui.'],
            ]);
        }

        $application = DB::transaction(function () use ($mahasiswa, $request) {
            // Kunci dosen dan mahasiswa agar pengajuan sidang ganda yang masuk bersamaan terserialisasi.
            Dosen::whereKey($mahasiswa->dosen_id)->lockForUpdate()->first();
            $lockedMahasiswa = Mahasiswa::whereKey($mahasiswa->id)->lockForUpdate()->firstOrFail();

            $activeApplication = PengajuanSidang::where('mahasiswa_id', $lockedMahasiswa->id)
                ->whereIn('status', ['menunggu_persetujuan', 'disetujui', 'diajukan_ke_admin'])
                ->exists();
            if ($activeApplication) {
                throw ValidationException::withMessages([
                    'status' => ['Anda masih memiliki pengajuan sidang yang sedang diproses atau sudah disetujui.'],
                ]);
            }

            // Judul skripsi bukan syarat pengajuan. Pertahankan judul profil
            // jika sudah ada, tetapi izinkan NULL bila mahasiswa belum mengisinya.
            $judulSkripsi = trim((string) $lockedMahasiswa->judul_skripsi);

            $application = PengajuanSidang::create([
                'mahasiswa_id' => $lockedMahasiswa->id,
                'dosen_id' => $lockedMahasiswa->dosen_id,
                'judul_skripsi' => $judulSkripsi !== '' ? $judulSkripsi : null,
                'keterangan' => 'Pengajuan sidang setelah checklist dan dokumen wajib disetujui.',
                'status' => 'menunggu_persetujuan',
                'tanggal_pengajuan' => now(),
            ]);

            $lockedMahasiswa->loadMissing('dosen');
            Notifikasi::create([
                'user_id' => $request->user()->id,
                'judul' => 'Pengajuan sidang berhasil dikirim',
                'pesan' => 'Pengajuan sidang Anda telah dikirim dan menunggu persetujuan dosen pembimbing.',
                'tipe' => 'sidang',
                'referensi_tabel' => 'pengajuan_sidang',
                'referensi_id' => $application->id,
            ]);

            if ($lockedMahasiswa->dosen?->user_id) {
                Notifikasi::create([
                    'user_id' => $lockedMahasiswa->dosen->user_id,
                    'judul' => 'Pengajuan sidang baru',
                    'pesan' => $lockedMahasiswa->nama_lengkap.' mengajukan sidang skripsi.',
                    'tipe' => 'sidang',
                    'referensi_tabel' => 'pengajuan_sidang',
                    'referensi_id' => $application->id,
                ]);
            }

            return $application;
        });

        return response()->json([
            'message' => 'Pengajuan sidang berhasil dikirim kepada dosen pembimbing.',
            'data' => $application->load('sidang.antreanSidang'),
        ], 201);
    }

    public function updateStatus(Request $request, int $id)
    {
        if ($request->user()->role !== 'dosen') {
            return response()->json(['message' => 'Hanya dosen pembimbing yang dapat memproses pengajuan sidang.'], 403);
        }

        $dosen = Dosen::where('user_id', $request->user()->id)->first();
        if (!$dosen) {
            return response()->json(['message' => 'Data dosen tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'status' => ['required', Rule::in(['disetujui', 'ditolak'])],
            'tanggal_sidang' => ['nullable', 'date_format:Y-m-d'],
            'jam_mulai' => ['nullable', 'date_format:H:i'],
            'jam_selesai' => ['nullable', 'date_format:H:i'],
            'ruangan' => ['nullable', Rule::in(config('skripsi_track.sidang_rooms', []))],
            'catatan_dosen' => ['nullable', 'string', 'max:5000'],
        ]);

        if ($validated['status'] === 'disetujui') {
            foreach (['tanggal_sidang', 'jam_mulai', 'jam_selesai', 'ruangan'] as $field) {
                if (empty($validated[$field])) {
                    throw ValidationException::withMessages([
                        $field => ['Tanggal, jam, dan ruangan wajib diisi untuk menyetujui sidang.'],
                    ]);
                }
            }
            if ($validated['jam_selesai'] <= $validated['jam_mulai']) {
                throw ValidationException::withMessages([
                    'jam_selesai' => ['Jam selesai harus setelah jam mulai.'],
                ]);
            }
            $start = Carbon::createFromFormat('Y-m-d H:i', $validated['tanggal_sidang'].' '.$validated['jam_mulai']);
            if ($start->lessThanOrEqualTo(now())) {
                throw ValidationException::withMessages([
                    'tanggal_sidang' => ['Waktu sidang harus berada di masa mendatang.'],
                ]);
            }
        } elseif (trim($validated['catatan_dosen'] ?? '') === '') {
            throw ValidationException::withMessages([
                'catatan_dosen' => ['Catatan atau alasan penolakan wajib diisi.'],
            ]);
        }

        DB::transaction(function () use ($id, $dosen, $validated) {
            Dosen::whereKey($dosen->id)->lockForUpdate()->first();

            $application = PengajuanSidang::with('mahasiswa')
                ->whereKey($id)
                ->where('dosen_id', $dosen->id)
                ->lockForUpdate()
                ->first();

            if (!$application) {
                abort(404, 'Pengajuan sidang tidak ditemukan atau bukan mahasiswa bimbingan Anda.');
            }
            if ($application->status !== 'menunggu_persetujuan') {
                throw ValidationException::withMessages([
                    'status' => ['Hanya pengajuan sidang yang masih menunggu yang dapat diproses.'],
                ]);
            }

            if ($validated['status'] === 'disetujui') {
                // Dosen memproses aplikasi sidang sesuai urutan pengajuan (FIFO).
                $olderApplication = PengajuanSidang::where('dosen_id', $dosen->id)
                    ->where('status', 'menunggu_persetujuan')
                    ->where(function ($query) use ($application) {
                        $query->where('tanggal_pengajuan', '<', $application->tanggal_pengajuan)
                            ->orWhere(function ($sameTime) use ($application) {
                                $sameTime->where('tanggal_pengajuan', $application->tanggal_pengajuan)
                                    ->where('id', '<', $application->id);
                            });
                    })
                    ->exists();
                if ($olderApplication) {
                    throw ValidationException::withMessages([
                        'status' => ['Proses pengajuan yang lebih dahulu masuk terlebih dahulu agar antrean tetap adil.'],
                    ]);
                }

                // Slot yang sama pada ruangan yang sama menjadi antrean. Bentrok sebagian ditolak.
                $roomConflict = Sidang::whereHas('pengajuanSidang', fn ($query) => $query->where('dosen_id', $dosen->id))
                    ->whereDate('tanggal_sidang', $validated['tanggal_sidang'])
                    ->whereIn('status', ['terjadwal', 'berlangsung'])
                    ->where('jam_mulai', '<', $validated['jam_selesai'])
                    ->where('jam_selesai', '>', $validated['jam_mulai'])
                    ->where(function ($query) use ($validated) {
                        $query->where('ruangan', '!=', $validated['ruangan'])
                            ->orWhere('jam_mulai', '!=', $validated['jam_mulai'])
                            ->orWhere('jam_selesai', '!=', $validated['jam_selesai']);
                    })
                    ->exists();

                if ($roomConflict) {
                    throw ValidationException::withMessages([
                        'tanggal_sidang' => ['Jadwal dosen atau ruangan bertabrakan. Gunakan slot lain atau slot yang sama persis untuk membuat antrean.'],
                    ]);
                }

                $roomUsed = Sidang::whereDate('tanggal_sidang', $validated['tanggal_sidang'])
                    ->where('ruangan', $validated['ruangan'])
                    ->whereIn('status', ['terjadwal', 'berlangsung'])
                    ->where('jam_mulai', '<', $validated['jam_selesai'])
                    ->where('jam_selesai', '>', $validated['jam_mulai'])
                    ->where(function ($query) use ($validated) {
                        $query->where('jam_mulai', '!=', $validated['jam_mulai'])
                            ->orWhere('jam_selesai', '!=', $validated['jam_selesai']);
                    })
                    ->exists();

                if ($roomUsed) {
                    throw ValidationException::withMessages([
                        'ruangan' => ['Ruangan sudah digunakan pada sebagian waktu tersebut. Pilih ruangan atau slot lain.'],
                    ]);
                }

                $sidang = Sidang::updateOrCreate(
                    ['pengajuan_sidang_id' => $application->id],
                    [
                        'tanggal_sidang' => $validated['tanggal_sidang'],
                        'jam_mulai' => $validated['jam_mulai'],
                        'jam_selesai' => $validated['jam_selesai'],
                        'ruangan' => $validated['ruangan'],
                        'status' => 'terjadwal',
                    ],
                );

                $lastQueue = AntreanSidang::whereHas('sidang', function ($query) use ($validated, $dosen) {
                    $query->whereDate('tanggal_sidang', $validated['tanggal_sidang'])
                        ->where('ruangan', $validated['ruangan'])
                        ->where('jam_mulai', $validated['jam_mulai'])
                        ->where('jam_selesai', $validated['jam_selesai']);
                })->max('nomor_antrean');

                AntreanSidang::updateOrCreate(
                    ['sidang_id' => $sidang->id, 'mahasiswa_id' => $application->mahasiswa_id],
                    ['nomor_antrean' => ((int) $lastQueue) + 1, 'status' => 'menunggu', 'waktu_daftar' => now()],
                );

                $application->update([
                    'status' => 'disetujui',
                    'catatan_dosen' => $validated['catatan_dosen'] ?? null,
                    'tanggal_persetujuan' => now(),
                ]);
            } else {
                $application->update([
                    'status' => 'ditolak',
                    'catatan_dosen' => $validated['catatan_dosen'],
                ]);
            }

            Notifikasi::create([
                'user_id' => $application->mahasiswa->user_id,
                'judul' => $validated['status'] === 'disetujui' ? 'Sidang disetujui dan dijadwalkan' : 'Pengajuan sidang ditolak',
                'pesan' => $validated['status'] === 'disetujui'
                    ? 'Sidang dijadwalkan pada '.$validated['tanggal_sidang'].' pukul '.$validated['jam_mulai'].' di '.$validated['ruangan'].'.'
                    : 'Pengajuan sidang ditolak. Catatan dosen: '.$validated['catatan_dosen'],
                'tipe' => 'sidang',
                'referensi_tabel' => 'pengajuan_sidang',
                'referensi_id' => $application->id,
            ]);
        });

        $updated = PengajuanSidang::with('sidang.antreanSidang')
            ->whereKey($id)
            ->firstOrFail();

        return response()->json([
            'message' => 'Pengajuan sidang berhasil diperbarui.',
            'data' => $updated,
        ]);
    }
}
