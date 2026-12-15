<?php

namespace Tests\Feature;

use App\Models\DokumenSkripsi;
use App\Models\Dosen;
use App\Models\Mahasiswa;
use App\Models\ProgressChecklist;
use App\Models\TemplateChecklist;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DokumenApprovalChecklistSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_approving_a_chapter_document_also_checks_the_matching_student_checklist(): void
    {
        [$lecturerUser, $lecturer, $studentUser, $student, $template, $progress] = $this->createChapterFixture();
        $document = $this->createDocument($student, $studentUser, 'Bab 4', 'menunggu');

        Sanctum::actingAs($lecturerUser);

        $this->patchJson("/api/dokumen/{$document->id}/status", [
            'status' => 'disetujui',
            'catatan_dosen' => 'Sudah sesuai.',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'disetujui')
            ->assertJsonPath('message', 'Status dokumen berhasil diperbarui.');

        $this->assertDatabaseHas('dokumen_skripsi', [
            'id' => $document->id,
            'status' => 'disetujui',
        ]);
        $this->assertDatabaseHas('progress_checklist', [
            'id' => $progress->id,
            'mahasiswa_id' => $student->id,
            'template_checklist_id' => $template->id,
            'status' => 'selesai',
            'diverifikasi_oleh' => $lecturer->id,
        ]);
        $this->assertDatabaseHas('notifikasi', [
            'user_id' => $studentUser->id,
            'tipe' => 'dokumen',
            'referensi_tabel' => 'dokumen_skripsi',
            'referensi_id' => $document->id,
        ]);
    }

    public function test_approving_an_old_document_does_not_check_a_chapter_if_a_newer_upload_is_still_waiting(): void
    {
        [$lecturerUser, , $studentUser, $student, $template, $progress] = $this->createChapterFixture();
        $oldDocument = $this->createDocument($student, $studentUser, 'Bab 4', 'perlu_revisi', now()->subDay());
        $latestDocument = $this->createDocument($student, $studentUser, 'Bab 4', 'menunggu', now());

        $progress->update(['status' => 'selesai']);
        Sanctum::actingAs($lecturerUser);

        $this->patchJson("/api/dokumen/{$oldDocument->id}/status", [
            'status' => 'disetujui',
            'catatan_dosen' => 'Versi lama disetujui, tetapi versi terbaru masih menunggu.',
        ])->assertOk();

        $this->assertDatabaseHas('dokumen_skripsi', [
            'id' => $latestDocument->id,
            'status' => 'menunggu',
        ]);
        $this->assertDatabaseHas('progress_checklist', [
            'id' => $progress->id,
            'template_checklist_id' => $template->id,
            'status' => 'belum_mulai',
        ]);
    }

    /** @return array{User,Dosen,User,Mahasiswa,TemplateChecklist,ProgressChecklist} */
    private function createChapterFixture(): array
    {
        $lecturerUser = User::create([
            'name' => 'Dosen Test',
            'email' => 'lecturer-checklist@test.local',
            'role' => 'dosen',
            'is_active' => true,
            'password' => Hash::make('password'),
        ]);
        $lecturer = Dosen::create([
            'user_id' => $lecturerUser->id,
            'nip' => '1985000099',
            'nama_lengkap' => 'Dosen Test',
            'program_studi' => 'Teknik Informatika',
        ]);
        $studentUser = User::create([
            'name' => 'Mahasiswa Test',
            'email' => 'student-checklist@test.local',
            'role' => 'mahasiswa',
            'is_active' => true,
            'password' => Hash::make('password'),
        ]);
        $student = Mahasiswa::create([
            'user_id' => $studentUser->id,
            'dosen_id' => $lecturer->id,
            'nim' => '23000099',
            'nama_lengkap' => 'Mahasiswa Test',
            'program_studi' => 'Teknik Informatika',
            'semester' => 7,
        ]);
        $template = TemplateChecklist::create([
            'nama_tahapan' => 'Bab 4 Implementasi',
            'urutan' => 4,
            'wajib' => true,
            'is_active' => true,
        ]);
        $progress = ProgressChecklist::create([
            'mahasiswa_id' => $student->id,
            'template_checklist_id' => $template->id,
            'status' => 'belum_mulai',
        ]);

        return [$lecturerUser, $lecturer, $studentUser, $student, $template, $progress];
    }

    private function createDocument(
        Mahasiswa $student,
        User $uploader,
        string $chapter,
        string $status,
        $uploadedAt = null,
    ): DokumenSkripsi {
        return DokumenSkripsi::create([
            'mahasiswa_id' => $student->id,
            'diunggah_oleh' => $uploader->id,
            'nama_dokumen' => $chapter,
            'nama_file' => strtolower(str_replace(' ', '_', $chapter)).'.pdf',
            'path_file' => 'dokumen-skripsi/'.uniqid().'.pdf',
            'jenis_file' => 'pdf',
            'ukuran_file' => 1024,
            'status' => $status,
            'waktu_upload' => $uploadedAt ?? now(),
        ]);
    }
}
