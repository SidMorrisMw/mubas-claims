<?php

namespace Tests\Feature;

use App\Models\Semester;
use App\Models\TimetableLecturer;
use App\Services\ClaimSessionExpander;
use App\Services\TimetableApiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SemesterDateTimezoneTest extends TestCase
{
    use RefreshDatabase;

    private const START = '2026-08-02T22:00:00.000000Z'; // 3 Aug in Blantyre

    private const END = '2026-10-29T22:00:00.000000Z'; // 30 Oct in Blantyre

    private string $originalTimezone;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalTimezone = date_default_timezone_get();
        config(['services.timetable.base_url' => 'https://timetable.test/api/v1']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        date_default_timezone_set($this->originalTimezone);

        parent::tearDown();
    }

    /** @return array<string, array{0: string}> */
    public static function timezones(): array
    {
        return ['UTC' => ['UTC'], 'Africa/Blantyre' => ['Africa/Blantyre']];
    }

    protected function useTimezone(string $timezone): void
    {
        date_default_timezone_set($timezone);
        config(['app.timezone' => $timezone]);
        Carbon::setTestNow(Carbon::parse('2026-11-05 10:00:00', $timezone));
    }

    /**
     * @param  list<array{module: string, class: string, day: string, semester: int}>  $slots
     * @param  list<int>  $semesterIds
     * @return list<string> "MODULE|YYYY-MM-DD" for every occurrence
     */
    protected function expand(array $slots, string $from, string $to, array $semesterIds = [3]): array
    {
        foreach ($semesterIds as $id) {
            Semester::create([
                'external_id' => $id,
                'name' => "Semester {$id}, 2026/2027",
                'start_date' => self::START,
                'end_date' => self::END,
                'status' => 'active',
            ]);
        }

        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => array_map(fn ($s) => [
                'module_code' => $s['module'], 'class_code' => $s['class'], 'semester_id' => $s['semester'],
            ], $slots),
        ]);

        $fakes = [];
        foreach ($slots as $s) {
            $fakes["https://timetable.test/api/v1/class-timetable/{$s['class']}/{$s['semester']}"] = Http::response([
                'data' => [[
                    'lecturer' => 'enkhoma', 'day' => $s['day'], 'time' => '07:30 - 09:20',
                    'module_code' => $s['module'], 'name' => $s['module'], 'room' => 'R1',
                ]],
            ]);
        }
        Http::fake($fakes);

        return (new ClaimSessionExpander(app(TimetableApiClient::class)))
            ->expand('enkhoma', Carbon::parse($from), Carbon::parse($to))
            ->map(fn ($o) => $o['module_code'].'|'.$o['session_date']->toDateString())
            ->all();
    }

    #[DataProvider('timezones')]
    public function test_a_session_on_the_real_last_teaching_day_is_included_and_the_day_after_is_not(string $timezone): void
    {
        $this->useTimezone($timezone);

        $result = $this->expand([
            ['module' => 'FRI', 'class' => 'C1', 'day' => 'Friday', 'semester' => 3],
            ['module' => 'SAT', 'class' => 'C2', 'day' => 'Saturday', 'semester' => 3],
        ], '2026-10-26', '2026-10-31');

        $this->assertContains('FRI|2026-10-30', $result);
        $this->assertNotContains('SAT|2026-10-31', $result);
    }

    #[DataProvider('timezones')]
    public function test_the_start_date_resolves_to_3_august(string $timezone): void
    {
        $this->useTimezone($timezone);

        $result = $this->expand([
            ['module' => 'MON', 'class' => 'C1', 'day' => 'Monday', 'semester' => 3],
            ['module' => 'SUN', 'class' => 'C2', 'day' => 'Sunday', 'semester' => 3],
        ], '2026-08-01', '2026-08-09');

        $this->assertContains('MON|2026-08-03', $result);
        // Sunday 2 Aug is the day before the semester starts.
        $this->assertNotContains('SUN|2026-08-02', $result);
        $this->assertContains('SUN|2026-08-09', $result);
    }

    #[DataProvider('timezones')]
    public function test_two_concurrent_semesters_with_identical_dates_neither_lose_nor_duplicate_sessions(string $timezone): void
    {
        $this->useTimezone($timezone);

        // The same physical class tagged under both semesters, plus one
        // class that only exists in each semester.
        $result = $this->expand([
            ['module' => 'SHARED', 'class' => 'C1', 'day' => 'Friday', 'semester' => 2],
            ['module' => 'SHARED', 'class' => 'C1', 'day' => 'Friday', 'semester' => 3],
            ['module' => 'ONLY2', 'class' => 'C2', 'day' => 'Friday', 'semester' => 2],
            ['module' => 'ONLY3', 'class' => 'C3', 'day' => 'Friday', 'semester' => 3],
        ], '2026-10-26', '2026-10-31', semesterIds: [2, 3]);

        sort($result);

        $this->assertSame(['ONLY2|2026-10-30', 'ONLY3|2026-10-30', 'SHARED|2026-10-30'], $result);
    }

    public function test_date_only_semester_strings_are_unchanged(): void
    {
        $this->useTimezone('UTC');

        Semester::create(['external_id' => 9, 'name' => 'Plain', 'start_date' => '2026-08-01', 'end_date' => '2026-10-30', 'status' => 'active']);
        TimetableLecturer::create(['username' => 'enkhoma', 'modules' => [['module_code' => 'FRI', 'class_code' => 'C1', 'semester_id' => 9]]]);
        Http::fake(['https://timetable.test/api/v1/class-timetable/C1/9' => Http::response(['data' => [[
            'lecturer' => 'enkhoma', 'day' => 'Friday', 'time' => '07:30 - 09:20', 'module_code' => 'FRI', 'name' => 'FRI', 'room' => 'R1',
        ]]])]);

        $dates = (new ClaimSessionExpander(app(TimetableApiClient::class)))
            ->expand('enkhoma', Carbon::parse('2026-10-26'), Carbon::parse('2026-10-31'))
            ->map(fn ($o) => $o['session_date']->toDateString())->all();

        $this->assertSame(['2026-10-30'], $dates);
    }
}
