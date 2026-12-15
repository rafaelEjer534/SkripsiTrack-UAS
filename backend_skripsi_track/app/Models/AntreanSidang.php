<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class AntreanSidang extends Model
{
    use HasFactory;

    protected $table = 'antrean_sidang';

    protected $fillable = [
        'sidang_id',
        'mahasiswa_id',
        'nomor_antrean',
        'status',
        'waktu_daftar',
    ];

    protected function casts(): array
    {
        return [
            'nomor_antrean' => 'integer',
            'waktu_daftar' => 'datetime',
        ];
    }

    public function sidang()
    {
        return $this->belongsTo(Sidang::class, 'sidang_id');
    }

    public function mahasiswa()
    {
        return $this->belongsTo(Mahasiswa::class, 'mahasiswa_id');
    }
}
