<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Bimbingan extends Model
{
    use HasFactory;

    protected $table = 'bimbingan';

    protected $fillable = [
        'jadwal_bimbingan_id',
        'mahasiswa_id',
        'dosen_id',
        'waktu_bimbingan',
        'materi_pembahasan',
        'hasil_bimbingan',
        'kesimpulan',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'waktu_bimbingan' => 'datetime',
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

    public function dosen()
    {
        return $this->belongsTo(Dosen::class, 'dosen_id');
    }

    public function catatanRevisi()
    {
        return $this->hasMany(CatatanRevisi::class, 'bimbingan_id');
    }
}
