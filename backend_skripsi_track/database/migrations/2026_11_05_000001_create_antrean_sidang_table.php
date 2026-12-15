<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('antrean_sidang', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sidang_id')->constrained('sidang')->cascadeOnDelete();
            $table->foreignId('mahasiswa_id')->constrained('mahasiswa')->cascadeOnDelete();
            $table->unsignedInteger('nomor_antrean');
            $table->enum('status', ['menunggu', 'dipanggil', 'selesai', 'dibatalkan'])->default('menunggu');
            $table->timestamp('waktu_daftar')->useCurrent();
            $table->timestamps();

            $table->unique(['sidang_id', 'mahasiswa_id'], 'antrean_sidang_mahasiswa_unique');
            $table->index(['nomor_antrean', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('antrean_sidang');
    }
};
