<?php

namespace Tests\Feature;

use App\Exceptions\TimetableRefreshFailedException;
use App\Models\Semester;
use App\Models\TimetableLecturer;
use App\Services\TimetableApiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TimetableApiClientTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.timetable.base_url' => 'https://timetable.test/api/v1']);
    }

    public static function durationCases(): array
    {
        return [
            '1h50m rounds up to 2.0' => ['07:30 - 09:20', 2.0],
            '50m rounds up to 1.0' => ['10:00 - 10:50', 1.0],
            'exact 2h with no surrounding spaces' => ['09:00-11:00', 2.0],
            'exact 1h' => ['08:00 - 09:00', 1.0],
            'null input defaults to 1.0' => [null, 1.0],
            'empty string defaults to 1.0' => ['', 1.0],
            'missing dash defaults to 1.0' => ['07:30', 1.0],
            'garbage defaults to 1.0' => ['TBA', 1.0],
            'end before start defaults to 1.0' => ['10:00 - 09:00', 1.0],
        ];
    }

    #[DataProvider('durationCases')]
    public function test_parse_duration(?string $input, float $expected): void
    {
        $client = new TimetableApiClient;

        $this->assertSame($expected, $client->parseDuration($input));
    }

    public function test_get_lecturer_sessions_keeps_combined_classes_separate_but_dedupes_exact_duplicates(): void
    {
        // BCS2 and BCS2B are two DIFFERENT classes combined into the same physical
        // session (same day/time/room/module) — each is claimable separately per
        // Form R.2704, so class_code must NOT be dropped from the dedup key.
        TimetableLecturer::create([
            'username' => 'enkhoma',
            'teacher_name' => 'Enock Nkhoma',
            'modules' => [
                ['module_code' => 'CS101', 'class_code' => 'BCS2', 'semester_id' => 10],
                ['module_code' => 'CS101', 'class_code' => 'BCS2B', 'semester_id' => 10],
                ['module_code' => 'IS201', 'class_code' => 'BIS4', 'semester_id' => 20],
            ],
        ]);

        Semester::create(['external_id' => 10, 'name' => 'Semester , 2025/2026', 'start_date' => '2025-09-01', 'end_date' => '2026-01-15']);
        Semester::create(['external_id' => 20, 'name' => 'Semester , 2025/2026', 'start_date' => '2025-09-01', 'end_date' => '2026-01-15']);

        Http::fake([
            'https://timetable.test/api/v1/class-timetable/BCS2/10' => Http::response([
                'data' => [
                    ['lecturer' => 'enkhoma', 'day' => 'Monday', 'time' => '07:30 - 09:20', 'module_code' => 'CS101', 'name' => 'Operating Systems', 'room' => 'LR1'],
                    ['lecturer' => 'enkhoma', 'day' => 'Wednesday', 'time' => '07:30 - 09:20', 'module_code' => 'CS101', 'name' => 'Operating Systems', 'room' => 'LR1'],
                    ['lecturer' => 'someone-else', 'day' => 'Monday', 'time' => '07:30 - 09:20', 'module_code' => 'CS101', 'name' => 'Operating Systems', 'room' => 'LR1'],
                ],
            ]),
            // Bare array — the client must handle both shapes. Combined class (BCS2B),
            // shares day/time/room/module with BCS2's Monday slot but a different class_code.
            'https://timetable.test/api/v1/class-timetable/BCS2B/10' => Http::response([
                ['lecturer' => 'enkhoma', 'day' => 'Monday', 'time' => '07:30 - 09:20', 'module_code' => 'CS101', 'name' => 'Operating Systems', 'room' => 'LR1'],
            ]),
            'https://timetable.test/api/v1/class-timetable/BIS4/20' => Http::response([
                'data' => [
                    ['lecturer' => 'enkhoma', 'day' => 'Tuesday', 'time' => '14:00 - 15:50', 'module_code' => 'IS201', 'name' => 'Information Systems', 'room' => 'LR2'],
                    ['lecturer' => 'enkhoma', 'day' => 'Thursday', 'time' => '14:00 - 15:50', 'module_code' => 'IS201', 'name' => 'Information Systems', 'room' => 'LR2'],
                ],
            ]),
        ]);

        $sessions = (new TimetableApiClient)->getLecturerSessions('enkhoma');

        // BCS2/Monday + BCS2B/Monday (separate, different class_code) + BCS2/Wednesday
        // + BIS4/Tuesday + BIS4/Thursday = 5, not 4.
        $this->assertCount(5, $sessions);
        $this->assertSame(10.0, $sessions->sum('hours'));
        $this->assertTrue($sessions->every(fn ($session) => $session['hours'] === 2.0));

        // Both combined classes on Monday survive as distinct, separately-claimable rows.
        $mondayClassCodes = $sessions
            ->filter(fn ($session) => $session['day'] === 'Monday')
            ->pluck('class_code')
            ->sort()
            ->values()
            ->all();
        $this->assertSame(['BCS2', 'BCS2B'], $mondayClassCodes);

        // No slot for "someone-else" should have leaked through.
        $this->assertTrue($sessions->pluck('module_code')->every(fn ($code) => in_array($code, ['CS101', 'IS201'], true)));

        // Semester labels resolved from the local semesters table, not the API —
        // and cleaned of the stray comma the API's malformed name carries.
        $this->assertTrue($sessions->every(fn ($session) => $session['semester_name'] === 'Semester 2025/2026'));
    }

    public function test_get_lecturer_sessions_returns_empty_collection_when_no_local_record_exists(): void
    {
        $sessions = (new TimetableApiClient)->getLecturerSessions('nobody');

        $this->assertTrue($sessions->isEmpty());
    }

    public function test_get_lecturer_sessions_caches_and_does_not_refetch_unless_fresh(): void
    {
        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [
                ['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3],
            ],
        ]);

        // A sequence, not two separate fake() calls: exercises the cache
        // deterministically rather than relying on fake() override semantics.
        // Item 1 is consumed by the first (cache-miss) fetch; item 2 must
        // only be consumed once $fresh = true forces a real re-fetch.
        Http::fake([
            'https://timetable.test/api/v1/class-timetable/BSE1/3' => Http::sequence()
                ->push([
                    'data' => [
                        ['lecturer' => 'enkhoma', 'day' => 'Monday', 'time' => '07:30 - 09:20', 'module_code' => 'CS101', 'name' => 'Intro to SE', 'room' => 'NT-4'],
                    ],
                ])
                ->push('down', 500),
        ]);

        $client = new TimetableApiClient;
        $first = $client->getLecturerSessions('enkhoma');
        $this->assertCount(1, $first);

        // Second call without $fresh must not hit the wire again — if it did,
        // it would consume the queued 500 and this would throw.
        $second = $client->getLecturerSessions('enkhoma');
        $this->assertCount(1, $second);

        // $fresh = true must bypass the cache and hit the wire, consuming the queued failure.
        $this->expectException(TimetableRefreshFailedException::class);
        $client->getLecturerSessions('enkhoma', fresh: true);
    }

    public function test_get_lecturer_sessions_throws_when_every_class_timetable_request_fails(): void
    {
        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [
                ['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3],
            ],
        ]);

        Http::fake([
            'https://timetable.test/api/v1/class-timetable/BSE1/3' => Http::response('down', 500),
        ]);

        $this->expectException(TimetableRefreshFailedException::class);

        (new TimetableApiClient)->getLecturerSessions('enkhoma');
    }

    public function test_reference_endpoints_return_empty_collection_on_failure_instead_of_throwing(): void
    {
        Http::fake([
            'https://timetable.test/api/v1/schools' => Http::response('Service Unavailable', 503),
        ]);

        $schools = (new TimetableApiClient)->schools();

        $this->assertTrue($schools->isEmpty());
    }

    public function test_untrimmed_class_code_from_the_api_does_not_break_the_pooled_request(): void
    {
        TimetableLecturer::create([
            'username' => 'enkhoma',
            // A trailing space here must not change the URL the client requests.
            'modules' => [
                ['module_code' => 'CS101', 'class_code' => ' BSE1 ', 'semester_id' => 3],
            ],
        ]);

        Http::fake([
            'https://timetable.test/api/v1/class-timetable/BSE1/3' => Http::response([
                'data' => [
                    ['lecturer' => 'enkhoma', 'day' => 'Monday', 'time' => '07:30 - 09:20', 'module_code' => 'CS101', 'name' => 'Intro to SE', 'room' => 'NT-4'],
                ],
            ]),
        ]);

        $sessions = (new TimetableApiClient)->getLecturerSessions('enkhoma');

        $this->assertCount(1, $sessions);
        $this->assertSame('BSE1', $sessions->first()['class_code']);
    }

    public function test_same_physical_session_tagged_under_multiple_semesters_is_deduplicated(): void
    {
        // MUBAS runs double intake: two semesters run concurrently with identical
        // date ranges, so the timetable API tags the SAME physical class under
        // both semester_ids (plus, sometimes, a stale third record). Same day/
        // time/room/class_code/module_code, different semester_id, must collapse
        // to ONE session — keying on semester_id (the old behaviour) let these
        // survive as separate rows and inflated hours.
        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [
                ['module_code' => 'CIS-ISE-111', 'class_code' => 'BSE1', 'semester_id' => 1],
                ['module_code' => 'CIS-ISE-111', 'class_code' => 'BSE1', 'semester_id' => 3],
            ],
        ]);

        Http::fake([
            'https://timetable.test/api/v1/class-timetable/BSE1/1' => Http::response([
                'data' => [
                    ['lecturer' => 'enkhoma', 'day' => 'Monday', 'time' => '07:30 - 09:20', 'module_code' => 'CIS-ISE-111', 'name' => 'Intro to SE', 'room' => 'NT-4'],
                ],
            ]),
            'https://timetable.test/api/v1/class-timetable/BSE1/3' => Http::response([
                'data' => [
                    ['lecturer' => 'enkhoma', 'day' => 'Monday', 'time' => '07:30 - 09:20', 'module_code' => 'CIS-ISE-111', 'name' => 'Intro to SE', 'room' => 'NT-4'],
                ],
            ]),
        ]);

        $sessions = (new TimetableApiClient)->getLecturerSessions('enkhoma');

        $this->assertCount(1, $sessions);
        $this->assertSame(2.0, $sessions->first()['hours']);
        // Whichever semester_id was encountered first wins for display — either is valid.
        $this->assertContains($sessions->first()['semester_id'], [1, 3]);
    }

    // Cache lifetime by semester age

    protected function semesterRow(int $id, string $start, string $end): Semester
    {
        return Semester::create(['external_id' => $id, 'name' => "Semester {$id}", 'start_date' => $start, 'end_date' => $end, 'status' => 'active']);
    }

    protected function ttl(\Illuminate\Support\Collection $semesters): int
    {
        return (new \App\Services\TimetableFreshnessPolicy)->cacheTtlMinutesFor($semesters);
    }

    public function test_the_cache_ttl_is_1440_then_10080_then_43200_as_the_semester_ages(): void
    {
        $semester = $this->semesterRow(3, '2026-02-02', '2026-06-26');
        $at = fn (string $date) => \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse($date, 'Africa/Blantyre'));

        $at('2026-02-02 08:00');
        $this->assertSame(1440, $this->ttl(collect([$semester])));
        $at('2026-02-22 23:00');
        $this->assertSame(1440, $this->ttl(collect([$semester])), 'day 20 is still settling');
        $at('2026-02-23 08:00');
        $this->assertSame(10080, $this->ttl(collect([$semester])), 'day 21 onward is running');
        $at('2026-06-26 23:00');
        $this->assertSame(10080, $this->ttl(collect([$semester])), 'the end date itself is still running');
        $at('2026-06-27 08:00');
        $this->assertSame(43200, $this->ttl(collect([$semester])));

        \Illuminate\Support\Carbon::setTestNow();
    }

    public function test_the_values_and_the_threshold_come_from_config(): void
    {
        config(['timetable.cache_ttl_minutes' => ['settling' => 1, 'running' => 2, 'ended' => 3], 'timetable.settling_days' => 5]);
        $semester = $this->semesterRow(3, '2026-02-02', '2026-06-26');

        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-02-06 08:00', 'Africa/Blantyre'));
        $this->assertSame(1, $this->ttl(collect([$semester])));
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-02-07 08:00', 'Africa/Blantyre'));
        $this->assertSame(2, $this->ttl(collect([$semester])));
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-07-01 08:00', 'Africa/Blantyre'));
        $this->assertSame(3, $this->ttl(collect([$semester])));

        \Illuminate\Support\Carbon::setTestNow();
    }

    public function test_two_concurrent_semesters_use_the_shortest_ttl(): void
    {
        $old = $this->semesterRow(3, '2026-02-02', '2026-06-26');
        $new = $this->semesterRow(4, '2026-06-22', '2026-10-30');

        // The first has ended, the second started 5 days ago.
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-06-27 08:00', 'Africa/Blantyre'));
        $this->assertSame(1440, $this->ttl(collect([$old, $new])));
        // Once the second is past settling too, the shortest of running and ended applies.
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-08-01 08:00', 'Africa/Blantyre'));
        $this->assertSame(10080, $this->ttl(collect([$old, $new])));

        \Illuminate\Support\Carbon::setTestNow();
    }

    public function test_a_cached_result_really_expires_at_the_stage_ttl_and_a_refresh_bypasses_it(): void
    {
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-07-15 08:00', 'Africa/Blantyre'));
        $this->semesterRow(3, '2026-02-02', '2026-06-26');
        TimetableLecturer::create(['username' => 'enkhoma', 'modules' => [['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3]]]);

        $slot = fn (string $room) => ['data' => [['lecturer' => 'enkhoma', 'day' => 'Monday', 'time' => '07:30 - 09:20', 'module_code' => 'CS101', 'name' => 'Intro', 'room' => $room]]];
        Http::fake(['https://timetable.test/api/v1/class-timetable/BSE1/3' => Http::sequence()->push($slot('A'))->push($slot('B'))->push($slot('C'))]);

        $client = new TimetableApiClient;
        $this->assertSame('A', $client->getLecturerSessions('enkhoma')->first()['room']);

        // Ended semester: still served from the cache after a month...
        \Illuminate\Support\Carbon::setTestNow(now()->addMinutes(43199));
        $this->assertSame('A', $client->getLecturerSessions('enkhoma')->first()['room']);

        // ...and a manual refresh ignores the fresh cache and rewrites it.
        $this->assertSame('B', $client->getLecturerSessions('enkhoma', fresh: true)->first()['room']);
        $this->assertSame('B', $client->getLecturerSessions('enkhoma')->first()['room']);

        // Past the TTL the next ordinary read fetches again.
        \Illuminate\Support\Carbon::setTestNow(now()->addMinutes(43201));
        $this->assertSame('C', $client->getLecturerSessions('enkhoma')->first()['room']);

        \Illuminate\Support\Carbon::setTestNow();
    }

    public function test_the_last_known_copy_and_the_outage_fallback_work_as_before(): void
    {
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-03-10 08:00', 'Africa/Blantyre'));
        $this->semesterRow(3, '2026-02-02', '2026-06-26');
        TimetableLecturer::create(['username' => 'enkhoma', 'modules' => [['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3]]]);

        Http::fake(['https://timetable.test/api/v1/class-timetable/BSE1/3' => Http::sequence()
            ->push(['data' => [['lecturer' => 'enkhoma', 'day' => 'Monday', 'time' => '07:30 - 09:20', 'module_code' => 'CS101', 'name' => 'Intro', 'room' => 'A']]])
            ->push('down', 500)]);

        $client = new TimetableApiClient;
        $client->getLecturerSessions('enkhoma', fresh: true);

        // The working cache lapses, then the timetable is down.
        \Illuminate\Support\Carbon::setTestNow(now()->addMinutes(1441));

        try {
            $client->getLecturerSessions('enkhoma', fresh: true);
            $this->fail('An outage must still throw.');
        } catch (TimetableRefreshFailedException) {
        }

        $lastKnown = $client->lastKnownSessions('enkhoma');
        $this->assertNotNull($lastKnown);
        $this->assertSame('A', $lastKnown['sessions']->first()['room']);

        \Illuminate\Support\Carbon::setTestNow();
    }
}
