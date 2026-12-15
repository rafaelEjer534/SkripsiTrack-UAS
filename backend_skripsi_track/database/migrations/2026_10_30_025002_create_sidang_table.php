
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sidang', function (Blueprint $table) {
            $table->id();

            $table->foreignId('pengajuan_sidang_id')
                ->unique()
                ->constrained('pengajuan_sidang')
                ->cascadeOnDelete();

            $table->date('tanggal_sidang')->nullable();
            $table->time('jam_mulai')->nullable();
            $table->time('jam_selesai')->nullable();

            $table->string('ruangan', 100)->nullable();

            $table->enum('status', [
                'belum_dijadwalkan',
                'terjadwal',
                'berlangsung',
                'selesai',
                'dibatalkan'
            ])->default('belum_dijadwalkan');

            $table->decimal('nilai_akhir', 5, 2)->nullable();

            $table->enum('hasil_sidang', [
                'lulus',
                'lulus_dengan_revisi',
                'tidak_lulus'
            ])->nullable();

            $table->text('catatan_hasil')->nullable();

            $table->timestamps();

            $table->index(['tanggal_sidang', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sidang');
    }
};
