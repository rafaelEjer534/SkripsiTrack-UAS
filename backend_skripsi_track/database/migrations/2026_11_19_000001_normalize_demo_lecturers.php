<?php

use App\Models\Dosen;
use App\Models\Mahasiswa;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ubah akun dosen demo yang sudah terlanjur tersimpan tanpa menghapus relasinya.
        $primaryUser = User::where('email', 'dosen.demo@skripsitrack.test')->first()
            ?? User::where('email', 'andi.pratama@skripsitrack.test')->first();

        if (!$primaryUser) {
            $primaryUser = User::create([
                'name' => 'Andi Pratama, S.Kom., M.Kom.',
                'email' => 'andi.pratama@skripsitrack.test',
                'role' => 'dosen',
                'is_active' => true,
                'password' => 'SkripsiTrack#2026',
            ]);
        } else {
            $primaryUser->update([
                'name' => 'Andi Pratama, S.Kom., M.Kom.',
                'email' => 'andi.pratama@skripsitrack.test',
                'role' => 'dosen',
                'is_active' => true,
            ]);
        }

        $primaryLecturer = Dosen::updateOrCreate(
            ['user_id' => $primaryUser->id],
            [
                'nip' => '1985000001',
                'nama_lengkap' => 'Andi Pratama, S.Kom., M.Kom.',
                'program_studi' => 'Teknik Informatika',
                'fakultas' => 'Fakultas Teknologi Informasi',
                'bidang_keahlian' => 'Sistem Informasi',
            ],
        );

        $secondaryUser = User::updateOrCreate(
            ['email' => 'rina.kurniawati@skripsitrack.test'],
            [
                'name' => 'Rina Kurniawati, S.Kom., M.T.',
                'role' => 'dosen',
                'is_active' => true,
                'password' => 'SkripsiTrack#2026',
            ],
        );

        $secondaryLecturer = Dosen::updateOrCreate(
            ['user_id' => $secondaryUser->id],
            [
                'nip' => '1987000002',
                'nama_lengkap' => 'Rina Kurniawati, S.Kom., M.T.',
                'program_studi' => 'Teknik Informatika',
                'fakultas' => 'Fakultas Teknologi Informasi',
                'bidang_keahlian' => 'Rekayasa Perangkat Lunak',
            ],
        );

        // Sebagian akun mahasiswa contoh diarahkan ke dosen kedua agar kedua akun dapat diuji.
        Mahasiswa::whereIn('nim', ['2023000003', '2023000005'])
            ->update(['dosen_id' => $secondaryLecturer->id]);

        // Pastikan mahasiswa lain yang belum mempunyai pembimbing menggunakan dosen pertama.
        Mahasiswa::whereNull('dosen_id')->update(['dosen_id' => $primaryLecturer->id]);
    }

    public function down(): void
    {
        $secondaryUser = User::where('email', 'rina.kurniawati@skripsitrack.test')->first();
        if ($secondaryUser) {
            $primaryLecturerId = Dosen::whereHas('user', fn ($query) => $query->where('email', 'andi.pratama@skripsitrack.test'))->value('id');
            $secondaryLecturerId = Dosen::where('user_id', $secondaryUser->id)->value('id');

            if ($primaryLecturerId && $secondaryLecturerId) {
                // Alihkan seluruh relasi dosen kedua sebelum akun contoh dihapus,
                // agar rollback tidak gagal karena foreign key jadwal/riwayat.
                foreach (['mahasiswa', 'jadwal_bimbingan', 'bimbingan', 'catatan_revisi', 'pengajuan_sidang'] as $table) {
                    if (Schema::hasTable($table) && Schema::hasColumn($table, 'dosen_id')) {
                        DB::table($table)
                            ->where('dosen_id', $secondaryLecturerId)
                            ->update(['dosen_id' => $primaryLecturerId]);
                    }
                }
                Dosen::whereKey($secondaryLecturerId)->delete();
                $secondaryUser->delete();
            } else {
                // Jika dosen utama tidak ada, nonaktifkan akun kedua daripada
                // menghapus dosen yang mungkin masih direferensikan data lama.
                $secondaryUser->update(['is_active' => false]);
            }
        }

        $primaryUser = User::where('email', 'andi.pratama@skripsitrack.test')->first();
        if ($primaryUser) {
            $primaryUser->update([
                'name' => 'Dosen Demo',
                'email' => 'dosen.demo@skripsitrack.test',
            ]);
            Dosen::where('user_id', $primaryUser->id)->update(['nama_lengkap' => 'Dosen Demo']);
        }
    }
};
