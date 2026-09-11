<?php

namespace Tests\Feature\Lecturer;

use App\Models\Claim;
use App\Models\ClaimApproval;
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

    /**
     * The weekly timetable must always read Monday through Friday, never
     * whatever order the API happened to return the day slots in — and it
     * must tolerate the API's inconsistent day-name casing/whitespace
     * (mirrors the same normalization ClaimSessionExpander::WEEKDAYS does).
     */
    public function test_timetable_days_render_in_weekday_order_regardless_of_api_order_or_casing(): void
    {
        $user = User::factory()->create(['timetable_username' => 'enkhoma']);

        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [
                ['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3],
            ],
        ]);

        Semester::create(['external_id' => 3, 'name' => 'Semester 1, 2025/2026', 'start_date' => '2025-09-01']);

        Http::fake([
            'https://timetable.test/api/v1/class-timetable/BSE1/3' => Http::response([
                'data' => [
                    ['lecturer' => 'enkhoma', 'day' => 'Friday', 'time' => '08:00 - 10:00', 'module_code' => 'CS101', 'room' => 'NT-1'],
                    ['lecturer' => 'enkhoma', 'day' => 'Monday', 'time' => '08:00 - 10:00', 'module_code' => 'CS101', 'room' => 'NT-2'],
                    ['lecturer' => 'enkhoma', 'day' => 'WEDNESDAY ', 'time' => '08:00 - 10:00', 'module_code' => 'CS101', 'room' => 'NT-3'],
                    ['lecturer' => 'enkhoma', 'day' => ' Tuesday', 'time' => '08:00 - 10:00', 'module_code' => 'CS101', 'room' => 'NT-4'],
                    ['lecturer' => 'enkhoma', 'day' => 'thursday', 'time' => '08:00 - 10:00', 'module_code' => 'CS101', 'room' => 'NT-5'],
                ],
            ]),
        ]);

        $response = $this->actingAs($user)->get(route('lecturer.dashboard'));

        $response->assertOk();
        $response->assertSeeInOrder(['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday']);
    }

    /**
     * The timetable badge must show the space-constrained short label
     * ("Sem 1") — using the fuller label here is what caused it to be cut
     * off / force the table to scroll sideways.
     */
    public function test_timetable_semester_badge_uses_the_short_label(): void
    {
        $user = User::factory()->create(['timetable_username' => 'enkhoma']);

        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [
                ['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3],
            ],
        ]);

        Semester::create([
            'external_id' => 3,
            'name' => 'Semester 1, 2025/2026',
            'start_date' => '2025-09-01',
            'semester_number' => 1,
        ]);

        Http::fake([
            'https://timetable.test/api/v1/class-timetable/BSE1/3' => Http::response([
                'data' => [
                    ['lecturer' => 'enkhoma', 'day' => 'Monday', 'time' => '07:30 - 09:20', 'module_code' => 'CS101', 'room' => 'NT-4'],
                ],
            ]),
        ]);

        $response = $this->actingAs($user)->get(route('lecturer.dashboard'));

        $response->assertOk();
        $response->assertSee('Sem 1');
        $response->assertDontSee('Semester 1 (2025/2026)');
    }

    public function test_dashboard_shows_not_linked_message_when_no_timetable_username(): void
    {
        $user = User::factory()->create(['timetable_username' => null]);

        $response = $this->actingAs($user)->get(route('lecturer.dashboard'));

        $response->assertOk();
        $response->assertSee("isn't linked to the timetable system", false);
        $response->assertSee('Contact your Head of Department');
    }

    /**
     * The "linked but no classes" state — a valid timetable_username, a
     * local record found, but zero sessions — must read as a normal,
     * expected state for a newly contracted lecturer, never as an error.
     * This is distinct from "not linked" (no timetable_username at all),
     * which keeps its own "contact your HOD" copy untouched.
     */
    public function test_the_linked_but_no_classes_state_reads_as_reassuring_not_an_error(): void
    {
        $user = $this->makeLinkedLecturerWithNoModules();

        $response = $this->actingAs($user)->get(route('lecturer.dashboard'));

        $response->assertOk();
        $response->assertSee("You're set up correctly", false);
        $response->assertSee("Your timetable hasn't been assigned yet", false);
        $response->assertDontSee('No scheduled sessions found', false);
        $response->assertDontSee('if this looks wrong', false);
        // The "not linked" message belongs to a different state entirely.
        $response->assertDontSee("isn't linked to the timetable system", false);
    }

    /**
     * Same reassuring treatment applies even when modules ARE assigned but
     * the timetable API simply has no session times scheduled for them
     * yet (e.g. timetabling assigned the module but hasn't slotted times
     * in) — from the lecturer's point of view it's the same "nothing here
     * yet" state, not a sync failure.
     */
    public function test_the_linked_but_no_classes_state_also_applies_when_modules_are_assigned_with_no_scheduled_sessions(): void
    {
        $user = User::factory()->create(['timetable_username' => 'tzimba']);

        TimetableLecturer::create([
            'username' => 'tzimba',
            'teacher_name' => 'Thandiwe Zimba',
            'modules' => [
                ['module_code' => 'IS204', 'class_code' => 'BIS2', 'semester_id' => 5],
            ],
        ]);

        Semester::create(['external_id' => 5, 'name' => 'Semester 2, 2025/2026', 'start_date' => '2026-01-12']);

        Http::fake([
            'https://timetable.test/api/v1/class-timetable/BIS2/5' => Http::response(['data' => []]),
        ]);

        $response = $this->actingAs($user)->get(route('lecturer.dashboard'));

        $response->assertOk();
        $response->assertSee("You're set up correctly", false);
        $response->assertDontSee('No scheduled sessions found', false);
    }

    /**
     * Below xl, "Your claims" renders as stacked cards (same reasoning and
     * breakpoint as the weekly timetable: the sidebar + 2/3-width content
     * column leave a table no room to read well before xl). Both the cards
     * and the xl+ table are deliberately scoped to identifying and acting
     * on a claim — period, status, last-worked-on, action — and never leak
     * the total amount, the rejection reason, or who rejected it; those
     * belong on the claim detail page next to the hours/rate that give the
     * figure context.
     */
    public function test_claims_cards_below_xl_omit_amount_and_rejection_detail_but_keep_the_action(): void
    {
        $user = $this->makeLinkedLecturerWithNoModules();
        $hod = User::factory()->create(['role' => 'hod']);

        $rejected = $this->makeClaim($user, 'rejected', [
            'period_label' => 'July 2026',
            'reference' => 'CLM-2026-07-5678',
            'total_amount' => 180000,
        ]);

        ClaimApproval::create([
            'claim_id' => $rejected->id,
            'approver_id' => $hod->id,
            'stage' => 'hod',
            'decision' => 'rejected',
            'comment' => 'Please attach the roster evidence before resubmitting.',
            'decided_at' => now(),
        ]);

        $response = $this->actingAs($user)->get(route('lecturer.dashboard'));
        $response->assertOk();

        $html = $response->getContent();
        $cardsStart = strpos($html, 'xl:hidden divide-y divide-gray-100');
        $tableStart = strpos($html, '<table class="w-full table-fixed text-left text-sm">');

        $this->assertNotFalse($cardsStart, 'Mobile card block not found in dashboard HTML.');
        $this->assertNotFalse($tableStart, 'Desktop table block not found in dashboard HTML.');

        $cardsHtml = substr($html, $cardsStart, $tableStart - $cardsStart);

        // The heading, badge, last-worked-on, and full-width action survive.
        $this->assertStringContainsString('July 2026', $cardsHtml);
        $this->assertStringContainsString('CLM-2026-07-5678', $cardsHtml);
        $this->assertStringContainsString('Returned for changes', $cardsHtml);
        $this->assertStringContainsString('Last worked on', $cardsHtml);
        $this->assertStringContainsString('Revise and resubmit', $cardsHtml);
        $this->assertStringContainsString('w-full min-h-11', $cardsHtml);

        // Amount, rejection reason, and rejector never appear in the cards.
        $this->assertStringNotContainsString('MWK', $cardsHtml);
        $this->assertStringNotContainsString('roster evidence', $cardsHtml);
        $this->assertStringNotContainsString($hod->name, $cardsHtml);

        // The xl+ table carries the same scoped set: period, status,
        // last-worked-on, action — and also never leaks amount or rejection
        // detail. That history lives on the claim detail page only.
        $tableHtml = substr($html, $tableStart);
        $this->assertStringContainsString('July 2026', $tableHtml);
        $this->assertStringContainsString('CLM-2026-07-5678', $tableHtml);
        $this->assertStringContainsString('Returned for changes', $tableHtml);
        $this->assertStringContainsString('Last worked on', $tableHtml);
        $this->assertStringContainsString('>Revise<', $tableHtml);

        $this->assertStringNotContainsString('MWK', $tableHtml);
        $this->assertStringNotContainsString('roster evidence', $tableHtml);
        $this->assertStringNotContainsString($hod->name, $tableHtml);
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
