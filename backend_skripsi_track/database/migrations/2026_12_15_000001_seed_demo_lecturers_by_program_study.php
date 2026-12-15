<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

return new class extends Migration
{
    /**
     * Data dosen contoh untuk pengujian dropdown berdasarkan program studi.
     * Nama dan NIP di bawah adalah data DEMO, bukan data dosen kampus sungguhan.
     */
    public function up(): void
    {
        $demoLecturers = [
            ['S1 Informatika', 'Fakultas Teknik dan Informatika', 'Rizky Aditya Pratama, S.Kom., M.Kom.'],
            ['S1 Sistem Informasi', 'Fakultas Teknik dan Informatika', 'Dewi Anggraini, S.Kom., M.Kom.'],
            ['S1 Teknik Industri', 'Fakultas Teknik dan Informatika', 'Bima Saputra, S.T., M.T.'],
            ['S1 Manajemen', 'Fakultas Ekonomi dan Bisnis', 'Nadia Putri Lestari, S.E., M.M.'],
            ['S1 Akuntansi', 'Fakultas Ekonomi dan Bisnis', 'Andi Firmansyah, S.E., M.Ak.'],
            ['S1 Bisnis Digital', 'Fakultas Ekonomi dan Bisnis', 'Citra Maharani, S.E., M.M.'],
            ['S1 Ilmu Komunikasi', 'Fakultas Ilmu Sosial dan Humaniora', 'Fajar Ramadhan, S.I.Kom., M.I.Kom.'],
            ['S1 Psikologi', 'Fakultas Ilmu Sosial dan Humaniora', 'Intan Permatasari, S.Psi., M.Psi., Psikolog.'],
            ['S1 Administrasi Publik', 'Fakultas Ilmu Sosial dan Humaniora', 'Dimas Kurniawan, S.AP., M.AP.'],
            ['S1 Pendidikan Matematika', 'Fakultas Keguruan dan Ilmu Pendidikan', 'Siti Nurhaliza, S.Pd., M.Pd.'],
            ['S1 Pendidikan Bahasa Inggris', 'Fakultas Keguruan dan Ilmu Pendidikan', 'Kevin Alfarizi, S.Pd., M.Pd.'],
            ['S1 Pendidikan Guru Sekolah Dasar', 'Fakultas Keguruan dan Ilmu Pendidikan', 'Maya Kartika, S.Pd., M.Pd.'],
            ['S1 Ilmu Hukum', 'Fakultas Hukum', 'Rendra Wijaya, S.H., M.H.'],
            ['S1 Hukum Bisnis', 'Fakultas Hukum', 'Aulia Rahman, S.H., M.Kn.'],
            ['S1 Hukum Tata Negara', 'Fakultas Hukum', 'Bagus Prakoso, S.H., M.H.'],
            ['S1 Keperawatan', 'Fakultas Ilmu Kesehatan', 'Ns. Fitri Handayani, S.Kep., M.Kep.'],
            ['S1 Farmasi', 'Fakultas Ilmu Kesehatan', 'apt. Rina Wulandari, S.Farm., M.Farm.'],
            ['S1 Kesehatan Masyarakat', 'Fakultas Ilmu Kesehatan', 'Arif Setiawan, S.KM., M.Kes.'],
        ];

        foreach ($demoLecturers as $index => [$programName, $facultyName, $lecturerName]) {
            $program = DB::table('referensi_program_studi')
                ->where('nama', $programName)
                ->where('is_active', true)
                ->first();

            $faculty = DB::table('referensi_fakultas')
                ->where('nama', $facultyName)
                ->where('is_active', true)
                ->first();

            if (!$program || !$faculty || (int) $program->fakultas_id !== (int) $faculty->id) {
                continue;
            }

            // Jangan menggandakan dosen demo jika migrasi dijalankan ulang
            // atau admin sudah memasukkan dosen untuk program studi tersebut.
            $alreadyHasLecturer = DB::table('dosen')
                ->where('program_studi', $programName)
                ->where('fakultas', $facultyName)
                ->exists();

            if ($alreadyHasLecturer) {
                continue;
            }

            $email = 'dosen.demo.' . str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) . '@skripsitrack.test';
            $userId = DB::table('users')->where('email', $email)->value('id');

            if (!$userId) {
                $userId = DB::table('users')->insertGetId([
                    'name' => $lecturerName,
                    'email' => $email,
                    'password' => Hash::make('SkripsiTrack#2026'),
                    'role' => 'dosen',
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('dosen')->updateOrInsert(
                ['user_id' => $userId],
                [
                    'nip' => '198500000' . str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT),
                    'nama_lengkap' => $lecturerName,
                    'program_studi' => $programName,
                    'fakultas' => $facultyName,
                    'bidang_keahlian' => null,
                    'nomor_telepon' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }
    }

    public function down(): void
    {
        // Akun demo tidak dihapus otomatis karena mungkin sudah dipakai
        // pada data uji mahasiswa. Hapus secara manual bila diperlukan.
    }
};
