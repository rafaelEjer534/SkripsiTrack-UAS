
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bimbingan', function (Blueprint $table) {
            $table->id();

            $table->foreignId('jadwal_bimbingan_id')
                ->unique()
                ->constrained('jadwal_bimbingan')
                ->cascadeOnDelete();

            $table->foreignId('mahasiswa_id')
                ->constrained('mahasiswa')
                ->cascadeOnDelete();

            $table->foreignId('dosen_id')
                ->constrained('dosen')
                ->cascadeOnDelete();

            $table->dateTime('waktu_bimbingan');
            $table->text('materi_pembahasan')->nullable();
            $table->text('hasil_bimbingan')->nullable();
            $table->text('kesimpulan')->nullable();

            $table->enum('status', [
                'berlangsung',
                'selesai',
                'perlu_revisi'
            ])->default('berlangsung');

            $table->timestamps();

            $table->index(['mahasiswa_id', 'waktu_bimbingan']);
            $table->index(['dosen_id', 'waktu_bimbingan']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bimbingan');
    }
};
