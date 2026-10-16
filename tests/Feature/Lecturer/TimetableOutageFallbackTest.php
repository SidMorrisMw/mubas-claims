<?php

namespace Tests\Feature\Lecturer;

use App\Enums\UserRole;
use App\Exceptions\TimetableRefreshFailedException;
use App\Models\HourlyRate;
use App\Models\Semester;
use App\Models\TimetableLecturer;
use App\Models\User;
use App\Services\TimetableApiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * When the timetable service is down (cURL error 7), starting a claim falls
 * back to the lecturer's last known sessions and says so.
 */
class TimetableOutageFallbackTest extends TestCase
{
    use RefreshDatabase;

    protected const NOVEMBER = 'monthly|2026-11-01|2026-11-30|November 2026';

    protected const URL = 'https://timetable.test/api/v1/class-timetable/BSE1/3';

    protected User $lecturer;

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
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function serviceUp(): void
    {
        Http::fake([self::URL => Http::response(['data' => [
            ['lecturer' => 'enkhoma', 'day' => 'Monday', 'time' => '07:30 - 09:20', 'module_code' => 'CS101', 'name' => 'Intro to SE', 'room' => 'NT-4'],
        ]])]);
    }

    protected function serviceDown(): void
    {
        Http::fake([self::URL => fn () => throw new ConnectionException('cURL error 7: Failed to connect to timetable.test port 443: Connection refused')]);
    }

    protected function openBuilder()
    {
        return $this->actingAs($this->lecturer)->get(route('lecturer.claims.sessions', ['period' => self::NOVEMBER]));
    }

    public function test_outage_uses_last_known_sessions_and_shows_the_banner(): void
    {
        $this->serviceUp();
        (new TimetableApiClient)->getLecturerSessions('enkhoma', fresh: true);

        // Well past the 24 hour working cache, then the service goes down.
        Carbon::setTestNow('2026-11-18 14:30:00');
        Cache::forget('timetable:sessions:enkhoma');
        $this->serviceDown();

        $response = $this->openBuilder();

        $response->assertOk();
        $response->assertSee('Timetable service unavailable. Showing sessions last synced on 16 Nov 2026, 09:00.', false);
        $response->assertDontSee("We couldn't reach the timetable system", false);
        $response->assertSee('Intro to SE');
    }

    public function test_outage_without_stored_copy_uses_the_old_sessions_cache_entry(): void
    {
        $this->serviceUp();
        (new TimetableApiClient)->getLecturerSessions('enkhoma', fresh: true);

        // Simulate a lecturer who synced before the stored copy existed:
        // only the old 24 hour entry is left, with no sync time.
        Cache::forget('timetable:sessions:enkhoma:last_known');
        Cache::forget('timetable:sessions:enkhoma:meta');
        $this->serviceDown();

        $response = $this->openBuilder();

        $response->assertOk();
        $response->assertSee('Timetable service unavailable. Showing the last synced sessions.', false);
        $response->assertDontSee('last synced on');
        $response->assertSee('Intro to SE');
        $this->assertFalse(Cache::has('timetable:sessions:enkhoma:last_known'));
    }

    public function test_outage_with_no_stored_copy_behaves_as_before(): void
    {
        $this->serviceDown();

        $response = $this->openBuilder();

        $response->assertOk();
        $response->assertDontSee('Timetable service unavailable');
        $response->assertSee("We couldn't reach the timetable system", false);

        $this->expectException(TimetableRefreshFailedException::class);
        (new TimetableApiClient)->getLecturerSessions('enkhoma', fresh: true);
    }

    public function test_failed_refresh_does_not_wipe_or_change_the_stored_copy(): void
    {
        $this->serviceUp();
        $client = new TimetableApiClient;
        $client->getLecturerSessions('enkhoma', fresh: true);
        $before = $client->lastKnownSessions('enkhoma');

        $this->assertNotNull($before);
        $this->assertCount(1, $before['sessions']);

        Carbon::setTestNow('2026-11-17 10:00:00');
        $this->serviceDown();

        try {
            $client->getLecturerSessions('enkhoma', fresh: true);
            $this->fail('Expected the refresh to fail.');
        } catch (TimetableRefreshFailedException) {
        }

        $after = $client->lastKnownSessions('enkhoma');

        $this->assertNotNull($after);
        $this->assertEquals($before['sessions']->all(), $after['sessions']->all());
        $this->assertTrue($before['synced_at']->equalTo($after['synced_at']));
    }
}
