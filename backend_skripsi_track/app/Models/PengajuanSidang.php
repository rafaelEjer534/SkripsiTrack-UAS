<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class PengajuanSidang extends Model
{
    use HasFactory;

    protected $table = 'pengajuan_sidang';

    protected $fillable = [
        'mahasiswa_id',
        'dosen_id',
        'judul_skripsi',
        'keterangan',
        'status',
        'catatan_dosen',
        'tanggal_pengajuan',
        'tanggal_persetujuan',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_pengajuan' => 'datetime',
            'tanggal_persetujuan' => 'datetime',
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

    public function sidang()
    {
        return $this->hasOne(Sidang::class, 'pengajuan_sidang_id');
    }
}
