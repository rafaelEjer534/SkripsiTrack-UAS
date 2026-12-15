<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class JadwalBimbingan extends Model
{
    use HasFactory;

    protected $table = 'jadwal_bimbingan';

    protected $fillable = [
        'mahasiswa_id',
        'dosen_id',
        'tanggal',
        'jam_mulai',
        'jam_selesai',
        'lokasi',
        'topik_bimbingan',
        'catatan_mahasiswa',
        'status',
        'alasan_penolakan',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date:Y-m-d',
        ];
    }

    public function mahasiswa()
    {
        return $this->belongsTo(Mahasiswa::class, 'mahasiswa_id');
    }

    public function dosen()
    {
        return $this->belongsTo(Dosen::class, 'dosen_id');
    }

    public function antreanBimbingan()
    {
        return $this->hasMany(AntreanBimbingan::class, 'jadwal_bimbingan_id');
    }

    public function bimbingan()
    {
        return $this->hasOne(Bimbingan::class, 'jadwal_bimbingan_id');
    }

    public function dokumenSkripsi()
    {
        return $this->hasMany(DokumenSkripsi::class, 'jadwal_bimbingan_id');
    }
}
