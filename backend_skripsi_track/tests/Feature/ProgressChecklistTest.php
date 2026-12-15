<?php

namespace Tests\Feature;

use App\Models\Dosen;
use App\Models\Mahasiswa;
use App\Models\ProgressChecklist;
use App\Models\TemplateChecklist;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProgressChecklistTest extends TestCase
{
    use RefreshDatabase;

    public function test_supervising_lecturer_can_check_and_save_student_progress(): void
    {
        $lecturerUser = User::create([
            'name' => 'Dosen Test',
            'email' => 'lecturer@test.local',
            'role' => 'dosen',
            'is_active' => true,
            'password' => Hash::make('password'),
        ]);
        $lecturer = Dosen::create([
            'user_id' => $lecturerUser->id,
            'nip' => '1985000003',
            'nama_lengkap' => 'Dosen Test',
            'program_studi' => 'Teknik Informatika',
        ]);
        $studentUser = User::create([
            'name' => 'Mahasiswa Test',
            'email' => 'student@test.local',
            'role' => 'mahasiswa',
            'is_active' => true,
            'password' => Hash::make('password'),
        ]);
        $student = Mahasiswa::create([
            'user_id' => $studentUser->id,
            'dosen_id' => $lecturer->id,
            'nim' => '23000004',
            'nama_lengkap' => 'Mahasiswa Test',
            'program_studi' => 'Teknik Informatika',
            'semester' => 7,
        ]);
        $template = TemplateChecklist::create([
            'nama_tahapan' => 'Bab 1 Pendahuluan',
            'urutan' => 1,
            'wajib' => true,
            'is_active' => true,
        ]);
        $progress = ProgressChecklist::create([
            'mahasiswa_id' => $student->id,
            'template_checklist_id' => $template->id,
            'status' => 'belum_mulai',
        ]);

        Sanctum::actingAs($lecturerUser);

        $this->patchJson("/api/progress/{$progress->id}", ['status' => 'selesai'])
            ->assertOk()
            ->assertJsonPath('data.status', 'selesai')
            ->assertJsonPath('message', 'Checklist berhasil diperbarui dan tersimpan.');

        $this->assertDatabaseHas('progress_checklist', [
            'id' => $progress->id,
            'status' => 'selesai',
            'diverifikasi_oleh' => $lecturer->id,
        ]);
        $this->assertDatabaseHas('notifikasi', [
            'user_id' => $studentUser->id,
            'tipe' => 'progress',
            'referensi_id' => $progress->id,
        ]);
    }
}
