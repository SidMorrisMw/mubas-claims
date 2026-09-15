<?php

namespace Tests\Feature\Lecturer;

use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\HourlyRate;
use App\Models\Semester;
use App\Models\TimetableLecturer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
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
    }

    /**
     * September 2025's Mondays are 1, 8, 15, 22 and 29 — one session per
     * week, so the week containing only 8 Sept has nothing else in it.
     */
    protected function seedLecturerWithMondaySessions(): User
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
            'effective_from' => '2025-01-01',
            'created_by' => $admin->id,
        ]);

        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [
                ['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3],
            ],
        ]);

        Semester::create(['external_id' => 3, 'name' => 'Semester 1', 'start_date' => '2025-08-01', 'end_date' => '2025-12-15', 'status' => 'active']);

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
        config(['holidays.list' => [
            ['id' => 1, 'name' => 'Test Holiday', 'date' => '2025-09-08'],
        ]]);

        $user = $this->seedLecturerWithMondaySessions();

        $period = 'monthly|2025-09-01|2025-09-30|September 2025';
        $response = $this->actingAs($user)->get(route('lecturer.claims.sessions', ['period' => $period]));

        $response->assertOk();
        $response->assertSee('Public holiday: Test Holiday', false);

        // The 8 Sept checkbox is unticked...
        $response->assertDontSee('data-session-date="2025-09-08" checked', false);
        // ...while an ordinary date in the same claim stays ticked.
        $response->assertSee('data-session-date="2025-09-01" checked', false);
    }

    public function test_a_session_on_an_ordinary_date_renders_ticked_as_before(): void
    {
        config(['holidays.list' => []]);

        $user = $this->seedLecturerWithMondaySessions();

        $period = 'monthly|2025-09-01|2025-09-30|September 2025';
        $response = $this->actingAs($user)->get(route('lecturer.claims.sessions', ['period' => $period]));

        $response->assertOk();
        $response->assertDontSee('Public holiday:', false);
        $response->assertSee('data-session-date="2025-09-01" checked', false);
        $response->assertSee('data-session-date="2025-09-08" checked', false);
    }

    public function test_the_week_subtotal_excludes_the_unticked_holiday_session(): void
    {
        config(['holidays.list' => [
            ['id' => 1, 'name' => 'Test Holiday', 'date' => '2025-09-08'],
        ]]);

        $user = $this->seedLecturerWithMondaySessions();

        $period = 'monthly|2025-09-01|2025-09-30|September 2025';
        $response = $this->actingAs($user)->get(route('lecturer.claims.sessions', ['period' => $period]));

        $response->assertOk();
        // The week containing only 8 Sept has no other session, so with
        // that lone session defaulted off, its subtotal reads 0.
        $response->assertSee('<span class="week-subtotal">0</span> hrs confirmed', false);

        $claim = Claim::sole();
        $this->assertSame(4, $claim->sessions()->where('confirmed', true)->count());
        $this->assertSame(1, $claim->sessions()->where('confirmed', false)->count());

        $expectedHours = (float) $claim->sessions()->where('confirmed', true)->sum('hours');
        $this->assertEquals($expectedHours, (float) $claim->fresh()->total_hours);
    }

    public function test_a_lecturer_can_still_tick_a_holiday_session_and_have_it_count(): void
    {
        config(['holidays.list' => [
            ['id' => 1, 'name' => 'Test Holiday', 'date' => '2025-09-08'],
        ]]);

        $user = $this->seedLecturerWithMondaySessions();

        $period = 'monthly|2025-09-01|2025-09-30|September 2025';
        $this->actingAs($user)->get(route('lecturer.claims.sessions', ['period' => $period]))->assertOk();

        $claim = Claim::sole();
        $holidaySession = $claim->sessions()->whereDate('session_date', '2025-09-08')->sole();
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
        // All 5 sessions now count, not 4.
        $this->assertSame(5, $claim->sessions()->where('confirmed', true)->count());
    }
}
