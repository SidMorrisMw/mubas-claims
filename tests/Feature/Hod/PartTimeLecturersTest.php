<?php

namespace Tests\Feature\Hod;

use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\TimetableLecturer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PartTimeLecturersTest extends TestCase
{
    use RefreshDatabase;

    protected function makeHod(string $departmentCode = 'CS'): User
    {
        return User::factory()->create(['role' => UserRole::Hod, 'department_code' => $departmentCode]);
    }

    protected function makeTimetableLecturer(string $username, string $departmentCode, ?string $name = null): TimetableLecturer
    {
        return TimetableLecturer::create([
            'username' => $username,
            'teacher_name' => $name ?? 'Lecturer '.$username,
            'department_code' => $departmentCode,
            'modules' => [],
        ]);
    }

    public function test_a_hod_searches_only_their_own_department(): void
    {
        $hod = $this->makeHod('CS');
        $ownDeptRecord = $this->makeTimetableLecturer('jbanda', 'CS', 'John Banda');
        $otherDeptRecord = $this->makeTimetableLecturer('mchirwa', 'IS', 'Mary Chirwa');

        $response = $this->actingAs($hod)->get(route('hod.lecturers'));

        $response->assertOk();
        $response->assertSee($ownDeptRecord->teacher_name);
        $response->assertDontSee($otherDeptRecord->teacher_name);
    }

    public function test_search_matches_by_name_or_username(): void
    {
        $hod = $this->makeHod('CS');
        $match = $this->makeTimetableLecturer('jbanda', 'CS', 'John Banda');
        $other = $this->makeTimetableLecturer('mphiri', 'CS', 'Mercy Phiri');

        $response = $this->actingAs($hod)->get(route('hod.lecturers', ['q' => 'Banda']));

        $response->assertOk();
        $response->assertSee($match->teacher_name);
        $response->assertDontSee($other->teacher_name);

        $responseByUsername = $this->actingAs($hod)->get(route('hod.lecturers', ['q' => 'mphiri']));

        $responseByUsername->assertOk();
        $responseByUsername->assertSee($other->teacher_name);
        $responseByUsername->assertDontSee($match->teacher_name);
    }

    public function test_search_shows_a_department_name_left_in_the_username_field_without_altering_it(): void
    {
        $hod = $this->makeHod('CS');
        $this->makeTimetableLecturer('Computer Science Department', 'CS', 'Odd Record');

        $response = $this->actingAs($hod)->get(route('hod.lecturers'));

        $response->assertOk();
        $response->assertSee('Computer Science Department');
    }

    public function test_search_results_show_whether_a_timetable_record_already_has_an_account(): void
    {
        $hod = $this->makeHod('CS');
        $linked = $this->makeTimetableLecturer('jbanda', 'CS', 'John Banda');
        $unlinked = $this->makeTimetableLecturer('mphiri', 'CS', 'Mercy Phiri');

        User::factory()->create([
            'role' => UserRole::Lecturer,
            'department_code' => 'CS',
            'timetable_username' => 'jbanda',
        ]);

        $response = $this->actingAs($hod)->get(route('hod.lecturers'));

        $response->assertOk();
        $response->assertSeeInOrder(['John Banda', 'Has an account']);
        $response->assertSeeInOrder(['Mercy Phiri', 'No account yet']);
    }

    public function test_the_onboarded_list_shows_lecturers_this_hod_onboarded(): void
    {
        $hod = $this->makeHod('CS');
        $lecturer = User::factory()->create([
            'role' => UserRole::Lecturer,
            'department_code' => 'CS',
            'name' => 'John Banda',
            'email' => 'jbanda@example.com',
            'qualification' => 'Masters',
            'timetable_username' => 'jbanda',
            'onboarded_by_id' => $hod->id,
            'invited_at' => now()->subDay(),
        ]);

        $response = $this->actingAs($hod)->get(route('hod.lecturers.onboarded'));

        $response->assertOk();
        $response->assertSee('John Banda');
        $response->assertSee('jbanda@example.com');
        $response->assertSee("Master's degree");
        $response->assertSee('Pending');
        $response->assertSee('jbanda');
        $response->assertSee('0');
    }

    public function test_the_onboarded_list_only_shows_this_hods_lecturers(): void
    {
        $hod = $this->makeHod('CS');
        $otherHod = $this->makeHod('IS');

        User::factory()->create([
            'role' => UserRole::Lecturer,
            'name' => 'Onboarded By Other',
            'onboarded_by_id' => $otherHod->id,
            'invited_at' => now(),
        ]);

        $response = $this->actingAs($hod)->get(route('hod.lecturers.onboarded'));

        $response->assertOk();
        $response->assertDontSee('Onboarded By Other');
        $response->assertSee("You haven't onboarded any part-time lecturers yet", false);
    }

    public function test_the_onboarded_list_distinguishes_pending_accepted_and_expired_invites(): void
    {
        $hod = $this->makeHod('CS');

        User::factory()->create([
            'role' => UserRole::Lecturer, 'name' => 'Pending Lecturer',
            'onboarded_by_id' => $hod->id, 'invited_at' => now()->subDay(),
        ]);
        User::factory()->create([
            'role' => UserRole::Lecturer, 'name' => 'Accepted Lecturer',
            'onboarded_by_id' => $hod->id, 'invited_at' => now()->subDays(3), 'invite_accepted_at' => now()->subDay(),
        ]);
        User::factory()->create([
            'role' => UserRole::Lecturer, 'name' => 'Expired Lecturer',
            'onboarded_by_id' => $hod->id, 'invited_at' => now()->subDays(10),
        ]);

        $response = $this->actingAs($hod)->get(route('hod.lecturers.onboarded'));

        $response->assertOk();
        $response->assertSeeInOrder(['Pending Lecturer', 'Pending']);
        $response->assertSeeInOrder(['Accepted Lecturer', 'Accepted']);
        $response->assertSeeInOrder(['Expired Lecturer', 'Expired']);
    }

    public function test_the_onboarded_list_shows_how_many_claims_each_lecturer_has_submitted(): void
    {
        $hod = $this->makeHod('CS');
        $lecturer = User::factory()->create([
            'role' => UserRole::Lecturer, 'name' => 'John Banda',
            'onboarded_by_id' => $hod->id, 'invited_at' => now(),
        ]);

        Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'status' => 'submitted',
            'reference' => 'CLM-2026-08-0001',
            'submitted_at' => now(),
        ]);

        $response = $this->actingAs($hod)->get(route('hod.lecturers.onboarded'));

        $response->assertOk();
        $response->assertSeeInOrder(['John Banda', '1']);
    }
}
