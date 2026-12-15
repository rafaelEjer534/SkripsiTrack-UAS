<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReferensiProgramStudi extends Model
{
    protected $table = 'referensi_program_studi';

    protected $fillable = ['nama', 'fakultas_id', 'is_active'];

    public function fakultas()
    {
        return $this->belongsTo(ReferensiFakultas::class, 'fakultas_id');
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
