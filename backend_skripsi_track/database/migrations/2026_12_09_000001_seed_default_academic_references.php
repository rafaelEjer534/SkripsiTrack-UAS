<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Mengisi referensi contoh fakultas dan program studi.
     *
     * Migration ini tidak menghapus atau mengganti data mahasiswa/dosen.
     * Referensi yang sudah ada akan diaktifkan kembali dan program studi contoh
     * akan dihubungkan ke fakultas yang sesuai.
     */
    public function up(): void
    {
        $academicStructure = [
            'Fakultas Teknik dan Informatika' => [
                'S1 Informatika',
                'S1 Sistem Informasi',
                'S1 Teknik Industri',
            ],
            'Fakultas Ekonomi dan Bisnis' => [
                'S1 Manajemen',
                'S1 Akuntansi',
                'S1 Bisnis Digital',
            ],
            'Fakultas Ilmu Sosial dan Humaniora' => [
                'S1 Ilmu Komunikasi',
                'S1 Psikologi',
                'S1 Administrasi Publik',
            ],
            'Fakultas Keguruan dan Ilmu Pendidikan' => [
                'S1 Pendidikan Matematika',
                'S1 Pendidikan Bahasa Inggris',
                'S1 Pendidikan Guru Sekolah Dasar',
            ],
            'Fakultas Hukum' => [
                'S1 Ilmu Hukum',
                'S1 Hukum Bisnis',
                'S1 Hukum Tata Negara',
            ],
            'Fakultas Ilmu Kesehatan' => [
                'S1 Keperawatan',
                'S1 Farmasi',
                'S1 Kesehatan Masyarakat',
            ],
        ];

        foreach ($academicStructure as $facultyName => $programNames) {
            $facultyId = DB::table('referensi_fakultas')
                ->where('nama', $facultyName)
                ->value('id');

            if (!$facultyId) {
                $facultyId = DB::table('referensi_fakultas')->insertGetId([
                    'nama' => $facultyName,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                DB::table('referensi_fakultas')->where('id', $facultyId)->update([
                    'is_active' => true,
                    'updated_at' => now(),
                ]);
            }

            foreach ($programNames as $programName) {
                $programId = DB::table('referensi_program_studi')
                    ->where('nama', $programName)
                    ->value('id');

                if (!$programId) {
                    DB::table('referensi_program_studi')->insert([
                        'nama' => $programName,
                        'fakultas_id' => $facultyId,
                        'is_active' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } else {
                    DB::table('referensi_program_studi')->where('id', $programId)->update([
                        'fakultas_id' => $facultyId,
                        'is_active' => true,
                        'updated_at' => now(),
                    ]);
                }
            }
        }

        // Hubungkan referensi lama yang belum memiliki fakultas berdasarkan
        // pasangan program studi/fakultas yang benar-benar tersimpan pada akun.
        // Pasangan yang ambigu (satu prodi tercatat di beberapa fakultas) dilewati.
        $legacyPairs = collect();

        foreach (['mahasiswa', 'dosen'] as $table) {
            if (!DB::getSchemaBuilder()->hasTable($table)) {
                continue;
            }

            $legacyPairs = $legacyPairs->merge(
                DB::table($table)
                    ->whereNotNull('program_studi')
                    ->whereNotNull('fakultas')
                    ->get(['program_studi', 'fakultas'])
            );
        }

        $uniqueFacultyByProgram = $legacyPairs
            ->map(fn ($row) => [
                'program' => trim((string) $row->program_studi),
                'faculty' => trim((string) $row->fakultas),
            ])
            ->filter(fn ($pair) => $pair['program'] !== '' && $pair['faculty'] !== '')
            ->groupBy('program')
            ->map(function ($pairs) {
                $facultyNames = $pairs->pluck('faculty')->unique()->values();

                return $facultyNames->count() === 1 ? $facultyNames->first() : null;
            });

        foreach ($uniqueFacultyByProgram as $programName => $facultyName) {
            if (!$facultyName) {
                continue;
            }

            $facultyId = DB::table('referensi_fakultas')
                ->where('nama', $facultyName)
                ->value('id');
            if (!$facultyId) {
                continue;
            }

            DB::table('referensi_program_studi')
                ->where('nama', $programName)
                ->whereNull('fakultas_id')
                ->update([
                    'fakultas_id' => $facultyId,
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        // Data referensi sengaja tidak dihapus saat rollback agar tidak
        // menghilangkan pilihan akademik yang mungkin sudah dipakai akun.
    }
};
