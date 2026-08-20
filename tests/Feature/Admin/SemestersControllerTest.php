<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SemestersControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_set_a_semesters_number(): void
    {
        $admin = User::factory()->admin()->create();
        $semester = Semester::create([
            'external_id' => 3,
            'name' => 'Semester , 2026/2027',
            'start_date' => '2026-08-01',
            'end_date' => '2026-12-15',
            'status' => 'active',
        ]);

        $response = $this->actingAs($admin)->patch(route('admin.semesters.update', $semester), [
            'semester_number' => 1,
        ]);

        $response->assertRedirect(route('admin.semesters.index'));
        $this->assertSame(1, $semester->fresh()->semester_number);
    }

    public function test_semester_number_can_be_cleared_back_to_null(): void
    {
        $admin = User::factory()->admin()->create();
        $semester = Semester::create([
            'external_id' => 3,
            'name' => 'Semester , 2026/2027',
            'start_date' => '2026-08-01',
            'end_date' => '2026-12-15',
            'status' => 'active',
            'semester_number' => 1,
        ]);

        $this->actingAs($admin)->patch(route('admin.semesters.update', $semester), [
            'semester_number' => '',
        ]);

        $this->assertNull($semester->fresh()->semester_number);
    }

    public function test_a_lecturer_cannot_access_the_semesters_screen(): void
    {
        $lecturer = User::factory()->create(['role' => UserRole::Lecturer]);

        $response = $this->actingAs($lecturer)->get(route('admin.semesters.index'));

        $response->assertForbidden();
    }
}
