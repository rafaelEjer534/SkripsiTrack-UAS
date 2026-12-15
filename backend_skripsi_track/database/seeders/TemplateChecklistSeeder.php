<?php

namespace Database\Seeders;

use App\Models\TemplateChecklist;
use Illuminate\Database\Seeder;

class TemplateChecklistSeeder extends Seeder
{
    public function run(): void
    {
        $items = [
            'Judul & proposal disetujui',
            'Bab 1 Pendahuluan',
            'Bab 2 Tinjauan Pustaka',
            'Bab 3 Metodologi',
            'Bab 4 Implementasi',
            'Bab 5 Penutup',
            'Cek plagiarisme (< 20%)',
            'Revisi akhir',
        ];

        foreach ($items as $index => $name) {
            TemplateChecklist::updateOrCreate(
                ['urutan' => $index + 1],
                [
                    'nama_tahapan' => $name,
                    'deskripsi' => null,
                    'wajib' => true,
                    'is_active' => true,
                ],
            );
        }
    }
}
