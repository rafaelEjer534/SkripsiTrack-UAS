
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catatan_revisi', function (Blueprint $table) {
            $table->id();

            $table->foreignId('bimbingan_id')
                ->constrained('bimbingan')
                ->cascadeOnDelete();

            $table->foreignId('dosen_id')
                ->constrained('dosen')
                ->cascadeOnDelete();

            $table->string('judul_revisi', 200);
            $table->text('deskripsi_revisi');

            $table->enum('status', [
                'belum_dikerjakan',
                'sedang_dikerjakan',
                'selesai',
                'perlu_perbaikan'
            ])->default('belum_dikerjakan');

            $table->date('batas_waktu')->nullable();
            $table->timestamp('selesai_pada')->nullable();

            $table->timestamps();

            $table->index(['bimbingan_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catatan_revisi');
    }
};
