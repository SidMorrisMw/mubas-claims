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

    public function test_get_lecturer_sessions_dedupes_combined_classes_but_keeps_semesters_distinct(): void
    {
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
            // Bare array — the client must handle both shapes. Same combined class (BCS2B),
            // shares room/day/time with BCS2's Monday slot.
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

        $this->assertCount(4, $sessions);
        $this->assertSame(8.0, $sessions->sum('hours'));
        $this->assertSame(2, $sessions->pluck('semester_id')->unique()->count());
        $this->assertTrue($sessions->every(fn ($session) => $session['hours'] === 2.0));

        // The BCS2/BCS2B Monday collision (combined class) must collapse to one session.
        $mondaysInSemesterTen = $sessions->filter(
            fn ($session) => $session['day'] === 'Monday' && $session['semester_id'] === 10
        );
        $this->assertCount(1, $mondaysInSemesterTen);

        // No slot for "someone-else" should have leaked through.
        $this->assertTrue($sessions->pluck('module_code')->every(fn ($code) => in_array($code, ['CS101', 'IS201'], true)));

        // Semester names resolved from the local semesters table, not the API.
        $this->assertTrue($sessions->every(fn ($session) => $session['semester_name'] === 'Semester , 2025/2026'));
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

    public function test_same_module_taught_in_two_concurrent_semesters_never_merges(): void
    {
        // Same module, same day/time/room, but two genuinely different semesters —
        // this must stay two sessions, not collapse into one.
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

        $this->assertCount(2, $sessions);
        $this->assertSame([1, 3], $sessions->pluck('semester_id')->sort()->values()->all());
    }
}
