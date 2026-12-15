
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dokumen_skripsi', function (Blueprint $table) {
            $table->id();

            $table->foreignId('mahasiswa_id')
                ->constrained('mahasiswa')
                ->cascadeOnDelete();

            $table->foreignId('diunggah_oleh')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->foreignId('diperiksa_oleh')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('nama_dokumen', 200);
            $table->string('nama_file', 255);
            $table->string('path_file', 500);
            $table->string('jenis_file', 50)->nullable();
            $table->unsignedBigInteger('ukuran_file')->nullable();

            $table->enum('status', [
                'menunggu',
                'diperiksa',
                'disetujui',
                'perlu_revisi'
            ])->default('menunggu');

            $table->text('catatan_dosen')->nullable();
            $table->timestamp('waktu_upload')->useCurrent();
            $table->timestamp('waktu_pemeriksaan')->nullable();

            $table->timestamps();

            $table->index(['mahasiswa_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dokumen_skripsi');
    }
};
