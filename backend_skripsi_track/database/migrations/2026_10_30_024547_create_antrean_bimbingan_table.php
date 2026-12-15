
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('antrean_bimbingan', function (Blueprint $table) {
            $table->id();

            $table->foreignId('jadwal_bimbingan_id')
                ->constrained('jadwal_bimbingan')
                ->cascadeOnDelete();

            $table->foreignId('mahasiswa_id')
                ->constrained('mahasiswa')
                ->cascadeOnDelete();

            $table->unsignedInteger('nomor_antrean');
            $table->enum('status', [
                'menunggu',
                'dipanggil',
                'selesai',
                'dibatalkan'
            ])->default('menunggu');

            $table->timestamp('waktu_daftar')->useCurrent();
            $table->timestamp('waktu_dipanggil')->nullable();

            $table->timestamps();

            $table->unique(
                ['jadwal_bimbingan_id', 'nomor_antrean'],
                'antrean_jadwal_nomor_unique'
            );

            $table->unique(
                ['jadwal_bimbingan_id', 'mahasiswa_id'],
                'antrean_jadwal_mahasiswa_unique'
            );

            $table->index(['jadwal_bimbingan_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('antrean_bimbingan');
    }
};
