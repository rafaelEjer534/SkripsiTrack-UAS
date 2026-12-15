<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class AntreanBimbingan extends Model
{
    use HasFactory;

    protected $table = 'antrean_bimbingan';

    protected $fillable = [
        'jadwal_bimbingan_id',
        'mahasiswa_id',
        'nomor_antrean',
        'status',
        'waktu_daftar',
        'waktu_dipanggil',
    ];

    protected function casts(): array
    {
        return [
            'nomor_antrean' => 'integer',
            'waktu_daftar' => 'datetime',
            'waktu_dipanggil' => 'datetime',
        ];
    }

    public function jadwalBimbingan()
    {
        return $this->belongsTo(
            JadwalBimbingan::class,
            'jadwal_bimbingan_id'
        );
    }

    public function mahasiswa()
    {
        return $this->belongsTo(Mahasiswa::class, 'mahasiswa_id');
    }
}
