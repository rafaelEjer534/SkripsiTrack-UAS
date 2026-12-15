
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('progress_checklist', function (Blueprint $table) {
            $table->id();

            $table->foreignId('mahasiswa_id')
                ->constrained('mahasiswa')
                ->cascadeOnDelete();

            $table->foreignId('template_checklist_id')
                ->constrained('template_checklist')
                ->cascadeOnDelete();

            $table->enum('status', [
                'belum_mulai',
                'sedang_dikerjakan',
                'selesai'
            ])->default('belum_mulai');

            $table->text('catatan_mahasiswa')->nullable();
            $table->foreignId('diverifikasi_oleh')
                ->nullable()
                ->constrained('dosen')
                ->nullOnDelete();

            $table->timestamp('tanggal_mulai')->nullable();
            $table->timestamp('tanggal_selesai')->nullable();
            $table->timestamp('tanggal_verifikasi')->nullable();

            $table->timestamps();

            $table->unique(
                ['mahasiswa_id', 'template_checklist_id'],
                'progress_mahasiswa_template_unique'
            );

            $table->index(['mahasiswa_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('progress_checklist');
    }
};
