<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

return new class extends Migration
{
    /**
     * Samakan password awal seluruh akun dosen untuk lingkungan demo/lokal.
     * Migration ini diperlukan karena versi seeder sebelumnya sempat membuat
     * akun dosen dengan password DosenDemo123!, sehingga login dengan password
     * standar SkripsiTrack#2026 ditolak.
     */
    public function up(): void
    {
        DB::table('users')
            ->where('role', 'dosen')
            ->update([
                'password' => Hash::make('SkripsiTrack#2026'),
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Password lama tidak dapat dipulihkan karena tersimpan sebagai hash.
        // Rollback sengaja tidak mengubah password akun yang sudah diperbarui.
    }
};
