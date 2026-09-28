<?php

namespace Tests\Feature\Lecturer;

use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\HourlyRate;
use App\Models\Semester;
use App\Models\TimetableLecturer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Phase M: a session falling on a public holiday must default to
 * unticked (not just informed-and-let-the-lecturer-decide), carry a
 * factual label, and the tick is still just a default — the lecturer can
 * override it either way, same as any other session.
 */
class PublicHolidaySessionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.timetable.base_url' => 'https://timetable.test/api/v1']);

        // PublicHolidayCalendar reads config('holidays.list') only until a
        // real public-holidays.json exists on the local disk, at which
        // point that file wins forever — including here. Without faking
        // storage, this suite would silently pick up whatever an admin has
        // actually saved on the machine running it instead of the holiday
        // each test configures below.
        Storage::fake('local');
    }

    /**
     * A month that's already fully over no matter when this suite runs —
     * ClaimSessionExpander clips any date later than today, so a claim for
     * "last calendar month" is never affected by that clipping and stays
     * stable forever. The fake timetable below has a single weekly Monday
     * session, so every week in this month contains exactly one occurrence.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    protected function claimMonth(): array
    {
        $start = Carbon::now()->subMonthNoOverflow()->startOfMonth();
        $end = $start->copy()->endOfMonth();

        return [$start, $end];
    }

    /**
     * The date of the nth Monday in the month starting at $monthStart —
     * used instead of a hardcoded date so the test's assumptions ("the
     * second Monday's week has nothing else in it") hold regardless of
     * which month claimMonth() resolves to.
     */
    protected function nthMonday(Carbon $monthStart, int $n): Carbon
    {
        $monday = $monthStart->copy()->startOfMonth();

        while ($monday->dayOfWeekIso !== Carbon::MONDAY) {
            $monday->addDay();
        }

        return $monday->addWeeks($n - 1);
    }

    protected function mondaysInMonth(Carbon $start, Carbon $end): int
    {
        $monday = $this->nthMonday($start, 1);
        $count = 0;

        while ($monday->lte($end)) {
            $count++;
            $monday->addWeek();
        }

        return $count;
    }

    protected function periodKey(Carbon $start, Carbon $end): string
    {
        return "monthly|{$start->toDateString()}|{$end->toDateString()}|{$start->format('F Y')}";
    }

    protected function seedLecturerWithMondaySessions(Carbon $start, Carbon $end): User
    {
        $user = User::factory()->create([
            'role' => UserRole::Lecturer,
            'timetable_username' => 'enkhoma',
            'qualification' => 'Bachelors',
        ]);

        $admin = User::factory()->admin()->create();
        HourlyRate::create([
            'qualification' => 'Bachelors',
            'rate_per_hour' => 8000,
            'effective_from' => $start->copy()->subYear()->toDateString(),
            'created_by' => $admin->id,
        ]);

        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [
                ['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3],
            ],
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

    public function test_a_session_on_a_public_holiday_renders_unticked_with_a_label(): void
    {
        [$start, $end] = $this->claimMonth();
        $holiday = $this->nthMonday($start, 2);

        config(['holidays.list' => [
            ['id' => 1, 'name' => 'Test Holiday', 'date' => $holiday->toDateString()],
        ]]);

        $user = $this->seedLecturerWithMondaySessions($start, $end);

        $response = $this->actingAs($user)->get(route('lecturer.claims.sessions', ['period' => $this->periodKey($start, $end)]));

        $response->assertOk();
        $response->assertSee('Public holiday: Test Holiday', false);

        // The holiday checkbox is unticked...
        $response->assertDontSee('data-session-date="'.$holiday->toDateString().'" checked', false);
        // ...while an ordinary date in the same claim stays ticked.
        $response->assertSee('data-session-date="'.$this->nthMonday($start, 1)->toDateString().'" checked', false);
    }

    public function test_a_session_on_an_ordinary_date_renders_ticked_as_before(): void
    {
        config(['holidays.list' => []]);

        [$start, $end] = $this->claimMonth();
        $user = $this->seedLecturerWithMondaySessions($start, $end);

        $response = $this->actingAs($user)->get(route('lecturer.claims.sessions', ['period' => $this->periodKey($start, $end)]));

        $response->assertOk();
        $response->assertDontSee('Public holiday:', false);
        $response->assertSee('data-session-date="'.$this->nthMonday($start, 1)->toDateString().'" checked', false);
        $response->assertSee('data-session-date="'.$this->nthMonday($start, 2)->toDateString().'" checked', false);
    }

    public function test_the_week_subtotal_excludes_the_unticked_holiday_session(): void
    {
        [$start, $end] = $this->claimMonth();
        $holiday = $this->nthMonday($start, 2);

        config(['holidays.list' => [
            ['id' => 1, 'name' => 'Test Holiday', 'date' => $holiday->toDateString()],
        ]]);

        $user = $this->seedLecturerWithMondaySessions($start, $end);

        $response = $this->actingAs($user)->get(route('lecturer.claims.sessions', ['period' => $this->periodKey($start, $end)]));

        $response->assertOk();
        // The week containing only the holiday has no other session, so
        // with that lone session defaulted off, its subtotal reads 0.
        $response->assertSee('<span class="week-subtotal">0</span> hrs confirmed', false);

        $totalSessions = $this->mondaysInMonth($start, $end);

        $claim = Claim::sole();
        $this->assertSame($totalSessions - 1, $claim->sessions()->where('confirmed', true)->count());
        $this->assertSame(1, $claim->sessions()->where('confirmed', false)->count());

        $expectedHours = (float) $claim->sessions()->where('confirmed', true)->sum('hours');
        $this->assertEquals($expectedHours, (float) $claim->fresh()->total_hours);
    }

    public function test_a_lecturer_can_still_tick_a_holiday_session_and_have_it_count(): void
    {
        [$start, $end] = $this->claimMonth();
        $holiday = $this->nthMonday($start, 2);

        config(['holidays.list' => [
            ['id' => 1, 'name' => 'Test Holiday', 'date' => $holiday->toDateString()],
        ]]);

        $user = $this->seedLecturerWithMondaySessions($start, $end);

        $this->actingAs($user)->get(route('lecturer.claims.sessions', ['period' => $this->periodKey($start, $end)]))->assertOk();

        $claim = Claim::sole();
        $holidaySession = $claim->sessions()->whereDate('session_date', $holiday->toDateString())->sole();
        $this->assertFalse($holidaySession->confirmed);

        $response = $this->actingAs($user)->postJson(route('lecturer.claims.autosave', $claim), [
            'sessions' => [
                ['id' => $holidaySession->id, 'confirmed' => true, 'note' => 'Rescheduled — actually taught this day.'],
            ],
        ]);

        $response->assertOk();

        $holidaySession->refresh();
        $this->assertTrue($holidaySession->confirmed);

        $expectedHours = (float) $claim->sessions()->where('confirmed', true)->sum('hours');
        $this->assertEquals($expectedHours, (float) $claim->fresh()->total_hours);
        // Every session in the month now counts, not just the non-holiday ones.
        $this->assertSame($this->mondaysInMonth($start, $end), $claim->sessions()->where('confirmed', true)->count());
    }
}
