<?php

namespace Tests\Feature;

use App\Models\Dosen;
use App\Models\Mahasiswa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminAndSemesterAccessTest extends TestCase
{
    use RefreshDatabase;


    public function test_admin_can_log_in_using_email_address(): void
    {
        User::create([
            'name' => 'Admin Test',
            'email' => 'admin@test.local',
            'role' => 'admin',
            'is_active' => true,
            'password' => 'password',
        ]);

        $this->postJson('/api/login', [
            'identifier' => 'admin@test.local',
            'password' => 'password',
        ])->assertOk()
            ->assertJsonPath('user.role', 'admin')
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'identifier', 'role']]);
    }

    public function test_seeded_lecturer_can_log_in_using_nip_and_standard_initial_password(): void
    {
        $lecturerUsers = User::where('role', 'dosen')->get();
        $this->assertNotEmpty($lecturerUsers);
        foreach ($lecturerUsers as $lecturerUser) {
            $this->assertTrue(
                Hash::check('SkripsiTrack#2026', $lecturerUser->password),
                'Setiap akun dosen demo harus memakai password awal yang sama.'
            );
        }

        $lecturer = Dosen::with('user')->first();
        $this->assertNotNull($lecturer);
        $this->assertNotNull($lecturer->user);

        $this->postJson('/api/login', [
            'identifier' => $lecturer->nip,
            'password' => 'SkripsiTrack#2026',
        ])->assertOk()
            ->assertJsonPath('user.role', 'dosen')
            ->assertJsonPath('user.identifier', $lecturer->nip)
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'identifier', 'role']]);
    }

    public function test_admin_can_set_student_semester_and_access_flag(): void
    {
        $admin = User::create([
            'name' => 'Admin Test',
            'email' => 'admin@test.local',
            'role' => 'admin',
            'is_active' => true,
            'password' => Hash::make('password'),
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
            'nim' => '23000001',
            'nama_lengkap' => 'Mahasiswa Test',
            'program_studi' => 'Teknik Informatika',
            'semester' => 6,
        ]);

        Sanctum::actingAs($admin);

        $this->getJson('/api/admin/mahasiswa')
            ->assertOk()
            ->assertJsonPath('data.0.semester', 6)
            ->assertJsonPath('data.0.akses_skripsi_track', false);

        $this->patchJson("/api/admin/mahasiswa/{$student->id}/semester", ['semester' => 7])
            ->assertOk()
            ->assertJsonPath('data.semester', 7)
            ->assertJsonPath('data.akses_skripsi_track', true);

        $this->assertDatabaseHas('mahasiswa', [
            'id' => $student->id,
            'semester' => 7,
        ]);
    }

    public function test_non_admin_cannot_change_student_semester(): void
    {
        $studentUser = User::create([
            'name' => 'Mahasiswa Test',
            'email' => 'student@test.local',
            'role' => 'mahasiswa',
            'is_active' => true,
            'password' => Hash::make('password'),
        ]);
        $targetUser = User::create([
            'name' => 'Target Test',
            'email' => 'target@test.local',
            'role' => 'mahasiswa',
            'is_active' => true,
            'password' => Hash::make('password'),
        ]);
        $target = Mahasiswa::create([
            'user_id' => $targetUser->id,
            'nim' => '23000002',
            'nama_lengkap' => 'Target Test',
            'program_studi' => 'Teknik Informatika',
            'semester' => 6,
        ]);

        Sanctum::actingAs($studentUser);

        $this->patchJson("/api/admin/mahasiswa/{$target->id}/semester", ['semester' => 7])
            ->assertForbidden();

        $this->assertDatabaseHas('mahasiswa', [
            'id' => $target->id,
            'semester' => 6,
        ]);
    }

    public function test_student_below_semester_seven_cannot_submit_schedule(): void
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
            'nip' => '1985000002',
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
        Mahasiswa::create([
            'user_id' => $studentUser->id,
            'dosen_id' => $lecturer->id,
            'nim' => '23000003',
            'nama_lengkap' => 'Mahasiswa Test',
            'program_studi' => 'Teknik Informatika',
            'semester' => 6,
        ]);

        Sanctum::actingAs($studentUser);

        $this->postJson('/api/jadwal', [])->assertForbidden();
    }
    public function test_student_semester_advances_one_level_after_four_months_when_app_data_is_loaded(): void
    {
        $studentUser = User::create([
            'name' => 'Mahasiswa Otomatis',
            'email' => 'semester-auto@test.local',
            'role' => 'mahasiswa',
            'is_active' => true,
            'password' => Hash::make('password'),
        ]);
        $student = Mahasiswa::create([
            'user_id' => $studentUser->id,
            'nim' => '23000004',
            'nama_lengkap' => 'Mahasiswa Otomatis',
            'program_studi' => 'Teknik Informatika',
            'semester' => 6,
            'semester_mulai_pada' => now()->subMonthsNoOverflow(4)->toDateString(),
        ]);

        Sanctum::actingAs($studentUser);

        $this->getJson('/api/notifikasi')
            ->assertOk()
            ->assertJsonPath('semester_mahasiswa', 7);

        $this->assertDatabaseHas('mahasiswa', [
            'id' => $student->id,
            'semester' => 7,
        ]);
    }

}
