<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('referensi_program_studi', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 100)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('referensi_fakultas', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 100)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('mahasiswa', function (Blueprint $table) {
            $table->date('semester_mulai_pada')->nullable()->after('semester');
        });

        // Migrasikan nilai lama menjadi pilihan referensi agar data mahasiswa/dosen
        // yang sudah ada tetap muncul pada dropdown setelah pembaruan.
        $programs = DB::table('mahasiswa')->whereNotNull('program_studi')->distinct()->pluck('program_studi')
            ->merge(DB::table('dosen')->whereNotNull('program_studi')->distinct()->pluck('program_studi'))
            ->map(fn ($value) => trim((string) $value))->filter()->unique();
        foreach ($programs as $name) {
            DB::table('referensi_program_studi')->insertOrIgnore([
                'nama' => $name,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $faculties = DB::table('mahasiswa')->whereNotNull('fakultas')->distinct()->pluck('fakultas')
            ->merge(DB::table('dosen')->whereNotNull('fakultas')->distinct()->pluck('fakultas'))
            ->map(fn ($value) => trim((string) $value))->filter()->unique();
        foreach ($faculties as $name) {
            DB::table('referensi_fakultas')->insertOrIgnore([
                'nama' => $name,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Data lama mulai mengikuti perhitungan otomatis sejak pembaruan ini
        // diterapkan; jangan langsung menaikkan semester hanya karena akun lama.
        DB::table('mahasiswa')->whereNull('semester_mulai_pada')->update([
            'semester_mulai_pada' => now()->toDateString(),
        ]);
    }

    public function down(): void
    {
        Schema::table('mahasiswa', function (Blueprint $table) {
            $table->dropColumn('semester_mulai_pada');
        });
        Schema::dropIfExists('referensi_fakultas');
        Schema::dropIfExists('referensi_program_studi');
    }
};
