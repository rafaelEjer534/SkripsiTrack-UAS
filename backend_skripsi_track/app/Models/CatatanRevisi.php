<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class CatatanRevisi extends Model
{
    use HasFactory;

    protected $table = 'catatan_revisi';

    protected $fillable = [
        'bimbingan_id',
        'dosen_id',
        'judul_revisi',
        'deskripsi_revisi',
        'status',
        'batas_waktu',
        'selesai_pada',
    ];

    protected function casts(): array
    {
        return [
            'batas_waktu' => 'date',
            'selesai_pada' => 'datetime',
        ];
    }

    public function bimbingan()
    {
        return $this->belongsTo(Bimbingan::class, 'bimbingan_id');
    }

    public function dosen()
    {
        return $this->belongsTo(Dosen::class, 'dosen_id');
    }
}
