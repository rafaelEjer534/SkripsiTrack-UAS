<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class DokumenSkripsi extends Model
{
    use HasFactory;

    protected $table = 'dokumen_skripsi';

    protected $hidden = [
        'path_file',
    ];

    protected $fillable = [
        'mahasiswa_id',
        'jadwal_bimbingan_id',
        'diunggah_oleh',
        'diperiksa_oleh',
        'nama_dokumen',
        'nama_file',
        'path_file',
        'jenis_file',
        'ukuran_file',
        'status',
        'catatan_dosen',
        'waktu_upload',
        'waktu_pemeriksaan',
    ];

    protected function casts(): array
    {
        return [
            'ukuran_file' => 'integer',
            'waktu_upload' => 'datetime',
            'waktu_pemeriksaan' => 'datetime',
        ];
    }

    public function mahasiswa()
    {
        return $this->belongsTo(Mahasiswa::class, 'mahasiswa_id');
    }

    public function jadwalBimbingan()
    {
        return $this->belongsTo(JadwalBimbingan::class, 'jadwal_bimbingan_id');
    }

    public function pengunggah()
    {
        return $this->belongsTo(User::class, 'diunggah_oleh');
    }

    public function pemeriksa()
    {
        return $this->belongsTo(User::class, 'diperiksa_oleh');
    }
}
