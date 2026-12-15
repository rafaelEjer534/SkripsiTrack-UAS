<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('referensi_program_studi', function (Blueprint $table) {
            $table->foreignId('fakultas_id')->nullable()->after('nama')
                ->constrained('referensi_fakultas')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('referensi_program_studi', function (Blueprint $table) {
            $table->dropConstrainedForeignId('fakultas_id');
        });
    }
};
