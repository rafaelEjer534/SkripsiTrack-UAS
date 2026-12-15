
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mahasiswa', function (Blueprint $table) {
            $table->id();

            // Relasi ke akun pengguna
            $table->foreignId('user_id')
                ->unique()
                ->constrained('users')
                ->cascadeOnDelete();

            // Relasi ke dosen pembimbing
            $table->foreignId('dosen_id')
                ->nullable()
                ->constrained('dosen')
                ->nullOnDelete();

            $table->string('nim', 30)->unique();
            $table->string('nama_lengkap', 150);
            $table->string('program_studi', 100);
            $table->string('fakultas', 100)->nullable();
            $table->string('angkatan', 4)->nullable();
            $table->string('judul_skripsi', 255)->nullable();
            $table->string('nomor_telepon', 20)->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mahasiswa');
    }
};
