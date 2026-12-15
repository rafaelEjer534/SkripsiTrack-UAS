<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class TemplateChecklist extends Model
{
    use HasFactory;

    protected $table = 'template_checklist';

    protected $fillable = [
        'nama_tahapan',
        'deskripsi',
        'urutan',
        'wajib',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'urutan' => 'integer',
            'wajib' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function progressChecklist()
    {
        return $this->hasMany(
            ProgressChecklist::class,
            'template_checklist_id'
        );
    }
}
