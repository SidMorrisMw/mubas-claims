<?php

namespace Tests\Feature\Lecturer;

use App\Models\Claim;
use App\Models\Semester;
use App\Models\TimetableLecturer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.timetable.base_url' => 'https://timetable.test/api/v1']);
    }

    public function test_dashboard_renders_with_sessions(): void
    {
        $user = User::factory()->create(['timetable_username' => 'enkhoma']);

        TimetableLecturer::create([
            'username' => 'enkhoma',
            'teacher_name' => 'Enock Nkhoma',
            'modules' => [
                ['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3],
            ],
        ]);

        Semester::create(['external_id' => 3, 'name' => 'Semester 1, 2025/2026', 'start_date' => '2025-09-01']);

        Http::fake([
            'https://timetable.test/api/v1/class-timetable/BSE1/3' => Http::response([
                'data' => [
                    ['lecturer' => 'enkhoma', 'day' => 'Monday', 'time' => '07:30 - 09:20', 'module_code' => 'CS101', 'name' => 'Intro to Software Engineering', 'room' => 'NT-4'],
                ],
            ]),
        ]);

        $response = $this->actingAs($user)->get(route('lecturer.dashboard'));

        $response->assertOk();
        $response->assertSee('Intro to Software Engineering');
        $response->assertSee('07:30 - 09:20');
        // Semester labels are cleaned of stray commas for display.
        $response->assertSee('Semester 1 2025/2026');
        $response->assertDontSee('timetable_username', false);
        $response->assertDontSee('semester_id', false);
    }

    public function test_dashboard_shows_not_linked_message_when_no_timetable_username(): void
    {
        $user = User::factory()->create(['timetable_username' => null]);

        $response = $this->actingAs($user)->get(route('lecturer.dashboard'));

        $response->assertOk();
        $response->assertSee("isn't linked to the timetable system", false);
        $response->assertSee('Contact your Head of Department');
    }

    public function test_dashboard_shows_friendly_notice_when_the_api_is_down(): void
    {
        $user = User::factory()->create(['timetable_username' => 'enkhoma']);

        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [
                ['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3],
            ],
        ]);

        Http::fake([
            'https://timetable.test/api/v1/class-timetable/BSE1/3' => Http::response('down', 500),
        ]);

        $response = $this->actingAs($user)->get(route('lecturer.dashboard'));

        // Never a hard error page — always a 200 with a helpful message.
        $response->assertOk();
        $response->assertSee("couldn't reach the timetable system", false);
        $response->assertDontSee('Exception', false);
        $response->assertDontSee('Whoops', false);
    }

    /**
     * A linked lecturer with no timetable modules assigned yet — the
     * normal "linked but no classes" state, not an error — so the stat
     * cards render without needing to mock the timetable API.
     */
    protected function makeLinkedLecturerWithNoModules(): User
    {
        $user = User::factory()->create(['timetable_username' => 'enkhoma']);

        TimetableLecturer::create([
            'username' => 'enkhoma',
            'teacher_name' => 'Enock Nkhoma',
            'modules' => [],
        ]);

        return $user;
    }

    protected function makeClaim(User $lecturer, string $status, array $overrides = []): Claim
    {
        return Claim::create(array_merge([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'period_label' => 'August 2026',
            'status' => $status,
            'total_amount' => 100000,
            'reference' => 'CLM-2026-08-'.random_int(1000, 9999),
            'submitted_at' => now(),
        ], $overrides));
    }

    public function test_the_pending_claim_value_card_sums_submitted_hod_approved_and_dean_approved_claims(): void
    {
        $user = $this->makeLinkedLecturerWithNoModules();

        $this->makeClaim($user, 'submitted', ['total_amount' => 100000]);
        $this->makeClaim($user, 'hod_approved', ['total_amount' => 50000]);
        $this->makeClaim($user, 'dean_approved', ['total_amount' => 25000]);
        // These must not count toward "pending".
        $this->makeClaim($user, 'draft', ['total_amount' => 0, 'submitted_at' => null]);
        $this->makeClaim($user, 'rejected', ['total_amount' => 999999]);
        $this->makeClaim($user, 'paid', ['total_amount' => 999999, 'paid_at' => now()]);

        $response = $this->actingAs($user)->get(route('lecturer.dashboard'));

        $response->assertOk();
        $response->assertSee('MWK 175,000.00');
        $response->assertSee('Submitted claims still waiting on HOD, Dean or Finance');
    }

    public function test_the_paid_this_year_card_shows_the_total_and_count_for_claims_paid_this_year(): void
    {
        $user = $this->makeLinkedLecturerWithNoModules();

        $this->makeClaim($user, 'paid', ['total_amount' => 512000, 'paid_at' => now()]);

        $response = $this->actingAs($user)->get(route('lecturer.dashboard'));

        $response->assertOk();
        $response->assertSee('MWK 512,000.00');
        $response->assertSee('1 claim paid in '.now()->year);
    }

    public function test_the_paid_this_year_card_excludes_claims_paid_in_a_previous_year(): void
    {
        $user = $this->makeLinkedLecturerWithNoModules();

        $this->makeClaim($user, 'paid', ['total_amount' => 512000, 'paid_at' => now()->subYear()]);

        $response = $this->actingAs($user)->get(route('lecturer.dashboard'));

        $response->assertOk();
        // The claim itself still appears in the claims list below — only
        // the "this year" stat card must exclude it.
        $response->assertSeeInOrder(['Paid this year', 'MWK 0.00', 'Nothing paid out yet this year']);
    }

    public function test_the_pending_and_paid_cards_show_their_zero_state_captions_when_there_are_no_claims(): void
    {
        $user = $this->makeLinkedLecturerWithNoModules();

        $response = $this->actingAs($user)->get(route('lecturer.dashboard'));

        $response->assertOk();
        $response->assertSee('You have no claims waiting on a decision');
        $response->assertSee('Nothing paid out yet this year');
    }

    public function test_refresh_respects_rate_limit_of_five_per_hour(): void
    {
        $user = User::factory()->create(['timetable_username' => null]);

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($user)->post(route('lecturer.timetable.refresh'));
        }

        $response = $this->actingAs($user)->post(route('lecturer.timetable.refresh'));

        $response->assertRedirect(route('lecturer.dashboard'));
        $response->assertSessionHas('timetable_notice');
        $this->assertStringContainsString('refresh limit', session('timetable_notice'));
    }
}
