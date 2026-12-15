<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Sidang extends Model
{
    use HasFactory;

    protected $table = 'sidang';

    protected $fillable = [
        'pengajuan_sidang_id',
        'tanggal_sidang',
        'jam_mulai',
        'jam_selesai',
        'ruangan',
        'status',
        'nilai_akhir',
        'hasil_sidang',
        'catatan_hasil',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_sidang' => 'date',
            'nilai_akhir' => 'decimal:2',
        ];
    }

    public function pengajuanSidang()
    {
        return $this->belongsTo(
            PengajuanSidang::class,
            'pengajuan_sidang_id'
        );
    }

    public function antreanSidang()
    {
        return $this->hasMany(AntreanSidang::class, 'sidang_id');
    }
}
