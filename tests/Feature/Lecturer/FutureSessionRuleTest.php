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
 * A lecturer can only claim timetable sessions dated up to and including
 * today (Africa/Blantyre). A later session never appears in the builder,
 * is never saved as claimed, and is never submitted.
 *
 * "Today" in these tests is Monday 16 Nov 2026.
 */
class FutureSessionRuleTest extends TestCase
{
    use RefreshDatabase;

    protected const NOVEMBER = 'monthly|2026-11-01|2026-11-30|November 2026';

    protected User $lecturer;

    protected Claim $claim;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.timetable.base_url' => 'https://timetable.test/api/v1']);
        Carbon::setTestNow('2026-11-16 09:00:00');

        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3]],
        ]);
        Semester::create(['external_id' => 3, 'name' => 'Semester 1', 'start_date' => '2026-08-03', 'end_date' => '2026-12-18', 'status' => 'active']);

        // A class every day of the week, so any uncapped future day would show.
        $slots = collect(['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'])
            ->map(fn ($day) => ['lecturer' => 'enkhoma', 'day' => $day, 'time' => '07:30 - 09:20', 'module_code' => 'CS101', 'name' => 'Intro to SE', 'room' => 'NT-4'])
            ->all();

        Http::fake(['https://timetable.test/api/v1/class-timetable/BSE1/3' => Http::response(['data' => $slots])]);

        HourlyRate::create([
            'qualification' => 'Bachelors',
            'rate_per_hour' => 8000,
            'effective_from' => '2025-01-01',
            'created_by' => User::factory()->admin()->create()->id,
        ]);

        $this->lecturer = User::factory()->create([
            'role' => UserRole::Lecturer,
            'timetable_username' => 'enkhoma',
            'qualification' => 'Bachelors',
            'bank_name' => 'National Bank of Malawi',
            'bank_branch' => 'Chichiri',
            'account_number' => '1234567890',
            'account_holder_name' => 'Enock Nkhoma',
        ]);

        $this->claim = Claim::create([
            'lecturer_id' => $this->lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
            'period_label' => 'November 2026',
            'status' => 'draft',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function expand(string $start, string $end)
    {
        return app(ClaimSessionExpander::class)->expand('enkhoma', Carbon::parse($start)->startOfDay(), Carbon::parse($end)->endOfDay());
    }

    protected function row(string $date, bool $confirmed = true): void
    {
        $this->claim->sessions()->create([
            'source' => 'timetable', 'activity_type' => 'teaching', 'session_date' => $date, 'day' => Carbon::parse($date)->format('l'),
            'time' => '07:30 - 09:20', 'module_code' => 'CS101', 'class_code' => 'BSE1', 'hours' => 2,
            'semester_id' => 3, 'confirmed' => $confirmed,
        ]);
    }

    protected function consultation(): void
    {
        $this->claim->sessions()->create([
            'source' => 'manual', 'activity_type' => 'consultation', 'hours' => 1,
            'description' => 'Consulting', 'confirmed' => true,
        ]);
    }

    // The expander

    public function test_the_expander_includes_today_and_stops_there_for_the_current_month(): void
    {
        $dates = $this->expand('2026-11-01', '2026-11-30')->map(fn ($o) => $o['session_date']->toDateString());

        $this->assertTrue($dates->contains('2026-11-16'), 'today is claimable');
        $this->assertSame('2026-11-16', $dates->max());
        $this->assertFalse($dates->contains('2026-11-17'), 'tomorrow is not');
    }

    public function test_the_expander_stops_at_today_for_the_current_semester(): void
    {
        $dates = $this->expand('2026-08-03', '2026-12-18')->map(fn ($o) => $o['session_date']->toDateString());

        $this->assertSame('2026-11-16', $dates->max());
        $this->assertTrue($dates->contains('2026-08-03'));
    }

    public function test_today_is_the_date_in_blantyre_not_utc(): void
    {
        // 23:30 UTC on the 16th is 01:30 on the 17th in Blantyre.
        Carbon::setTestNow('2026-11-16 23:30:00');

        $dates = $this->expand('2026-11-01', '2026-11-30')->map(fn ($o) => $o['session_date']->toDateString());

        $this->assertTrue($dates->contains('2026-11-17'));
        $this->assertFalse($dates->contains('2026-11-18'));
    }

    // Autosave

    public function test_a_crafted_request_cannot_tick_a_future_session(): void
    {
        $this->row('2026-11-17', confirmed: false);
        $future = $this->claim->sessions()->sole();

        $this->actingAs($this->lecturer)->postJson(route('lecturer.claims.autosave', $this->claim), [
            'sessions' => [['id' => $future->id, 'confirmed' => true, 'note' => null]],
        ])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'has not happened yet'));

        $this->assertFalse($future->fresh()->confirmed);
    }

    public function test_ticking_today_and_unticking_a_future_session_are_allowed(): void
    {
        $this->row('2026-11-16', confirmed: false);
        $this->row('2026-11-17', confirmed: true);
        [$today, $tomorrow] = [$this->claim->sessions()->orderBy('session_date')->first(), $this->claim->sessions()->orderByDesc('session_date')->first()];

        $this->actingAs($this->lecturer)->postJson(route('lecturer.claims.autosave', $this->claim), [
            'sessions' => [
                ['id' => $today->id, 'confirmed' => true, 'note' => null],
                ['id' => $tomorrow->id, 'confirmed' => false, 'note' => null],
            ],
        ])->assertOk();

        $this->assertTrue($today->fresh()->confirmed);
        $this->assertFalse($tomorrow->fresh()->confirmed);
    }

    // Submit

    public function test_a_future_session_that_is_ticked_is_refused_at_submit(): void
    {
        $this->row('2026-11-16');
        $this->row('2026-11-17');

        $this->actingAs($this->lecturer)->post(route('lecturer.claims.submit', $this->claim))
            ->assertRedirect(route('lecturer.claims.sessions', ['period' => $this->claim->periodKey()]))
            ->assertSessionHas('timetable_notice', fn ($m) => str_contains($m, 'dated after today'));

        $this->assertSame('draft', $this->claim->fresh()->status->value);
        $this->assertNull($this->claim->fresh()->reference);
    }

    public function test_a_claim_with_sessions_up_to_today_submits(): void
    {
        $this->row('2026-11-09');
        $this->row('2026-11-16');
        $this->row('2026-11-17', confirmed: false);

        $this->actingAs($this->lecturer)->post(route('lecturer.claims.submit', $this->claim))
            ->assertRedirect(route('lecturer.dashboard'));

        $claim = $this->claim->fresh();
        $this->assertSame('submitted', $claim->status->value);
        // Two claimed sessions of 2 hours: the unticked future one is not paid.
        $this->assertSame('4.00', $claim->total_hours);
    }

    // Resuming an old draft

    public function test_resuming_an_old_draft_drops_future_sessions_and_never_shows_them(): void
    {
        $this->row('2026-11-09');
        $this->row('2026-11-23'); // a stored future row, e.g. from an older version
        $this->consultation();

        $this->actingAs($this->lecturer)
            ->get(route('lecturer.claims.sessions', ['period' => self::NOVEMBER]))
            ->assertOk()
            ->assertDontSee('23 Nov');

        $this->assertSame(0, $this->claim->sessions()->where('source', 'timetable')->whereDate('session_date', '>', '2026-11-16')->count());
        $this->assertTrue($this->claim->sessions()->whereDate('session_date', '2026-11-09')->exists());
    }
}
