<?php

namespace Tests\Feature\Lecturer;

use App\Enums\ActivityType;
use App\Enums\SessionSource;
use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\ClaimSession;
use App\Models\HourlyRate;
use App\Models\NonTeachingPeriod;
use App\Models\Semester;
use App\Models\TimetableLecturer;
use App\Models\User;
use App\Services\ClaimSummaryBuilder;
use App\Services\NonTeachingPeriods;
use App\Services\NonTeachingSessionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Timetable sessions inside a non-teaching period show disabled and are
 * left out of the totals. The lecturer can still claim one by saying they
 * taught it and giving a reason, enforced on the server at autosave and at
 * submission. ODeL sessions and extra duties are never affected.
 */
class NonTeachingSessionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.timetable.base_url' => 'https://timetable.test/api/v1']);
    }

    /**
     * Last calendar month: always fully over, so the expander's "not
     * after today" clipping never changes it. One weekly Monday session,
     * so every Monday in the month is one occurrence.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    protected function claimMonth(): array
    {
        $start = Carbon::now()->subMonthNoOverflow()->startOfMonth();

        return [$start, $start->copy()->endOfMonth()];
    }

    protected function nthMonday(Carbon $monthStart, int $n): Carbon
    {
        $monday = $monthStart->copy()->startOfMonth();

        while ($monday->dayOfWeekIso !== Carbon::MONDAY) {
            $monday->addDay();
        }

        return $monday->addWeeks($n - 1);
    }

    protected function periodKey(Carbon $start, Carbon $end): string
    {
        return "monthly|{$start->toDateString()}|{$end->toDateString()}|{$start->format('F Y')}";
    }

    protected function makeLecturer(Carbon $start, Carbon $end): User
    {
        $user = User::factory()->create([
            'role' => UserRole::Lecturer,
            'timetable_username' => 'enkhoma',
            'qualification' => 'Bachelors',
            'bank_name' => 'National Bank of Malawi',
            'bank_branch' => 'Chichiri',
            'account_number' => '1234567890',
            'account_holder_name' => 'Enock Nkhoma',
        ]);

        HourlyRate::create([
            'qualification' => 'Bachelors',
            'rate_per_hour' => 8000,
            'effective_from' => $start->copy()->subYear()->toDateString(),
            'created_by' => User::factory()->admin()->create()->id,
        ]);

        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3]],
        ]);

        Semester::create([
            'external_id' => 3,
            'name' => 'Semester 1',
            'start_date' => $start->copy()->subMonths(2)->toDateString(),
            'end_date' => $end->copy()->addMonths(2)->toDateString(),
            'status' => 'active',
        ]);

        Http::fake([
            'https://timetable.test/api/v1/class-timetable/BSE1/3' => Http::response([
                'data' => [
                    ['lecturer' => 'enkhoma', 'day' => 'Monday', 'time' => '07:30 - 09:20', 'module_code' => 'CS101', 'name' => 'Intro to SE', 'room' => 'NT-4'],
                ],
            ]),
        ]);

        return $user;
    }

    protected function period(string $name, Carbon $start, ?Carbon $end = null): NonTeachingPeriod
    {
        return NonTeachingPeriod::create([
            'name' => $name,
            'start_date' => $start->toDateString(),
            'end_date' => ($end ?? $start)->toDateString(),
        ]);
    }

    protected function openBuilder(User $user, Carbon $start, Carbon $end)
    {
        return $this->actingAs($user)->get(route('lecturer.claims.sessions', ['period' => $this->periodKey($start, $end)]));
    }

    protected function sessionOn(Claim $claim, Carbon $date): ClaimSession
    {
        return $claim->sessions()->where('source', SessionSource::Timetable)->whereDate('session_date', $date->toDateString())->sole();
    }

    protected function tick(User $user, Claim $claim, ClaimSession $session, bool $confirmed, ?string $reason = null)
    {
        $entry = ['id' => $session->id, 'confirmed' => $confirmed, 'note' => ''];

        if ($reason !== null) {
            $entry['override_reason'] = $reason;
        }

        return $this->actingAs($user)->postJson(route('lecturer.claims.autosave', $claim), ['sessions' => [$entry]]);
    }

    public function test_a_session_in_a_period_is_disabled_with_a_notice_and_excluded_from_totals(): void
    {
        [$start, $end] = $this->claimMonth();
        $inside = $this->nthMonday($start, 2);
        $this->period('Midsemester Break', $inside);
        $user = $this->makeLecturer($start, $end);

        $response = $this->openBuilder($user, $start, $end);

        $response->assertOk();
        $response->assertSee('Non-teaching day: Midsemester Break', false);
        $response->assertSee('I taught this session', false);

        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/data-session-date="'.$inside->toDateString().'"\s+data-period="Midsemester Break"\s+disabled/', $html);

        // An ordinary Monday in the same claim stays ticked and enabled.
        $ordinary = $this->nthMonday($start, 1);
        $this->assertMatchesRegularExpression('/data-session-date="'.$ordinary->toDateString().'"\s+checked/', $html);

        $claim = Claim::sole();
        $this->assertFalse($this->sessionOn($claim, $inside)->confirmed);
        $this->assertEquals(
            (float) $claim->sessions()->where('confirmed', true)->sum('hours'),
            (float) $claim->fresh()->total_hours,
        );
    }

    public function test_overlapping_periods_show_one_notice_naming_the_one_that_starts_first(): void
    {
        [$start, $end] = $this->claimMonth();
        $inside = $this->nthMonday($start, 2);
        $this->period('Later period', $inside, $inside->copy()->addDays(5));
        $this->period('Earlier period', $inside->copy()->subDays(3), $inside->copy()->addDays(1));
        $user = $this->makeLecturer($start, $end);

        $response = $this->openBuilder($user, $start, $end);

        $response->assertSee('Non-teaching day: Earlier period', false);
        $response->assertDontSee('Later period', false);
        // One notice per session: mobile card and desktop row, nothing more.
        $this->assertSame(2, substr_count($response->getContent(), 'Non-teaching day: Earlier period'));
    }

    public function test_periods_are_looked_up_once_per_request_not_per_session(): void
    {
        [$start, $end] = $this->claimMonth();
        $this->period('Break', $this->nthMonday($start, 2));
        $user = $this->makeLecturer($start, $end);
        $this->openBuilder($user, $start, $end)->assertOk();

        // A real request starts with an empty per-request copy.
        app(NonTeachingPeriods::class)->flush();

        $periodQueries = 0;
        DB::listen(function ($query) use (&$periodQueries) {
            if (str_contains($query->sql, 'non_teaching_periods')) {
                $periodQueries++;
            }
        });

        $this->openBuilder($user, $start, $end)->assertOk();

        $this->assertSame(1, $periodQueries);
    }

    public function test_claiming_an_in_period_session_without_a_reason_is_rejected_and_saves_nothing(): void
    {
        [$start, $end] = $this->claimMonth();
        $inside = $this->nthMonday($start, 2);
        $this->period('Midsemester Break', $inside);
        $user = $this->makeLecturer($start, $end);
        $this->openBuilder($user, $start, $end)->assertOk();

        $claim = Claim::sole();
        $session = $this->sessionOn($claim, $inside);
        $totalBefore = (float) $claim->fresh()->total_hours;

        $this->tick($user, $claim, $session, true)->assertStatus(422)->assertJsonStructure(['message']);
        $this->tick($user, $claim, $session, true, '   ')->assertStatus(422);

        $session->refresh();
        $this->assertFalse($session->confirmed);
        $this->assertNull($session->override_reason);
        $this->assertEquals($totalBefore, (float) $claim->fresh()->total_hours);
    }

    public function test_a_reason_over_255_characters_is_rejected(): void
    {
        [$start, $end] = $this->claimMonth();
        $inside = $this->nthMonday($start, 2);
        $this->period('Midsemester Break', $inside);
        $user = $this->makeLecturer($start, $end);
        $this->openBuilder($user, $start, $end)->assertOk();
        $claim = Claim::sole();

        $this->tick($user, $claim, $this->sessionOn($claim, $inside), true, str_repeat('a', 256))->assertStatus(422);
    }

    public function test_a_reason_ticks_the_session_counts_it_and_stores_the_period_name(): void
    {
        [$start, $end] = $this->claimMonth();
        $inside = $this->nthMonday($start, 2);
        $this->period('Midsemester Break', $inside);
        $user = $this->makeLecturer($start, $end);
        $this->openBuilder($user, $start, $end)->assertOk();

        $claim = Claim::sole();
        $session = $this->sessionOn($claim, $inside);
        $hoursBefore = (float) $claim->fresh()->total_hours;

        $this->tick($user, $claim, $session, true, 'Make-up class agreed with the HOD.')->assertOk();

        $session->refresh();
        $this->assertTrue($session->confirmed);
        $this->assertSame('Make-up class agreed with the HOD.', $session->override_reason);
        $this->assertSame('Midsemester Break', $session->override_period_name);
        $this->assertEquals($hoursBefore + (float) $session->hours, (float) $claim->fresh()->total_hours);
    }

    public function test_unticking_clears_both_override_fields(): void
    {
        [$start, $end] = $this->claimMonth();
        $inside = $this->nthMonday($start, 2);
        $this->period('Midsemester Break', $inside);
        $user = $this->makeLecturer($start, $end);
        $this->openBuilder($user, $start, $end)->assertOk();
        $claim = Claim::sole();
        $session = $this->sessionOn($claim, $inside);

        $this->tick($user, $claim, $session, true, 'Taught it.')->assertOk();
        $this->tick($user, $claim, $session, false)->assertOk();

        $session->refresh();
        $this->assertFalse($session->confirmed);
        $this->assertNull($session->override_reason);
        $this->assertNull($session->override_period_name);
    }

    public function test_a_session_ticked_before_the_period_existed_is_never_silently_unticked(): void
    {
        [$start, $end] = $this->claimMonth();
        $inside = $this->nthMonday($start, 2);
        $user = $this->makeLecturer($start, $end);

        // Seeded and ticked while there was no period.
        $this->openBuilder($user, $start, $end)->assertOk();
        $claim = Claim::sole();
        $this->assertTrue($this->sessionOn($claim, $inside)->confirmed);

        $this->period('Added later', $inside);

        $response = $this->openBuilder($user, $start, $end);
        $response->assertOk();
        $this->assertMatchesRegularExpression(
            '/data-session-date="'.$inside->toDateString().'"\s+data-period="Added later"\s+checked/',
            $response->getContent(),
        );
        $this->assertTrue($this->sessionOn($claim, $inside)->confirmed);

        // An autosave that leaves it ticked with no reason keeps it ticked.
        $this->tick($user, $claim, $this->sessionOn($claim, $inside), true)->assertOk();
        $this->assertTrue($this->sessionOn($claim, $inside)->confirmed);
    }

    public function test_a_pre_ticked_in_period_session_blocks_submit_until_fixed(): void
    {
        [$start, $end] = $this->claimMonth();
        $inside = $this->nthMonday($start, 2);
        $user = $this->makeLecturer($start, $end);
        $this->openBuilder($user, $start, $end)->assertOk();
        $claim = Claim::sole();
        $this->period('Added later', $inside);

        // The summary says why and offers no working Submit.
        $this->actingAs($user)->get(route('lecturer.claims.summary', $claim))
            ->assertOk()
            ->assertSee('Some sessions need a reason');
        $this->assertSame(1, app(ClaimSummaryBuilder::class)->build($claim)->sessionsNeedingReason);

        // Posting the submit directly is refused, back to the builder.
        $this->actingAs($user)->post(route('lecturer.claims.submit', $claim))
            ->assertRedirect(route('lecturer.claims.sessions', ['period' => $claim->periodKey()]))
            ->assertSessionHas('timetable_notice');

        $claim->refresh();
        $this->assertSame('draft', $claim->status->value);
        $this->assertNull($claim->reference);

        // Fixed with a reason: it submits.
        $this->tick($user, $claim, $this->sessionOn($claim, $inside), true, 'Make-up class.')->assertOk();

        $this->actingAs($user)->post(route('lecturer.claims.submit', $claim))
            ->assertRedirect(route('lecturer.dashboard'));
        $this->assertSame('submitted', $claim->fresh()->status->value);
    }

    public function test_unticking_the_flagged_session_lets_the_claim_submit(): void
    {
        [$start, $end] = $this->claimMonth();
        $inside = $this->nthMonday($start, 2);
        $user = $this->makeLecturer($start, $end);
        $this->openBuilder($user, $start, $end)->assertOk();
        $claim = Claim::sole();
        $this->period('Added later', $inside);

        $this->tick($user, $claim, $this->sessionOn($claim, $inside), false)->assertOk();

        $this->actingAs($user)->post(route('lecturer.claims.submit', $claim))
            ->assertRedirect(route('lecturer.dashboard'));
        $this->assertSame('submitted', $claim->fresh()->status->value);
    }

    public function test_odel_sessions_and_extra_duties_in_a_period_are_unaffected(): void
    {
        [$start, $end] = $this->claimMonth();
        $inside = $this->nthMonday($start, 2);
        $this->period('Midsemester Break', $inside);
        $user = $this->makeLecturer($start, $end);
        $user->forceFill(['teaches_odel' => true])->save();
        $this->openBuilder($user, $start, $end)->assertOk();
        $claim = Claim::sole();

        $odel = $claim->sessions()->create([
            'source' => SessionSource::Manual,
            'activity_type' => ActivityType::Other,
            'is_odel' => true,
            'session_date' => $inside->toDateString(),
            'hours' => 3,
            'module_code' => 'CS101',
            'module_name' => 'Intro to SE',
            'class_code' => 'BSE1O',
            'description' => 'Block session',
            'confirmed' => true,
        ]);
        $duty = $claim->sessions()->create([
            'source' => SessionSource::Manual,
            'activity_type' => ActivityType::Marking,
            'session_date' => $inside->toDateString(),
            'module_code' => 'CS101',
            'hours' => 0,
            'script_count' => 12,
            'description' => 'Marking scripts',
            'confirmed' => true,
        ]);

        $guard = app(NonTeachingSessionGuard::class);
        $this->assertNull($guard->periodFor($odel));
        $this->assertNull($guard->periodFor($duty));
        $this->assertCount(0, $guard->missingReason($claim->fresh()));

        // Autosave and submission leave them ticked and counted.
        $this->actingAs($user)->postJson(route('lecturer.claims.autosave', $claim), [
            'sessions' => [],
            'duties' => [[
                'client_id' => null, 'id' => $duty->id, 'type' => 'marking', 'hours' => null,
                'description' => 'Marking scripts', 'date' => $inside->toDateString(),
                'script_count' => 12, 'evidence_path' => null, 'evidence_filename' => null,
            ]],
            'odel_sessions' => [[
                'client_id' => null, 'id' => $odel->id, 'date' => $inside->toDateString(), 'hours' => 3,
                'module_code' => 'CS101', 'module_name' => 'Intro to SE', 'class_code' => 'BSE1O', 'description' => 'Block session',
            ]],
        ])->assertOk();
        // (Autosave re-creates manual rows, so look them up by kind, not id.)
        $claim = $claim->fresh();
        $this->assertCount(1, $claim->odelSessions());
        $this->assertTrue($claim->odelSessions()->first()->confirmed);
        $this->assertNull($claim->odelSessions()->first()->override_reason);
        $this->assertCount(1, $claim->duties());
        $this->assertTrue($claim->duties()->first()->confirmed);
        $this->assertEquals(5.0, (float) $claim->total_hours - (float) $claim->sessions()->where('source', SessionSource::Timetable)->where('confirmed', true)->sum('hours'));

        $this->actingAs($user)->post(route('lecturer.claims.submit', $claim))->assertRedirect(route('lecturer.dashboard'));
        $this->assertSame('submitted', $claim->fresh()->status->value);
    }

    public function test_overridden_hours_are_counted_once_and_a_stale_override_is_cleaned_before_totals(): void
    {
        [$start, $end] = $this->claimMonth();
        $kept = $this->nthMonday($start, 2);
        $stale = $this->nthMonday($start, 3);
        $keptPeriod = $this->period('Midsemester Break', $kept);
        $stalePeriod = $this->period('Removed later', $stale);
        $user = $this->makeLecturer($start, $end);
        $this->openBuilder($user, $start, $end)->assertOk();
        $claim = Claim::sole();

        $this->tick($user, $claim, $this->sessionOn($claim, $kept), true, 'Make-up class.')->assertOk();
        $this->tick($user, $claim, $this->sessionOn($claim, $stale), true, 'Also taught.')->assertOk();

        // The second period is removed before submission.
        $stalePeriod->delete();

        $this->actingAs($user)->post(route('lecturer.claims.submit', $claim))->assertRedirect(route('lecturer.dashboard'));

        $claim->refresh();
        $confirmedHours = (float) $claim->sessions()->where('source', SessionSource::Timetable)->where('confirmed', true)->sum('hours');
        $this->assertEquals($confirmedHours, (float) $claim->total_hours);

        // The override left on a session no longer in a period is gone;
        // the other keeps its stored name and reason.
        $this->assertNull($this->sessionOn($claim, $stale)->override_reason);
        $this->assertSame('Make-up class.', $this->sessionOn($claim, $kept)->override_reason);
        $this->assertSame('Midsemester Break', $this->sessionOn($claim, $kept)->override_period_name);

        // The callout lists only the remaining one, and its hours sit
        // inside the total exactly once.
        $summary = app(ClaimSummaryBuilder::class)->build($claim);
        $this->assertCount(1, $summary->overriddenSessions);
        $this->assertEquals($confirmedHours, (float) $summary->confirmedSessions->sum('hours'));
        $this->assertEquals($confirmedHours, (float) $summary->totalHours - (float) $summary->duties->sum('hours') - (float) $summary->odelSessions->sum('hours'));
    }

    public function test_a_period_row_never_shows_both_the_old_note_and_the_reason_field(): void
    {
        [$start, $end] = $this->claimMonth();
        $inside = $this->nthMonday($start, 2);
        $this->period('Midsemester Break', $inside);
        $user = $this->makeLecturer($start, $end);
        $this->openBuilder($user, $start, $end)->assertOk();

        $html = $this->openBuilder($user, $start, $end)->getContent();
        $claim = Claim::sole();
        $id = $this->sessionOn($claim, $inside)->id;
        $ordinary = $this->sessionOn($claim, $this->nthMonday($start, 1))->id;

        $this->assertStringContainsString('data-reason-for="'.$id.'"', $html);
        $this->assertStringNotContainsString('data-note-for="'.$id.'"', $html);
        $this->assertStringContainsString('data-note-for="'.$ordinary.'"', $html);
        $this->assertStringNotContainsString('data-reason-for="'.$ordinary.'"', $html);
    }

    public function test_a_submitted_claim_is_unchanged_by_a_period_added_later(): void
    {
        [$start, $end] = $this->claimMonth();
        $inside = $this->nthMonday($start, 2);
        $user = $this->makeLecturer($start, $end);
        $this->openBuilder($user, $start, $end)->assertOk();
        $claim = Claim::sole();

        $this->actingAs($user)->post(route('lecturer.claims.submit', $claim))->assertRedirect(route('lecturer.dashboard'));

        $claim->refresh();
        $hours = $claim->total_hours;
        $amount = $claim->total_amount;
        $confirmed = $claim->sessions()->where('confirmed', true)->count();
        $this->assertTrue($this->sessionOn($claim, $inside)->confirmed);

        $this->period('Added after submission', $inside, $inside->copy()->addDays(10));

        $claim->refresh();
        $this->assertSame('submitted', $claim->status->value);
        $this->assertEquals($hours, $claim->total_hours);
        $this->assertEquals($amount, $claim->total_amount);
        $this->assertSame($confirmed, $claim->sessions()->where('confirmed', true)->count());
        $this->assertTrue($this->sessionOn($claim, $inside)->confirmed);
        $this->assertNull($this->sessionOn($claim, $inside)->override_reason);

        // Nothing is asked of a submitted claim, and it cannot be edited.
        $this->assertSame(0, app(ClaimSummaryBuilder::class)->build($claim)->sessionsNeedingReason);
        $this->tick($user, $claim, $this->sessionOn($claim, $inside), false)->assertForbidden();
    }

    public function test_a_claim_spanning_days_before_and_after_a_long_period(): void
    {
        [$start, $end] = $this->claimMonth();
        $first = $this->nthMonday($start, 1);
        $second = $this->nthMonday($start, 2);
        $third = $this->nthMonday($start, 3);
        $fourth = $this->nthMonday($start, 4);
        $this->period('Teaching ended (study week, exams)', $second->copy()->subDay(), $third->copy()->addDay());
        $user = $this->makeLecturer($start, $end);

        $html = $this->openBuilder($user, $start, $end)->getContent();

        $claim = Claim::sole();
        $this->assertTrue($this->sessionOn($claim, $first)->confirmed);
        $this->assertFalse($this->sessionOn($claim, $second)->confirmed);
        $this->assertFalse($this->sessionOn($claim, $third)->confirmed);
        $this->assertTrue($this->sessionOn($claim, $fourth)->confirmed);

        $this->assertStringContainsString('Non-teaching day: Teaching ended (study week, exams)', $html);

        // Only the sessions outside the period count.
        $outside = $claim->sessions()->whereIn('session_date', [$first->toDateString(), $fourth->toDateString()])->sum('hours');
        $this->assertEquals((float) $outside, (float) $claim->fresh()->sessions()->where('confirmed', true)->sum('hours')
            - (float) $claim->sessions()->where('confirmed', true)->whereNotIn('session_date', [$first->toDateString(), $fourth->toDateString()])->sum('hours'));
    }

    public function test_the_override_works_inside_a_long_period(): void
    {
        [$start, $end] = $this->claimMonth();
        $second = $this->nthMonday($start, 2);
        $third = $this->nthMonday($start, 3);
        $this->period('Teaching ended (study week, exams)', $second->copy()->subDay(), $third->copy()->addDay());
        $user = $this->makeLecturer($start, $end);
        $this->openBuilder($user, $start, $end)->assertOk();
        $claim = Claim::sole();

        $this->tick($user, $claim, $this->sessionOn($claim, $third), true, 'Supplementary class.')->assertOk();

        $session = $this->sessionOn($claim, $third);
        $this->assertTrue($session->confirmed);
        $this->assertSame('Teaching ended (study week, exams)', $session->override_period_name);
        $this->assertFalse($this->sessionOn($claim, $second)->confirmed);
    }
}
