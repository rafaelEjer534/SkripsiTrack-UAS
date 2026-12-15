
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengajuan_sidang', function (Blueprint $table) {
            $table->id();

            $table->foreignId('mahasiswa_id')
                ->constrained('mahasiswa')
                ->cascadeOnDelete();

            $table->foreignId('dosen_id')
                ->constrained('dosen')
                ->cascadeOnDelete();

            $table->string('judul_skripsi', 255)->nullable();
            $table->text('keterangan')->nullable();

            $table->enum('status', [
                'menunggu_persetujuan',
                'disetujui',
                'ditolak',
                'diajukan_ke_admin'
            ])->default('menunggu_persetujuan');

            $table->text('catatan_dosen')->nullable();
            $table->timestamp('tanggal_pengajuan')->useCurrent();
            $table->timestamp('tanggal_persetujuan')->nullable();

            $table->timestamps();

            $table->index(['mahasiswa_id', 'status']);
            $table->index(['dosen_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengajuan_sidang');
    }
};
