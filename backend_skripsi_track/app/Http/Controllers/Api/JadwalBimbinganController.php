<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AntreanBimbingan;
use App\Models\Bimbingan;
use App\Models\CatatanRevisi;
use App\Models\Dosen;
use App\Models\DokumenSkripsi;
use App\Models\JadwalBimbingan;
use App\Models\Mahasiswa;
use App\Models\Notifikasi;
use App\Rules\ThesisDocumentFile;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class JadwalBimbinganController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $query = JadwalBimbingan::with(['antreanBimbingan', 'bimbingan.catatanRevisi', 'dokumenSkripsi.mahasiswa:id,nim,nama_lengkap']);

        if ($user->role === 'mahasiswa') {
            $mahasiswa = Mahasiswa::where('user_id', $user->id)->first();
            if (!$mahasiswa) {
                return response()->json(['message' => 'Data mahasiswa tidak ditemukan.'], 404);
            }
            $query->where('mahasiswa_id', $mahasiswa->id);
            $query->with(['dosen:id,nama_lengkap,nip', 'mahasiswa:id,nim,nama_lengkap']);
        } elseif ($user->role === 'dosen') {
            $dosen = Dosen::where('user_id', $user->id)->first();
            if (!$dosen) {
                return response()->json(['message' => 'Data dosen tidak ditemukan.'], 404);
            }
            $query->where('dosen_id', $dosen->id);
            $query->with('mahasiswa:id,nim,nama_lengkap,judul_skripsi');
        } else {
            return response()->json(['message' => 'Akses tidak diizinkan.'], 403);
        }

        return response()->json([
            'message' => 'Data jadwal berhasil diambil.',
            'data' => $query->orderByDesc('tanggal')->orderByDesc('jam_mulai')->get(),
        ]);
    }

    public function store(Request $request)
    {
        if ($request->user()->role !== 'mahasiswa') {
            return response()->json(['message' => 'Hanya mahasiswa yang dapat mengajukan jadwal.'], 403);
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

        $validated = $request->validate([
            'tanggal' => ['required', 'date', 'after_or_equal:today'],
            'jam_mulai' => ['required', 'date_format:H:i'],
            'jam_selesai' => ['required', 'date_format:H:i', 'after:jam_mulai'],
            'lokasi' => ['required', Rule::in(config('skripsi_track.bimbingan_rooms', []))],
            'topik_bimbingan' => ['required', 'string', 'max:2000'],
            'catatan_mahasiswa' => ['nullable', 'string', 'max:5000'],
        ]);

        $waktuMulai = Carbon::createFromFormat(
            'Y-m-d H:i',
            $validated['tanggal'].' '.$validated['jam_mulai']
        );
        if ($waktuMulai->lessThanOrEqualTo(now())) {
            return response()->json(['message' => 'Jam mulai harus berada di masa mendatang.'], 422);
        }

        // Kunci baris dosen agar dua permintaan bersamaan tidak lolos pemeriksaan bentrok.
        $jadwal = DB::transaction(function () use ($validated, $mahasiswa) {
            Dosen::whereKey($mahasiswa->dosen_id)->lockForUpdate()->first();

            // Satu mahasiswa tidak boleh memiliki dua pengajuan aktif pada waktu yang sama.
            $bentrokMahasiswa = JadwalBimbingan::where('mahasiswa_id', $mahasiswa->id)
                ->whereDate('tanggal', $validated['tanggal'])
                ->whereIn('status', ['menunggu', 'disetujui'])
                ->where('jam_mulai', '<', $validated['jam_selesai'])
                ->where('jam_selesai', '>', $validated['jam_mulai'])
                ->exists();

            // Slot identik di ruangan yang sama boleh dipakai bersama dan akan menjadi antrean.
            // Bentrok sebagian, atau slot sama tetapi ruangan berbeda, tetap ditolak.
            $bentrokDosen = JadwalBimbingan::where('dosen_id', $mahasiswa->dosen_id)
                ->whereDate('tanggal', $validated['tanggal'])
                ->whereIn('status', ['menunggu', 'disetujui'])
                ->where('jam_mulai', '<', $validated['jam_selesai'])
                ->where('jam_selesai', '>', $validated['jam_mulai'])
                ->where(function ($query) use ($validated) {
                    $query->where('lokasi', '!=', $validated['lokasi'])
                        ->orWhere('jam_mulai', '!=', $validated['jam_mulai'])
                        ->orWhere('jam_selesai', '!=', $validated['jam_selesai']);
                })
                ->exists();

            if ($bentrokMahasiswa) {
                throw ValidationException::withMessages([
                    'tanggal' => ['Anda sudah memiliki pengajuan atau jadwal aktif yang bertabrakan.'],
                ]);
            }

            if ($bentrokDosen) {
                throw ValidationException::withMessages([
                    'tanggal' => ['Jadwal dosen atau ruangan bertabrakan. Pilih slot lain, atau gunakan ruangan dan waktu yang sama untuk masuk antrean bersama.'],
                ]);
            }

            $bentrokRuangan = JadwalBimbingan::whereDate('tanggal', $validated['tanggal'])
                ->where('lokasi', $validated['lokasi'])
                ->whereIn('status', ['menunggu', 'disetujui'])
                ->where('jam_mulai', '<', $validated['jam_selesai'])
                ->where('jam_selesai', '>', $validated['jam_mulai'])
                ->where(function ($query) use ($validated) {
                    $query->where('jam_mulai', '!=', $validated['jam_mulai'])
                        ->orWhere('jam_selesai', '!=', $validated['jam_selesai']);
                })
                ->exists();

            if ($bentrokRuangan) {
                throw ValidationException::withMessages([
                    'lokasi' => ['Ruangan sudah digunakan pada sebagian waktu tersebut. Pilih ruangan atau waktu lain.'],
                ]);
            }

            $jadwal = JadwalBimbingan::create([
                'mahasiswa_id' => $mahasiswa->id,
                'dosen_id' => $mahasiswa->dosen_id,
                'tanggal' => $validated['tanggal'],
                'jam_mulai' => $validated['jam_mulai'],
                'jam_selesai' => $validated['jam_selesai'],
                'lokasi' => $validated['lokasi'] ?? null,
                'topik_bimbingan' => $validated['topik_bimbingan'],
                'catatan_mahasiswa' => $validated['catatan_mahasiswa'] ?? null,
                'status' => 'menunggu',
            ]);

            $this->assignQueueNumber($jadwal);

            if ($mahasiswa->dosen?->user_id) {
                Notifikasi::create([
                    'user_id' => $mahasiswa->dosen->user_id,
                    'judul' => 'Pengajuan jadwal bimbingan',
                    'pesan' => $mahasiswa->nama_lengkap.' mengajukan '.$jadwal->topik_bimbingan.' pada '.$jadwal->tanggal->format('d-m-Y').' pukul '.substr($jadwal->jam_mulai, 0, 5).'.',
                    'tipe' => 'jadwal',
                    'referensi_tabel' => 'jadwal_bimbingan',
                    'referensi_id' => $jadwal->id,
                ]);
            }

            return $jadwal;
        });

        return response()->json([
            'message' => 'Pengajuan jadwal berhasil dikirim.',
            'data' => $jadwal->load(['dosen', 'antreanBimbingan']),
        ], 201);
    }

    /**
     * Satu pengajuan bimbingan beserta beberapa bab dan lampirannya.
     * Setiap bab yang dipilih harus memiliki satu file PDF/DOCX.
     */
    public function storeWithDocuments(Request $request)
    {
        if ($request->user()->role !== 'mahasiswa') {
            return response()->json(['message' => 'Hanya mahasiswa yang dapat mengajukan jadwal.'], 403);
        }

        $mahasiswa = Mahasiswa::with('dosen')->where('user_id', $request->user()->id)->first();
        if (!$mahasiswa || !$mahasiswa->dosen_id) {
            return response()->json(['message' => 'Data mahasiswa atau dosen pembimbing belum tersedia.'], 422);
        }
        if (!$mahasiswa->canAccessSkripsiTrack()) {
            return response()->json(['message' => 'Akses SkripsiTrack baru tersedia mulai semester 7.'], 403);
        }

        $chapters = ['Bab 1', 'Bab 2', 'Bab 3', 'Bab 4', 'Bab 5'];
        $validated = $request->validate([
            'tanggal' => ['required', 'date', 'after_or_equal:today'],
            'jam_mulai' => ['required', 'date_format:H:i'],
            'jam_selesai' => ['required', 'date_format:H:i', 'after:jam_mulai'],
            'lokasi' => ['required', Rule::in(config('skripsi_track.bimbingan_rooms', []))],
            'catatan_mahasiswa' => ['nullable', 'string', 'max:5000'],
            'bab' => ['required', 'array', 'min:1'],
            'bab.*' => ['required', 'string', 'distinct', Rule::in($chapters)],
            'dokumen' => ['required', 'array', 'min:1', 'max:5'],
            'dokumen.*' => ['required', 'file', 'max:10240', new ThesisDocumentFile()],
        ], [
            'tanggal.required' => 'Tanggal bimbingan wajib dipilih.',
            'jam_mulai.required' => 'Jam mulai bimbingan wajib dipilih.',
            'jam_selesai.required' => 'Jam selesai bimbingan wajib dipilih.',
            'lokasi.required' => 'Ruangan bimbingan wajib dipilih.',
            'bab.required' => 'Pilih minimal satu bab.',
            'dokumen.required' => 'Pilih dokumen untuk setiap bab yang dicentang.',
            'dokumen.*.max' => 'Ukuran setiap dokumen maksimal 10 MB.',
            'dokumen.*.uploaded' => 'Unggahan gagal diterima PHP. Periksa upload_max_filesize dan post_max_size pada php.ini.',
            'dokumen.*.file' => 'Lampiran tidak terbaca sebagai file. Silakan pilih ulang dokumen.',
        ]);

        $files = $request->file('dokumen', []);
        if (count($files) !== count($validated['bab'])) {
            throw ValidationException::withMessages([
                'dokumen' => ['Setiap bab yang dipilih harus dilengkapi tepat satu file PDF atau DOCX.'],
            ]);
        }

        $waktuMulai = Carbon::createFromFormat(
            'Y-m-d H:i',
            $validated['tanggal'].' '.$validated['jam_mulai']
        );
        if ($waktuMulai->lessThanOrEqualTo(now())) {
            return response()->json(['message' => 'Jam mulai harus berada di masa mendatang.'], 422);
        }

        $topik = 'Bimbingan '.implode(', ', $validated['bab']);
        $storedPaths = [];

        try {
            // Simpan file lebih dahulu; jika transaksi gagal, seluruh file baru dihapus kembali.
            foreach ($files as $file) {
                $path = $file->store('dokumen-skripsi', 'local');
                if (!$path) {
                    throw new \RuntimeException('File gagal disimpan ke server. Periksa izin folder storage.');
                }
                $storedPaths[] = $path;
            }

            $jadwal = DB::transaction(function () use ($validated, $mahasiswa, $request, $files, $storedPaths, $topik) {
                Dosen::whereKey($mahasiswa->dosen_id)->lockForUpdate()->first();

                $bentrokMahasiswa = JadwalBimbingan::where('mahasiswa_id', $mahasiswa->id)
                    ->whereDate('tanggal', $validated['tanggal'])
                    ->whereIn('status', ['menunggu', 'disetujui'])
                    ->where('jam_mulai', '<', $validated['jam_selesai'])
                    ->where('jam_selesai', '>', $validated['jam_mulai'])
                    ->exists();

                $bentrokDosen = JadwalBimbingan::where('dosen_id', $mahasiswa->dosen_id)
                    ->whereDate('tanggal', $validated['tanggal'])
                    ->whereIn('status', ['menunggu', 'disetujui'])
                    ->where('jam_mulai', '<', $validated['jam_selesai'])
                    ->where('jam_selesai', '>', $validated['jam_mulai'])
                    ->where(function ($query) use ($validated) {
                        $query->where('lokasi', '!=', $validated['lokasi'])
                            ->orWhere('jam_mulai', '!=', $validated['jam_mulai'])
                            ->orWhere('jam_selesai', '!=', $validated['jam_selesai']);
                    })
                    ->exists();

                if ($bentrokMahasiswa) {
                    throw ValidationException::withMessages([
                        'tanggal' => ['Anda sudah memiliki pengajuan aktif pada waktu tersebut. Silakan pilih jadwal lain.'],
                    ]);
                }
                if ($bentrokDosen) {
                    throw ValidationException::withMessages([
                        'tanggal' => ['Jadwal dosen atau ruangan bertabrakan. Pilih slot lain, atau gunakan ruangan dan waktu yang sama untuk masuk antrean bersama.'],
                    ]);
                }

                $bentrokRuangan = JadwalBimbingan::whereDate('tanggal', $validated['tanggal'])
                    ->where('lokasi', $validated['lokasi'])
                    ->whereIn('status', ['menunggu', 'disetujui'])
                    ->where('jam_mulai', '<', $validated['jam_selesai'])
                    ->where('jam_selesai', '>', $validated['jam_mulai'])
                    ->where(function ($query) use ($validated) {
                        $query->where('jam_mulai', '!=', $validated['jam_mulai'])
                            ->orWhere('jam_selesai', '!=', $validated['jam_selesai']);
                    })
                    ->exists();

                if ($bentrokRuangan) {
                    throw ValidationException::withMessages([
                        'lokasi' => ['Ruangan sudah digunakan pada sebagian waktu tersebut. Pilih ruangan atau waktu lain.'],
                    ]);
                }

                $jadwal = JadwalBimbingan::create([
                    'mahasiswa_id' => $mahasiswa->id,
                    'dosen_id' => $mahasiswa->dosen_id,
                    'tanggal' => $validated['tanggal'],
                    'jam_mulai' => $validated['jam_mulai'],
                    'jam_selesai' => $validated['jam_selesai'],
                    'lokasi' => $validated['lokasi'],
                    'topik_bimbingan' => $topik,
                    'catatan_mahasiswa' => $validated['catatan_mahasiswa'] ?? null,
                    'status' => 'menunggu',
                ]);

                $this->assignQueueNumber($jadwal);

                foreach ($files as $index => $file) {
                    DokumenSkripsi::create([
                        'mahasiswa_id' => $mahasiswa->id,
                        'jadwal_bimbingan_id' => $jadwal->id,
                        'diunggah_oleh' => $request->user()->id,
                        'nama_dokumen' => $validated['bab'][$index],
                        'nama_file' => $file->getClientOriginalName(),
                        'path_file' => $storedPaths[$index],
                        'jenis_file' => strtolower($file->getClientOriginalExtension()),
                        'ukuran_file' => $file->getSize(),
                        'status' => 'menunggu',
                        'waktu_upload' => now(),
                    ]);
                }

                if ($mahasiswa->dosen?->user_id) {
                    Notifikasi::create([
                        'user_id' => $mahasiswa->dosen->user_id,
                        'judul' => 'Pengajuan jadwal bimbingan baru',
                        'pesan' => $mahasiswa->nama_lengkap.' mengajukan '.$topik.' pada '.$jadwal->tanggal->format('d-m-Y').' pukul '.substr($jadwal->jam_mulai, 0, 5).'. Dokumen telah dilampirkan.',
                        'tipe' => 'jadwal',
                        'referensi_tabel' => 'jadwal_bimbingan',
                        'referensi_id' => $jadwal->id,
                    ]);
                }

                return $jadwal;
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($storedPaths);
            throw $exception;
        }

        return response()->json([
            'message' => 'Pengajuan jadwal dan dokumen berhasil dikirim.',
            'data' => $jadwal->load(['mahasiswa:id,nim,nama_lengkap', 'dosen', 'antreanBimbingan', 'dokumenSkripsi']),
        ], 201);
    }

    public function show(Request $request, int $id)
    {
        $jadwal = JadwalBimbingan::with(['mahasiswa', 'dosen', 'antreanBimbingan', 'bimbingan.catatanRevisi', 'dokumenSkripsi.mahasiswa:id,nim,nama_lengkap'])->find($id);
        if (!$jadwal) {
            return response()->json(['message' => 'Jadwal tidak ditemukan.'], 404);
        }

        $user = $request->user();
        $allowed = false;
        if ($user->role === 'mahasiswa') {
            $mahasiswa = Mahasiswa::where('user_id', $user->id)->first();
            $allowed = $mahasiswa && $jadwal->mahasiswa_id === $mahasiswa->id;
        } elseif ($user->role === 'dosen') {
            $dosen = Dosen::where('user_id', $user->id)->first();
            $allowed = $dosen && $jadwal->dosen_id === $dosen->id;
        }

        abort_unless($allowed, 403, 'Anda tidak memiliki akses ke jadwal ini.');
        return response()->json(['data' => $jadwal]);
    }

    public function updateStatus(Request $request, int $id)
    {
        if ($request->user()->role !== 'dosen') {
            return response()->json(['message' => 'Hanya dosen yang dapat mengubah status jadwal.'], 403);
        }

        $dosen = Dosen::where('user_id', $request->user()->id)->first();
        if (!$dosen) {
            return response()->json(['message' => 'Data dosen tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'status' => ['required', Rule::in(['disetujui', 'ditolak'])],
            'alasan_penolakan' => ['nullable', 'string', 'required_if:status,ditolak', 'max:5000'],
        ]);

        DB::transaction(function () use ($id, $dosen, $validated, $request) {
            // Semua proses perubahan slot menggunakan lock dosen yang sama,
            // sehingga pemeriksaan bentrok dan pembuatan nomor antrean terserialisasi.
            Dosen::whereKey($dosen->id)->lockForUpdate()->first();

            $jadwal = JadwalBimbingan::with('mahasiswa')
                ->whereKey($id)
                ->where('dosen_id', $dosen->id)
                ->lockForUpdate()
                ->first();

            if (!$jadwal) {
                abort(404, 'Jadwal tidak ditemukan atau bukan milik dosen ini.');
            }
            if ($jadwal->status !== 'menunggu') {
                throw ValidationException::withMessages([
                    'status' => ['Hanya pengajuan yang masih menunggu yang dapat diproses.'],
                ]);
            }

            if ($validated['status'] === 'disetujui') {
                // FIFO berlaku untuk antrean dosen yang sama. Pengajuan milik dosen lain
                // tidak boleh mengunci proses persetujuan dosen ini.
                $pengajuanLebihAwal = JadwalBimbingan::where('dosen_id', $jadwal->dosen_id)
                    ->whereDate('tanggal', $jadwal->tanggal)
                    ->where('lokasi', $jadwal->lokasi)
                    ->where('jam_mulai', $jadwal->jam_mulai)
                    ->where('jam_selesai', $jadwal->jam_selesai)
                    ->where('status', 'menunggu')
                    ->where(function ($query) use ($jadwal) {
                        $query->where('created_at', '<', $jadwal->created_at)
                            ->orWhere(function ($sameTime) use ($jadwal) {
                                $sameTime->where('created_at', $jadwal->created_at)
                                    ->where('id', '<', $jadwal->id);
                            });
                    })
                    ->exists();

                if ($pengajuanLebihAwal) {
                    throw ValidationException::withMessages([
                        'status' => ['Proses pengajuan ini setelah pengajuan yang lebih dahulu masuk pada slot yang sama.'],
                    ]);
                }

                $bentrokDisetujui = JadwalBimbingan::where('dosen_id', $jadwal->dosen_id)
                    ->whereDate('tanggal', $jadwal->tanggal)
                    ->where('id', '!=', $jadwal->id)
                    ->where('status', 'disetujui')
                    ->where('jam_mulai', '<', $jadwal->jam_selesai)
                    ->where('jam_selesai', '>', $jadwal->jam_mulai)
                    ->where(function ($query) use ($jadwal) {
                        $query->where('lokasi', '!=', $jadwal->lokasi)
                            ->orWhere('jam_mulai', '!=', $jadwal->jam_mulai)
                            ->orWhere('jam_selesai', '!=', $jadwal->jam_selesai);
                    })
                    ->exists();

                if ($bentrokDisetujui) {
                    throw ValidationException::withMessages([
                        'tanggal' => ['Jadwal bertabrakan dengan jadwal lain yang sudah disetujui.'],
                    ]);
                }

                $bentrokRuangan = JadwalBimbingan::whereDate('tanggal', $jadwal->tanggal)
                    ->where('id', '!=', $jadwal->id)
                    ->where('lokasi', $jadwal->lokasi)
                    ->where('status', 'disetujui')
                    ->where('jam_mulai', '<', $jadwal->jam_selesai)
                    ->where('jam_selesai', '>', $jadwal->jam_mulai)
                    ->where(function ($query) use ($jadwal) {
                        $query->where('jam_mulai', '!=', $jadwal->jam_mulai)
                            ->orWhere('jam_selesai', '!=', $jadwal->jam_selesai);
                    })
                    ->exists();

                if ($bentrokRuangan) {
                    throw ValidationException::withMessages([
                        'lokasi' => ['Ruangan sudah digunakan pada waktu tersebut.'],
                    ]);
                }
            }

            $jadwal->update([
                'status' => $validated['status'],
                'alasan_penolakan' => $validated['status'] === 'ditolak'
                    ? $validated['alasan_penolakan']
                    : null,
            ]);

            if ($validated['status'] === 'disetujui') {
                $this->assignQueueNumber($jadwal);
            } else {
                AntreanBimbingan::where('jadwal_bimbingan_id', $jadwal->id)
                    ->update(['status' => 'dibatalkan']);
            }

            Notifikasi::create([
                'user_id' => $jadwal->mahasiswa->user_id,
                'judul' => $validated['status'] === 'disetujui'
                    ? 'Jadwal bimbingan disetujui'
                    : 'Jadwal bimbingan ditolak',
                'pesan' => $validated['status'] === 'disetujui'
                    ? 'Dosen menyetujui pengajuan "'.$jadwal->topik_bimbingan.'".'
                    : 'Pengajuan "'.$jadwal->topik_bimbingan.'" ditolak. Alasan: '.$validated['alasan_penolakan'],
                'tipe' => 'jadwal',
                'referensi_tabel' => 'jadwal_bimbingan',
                'referensi_id' => $jadwal->id,
            ]);
        });

        $updated = JadwalBimbingan::with(['mahasiswa', 'dosen', 'antreanBimbingan'])
            ->findOrFail($id);

        return response()->json([
            'message' => 'Status jadwal berhasil diperbarui.',
            'data' => $updated,
        ]);
    }

    public function complete(Request $request, int $id)
    {
        if ($request->user()->role !== 'dosen') {
            return response()->json(['message' => 'Hanya dosen yang dapat menyelesaikan bimbingan.'], 403);
        }

        $dosen = Dosen::where('user_id', $request->user()->id)->first();
        if (!$dosen) {
            return response()->json(['message' => 'Data dosen tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'catatan_dosen' => ['nullable', 'string', 'max:5000'],
            'revisi' => ['nullable', 'string', 'max:10000'],
        ]);

        $jadwal = JadwalBimbingan::with('mahasiswa')
            ->whereKey($id)->where('dosen_id', $dosen->id)->first();
        if (!$jadwal) {
            return response()->json(['message' => 'Jadwal tidak ditemukan.'], 404);
        }
        if ($jadwal->status !== 'disetujui') {
            return response()->json(['message' => 'Hanya jadwal yang disetujui yang dapat diselesaikan.'], 422);
        }

        DB::transaction(function () use ($jadwal, $validated, $dosen) {
            $bimbingan = Bimbingan::updateOrCreate(
                ['jadwal_bimbingan_id' => $jadwal->id],
                [
                    'mahasiswa_id' => $jadwal->mahasiswa_id,
                    'dosen_id' => $dosen->id,
                    'waktu_bimbingan' => now(),
                    'materi_pembahasan' => $jadwal->topik_bimbingan,
                    'hasil_bimbingan' => $validated['catatan_dosen'] ?? null,
                    'status' => 'selesai',
                ],
            );

            $revisionText = trim($validated['revisi'] ?? '');
            if ($revisionText !== '') {
                CatatanRevisi::updateOrCreate(
                    [
                        'bimbingan_id' => $bimbingan->id,
                        'judul_revisi' => 'Revisi dari sesi bimbingan',
                    ],
                    [
                        'dosen_id' => $dosen->id,
                        'deskripsi_revisi' => $revisionText,
                        'status' => 'belum_dikerjakan',
                    ],
                );
            } else {
                $bimbingan->catatanRevisi()
                    ->where('judul_revisi', 'Revisi dari sesi bimbingan')
                    ->delete();
            }

            $jadwal->update(['status' => 'selesai']);
            $jadwal->antreanBimbingan()->update(['status' => 'selesai']);

            Notifikasi::create([
                'user_id' => $jadwal->mahasiswa->user_id,
                'judul' => 'Catatan bimbingan tersedia',
                'pesan' => 'Bimbingan "'.$jadwal->topik_bimbingan.'" telah selesai. '.($validated['catatan_dosen'] ?? ''),
                'tipe' => 'bimbingan',
                'referensi_tabel' => 'bimbingan',
                'referensi_id' => $bimbingan->id,
            ]);
        });

        return response()->json(['message' => 'Bimbingan berhasil diselesaikan.', 'data' => $jadwal->fresh(['bimbingan.catatanRevisi', 'antreanBimbingan'])]);
    }

    /** Nomor antrean ditetapkan saat pengajuan masuk berdasarkan urutan pendaftaran pada slot yang sama. */
    private function assignQueueNumber(JadwalBimbingan $jadwal): void
    {
        $lastQueueNumber = AntreanBimbingan::whereHas('jadwalBimbingan', function ($query) use ($jadwal) {
            $query->whereDate('tanggal', $jadwal->tanggal)
                ->where('lokasi', $jadwal->lokasi)
                ->where('jam_mulai', $jadwal->jam_mulai)
                ->where('jam_selesai', $jadwal->jam_selesai);
        })->max('nomor_antrean');

        AntreanBimbingan::firstOrCreate(
            ['jadwal_bimbingan_id' => $jadwal->id, 'mahasiswa_id' => $jadwal->mahasiswa_id],
            [
                'nomor_antrean' => ((int) $lastQueueNumber) + 1,
                'status' => 'menunggu',
                'waktu_daftar' => now(),
            ],
        );
    }
}
