<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReferensiFakultas extends Model
{
    protected $table = 'referensi_fakultas';

    protected $fillable = ['nama', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
