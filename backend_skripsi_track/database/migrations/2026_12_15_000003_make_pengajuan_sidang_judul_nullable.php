<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Judul skripsi bukan lagi input wajib pada formulir pengajuan sidang.
     * Kolom tetap dipertahankan agar data judul dari profil/versi lama tidak
     * hilang, tetapi nilainya boleh NULL.
     */
    public function up(): void
    {
        Schema::table('pengajuan_sidang', function (Blueprint $table) {
            $table->string('judul_skripsi', 255)->nullable()->change();
        });
    }

    public function down(): void
    {
        // Sengaja tidak mengembalikan NOT NULL: data pengajuan baru dapat
        // memiliki judul NULL, dan rollback tidak boleh merusak data tersebut.
    }
};
