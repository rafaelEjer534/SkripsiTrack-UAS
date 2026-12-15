
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('template_checklist', function (Blueprint $table) {
            $table->id();

            $table->string('nama_tahapan', 150);
            $table->text('deskripsi')->nullable();

            $table->unsignedInteger('urutan');
            $table->boolean('wajib')->default(true);
            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->unique('urutan');
            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('template_checklist');
    }
};
