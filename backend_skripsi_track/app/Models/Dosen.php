<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Dosen extends Model
{
    use HasFactory;

    protected $table = 'dosen';

    protected $fillable = [
        'user_id',
        'nip',
        'nama_lengkap',
        'program_studi',
        'fakultas',
        'bidang_keahlian',
        'nomor_telepon',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function mahasiswa()
    {
        return $this->hasMany(Mahasiswa::class, 'dosen_id');
    }

    public function jadwalBimbingan()
    {
        return $this->hasMany(JadwalBimbingan::class, 'dosen_id');
    }

    public function bimbingan()
    {
        return $this->hasMany(Bimbingan::class, 'dosen_id');
    }

    public function catatanRevisi()
    {
        return $this->hasMany(CatatanRevisi::class, 'dosen_id');
    }

    public function pengajuanSidang()
    {
        return $this->hasMany(PengajuanSidang::class, 'dosen_id');
    }

    public function progressChecklistDiverifikasi()
    {
        return $this->hasMany(ProgressChecklist::class, 'diverifikasi_oleh');
    }
}
