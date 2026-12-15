
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jadwal_bimbingan', function (Blueprint $table) {
            $table->id();

            $table->foreignId('mahasiswa_id')
                ->constrained('mahasiswa')
                ->cascadeOnDelete();

            $table->foreignId('dosen_id')
                ->constrained('dosen')
                ->cascadeOnDelete();

            $table->date('tanggal');
            $table->time('jam_mulai');
            $table->time('jam_selesai');

            $table->string('lokasi', 150)->nullable();
            $table->text('topik_bimbingan')->nullable();
            $table->text('catatan_mahasiswa')->nullable();

            $table->enum('status', [
                'menunggu',
                'disetujui',
                'ditolak',
                'selesai',
                'dibatalkan'
            ])->default('menunggu');

            $table->text('alasan_penolakan')->nullable();

            $table->timestamps();

            $table->index(['dosen_id', 'tanggal']);
            $table->index(['mahasiswa_id', 'tanggal']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jadwal_bimbingan');
    }
};
