
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dosen', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->unique()
                ->constrained('users')
                ->cascadeOnDelete();

            $table->string('nip', 30)->nullable()->unique();
            $table->string('nama_lengkap', 150);
            $table->string('program_studi', 100)->nullable();
            $table->string('fakultas', 100)->nullable();
            $table->string('bidang_keahlian', 150)->nullable();
            $table->string('nomor_telepon', 20)->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dosen');
    }
};
