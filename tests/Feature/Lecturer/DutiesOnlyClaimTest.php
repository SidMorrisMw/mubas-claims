<?php

namespace Tests\Feature\Lecturer;

use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\HourlyRate;
use App\Models\Semester;
use App\Models\TimetableLecturer;
use App\Models\User;
use App\Services\ClaimSessionExpander;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * After teaching ends (30 Oct 2026) a lecturer still claims marking and
 * invigilation, in a claim with no timetable sessions at all.
 */
class DutiesOnlyClaimTest extends TestCase
{
    use RefreshDatabase;

    protected const NOVEMBER = 'monthly|2026-11-01|2026-11-30|November 2026';

    protected User $lecturer;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.timetable.base_url' => 'https://timetable.test/api/v1']);
        Carbon::setTestNow('2026-11-15 10:00:00');

        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3]],
        ]);

        Semester::create(['external_id' => 3, 'name' => 'Semester 1', 'start_date' => '2026-08-03', 'end_date' => '2026-10-30', 'status' => 'active']);

        HourlyRate::create([
            'qualification' => 'Bachelors',
            'rate_per_hour' => 8000,
            'effective_from' => '2025-01-01',
            'created_by' => User::factory()->admin()->create()->id,
        ]);

        $this->lecturer = User::factory()->create([
            'role' => UserRole::Lecturer,
            'qualification' => 'Bachelors',
            'timetable_username' => 'enkhoma',
            'bank_name' => 'National Bank of Malawi',
            'bank_branch' => 'Chichiri',
            'account_number' => '1234567890',
            'account_holder_name' => 'Enock Nkhoma',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function openNovember()
    {
        return $this->actingAs($this->lecturer)->get(route('lecturer.claims.sessions', ['period' => self::NOVEMBER]));
    }

    protected function novemberDraft(): Claim
    {
        $this->openNovember()->assertOk();

        return Claim::sole();
    }

    protected function duty(Claim $claim, array $attributes): void
    {
        $claim->sessions()->create($attributes + ['source' => 'manual', 'hours' => 0, 'confirmed' => true]);
    }

    protected function submit(Claim $claim)
    {
        return $this->actingAs($this->lecturer)->post(route('lecturer.claims.submit', $claim));
    }

    // Periods

    public function test_november_is_offered_on_15_november_and_so_is_every_month_since_the_first_synced_semester(): void
    {
        // Not this lecturer's semester, but the first one synced.
        Semester::create(['external_id' => 1, 'name' => 'Semester 2', 'start_date' => '2026-03-02', 'end_date' => '2026-07-10', 'status' => 'closed']);

        $labels = app(ClaimSessionExpander::class)->availablePeriods('enkhoma')->where('type', 'monthly')->pluck('label');

        $this->assertTrue($labels->contains('November 2026'));
        $this->assertTrue($labels->contains('March 2026'));
        $this->assertTrue($labels->contains('October 2026'));
        $this->assertFalse($labels->contains('February 2026'));
        $this->assertFalse($labels->contains('December 2026'));
        $this->assertSame($labels->unique()->count(), $labels->count());
    }

    public function test_the_period_picker_shows_november(): void
    {
        $this->actingAs($this->lecturer)->get(route('lecturer.claims.create'))
            ->assertOk()
            ->assertSee('November 2026');
    }

    // The builder with no timetable sessions

    public function test_the_builder_opens_for_a_period_with_no_sessions_and_makes_no_timetable_call(): void
    {
        Http::fake();

        $this->openNovember()
            ->assertOk()
            ->assertSee('No timetable sessions in this period. Add your marking or invigilation below.')
            ->assertSee('id="add-duty-btn"', false)
            ->assertSee('continue-btn', false)
            ->assertDontSee('No sessions found for this period');

        Http::assertNothingSent();
        $this->assertSame(1, Claim::count());
    }

    public function test_a_failed_timetable_fetch_shows_a_notice_and_still_lets_duties_be_added(): void
    {
        Http::fake(['*' => Http::response('', 500)]);

        $claim = $this->actingAs($this->lecturer)
            ->get(route('lecturer.claims.sessions', ['period' => 'monthly|2026-10-01|2026-10-31|October 2026']))
            ->assertOk()
            ->assertSee("We couldn't reach the timetable system", false)
            ->assertSee('id="add-duty-btn"', false);

        $this->assertSame(1, Claim::count());
    }

    // Reaching the summary and submitting

    public function test_a_claim_with_no_sessions_reaches_the_summary_and_submits_with_a_duty(): void
    {
        $claim = $this->novemberDraft();

        $this->actingAs($this->lecturer)->postJson(route('lecturer.claims.autosave', $claim), [
            'sessions' => [],
            'duties' => [[
                'client_id' => 'c1', 'id' => null, 'type' => 'consultation', 'hours' => 3,
                'description' => 'Student consultation', 'date' => null, 'script_count' => null,
                'evidence_path' => null, 'evidence_filename' => null,
            ]],
        ])->assertOk()->assertJsonPath('total_hours', 3);

        $this->actingAs($this->lecturer)->get(route('lecturer.claims.summary', $claim))
            ->assertOk()
            ->assertSee('Student consultation');

        $this->submit($claim)->assertRedirect(route('lecturer.dashboard'));

        $claim->refresh();
        $this->assertSame('submitted', $claim->status->value);
        $this->assertSame('3.00', $claim->total_hours);
        $this->assertSame('24000.00', $claim->total_amount);
    }

    public function test_marking_and_invigilation_submit_together(): void
    {
        $claim = $this->novemberDraft();

        foreach ([10, 10, 10] as $scripts) {
            $this->duty($claim, ['activity_type' => 'marking', 'script_count' => $scripts]);
        }
        $this->duty($claim, ['activity_type' => 'invigilation', 'invigilation_type' => 'exam', 'session_date' => '2026-11-10', 'hours' => 3]);

        $this->submit($claim)->assertRedirect(route('lecturer.dashboard'));

        $claim->refresh();
        $this->assertSame('8.00', $claim->total_hours);
        $this->assertSame('64000.00', $claim->total_amount);
    }

    // Readiness at submit

    public function test_a_claim_with_nothing_to_pay_is_refused_with_a_link_back_to_the_builder(): void
    {
        $claim = $this->novemberDraft();

        $this->submit($claim)
            ->assertRedirect(route('lecturer.claims.summary', $claim))
            ->assertSessionHas('submission_error')
            ->assertSessionHas('submission_error_action', fn (array $a) => $a['url'] === route('lecturer.claims.sessions', ['period' => $claim->periodKey()]));

        $this->assertSame('draft', $claim->fresh()->status->value);
        $this->assertStringNotContainsString("\u{2014}",session('submission_error'));
    }

    public function test_a_zero_hour_duty_is_refused(): void
    {
        $claim = $this->novemberDraft();
        $this->duty($claim, ['activity_type' => 'other', 'hours' => 0, 'description' => 'Admin']);

        $this->submit($claim)->assertRedirect(route('lecturer.claims.summary', $claim))->assertSessionHas('submission_error');
        $this->assertSame('draft', $claim->fresh()->status->value);
    }

    public function test_marking_needs_no_module(): void
    {
        $claim = $this->novemberDraft();
        $this->duty($claim, ['activity_type' => 'marking', 'script_count' => 20]);

        $this->submit($claim)->assertRedirect(route('lecturer.dashboard'));
        $this->assertSame('3.00', $claim->fresh()->total_hours);
    }

    public function test_marking_without_scripts_is_refused_and_typed_hours_do_not_rescue_it(): void
    {
        $claim = $this->novemberDraft();
        $this->duty($claim, ['activity_type' => 'marking', 'hours' => 4]);

        $this->submit($claim)->assertSessionHas('submission_error', fn ($m) => str_contains($m, 'Re-enter this marking as a number of scripts'));
        $this->assertSame('draft', $claim->fresh()->status->value);

        $claim->sessions()->delete();
        $this->duty($claim, ['activity_type' => 'marking']);

        $this->submit($claim)->assertSessionHas('submission_error', fn ($m) => str_contains($m, 'number of scripts'));
        $this->assertSame('draft', $claim->fresh()->status->value);
    }

    public function test_invigilation_needs_a_date_and_hours(): void
    {
        $claim = $this->novemberDraft();
        $this->duty($claim, ['activity_type' => 'invigilation', 'hours' => 2]);

        $this->submit($claim)->assertSessionHas('submission_error', fn ($m) => str_contains($m, 'add the date'));

        $claim->sessions()->delete();
        $this->duty($claim, ['activity_type' => 'invigilation', 'invigilation_type' => 'exam', 'session_date' => '2026-11-10', 'hours' => 0]);

        $this->submit($claim)->assertSessionHas('submission_error', fn ($m) => str_contains($m, 'enter the hours'));
    }

    public function test_an_other_duty_needs_a_description(): void
    {
        $claim = $this->novemberDraft();
        $this->duty($claim, ['activity_type' => 'other', 'hours' => 2]);

        $this->submit($claim)->assertSessionHas('submission_error', fn ($m) => str_contains($m, 'add a description'));
    }

    // Dates

    public function test_a_dated_duty_outside_the_claim_period_is_refused(): void
    {
        $claim = $this->novemberDraft();
        $this->duty($claim, ['activity_type' => 'invigilation', 'invigilation_type' => 'exam', 'session_date' => '2026-10-31', 'hours' => 3]);

        $this->submit($claim)
            ->assertRedirect(route('lecturer.claims.summary', $claim))
            ->assertSessionHas('submission_error', fn ($m) => str_contains($m, 'falls outside this claim'));

        $this->assertSame('draft', $claim->fresh()->status->value);
    }

    public function test_a_dated_duty_in_the_future_is_refused(): void
    {
        $claim = $this->novemberDraft();
        $this->duty($claim, ['activity_type' => 'invigilation', 'invigilation_type' => 'exam', 'session_date' => '2026-11-20', 'hours' => 3]);

        $this->submit($claim)->assertSessionHas('submission_error', fn ($m) => str_contains($m, 'is in the future'));
        $this->assertSame('draft', $claim->fresh()->status->value);
    }

    public function test_a_date_on_a_consultation_is_held_to_the_same_rule(): void
    {
        $claim = $this->novemberDraft();
        $this->duty($claim, ['activity_type' => 'consultation', 'session_date' => '2026-12-01', 'hours' => 2, 'description' => 'Consulting']);

        $this->submit($claim)->assertSessionHas('submission_error');
        $this->assertSame('draft', $claim->fresh()->status->value);
    }

    public function test_marking_and_consultation_need_no_date(): void
    {
        $claim = $this->novemberDraft();
        $this->duty($claim, ['activity_type' => 'marking', 'script_count' => 6]);
        $this->duty($claim, ['activity_type' => 'consultation', 'hours' => 1, 'description' => 'Consulting']);

        $this->submit($claim)->assertRedirect(route('lecturer.dashboard'));
        $this->assertSame('2.00', $claim->fresh()->total_hours);
    }

    // The offered list

    public function test_an_existing_draft_with_a_custom_period_key_still_opens(): void
    {
        $claim = Claim::create([
            'lecturer_id' => $this->lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-11-03',
            'period_end' => '2026-11-12',
            'period_label' => 'Custom range',
            'status' => 'draft',
        ]);

        $this->actingAs($this->lecturer)
            ->get(route('lecturer.claims.sessions', ['period' => $claim->periodKey()]))
            ->assertOk()
            ->assertSee('id="add-duty-btn"', false);

        $this->assertSame(1, Claim::count());
    }

    public function test_an_existing_rejected_claim_with_a_custom_period_key_still_opens(): void
    {
        $claim = Claim::create([
            'lecturer_id' => $this->lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-11-03',
            'period_end' => '2026-11-12',
            'period_label' => 'Custom range',
            'status' => 'rejected',
        ]);

        $this->actingAs($this->lecturer)
            ->get(route('lecturer.claims.sessions', ['period' => $claim->periodKey()]))
            ->assertOk()
            ->assertSee('id="add-duty-btn"', false);
    }

    public function test_a_new_draft_cannot_be_started_for_a_period_that_is_not_offered(): void
    {
        $this->actingAs($this->lecturer)
            ->get(route('lecturer.claims.sessions', ['period' => 'monthly|2026-11-03|2026-11-12|Custom range']))
            ->assertOk()
            ->assertSee("That period isn't available to claim");

        $this->assertSame(0, Claim::count());
    }

    public function test_a_future_month_is_not_offered_or_startable(): void
    {
        $this->actingAs($this->lecturer)
            ->get(route('lecturer.claims.sessions', ['period' => 'monthly|2026-12-01|2026-12-31|December 2026']))
            ->assertSee("That period isn't available to claim");

        $this->assertSame(0, Claim::count());
    }
}
