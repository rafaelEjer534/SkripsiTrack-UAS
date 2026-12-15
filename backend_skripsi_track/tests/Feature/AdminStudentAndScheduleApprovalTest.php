<?php

namespace Tests\Feature;

use App\Models\AntreanBimbingan;
use App\Models\DokumenSkripsi;
use App\Models\Dosen;
use App\Models\JadwalBimbingan;
use App\Models\Mahasiswa;
use App\Models\ReferensiFakultas;
use App\Models\ReferensiProgramStudi;
use App\Models\TemplateChecklist;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminStudentAndScheduleApprovalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        ReferensiProgramStudi::firstOrCreate(['nama' => 'Teknik Informatika'], ['is_active' => true]);
        ReferensiFakultas::firstOrCreate(['nama' => 'Fakultas Teknologi Informasi'], ['is_active' => true]);
    }

    public function test_admin_can_create_student_login_and_profile_in_one_request(): void
    {
        $admin = User::create([
            'name' => 'Admin Test',
            'email' => 'admin-create@test.local',
            'role' => 'admin',
            'is_active' => true,
            'password' => Hash::make('password'),
        ]);
        $lecturerUser = User::create([
            'name' => 'Dosen Test',
            'email' => 'dosen-create@test.local',
            'role' => 'dosen',
            'is_active' => true,
            'password' => Hash::make('password'),
        ]);
        $lecturer = Dosen::create([
            'user_id' => $lecturerUser->id,
            'nip' => '1985001001',
            'nama_lengkap' => 'Dosen Test',
            'program_studi' => 'Teknik Informatika',
        ]);
        $template = TemplateChecklist::create([
            'nama_tahapan' => 'Bab 1 Pendahuluan',
            'urutan' => 1,
            'wajib' => true,
            'is_active' => true,
        ]);

        Sanctum::actingAs($admin);

        $response = $this->postJson('/api/admin/mahasiswa', [
            'nim' => '2023000010',
            'nama_lengkap' => 'Mahasiswa Baru',
            'email' => 'mahasiswa-baru@test.local',
            'password' => 'password123',
            'program_studi' => 'Teknik Informatika',
            'fakultas' => 'Fakultas Teknologi Informasi',
            'angkatan' => '2023',
            'semester' => 7,
            'dosen_id' => $lecturer->id,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.nim', '2023000010')
            ->assertJsonPath('data.email', 'mahasiswa-baru@test.local')
            ->assertJsonPath('data.semester', 7)
            ->assertJsonPath('data.dosen_pembimbing', 'Dosen Test');

        $this->assertDatabaseHas('users', [
            'email' => 'mahasiswa-baru@test.local',
            'role' => 'mahasiswa',
            'is_active' => 1,
        ]);
        $this->assertDatabaseHas('mahasiswa', [
            'nim' => '2023000010',
            'dosen_id' => $lecturer->id,
            'semester' => 7,
        ]);
        $this->assertDatabaseHas('progress_checklist', [
            'template_checklist_id' => $template->id,
            'status' => 'belum_mulai',
        ]);
        $createdUser = User::where('email', 'mahasiswa-baru@test.local')->firstOrFail();
        $this->assertTrue(Hash::check('password123', $createdUser->password));
    }

    public function test_lecturer_can_approve_own_request_even_if_another_lecturer_has_older_request_in_same_slot(): void
    {
        $firstLecturerUser = User::create([
            'name' => 'Dosen Pertama',
            'email' => 'dosen-pertama@test.local',
            'role' => 'dosen',
            'is_active' => true,
            'password' => Hash::make('password'),
        ]);
        $firstLecturer = Dosen::create([
            'user_id' => $firstLecturerUser->id,
            'nip' => '1985001002',
            'nama_lengkap' => 'Dosen Pertama',
            'program_studi' => 'Teknik Informatika',
        ]);
        $secondLecturerUser = User::create([
            'name' => 'Dosen Kedua',
            'email' => 'dosen-kedua@test.local',
            'role' => 'dosen',
            'is_active' => true,
            'password' => Hash::make('password'),
        ]);
        $secondLecturer = Dosen::create([
            'user_id' => $secondLecturerUser->id,
            'nip' => '1985001003',
            'nama_lengkap' => 'Dosen Kedua',
            'program_studi' => 'Teknik Informatika',
        ]);

        $firstStudentUser = User::create([
            'name' => 'Mahasiswa Pertama',
            'email' => 'mhs-pertama@test.local',
            'role' => 'mahasiswa',
            'is_active' => true,
            'password' => Hash::make('password'),
        ]);
        $firstStudent = Mahasiswa::create([
            'user_id' => $firstStudentUser->id,
            'dosen_id' => $firstLecturer->id,
            'nim' => '2023000011',
            'nama_lengkap' => 'Mahasiswa Pertama',
            'program_studi' => 'Teknik Informatika',
            'semester' => 7,
        ]);
        $secondStudentUser = User::create([
            'name' => 'Mahasiswa Kedua',
            'email' => 'mhs-kedua@test.local',
            'role' => 'mahasiswa',
            'is_active' => true,
            'password' => Hash::make('password'),
        ]);
        $secondStudent = Mahasiswa::create([
            'user_id' => $secondStudentUser->id,
            'dosen_id' => $secondLecturer->id,
            'nim' => '2023000012',
            'nama_lengkap' => 'Mahasiswa Kedua',
            'program_studi' => 'Teknik Informatika',
            'semester' => 7,
        ]);

        $olderRequest = JadwalBimbingan::create([
            'mahasiswa_id' => $firstStudent->id,
            'dosen_id' => $firstLecturer->id,
            'tanggal' => '2027-06-01',
            'jam_mulai' => '10:00:00',
            'jam_selesai' => '11:00:00',
            'lokasi' => 'Ruang Bimbingan 1',
            'topik_bimbingan' => 'Review Bab 1',
            'status' => 'menunggu',
        ]);
        $requestToApprove = JadwalBimbingan::create([
            'mahasiswa_id' => $secondStudent->id,
            'dosen_id' => $secondLecturer->id,
            'tanggal' => '2027-06-01',
            'jam_mulai' => '10:00:00',
            'jam_selesai' => '11:00:00',
            'lokasi' => 'Ruang Bimbingan 1',
            'topik_bimbingan' => 'Review Bab 2',
            'status' => 'menunggu',
        ]);

        // Pastikan timestamp permintaan pertama memang lebih awal.
        $olderRequest->forceFill(['created_at' => now()->subMinute()])->save();
        $requestToApprove->forceFill(['created_at' => now()])->save();

        Sanctum::actingAs($secondLecturerUser);

        $this->patchJson("/api/jadwal/{$requestToApprove->id}/status", [
            'status' => 'disetujui',
        ])->assertOk()
            ->assertJsonPath('data.status', 'disetujui');

        $this->assertDatabaseHas('jadwal_bimbingan', [
            'id' => $requestToApprove->id,
            'status' => 'disetujui',
        ]);
        $this->assertDatabaseHas('antrean_bimbingan', [
            'jadwal_bimbingan_id' => $requestToApprove->id,
            'mahasiswa_id' => $secondStudent->id,
        ]);
        $this->assertDatabaseHas('notifikasi', [
            'user_id' => $secondStudentUser->id,
            'referensi_id' => $requestToApprove->id,
            'tipe' => 'jadwal',
        ]);
        $this->assertSame('menunggu', $olderRequest->fresh()->status);
        $this->assertNotNull(AntreanBimbingan::where('jadwal_bimbingan_id', $requestToApprove->id)->first());
    }
    public function test_admin_can_edit_saved_student_profile_and_login_account(): void
    {
        $admin = User::create([
            'name' => 'Admin Test',
            'email' => 'admin-edit@test.local',
            'role' => 'admin',
            'is_active' => true,
            'password' => Hash::make('password'),
        ]);
        $studentUser = User::create([
            'name' => 'Nama Lama',
            'email' => 'lama@test.local',
            'role' => 'mahasiswa',
            'is_active' => true,
            'password' => Hash::make('passwordlama'),
        ]);
        $lecturerUser = User::create([
            'name' => 'Dosen Edit',
            'email' => 'dosen-edit@test.local',
            'role' => 'dosen',
            'is_active' => true,
            'password' => Hash::make('password'),
        ]);
        $lecturer = Dosen::create([
            'user_id' => $lecturerUser->id,
            'nip' => '1985001010',
            'nama_lengkap' => 'Dosen Edit',
            'program_studi' => 'Teknik Informatika',
        ]);
        $student = Mahasiswa::create([
            'user_id' => $studentUser->id,
            'nim' => '2023000090',
            'nama_lengkap' => 'Nama Lama',
            'program_studi' => 'Teknik Informatika',
            'semester' => 6,
        ]);

        Sanctum::actingAs($admin);

        $this->patchJson("/api/admin/mahasiswa/{$student->id}", [
            'nim' => '2023000091',
            'nama_lengkap' => 'Nama Baru',
            'email' => 'baru@test.local',
            'program_studi' => 'Teknik Informatika',
            'fakultas' => 'Fakultas Teknologi Informasi',
            'angkatan' => '2023',
            'semester' => 8,
            'dosen_id' => $lecturer->id,
            'nomor_telepon' => '081234567890',
        ])->assertOk()
            ->assertJsonPath('data.nim', '2023000091')
            ->assertJsonPath('data.email', 'baru@test.local')
            ->assertJsonPath('data.dosen_pembimbing', 'Dosen Edit');

        $this->assertDatabaseHas('mahasiswa', [
            'id' => $student->id,
            'nim' => '2023000091',
            'nama_lengkap' => 'Nama Baru',
            'semester' => 8,
            'dosen_id' => $lecturer->id,
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $studentUser->id,
            'name' => 'Nama Baru',
            'email' => 'baru@test.local',
        ]);
        $this->assertTrue(Hash::check('passwordlama', $studentUser->fresh()->password));
    }

    public function test_supervising_lecturer_can_preview_and_approve_student_document(): void
    {
        Storage::fake('local');
        $lecturerUser = User::create([
            'name' => 'Dosen Dokumen',
            'email' => 'dosen-doc@test.local',
            'role' => 'dosen',
            'is_active' => true,
            'password' => Hash::make('password'),
        ]);
        $lecturer = Dosen::create([
            'user_id' => $lecturerUser->id,
            'nip' => '1985001011',
            'nama_lengkap' => 'Dosen Dokumen',
            'program_studi' => 'Teknik Informatika',
        ]);
        $studentUser = User::create([
            'name' => 'Mahasiswa Dokumen',
            'email' => 'mhs-doc@test.local',
            'role' => 'mahasiswa',
            'is_active' => true,
            'password' => Hash::make('password'),
        ]);
        $student = Mahasiswa::create([
            'user_id' => $studentUser->id,
            'dosen_id' => $lecturer->id,
            'nim' => '2023000092',
            'nama_lengkap' => 'Mahasiswa Dokumen',
            'program_studi' => 'Teknik Informatika',
            'semester' => 7,
        ]);
        $path = 'dokumen-skripsi/bab-1.pdf';
        $pdfContent = "%PDF-1.4\\nContoh isi dokumen\\n%%EOF";
        Storage::disk('local')->put($path, $pdfContent);
        $document = DokumenSkripsi::create([
            'mahasiswa_id' => $student->id,
            'diunggah_oleh' => $studentUser->id,
            'nama_dokumen' => 'Bab 1',
            'nama_file' => 'bab-1.pdf',
            'path_file' => $path,
            'jenis_file' => 'pdf',
            'ukuran_file' => strlen($pdfContent),
            'status' => 'menunggu',
        ]);

        Sanctum::actingAs($lecturerUser);

        $this->get("/api/dokumen/{$document->id}/preview")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertSee('Contoh isi dokumen', false);

        $this->patchJson("/api/dokumen/{$document->id}/status", [
            'status' => 'disetujui',
            'catatan_dosen' => '',
        ])->assertOk()->assertJsonPath('data.status', 'disetujui');

        $this->assertDatabaseHas('dokumen_skripsi', [
            'id' => $document->id,
            'status' => 'disetujui',
            'diperiksa_oleh' => $lecturerUser->id,
        ]);
        $this->assertDatabaseHas('notifikasi', [
            'user_id' => $studentUser->id,
            'referensi_id' => $document->id,
            'tipe' => 'dokumen',
        ]);
    }


    public function test_admin_can_type_supervisor_name_and_it_is_saved_and_linked_when_account_matches(): void
    {
        $admin = User::create([
            'name' => 'Admin Input Dosen',
            'email' => 'admin-input-dosen@test.local',
            'role' => 'admin',
            'is_active' => true,
            'password' => Hash::make('password'),
        ]);
        $lecturerUser = User::create([
            'name' => 'Dosen Cocok',
            'email' => 'dosen-cocok@test.local',
            'role' => 'dosen',
            'is_active' => true,
            'password' => Hash::make('password'),
        ]);
        $lecturer = Dosen::create([
            'user_id' => $lecturerUser->id,
            'nip' => '1985001020',
            'nama_lengkap' => 'Dosen Cocok',
            'program_studi' => 'Teknik Informatika',
        ]);

        Sanctum::actingAs($admin);

        $this->postJson('/api/admin/mahasiswa', [
            'nim' => '2023001020',
            'nama_lengkap' => 'Mahasiswa Nama Dosen',
            'email' => 'mahasiswa-nama-dosen@test.local',
            'password' => 'password123',
            'program_studi' => 'Teknik Informatika',
            'semester' => 7,
            'nama_dosen_pembimbing' => 'dosen cocok',
        ])->assertCreated()
            ->assertJsonPath('data.dosen_pembimbing', 'Dosen Cocok');

        $this->assertDatabaseHas('mahasiswa', [
            'nim' => '2023001020',
            'nama_dosen_pembimbing' => 'dosen cocok',
            'dosen_id' => $lecturer->id,
        ]);
    }

    public function test_admin_can_save_typed_supervisor_name_even_without_a_lecturer_account(): void
    {
        $admin = User::create([
            'name' => 'Admin Nama Bebas',
            'email' => 'admin-nama-bebas@test.local',
            'role' => 'admin',
            'is_active' => true,
            'password' => Hash::make('password'),
        ]);

        Sanctum::actingAs($admin);

        $this->postJson('/api/admin/mahasiswa', [
            'nim' => '2023001021',
            'nama_lengkap' => 'Mahasiswa Dosen Bebas',
            'email' => 'mahasiswa-dosen-bebas@test.local',
            'password' => 'password123',
            'program_studi' => 'Teknik Informatika',
            'semester' => 7,
            'nama_dosen_pembimbing' => 'Nama Dosen Belum Ada Akun',
        ])->assertCreated()
            ->assertJsonPath('data.dosen_pembimbing', 'Nama Dosen Belum Ada Akun');

        $this->assertDatabaseHas('mahasiswa', [
            'nim' => '2023001021',
            'nama_dosen_pembimbing' => 'Nama Dosen Belum Ada Akun',
            'dosen_id' => null,
        ]);
    }

    public function test_student_can_change_password_after_verifying_current_password(): void
    {
        $studentUser = User::create([
            'name' => 'Mahasiswa Ganti Password',
            'email' => 'mahasiswa-ganti-password@test.local',
            'role' => 'mahasiswa',
            'is_active' => true,
            'password' => Hash::make('password-lama'),
        ]);
        Mahasiswa::create([
            'user_id' => $studentUser->id,
            'nim' => '2023001022',
            'nama_lengkap' => 'Mahasiswa Ganti Password',
            'program_studi' => 'Teknik Informatika',
            'semester' => 7,
        ]);

        Sanctum::actingAs($studentUser);

        $this->postJson('/api/password/change', [
            'current_password' => 'password-lama',
            'password' => 'password-baru-123',
            'password_confirmation' => 'password-baru-123',
        ])->assertOk()
            ->assertJsonPath('message', 'Password berhasil diperbarui dan tersimpan di database.');

        $this->assertTrue(Hash::check('password-baru-123', $studentUser->fresh()->password));
        $this->assertFalse(Hash::check('password-lama', $studentUser->fresh()->password));

        $this->postJson('/api/login', [
            'identifier' => '2023001022',
            'password' => 'password-baru-123',
        ])->assertOk();
    }

    public function test_admin_can_add_program_study_reference_and_see_it_in_dropdown_api(): void
    {
        $admin = User::create([
            'name' => 'Admin Referensi',
            'email' => 'admin-reference@test.local',
            'role' => 'admin',
            'is_active' => true,
            'password' => Hash::make('password'),
        ]);

        Sanctum::actingAs($admin);

        $this->postJson('/api/admin/referensi/program-studi', [
            'nama' => 'Sistem Informasi',
        ])->assertCreated()
            ->assertJsonPath('data.nama', 'Sistem Informasi');

        $this->getJson('/api/admin/referensi')
            ->assertOk()
            ->assertJsonPath('data.program_studi.0', 'Sistem Informasi');

        $this->assertDatabaseHas('referensi_program_studi', [
            'nama' => 'Sistem Informasi',
            'is_active' => 1,
        ]);
        $this->assertDatabaseHas('notifikasi', [
            'user_id' => $admin->id,
            'referensi_tabel' => 'referensi_program_studi',
        ]);
    }

}