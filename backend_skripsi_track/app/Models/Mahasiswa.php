<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Carbon\Carbon;

class Mahasiswa extends Model
{
    use HasFactory;

    protected $table = 'mahasiswa';

    protected $fillable = [
        'user_id',
        'dosen_id',
        'nama_dosen_pembimbing',
        'nim',
        'nama_lengkap',
        'program_studi',
        'fakultas',
        'angkatan',
        'semester',
        'semester_mulai_pada',
        'judul_skripsi',
        'nomor_telepon',
    ];

    protected function casts(): array
    {
        return [
            'semester' => 'integer',
            'semester_mulai_pada' => 'date',
        ];
    }

    /**
     * Semester bertambah satu tingkat setiap empat bulan sejak semester terakhir
     * ditetapkan admin. Perubahan disimpan saat data mahasiswa dibaca/dipakai,
     * sehingga tidak memerlukan cron/scheduler yang harus selalu hidup.
     */
    public function refreshSemesterProgress(): void
    {
        $today = now()->startOfDay();
        $start = $this->semester_mulai_pada
            ? Carbon::parse($this->semester_mulai_pada)->startOfDay()
            : Carbon::parse($this->created_at ?? $today)->startOfDay();

        if ($start->greaterThan($today)) {
            return;
        }

        $current = (int) $this->semester;
        $levels = 0;
        $nextStart = $start->copy();

        // Hitung berdasarkan tanggal jatuh tempo berantai agar akhir bulan
        // (misalnya tanggal 29/30/31) tetap konsisten setiap periode empat bulan.
        while ($levels < max(0, 14 - $current)) {
            $dueDate = $nextStart->copy()->addMonthsNoOverflow(4);
            if ($dueDate->greaterThan($today)) {
                break;
            }
            $levels++;
            $nextStart = $dueDate;
        }

        $nextSemester = min(14, $current + $levels);

        $updates = [];
        if (!$this->semester_mulai_pada) {
            $updates['semester_mulai_pada'] = $start->toDateString();
        }
        if ($nextSemester !== $current) {
            $updates['semester'] = $nextSemester;
        }
        if ($levels > 0 && $nextSemester < 14) {
            $updates['semester_mulai_pada'] = $nextStart->toDateString();
        }

        if ($updates !== []) {
            $this->forceFill($updates)->saveQuietly();
        }
    }

    public function canAccessSkripsiTrack(): bool
    {
        $this->refreshSemesterProgress();
        return (int) $this->semester >= 7;
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function dosen()
    {
        return $this->belongsTo(Dosen::class, 'dosen_id');
    }

    public function jadwalBimbingan()
    {
        return $this->hasMany(JadwalBimbingan::class, 'mahasiswa_id');
    }

    public function antreanBimbingan()
    {
        return $this->hasMany(AntreanBimbingan::class, 'mahasiswa_id');
    }

    public function bimbingan()
    {
        return $this->hasMany(Bimbingan::class, 'mahasiswa_id');
    }

    public function dokumenSkripsi()
    {
        return $this->hasMany(DokumenSkripsi::class, 'mahasiswa_id');
    }

    public function progressChecklist()
    {
        return $this->hasMany(ProgressChecklist::class, 'mahasiswa_id');
    }

    public function pengajuanSidang()
    {
        return $this->hasMany(PengajuanSidang::class, 'mahasiswa_id');
    }
}
