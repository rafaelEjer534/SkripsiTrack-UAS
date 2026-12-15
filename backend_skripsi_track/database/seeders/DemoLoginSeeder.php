<?php

namespace Database\Seeders;

use App\Models\Dosen;
use App\Models\Mahasiswa;
use App\Models\ReferensiFakultas;
use App\Models\ReferensiProgramStudi;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Membuat akun admin, dosen, dan lima akun mahasiswa pengujian yang dapat digunakan untuk login Flutter:
 * - Mahasiswa: login menggunakan NIM.
 * - Dosen: login menggunakan NIP.
 * - Admin: login menggunakan email.
 *
 * Akun ini hanya untuk pengembangan/pengujian lokal. Ganti/hapus sebelum produksi.
 */
class DemoLoginSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            // Password diberikan dalam bentuk teks biasa karena model User
            // menggunakan cast 'hashed' untuk mengenkripsi password otomatis.
            User::updateOrCreate(
                ['email' => 'admin@skripsitrack.test'],
                [
                    'name' => 'Admin SkripsiTrack',
                    'role' => 'admin',
                    'is_active' => true,
                    'password' => 'SkripsiTrack#2026',
                ],
            );

            $dosenUser = User::updateOrCreate(
                ['email' => 'andi.pratama@skripsitrack.test'],
                [
                    'name' => 'Andi Pratama, S.Kom., M.Kom.',
                    'role' => 'dosen',
                    'is_active' => true,
                    'password' => 'SkripsiTrack#2026',
                ],
            );

            $dosen = Dosen::updateOrCreate(
                ['user_id' => $dosenUser->id],
                [
                    'nip' => '1985000001',
                    'nama_lengkap' => 'Andi Pratama, S.Kom., M.Kom.',
                    'program_studi' => 'Teknik Informatika',
                    'fakultas' => 'Fakultas Teknologi Informasi',
                    'bidang_keahlian' => 'Sistem Informasi',
                    'nomor_telepon' => null,
                ],
            );

            $dosenKeduaUser = User::updateOrCreate(
                ['email' => 'rina.kurniawati@skripsitrack.test'],
                [
                    'name' => 'Rina Kurniawati, S.Kom., M.T.',
                    'role' => 'dosen',
                    'is_active' => true,
                    'password' => 'SkripsiTrack#2026',
                ],
            );

            ReferensiProgramStudi::firstOrCreate(['nama' => 'Teknik Informatika'], ['is_active' => true]);
            ReferensiFakultas::firstOrCreate(['nama' => 'Fakultas Teknologi Informasi'], ['is_active' => true]);

            $dosenKedua = Dosen::updateOrCreate(
                ['user_id' => $dosenKeduaUser->id],
                [
                    'nip' => '1987000002',
                    'nama_lengkap' => 'Rina Kurniawati, S.Kom., M.T.',
                    'program_studi' => 'Teknik Informatika',
                    'fakultas' => 'Fakultas Teknologi Informasi',
                    'bidang_keahlian' => 'Rekayasa Perangkat Lunak',
                    'nomor_telepon' => null,
                ],
            );

            $mahasiswaUser = User::updateOrCreate(
                ['email' => 'mahasiswa.demo@skripsitrack.test'],
                [
                    'name' => 'Mahasiswa Demo',
                    'role' => 'mahasiswa',
                    'is_active' => true,
                    'password' => 'SkripsiTrack#2026',
                ],
            );

            Mahasiswa::updateOrCreate(
                ['user_id' => $mahasiswaUser->id],
                [
                    'dosen_id' => $dosen->id,
                    'nim' => '2023000001',
                    'nama_lengkap' => 'Mahasiswa Demo',
                    'program_studi' => 'Teknik Informatika',
                    'fakultas' => 'Fakultas Teknologi Informasi',
                    'angkatan' => '2023',
                    'semester' => 7,
                    'judul_skripsi' => 'Pengembangan Sistem Informasi Monitoring Skripsi',
                    'nomor_telepon' => null,
                ],
            );

            // Empat akun tambahan untuk menguji antrean, pengajuan serentak,
            // lampiran beberapa bab, dan tampilan kesiapan sidang.
            $additionalStudents = [
                ['nim' => '2023000002', 'name' => 'Andi Pratama', 'email' => 'mahasiswa.andi@skripsitrack.test', 'title' => 'Sistem Informasi Inventaris Berbasis Web'],
                ['nim' => '2023000003', 'name' => 'Siti Rahma', 'email' => 'mahasiswa.siti@skripsitrack.test', 'title' => 'Aplikasi Pemesanan Layanan Berbasis Mobile'],
                ['nim' => '2023000004', 'name' => 'Budi Setiawan', 'email' => 'mahasiswa.budi@skripsitrack.test', 'title' => 'Sistem Pendukung Keputusan Pemilihan Laptop'],
                ['nim' => '2023000005', 'name' => 'Citra Amelia', 'email' => 'mahasiswa.citra@skripsitrack.test', 'title' => 'Aplikasi Monitoring Kegiatan Akademik'],
            ];

            foreach ($additionalStudents as $student) {
                $user = User::updateOrCreate(
                    ['email' => $student['email']],
                    [
                        'name' => $student['name'],
                        'role' => 'mahasiswa',
                        'is_active' => true,
                        'password' => 'SkripsiTrack#2026',
                    ],
                );

                Mahasiswa::updateOrCreate(
                    ['user_id' => $user->id],
                    [
                        'dosen_id' => in_array($student['nim'], ['2023000003', '2023000005'], true) ? $dosenKedua->id : $dosen->id,
                        'nim' => $student['nim'],
                        'nama_lengkap' => $student['name'],
                        'program_studi' => 'Teknik Informatika',
                        'fakultas' => 'Fakultas Teknologi Informasi',
                        'angkatan' => '2023',
                        'semester' => 7,
                        'judul_skripsi' => $student['title'],
                        'nomor_telepon' => null,
                    ],
                );
            }
        });

        $this->command?->info('Akun admin, dua dosen, dan lima akun mahasiswa pengujian berhasil dibuat/diperbarui.');
        $this->command?->line('Admin:      admin@skripsitrack.test | Password: SkripsiTrack#2026');
        $this->command?->line('Mahasiswa: NIM 2023000001 | Password: SkripsiTrack#2026');
        $this->command?->line('Mahasiswa tambahan: NIM 2023000002–2023000005 | Password: SkripsiTrack#2026');
        $this->command?->line('Dosen 1:    NIP 1985000001 (Andi Pratama) | Password: SkripsiTrack#2026');
        $this->command?->line('Dosen 2:    NIP 1987000002 (Rina Kurniawati) | Password: SkripsiTrack#2026');
    }
}
