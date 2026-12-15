<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DokumenSkripsi;
use App\Models\Dosen;
use App\Models\Mahasiswa;
use App\Models\Notifikasi;
use App\Models\JadwalBimbingan;
use App\Models\ProgressChecklist;
use App\Models\TemplateChecklist;
use App\Rules\ThesisDocumentFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DokumenSkripsiController extends Controller
{
    /**
     * Hubungan nama dokumen yang diunggah dengan item checklist skripsi.
     * Penamaan mengikuti TemplateChecklistSeeder agar sinkron dengan data lama.
     */
    private const CHAPTER_CHECKLIST = [
        'Bab 1' => 'Bab 1 Pendahuluan',
        'Bab 2' => 'Bab 2 Tinjauan Pustaka',
        'Bab 3' => 'Bab 3 Metodologi',
        'Bab 4' => 'Bab 4 Implementasi',
        'Bab 5' => 'Bab 5 Penutup',
    ];

    public function index(Request $request)
    {
        $user = $request->user();
        $query = DokumenSkripsi::with(['mahasiswa:id,nim,nama_lengkap,dosen_id']);

        if ($user->role === 'mahasiswa') {
            $mahasiswa = Mahasiswa::where('user_id', $user->id)->first();
            if (!$mahasiswa) {
                return response()->json(['message' => 'Data mahasiswa tidak ditemukan.'], 404);
            }
            $query->where('mahasiswa_id', $mahasiswa->id);
        } elseif ($user->role === 'dosen') {
            $dosen = Dosen::where('user_id', $user->id)->first();
            if (!$dosen) {
                return response()->json(['message' => 'Data dosen tidak ditemukan.'], 404);
            }
            $query->whereHas('mahasiswa', fn ($q) => $q->where('dosen_id', $dosen->id));
        } else {
            return response()->json(['message' => 'Akses tidak diizinkan.'], 403);
        }

        return response()->json(['data' => $query->orderByDesc('waktu_upload')->orderByDesc('id')->get()]);
    }

    public function store(Request $request)
    {
        if ($request->user()->role !== 'mahasiswa') {
            return response()->json(['message' => 'Hanya mahasiswa yang dapat mengunggah dokumen.'], 403);
        }

        $mahasiswa = Mahasiswa::where('user_id', $request->user()->id)->first();
        if (!$mahasiswa) {
            return response()->json(['message' => 'Data mahasiswa tidak ditemukan.'], 404);
        }

        if (!$mahasiswa->canAccessSkripsiTrack()) {
            return response()->json([
                'message' => 'Akses SkripsiTrack baru tersedia mulai semester 7. Silakan hubungi admin untuk memperbarui semester Anda.',
            ], 403);
        }

        $validated = $request->validate([
            'nama_dokumen' => ['required', Rule::in(['Bab 1', 'Bab 2', 'Bab 3', 'Bab 4', 'Bab 5'])],
            'file' => ['required', 'file', 'max:10240', new ThesisDocumentFile()],
        ], [
            'file.required' => 'Pilih dokumen yang akan diunggah.',
            'file.max' => 'Ukuran dokumen maksimal 10 MB.',
            'file.uploaded' => 'Unggahan gagal diterima PHP. Periksa upload_max_filesize dan post_max_size pada php.ini.',
        ]);

        $file = $validated['file'];
        $path = $file->store('dokumen-skripsi', 'local');
        if (!$path) {
            return response()->json(['message' => 'File gagal disimpan ke server. Periksa izin folder storage.'], 500);
        }

        $mahasiswa->loadMissing('dosen');
        try {
            $document = DB::transaction(function () use ($validated, $file, $path, $mahasiswa, $request) {
                $document = DokumenSkripsi::create([
                    'mahasiswa_id' => $mahasiswa->id,
                    'diunggah_oleh' => $request->user()->id,
                    'nama_dokumen' => $validated['nama_dokumen'],
                    'nama_file' => $file->getClientOriginalName(),
                    'path_file' => $path,
                    'jenis_file' => strtolower($file->getClientOriginalExtension()),
                    'ukuran_file' => $file->getSize(),
                    'status' => 'menunggu',
                    'waktu_upload' => now(),
                ]);

                // Jika mahasiswa mengirim ulang bab yang pernah disetujui,
                // checklist harus kembali menunggu karena file terbaru belum direview.
                if ($mahasiswa->dosen) {
                    $this->syncChapterChecklist($document, $mahasiswa->dosen);
                }

                if ($mahasiswa->dosen?->user_id) {
                    Notifikasi::create([
                        'user_id' => $mahasiswa->dosen->user_id,
                        'judul' => 'Dokumen baru perlu direview',
                        'pesan' => $mahasiswa->nama_lengkap.' mengunggah '.$document->nama_dokumen.'.',
                        'tipe' => 'dokumen',
                        'referensi_tabel' => 'dokumen_skripsi',
                        'referensi_id' => $document->id,
                    ]);
                }

                return $document;
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return response()->json([
            'message' => 'Dokumen berhasil diunggah.',
            'data' => $document->load('mahasiswa:id,nim,nama_lengkap'),
        ], 201);
    }

    /**
     * Upload beberapa dokumen tambahan ke jadwal bimbingan yang masih aktif.
     * Semua berkas disimpan sebagai satu batch; jika proses gagal, file baru dihapus.
     */
    public function storeMany(Request $request)
    {
        if ($request->user()->role !== 'mahasiswa') {
            return response()->json(['message' => 'Hanya mahasiswa yang dapat mengunggah dokumen.'], 403);
        }

        $mahasiswa = Mahasiswa::with('dosen')->where('user_id', $request->user()->id)->first();
        if (!$mahasiswa) {
            return response()->json(['message' => 'Data mahasiswa tidak ditemukan.'], 404);
        }
        if (!$mahasiswa->canAccessSkripsiTrack()) {
            return response()->json(['message' => 'Akses SkripsiTrack baru tersedia mulai semester 7.'], 403);
        }

        $chapters = ['Bab 1', 'Bab 2', 'Bab 3', 'Bab 4', 'Bab 5'];
        $validated = $request->validate([
            'jadwal_bimbingan_id' => ['required', 'integer', 'exists:jadwal_bimbingan,id'],
            'bab' => ['required', 'array', 'min:1', 'max:5'],
            'bab.*' => ['required', 'string', 'distinct', Rule::in($chapters)],
            'dokumen' => ['required', 'array', 'min:1', 'max:5'],
            'dokumen.*' => ['required', 'file', 'max:10240', new ThesisDocumentFile()],
        ], [
            'jadwal_bimbingan_id.required' => 'Jadwal bimbingan yang dituju belum dipilih.',
            'bab.required' => 'Pilih minimal satu bab.',
            'dokumen.required' => 'Pilih minimal satu dokumen untuk diunggah.',
            'dokumen.*.max' => 'Ukuran setiap dokumen maksimal 10 MB.',
            'dokumen.*.uploaded' => 'Unggahan gagal diterima PHP. Periksa upload_max_filesize dan post_max_size pada php.ini.',
            'dokumen.*.file' => 'Lampiran tidak terbaca sebagai file. Silakan pilih ulang dokumen.',
        ]);

        $jadwal = JadwalBimbingan::whereKey($validated['jadwal_bimbingan_id'])
            ->where('mahasiswa_id', $mahasiswa->id)
            ->whereIn('status', ['menunggu', 'disetujui'])
            ->first();

        if (!$jadwal) {
            return response()->json([
                'message' => 'Jadwal tidak ditemukan, bukan milik Anda, atau sudah tidak aktif. Muat ulang halaman lalu coba lagi.',
            ], 422);
        }

        $files = $request->file('dokumen', []);
        if (count($files) !== count($validated['bab'])) {
            throw ValidationException::withMessages([
                'dokumen' => ['Setiap bab yang dipilih harus dilengkapi tepat satu file PDF atau DOCX.'],
            ]);
        }

        $storedPaths = [];
        try {
            foreach ($files as $file) {
                $path = $file->store('dokumen-skripsi', 'local');
                if (!$path) {
                    throw new \RuntimeException('File gagal disimpan ke server. Periksa izin folder storage.');
                }
                $storedPaths[] = $path;
            }

            $documents = DB::transaction(function () use ($validated, $files, $storedPaths, $mahasiswa, $jadwal, $request) {
                $created = [];
                foreach (array_values($files) as $index => $file) {
                    $document = DokumenSkripsi::create([
                        'mahasiswa_id' => $mahasiswa->id,
                        'jadwal_bimbingan_id' => $jadwal->id,
                        'diunggah_oleh' => $request->user()->id,
                        'nama_dokumen' => array_values($validated['bab'])[$index],
                        'nama_file' => $file->getClientOriginalName(),
                        'path_file' => $storedPaths[$index],
                        'jenis_file' => strtolower($file->getClientOriginalExtension()),
                        'ukuran_file' => $file->getSize(),
                        'status' => 'menunggu',
                        'waktu_upload' => now(),
                    ]);
                    $created[] = $document;

                    // Sinkronkan setiap bab baru yang masih berstatus menunggu.
                    if ($mahasiswa->dosen) {
                        $this->syncChapterChecklist($document, $mahasiswa->dosen);
                    }
                }

                if ($mahasiswa->dosen?->user_id) {
                    Notifikasi::create([
                        'user_id' => $mahasiswa->dosen->user_id,
                        'judul' => 'Dokumen tambahan perlu direview',
                        'pesan' => $mahasiswa->nama_lengkap.' mengunggah '.count($created).' dokumen untuk '.$jadwal->topik_bimbingan.'.',
                        'tipe' => 'dokumen',
                        'referensi_tabel' => 'jadwal_bimbingan',
                        'referensi_id' => $jadwal->id,
                    ]);
                }

                return $created;
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($storedPaths);
            throw $exception;
        }

        return response()->json([
            'message' => count($documents).' dokumen berhasil diunggah ke jadwal bimbingan.',
            'data' => collect($documents)->map(fn ($document) => $document->load('mahasiswa:id,nim,nama_lengkap'))->values(),
        ], 201);
    }

    /**
     * Mengunduh dokumen setelah memastikan berkas memang milik mahasiswa yang
     * sedang login atau mahasiswa bimbingan dosen yang sedang login.
     */
    public function download(Request $request, int $id)
    {
        $document = $this->findAccessibleDocument($request, $id);

        return Storage::disk('local')->download($document->path_file, $document->nama_file);
    }

    /** Mengirim isi file untuk pratinjau dalam aplikasi, bukan sekadar mengunduhnya. */
    public function preview(Request $request, int $id)
    {
        $document = $this->findAccessibleDocument($request, $id);
        $extension = strtolower((string) $document->jenis_file);
        $mimeType = match ($extension) {
            'pdf' => 'application/pdf',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            default => 'application/octet-stream',
        };

        $safeName = str_replace(["\r", "\n", '"'], ['', '', "'"], $document->nama_file);

        return response(Storage::disk('local')->get($document->path_file), 200, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline; filename="'.$safeName.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    /**
     * Ambil dokumen setelah pengecekan hak akses. Admin tidak otomatis memperoleh
     * akses ke isi dokumen; mahasiswa dan dosen hanya melihat berkas yang berhak
     * mereka akses.
     */
    private function findAccessibleDocument(Request $request, int $id): DokumenSkripsi
    {
        $user = $request->user();
        $query = DokumenSkripsi::with('mahasiswa')->whereKey($id);

        if ($user->role === 'mahasiswa') {
            $mahasiswa = Mahasiswa::where('user_id', $user->id)->first();
            abort_unless($mahasiswa, 404, 'Data mahasiswa tidak ditemukan.');
            $query->where('mahasiswa_id', $mahasiswa->id);
        } elseif ($user->role === 'dosen') {
            $dosen = Dosen::where('user_id', $user->id)->first();
            abort_unless($dosen, 404, 'Data dosen tidak ditemukan.');
            $query->whereHas('mahasiswa', fn ($q) => $q->where('dosen_id', $dosen->id));
        } else {
            abort(403, 'Akses tidak diizinkan.');
        }

        $document = $query->first();
        abort_unless($document, 404, 'Dokumen tidak ditemukan atau Anda tidak memiliki akses.');
        abort_unless(Storage::disk('local')->exists($document->path_file), 404, 'File dokumen tidak ditemukan di server.');

        return $document;
    }

    public function updateStatus(Request $request, int $id)
    {
        if ($request->user()->role !== 'dosen') {
            return response()->json(['message' => 'Hanya dosen yang dapat memeriksa dokumen.'], 403);
        }

        $dosen = Dosen::where('user_id', $request->user()->id)->first();
        if (!$dosen) {
            return response()->json(['message' => 'Data dosen tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'status' => ['required', Rule::in(['disetujui', 'perlu_revisi'])],
            'catatan_dosen' => ['nullable', 'string', 'required_if:status,perlu_revisi', 'max:5000'],
        ]);

        $document = DokumenSkripsi::with('mahasiswa')
            ->whereKey($id)
            ->whereHas('mahasiswa', fn ($q) => $q->where('dosen_id', $dosen->id))
            ->first();

        if (!$document) {
            return response()->json(['message' => 'Dokumen tidak ditemukan atau bukan mahasiswa bimbingan Anda.'], 404);
        }

        DB::transaction(function () use ($document, $validated, $request, $dosen) {
            $document->update([
                'status' => $validated['status'],
                'catatan_dosen' => $validated['catatan_dosen'] ?? null,
                'diperiksa_oleh' => $request->user()->id,
                'waktu_pemeriksaan' => now(),
            ]);

            // Status checklist disimpan pada transaksi yang sama dengan keputusan
            // dosen agar dokumen dan checklist tidak pernah berbeda status.
            $this->syncChapterChecklist($document->fresh(), $dosen);

            Notifikasi::create([
                'user_id' => $document->mahasiswa->user_id,
                'judul' => 'Hasil pemeriksaan dokumen',
                'pesan' => $document->nama_dokumen.' '.$validated['status'].'. '.($validated['catatan_dosen'] ?? ''),
                'tipe' => 'dokumen',
                'referensi_tabel' => 'dokumen_skripsi',
                'referensi_id' => $document->id,
            ]);
        });

        return response()->json([
            'message' => 'Status dokumen berhasil diperbarui.',
            'data' => $document->fresh('mahasiswa'),
        ]);
    }

    /**
     * Menyamakan checklist bab dengan dokumen terbaru milik mahasiswa.
     * Bab dicentang hanya jika file terbaru untuk bab tersebut berstatus disetujui.
     */
    private function syncChapterChecklist(DokumenSkripsi $document, Dosen $dosen): void
    {
        $taskName = self::CHAPTER_CHECKLIST[$document->nama_dokumen] ?? null;
        if ($taskName === null) {
            return;
        }

        $template = TemplateChecklist::where('nama_tahapan', $taskName)->first();
        if (!$template) {
            // Jangan menggagalkan proses upload/review jika template checklist
            // belum dibuat. Seeder resmi menyediakan kelima template bab ini.
            return;
        }

        $latestDocument = DokumenSkripsi::query()
            ->where('mahasiswa_id', $document->mahasiswa_id)
            ->where('nama_dokumen', $document->nama_dokumen)
            ->orderByDesc('waktu_upload')
            ->orderByDesc('id')
            ->first();

        $isApproved = $latestDocument?->status === 'disetujui';
        $progress = ProgressChecklist::firstOrNew([
            'mahasiswa_id' => $document->mahasiswa_id,
            'template_checklist_id' => $template->id,
        ]);

        if ($isApproved) {
            $verifiedAt = $latestDocument->waktu_pemeriksaan ?? now();
            $progress->status = 'selesai';
            $progress->diverifikasi_oleh = $dosen->id;
            $progress->tanggal_mulai = $progress->tanggal_mulai ?? $latestDocument->waktu_upload ?? now();
            $progress->tanggal_selesai = $verifiedAt;
            $progress->tanggal_verifikasi = $verifiedAt;
        } else {
            // File terbaru masih menunggu atau perlu revisi, sehingga checklist
            // bab tidak boleh tetap tampak selesai hanya karena versi sebelumnya.
            $progress->status = 'belum_mulai';
            $progress->diverifikasi_oleh = null;
            $progress->tanggal_mulai = null;
            $progress->tanggal_selesai = null;
            $progress->tanggal_verifikasi = null;
        }

        $progress->save();
    }
}
