<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ProgressChecklist extends Model
{
    use HasFactory;

    protected $table = 'progress_checklist';

    protected $fillable = [
        'mahasiswa_id',
        'template_checklist_id',
        'status',
        'catatan_mahasiswa',
        'diverifikasi_oleh',
        'tanggal_mulai',
        'tanggal_selesai',
        'tanggal_verifikasi',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_mulai' => 'datetime',
            'tanggal_selesai' => 'datetime',
            'tanggal_verifikasi' => 'datetime',
        ];
    }

    public function mahasiswa()
    {
        return $this->belongsTo(Mahasiswa::class, 'mahasiswa_id');
    }

    public function templateChecklist()
    {
        return $this->belongsTo(
            TemplateChecklist::class,
            'template_checklist_id'
        );
    }

    public function verifikator()
    {
        return $this->belongsTo(Dosen::class, 'diverifikasi_oleh');
    }
}
