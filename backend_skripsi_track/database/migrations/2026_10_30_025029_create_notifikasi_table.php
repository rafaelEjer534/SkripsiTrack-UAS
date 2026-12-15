
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifikasi', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->string('judul', 200);
            $table->text('pesan');

            $table->enum('tipe', [
                'jadwal',
                'antrean',
                'bimbingan',
                'revisi',
                'dokumen',
                'progress',
                'sidang',
                'sistem'
            ])->default('sistem');

            $table->string('referensi_tabel', 100)->nullable();
            $table->unsignedBigInteger('referensi_id')->nullable();

            $table->timestamp('dibaca_pada')->nullable();

            $table->timestamps();

            $table->index(['user_id', 'dibaca_pada']);
            $table->index('tipe');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifikasi');
    }
};
