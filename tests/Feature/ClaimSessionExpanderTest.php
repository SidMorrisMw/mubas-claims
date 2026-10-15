<?php

namespace Tests\Feature;

use App\Models\Semester;
use App\Models\TimetableLecturer;
use App\Services\ClaimDay;
use App\Services\ClaimSessionExpander;
use App\Services\TimetableApiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ClaimSessionExpanderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.timetable.base_url' => 'https://timetable.test/api/v1']);
    }

    public function test_expands_a_weekly_session_into_the_correct_occurrence_count_for_a_known_month(): void
    {
        // Sept 1, 2025 is a Monday, and the task's own worked example says a
        // Monday slot becomes Sept 1, 8, 15, 22, 29 — five occurrences.
        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [
                ['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3],
            ],
        ]);

        Semester::create(['external_id' => 3, 'name' => 'Semester 1, 2025/2026', 'start_date' => '2025-08-01', 'end_date' => '2025-12-15', 'status' => 'active']);

        Http::fake([
            'https://timetable.test/api/v1/class-timetable/BSE1/3' => Http::response([
                'data' => [
                    ['lecturer' => 'enkhoma', 'day' => 'Monday', 'time' => '07:30 - 09:20', 'module_code' => 'CS101', 'name' => 'Intro to SE', 'room' => 'NT-4'],
                ],
            ]),
        ]);

        $occurrences = (new ClaimSessionExpander(app(TimetableApiClient::class)))
            ->expand('enkhoma', Carbon::parse('2025-09-01'), Carbon::parse('2025-09-30'));

        $this->assertCount(5, $occurrences);
        $this->assertSame(
            ['2025-09-01', '2025-09-08', '2025-09-15', '2025-09-22', '2025-09-29'],
            $occurrences->pluck('session_date')->map(fn ($d) => $d->toDateString())->all()
        );
        $this->assertTrue($occurrences->every(fn ($o) => $o['hours'] === 2.0));
    }

    public function test_semester_boundaries_are_respected_independently_per_session(): void
    {
        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [
                ['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 1], // ends mid-month
                ['module_code' => 'IS201', 'class_code' => 'BIS2', 'semester_id' => 2], // covers the whole month
            ],
        ]);

        // Semester 1 ends Sept 15 (a Monday) — its Monday session must stop there.
        Semester::create(['external_id' => 1, 'name' => 'Semester A', 'start_date' => '2025-08-01', 'end_date' => '2025-09-15', 'status' => 'active']);
        // Semester 2 runs the whole month — its Wednesday session gets every Wednesday.
        Semester::create(['external_id' => 2, 'name' => 'Semester B', 'start_date' => '2025-08-01', 'end_date' => '2025-12-15', 'status' => 'active']);

        Http::fake([
            'https://timetable.test/api/v1/class-timetable/BSE1/1' => Http::response([
                'data' => [
                    ['lecturer' => 'enkhoma', 'day' => 'Monday', 'time' => '07:30 - 09:20', 'module_code' => 'CS101', 'name' => 'Intro to SE', 'room' => 'NT-4'],
                ],
            ]),
            'https://timetable.test/api/v1/class-timetable/BIS2/2' => Http::response([
                'data' => [
                    ['lecturer' => 'enkhoma', 'day' => 'Wednesday', 'time' => '10:00 - 12:00', 'module_code' => 'IS201', 'name' => 'Info Systems', 'room' => 'LR2'],
                ],
            ]),
        ]);

        $occurrences = (new ClaimSessionExpander(app(TimetableApiClient::class)))
            ->expand('enkhoma', Carbon::parse('2025-09-01'), Carbon::parse('2025-09-30'));

        $mondays = $occurrences->where('module_code', 'CS101')->pluck('session_date')->map(fn ($d) => $d->toDateString())->all();
        $wednesdays = $occurrences->where('module_code', 'IS201')->pluck('session_date')->map(fn ($d) => $d->toDateString())->all();

        // Semester A ended Sept 15 — no Sept 22/29 Monday for CS101.
        $this->assertSame(['2025-09-01', '2025-09-08', '2025-09-15'], $mondays);
        // Semester B ran the whole month — IS201 gets all four Wednesdays.
        $this->assertSame(['2025-09-03', '2025-09-10', '2025-09-17', '2025-09-24'], $wednesdays);
    }

    public function test_concurrent_semesters_are_both_represented(): void
    {
        // Enock's real scenario: 4 weekly sessions, 2 each in two concurrent semesters.
        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [
                ['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 2],
                ['module_code' => 'CS102', 'class_code' => 'BSE1', 'semester_id' => 2],
                ['module_code' => 'IS201', 'class_code' => 'BIS4', 'semester_id' => 3],
                ['module_code' => 'IS202', 'class_code' => 'BIS4', 'semester_id' => 3],
            ],
        ]);

        Semester::create(['external_id' => 2, 'name' => 'Semester , 2025/2026', 'start_date' => '2025-08-01', 'end_date' => '2025-12-15', 'status' => 'active']);
        Semester::create(['external_id' => 3, 'name' => 'Semester , 2026/2027', 'start_date' => '2025-08-01', 'end_date' => '2025-12-15', 'status' => 'active']);

        Http::fake([
            'https://timetable.test/api/v1/class-timetable/BSE1/2' => Http::response(['data' => [
                ['lecturer' => 'enkhoma', 'day' => 'Monday', 'time' => '07:30 - 09:20', 'module_code' => 'CS101', 'name' => 'A', 'room' => 'NT-4'],
                ['lecturer' => 'enkhoma', 'day' => 'Tuesday', 'time' => '07:30 - 09:20', 'module_code' => 'CS102', 'name' => 'B', 'room' => 'NT-4'],
            ]]),
            'https://timetable.test/api/v1/class-timetable/BIS4/3' => Http::response(['data' => [
                ['lecturer' => 'enkhoma', 'day' => 'Wednesday', 'time' => '10:00 - 11:50', 'module_code' => 'IS201', 'name' => 'C', 'room' => 'LR2'],
                ['lecturer' => 'enkhoma', 'day' => 'Thursday', 'time' => '10:00 - 11:50', 'module_code' => 'IS202', 'name' => 'D', 'room' => 'LR2'],
            ]]),
        ]);

        $occurrences = (new ClaimSessionExpander(app(TimetableApiClient::class)))
            ->expand('enkhoma', Carbon::parse('2025-09-01'), Carbon::parse('2025-09-30'));

        $semesterIds = $occurrences->pluck('semester_id')->unique()->sort()->values()->all();
        $this->assertSame([2, 3], $semesterIds);

        // Sept 2025: 5 Mondays + 5 Tuesdays + 4 Wednesdays + 4 Thursdays = 18.
        $this->assertCount(18, $occurrences);
        $this->assertTrue($occurrences->where('semester_id', 2)->every(fn ($o) => $o['semester_name'] === 'Semester 2025/2026'));
        $this->assertTrue($occurrences->where('semester_id', 3)->every(fn ($o) => $o['semester_name'] === 'Semester 2026/2027'));
    }

    public function test_double_intake_semester_duplication_does_not_inflate_hours(): void
    {
        // Enock's real timetable: 4 physical weekly sessions. MUBAS double
        // intake tags the same physical class under two concurrent semesters
        // (2 and 3, identical date ranges) plus a stale third semester record
        // (1) that echoes the whole week back. Without excluding semester_id
        // from the dedup key this triples the hours (104 instead of ~32-36).
        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [
                ['module_code' => 'CIS-CCS-121', 'class_code' => 'BSE1', 'semester_id' => 2],
                ['module_code' => 'CIS-ISE-111', 'class_code' => 'BSE1', 'semester_id' => 3],
                ['module_code' => 'CIS-ISE-111', 'class_code' => 'BSE1', 'semester_id' => 1], // stale
            ],
        ]);

        Semester::create(['external_id' => 1, 'name' => 'Stale record', 'start_date' => '2025-08-01', 'end_date' => '2025-12-15', 'status' => 'closed']);
        Semester::create(['external_id' => 2, 'name' => 'Semester , 2025/2026', 'start_date' => '2025-08-01', 'end_date' => '2025-12-15', 'status' => 'active']);
        Semester::create(['external_id' => 3, 'name' => 'Semester , 2026/2027', 'start_date' => '2025-08-01', 'end_date' => '2025-12-15', 'status' => 'active']);

        Http::fake([
            'https://timetable.test/api/v1/class-timetable/BSE1/2' => Http::response(['data' => [
                ['lecturer' => 'enkhoma', 'day' => 'Wednesday', 'time' => '15:30 - 17:20', 'module_code' => 'CIS-CCS-121', 'name' => 'Comp Sci', 'room' => 'E225'],
                ['lecturer' => 'enkhoma', 'day' => 'Thursday', 'time' => '13:30 - 15:20', 'module_code' => 'CIS-CCS-121', 'name' => 'Comp Sci', 'room' => 'E224'],
            ]]),
            'https://timetable.test/api/v1/class-timetable/BSE1/3' => Http::response(['data' => [
                ['lecturer' => 'enkhoma', 'day' => 'Monday', 'time' => '07:30 - 09:20', 'module_code' => 'CIS-ISE-111', 'name' => 'Intro to SE', 'room' => 'NT-4'],
                ['lecturer' => 'enkhoma', 'day' => 'Tuesday', 'time' => '07:30 - 09:20', 'module_code' => 'CIS-ISE-111', 'name' => 'Intro to SE', 'room' => 'NT-4'],
            ]]),
            // Stale record echoes all four sessions again under a third semester_id.
            'https://timetable.test/api/v1/class-timetable/BSE1/1' => Http::response(['data' => [
                ['lecturer' => 'enkhoma', 'day' => 'Monday', 'time' => '07:30 - 09:20', 'module_code' => 'CIS-ISE-111', 'name' => 'Intro to SE', 'room' => 'NT-4'],
                ['lecturer' => 'enkhoma', 'day' => 'Tuesday', 'time' => '07:30 - 09:20', 'module_code' => 'CIS-ISE-111', 'name' => 'Intro to SE', 'room' => 'NT-4'],
                ['lecturer' => 'enkhoma', 'day' => 'Wednesday', 'time' => '15:30 - 17:20', 'module_code' => 'CIS-CCS-121', 'name' => 'Comp Sci', 'room' => 'E225'],
                ['lecturer' => 'enkhoma', 'day' => 'Thursday', 'time' => '13:30 - 15:20', 'module_code' => 'CIS-CCS-121', 'name' => 'Comp Sci', 'room' => 'E224'],
            ]]),
        ]);

        // September 2025: 5 Mondays, 5 Tuesdays, 4 Wednesdays, 4 Thursdays = 18.
        $occurrences = (new ClaimSessionExpander(app(TimetableApiClient::class)))
            ->expand('enkhoma', Carbon::parse('2025-09-01'), Carbon::parse('2025-09-30'));

        $this->assertCount(18, $occurrences);
        $this->assertSame(36.0, $occurrences->sum('hours'));

        $this->assertSame(5, $occurrences->where('day', 'Monday')->count());
        $this->assertSame(5, $occurrences->where('day', 'Tuesday')->count());
        $this->assertSame(4, $occurrences->where('day', 'Wednesday')->count());
        $this->assertSame(4, $occurrences->where('day', 'Thursday')->count());

        // Exactly the four session "shapes" from the verified real-world output —
        // the stale semester_id=1 duplicates must not have survived under a
        // fifth/sixth shape.
        $shapes = $occurrences
            ->map(fn ($o) => implode('|', [$o['day'], $o['time'], $o['module_code'], $o['class_code'], $o['room'], $o['semester_name']]))
            ->unique()
            ->sort()
            ->values()
            ->all();

        $this->assertSame([
            'Monday|07:30 - 09:20|CIS-ISE-111|BSE1|NT-4|Semester 2026/2027',
            'Thursday|13:30 - 15:20|CIS-CCS-121|BSE1|E224|Semester 2025/2026',
            'Tuesday|07:30 - 09:20|CIS-ISE-111|BSE1|NT-4|Semester 2026/2027',
            'Wednesday|15:30 - 17:20|CIS-CCS-121|BSE1|E225|Semester 2025/2026',
        ], $shapes);
    }

    public function test_expansion_never_returns_dates_after_today(): void
    {
        $today = ClaimDay::today();

        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [
                ['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3],
            ],
        ]);

        // A semester window that comfortably straddles today on both sides.
        Semester::create([
            'external_id' => 3,
            'name' => 'Current semester',
            'start_date' => $today->copy()->subMonths(2)->toDateString(),
            'end_date' => $today->copy()->addMonths(2)->toDateString(),
            'status' => 'active',
        ]);

        Http::fake([
            'https://timetable.test/api/v1/class-timetable/BSE1/3' => Http::response([
                'data' => [
                    // Scheduled on today's actual weekday, so at least one occurrence
                    // should land exactly on today (inclusive), proving the cutoff
                    // isn't off-by-one in the wrong direction.
                    ['lecturer' => 'enkhoma', 'day' => $today->format('l'), 'time' => '07:30 - 09:20', 'module_code' => 'CS101', 'name' => 'Intro to SE', 'room' => 'NT-4'],
                ],
            ]),
        ]);

        // A period that clearly extends a month into the future.
        $occurrences = (new ClaimSessionExpander(app(TimetableApiClient::class)))
            ->expand('enkhoma', $today->copy()->subMonth(), $today->copy()->addMonth());

        $this->assertTrue($occurrences->isNotEmpty());
        $this->assertTrue($occurrences->every(fn ($o) => $o['session_date']->lte($today)));
    }

    public function test_a_period_entirely_outside_every_semester_yields_nothing(): void
    {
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

        // Claiming for March 2026 — well after the semester ended in December 2025.
        $occurrences = (new ClaimSessionExpander(app(TimetableApiClient::class)))
            ->expand('enkhoma', Carbon::parse('2026-03-01'), Carbon::parse('2026-03-31'));

        $this->assertTrue($occurrences->isEmpty());
    }

    public function test_available_periods_excludes_future_months_and_offers_no_option_for_an_unfinished_semester(): void
    {
        $today = ClaimDay::today();

        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [
                ['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3],
            ],
        ]);

        // An ongoing semester spanning 2 months either side of today.
        Semester::create([
            'external_id' => 3,
            'name' => 'Ongoing semester',
            'start_date' => $today->copy()->subMonths(2)->startOfMonth()->toDateString(),
            'end_date' => $today->copy()->addMonths(2)->endOfMonth()->toDateString(),
            'status' => 'active',
        ]);

        $periods = (new ClaimSessionExpander(app(TimetableApiClient::class)))->availablePeriods('enkhoma');

        $monthLabels = $periods->where('type', 'monthly')->pluck('label')->all();
        $futureMonthLabel = $today->copy()->addMonths(2)->format('F Y');
        $currentMonthLabel = $today->format('F Y');
        $pastMonthLabel = $today->copy()->subMonths(2)->format('F Y');

        // Current + fully-past months are offered...
        $this->assertContains($currentMonthLabel, $monthLabels);
        $this->assertContains($pastMonthLabel, $monthLabels);
        // ...a month that hasn't ended yet is not.
        $this->assertNotContains($futureMonthLabel, $monthLabels);

        // A semester claim is only made after MUBAS says the semester is
        // over — no "to date" partial option, and no option at all while
        // it's still ongoing. Only the month picker covers it meanwhile.
        $this->assertCount(0, $periods->where('type', 'semester'));
    }

    public function test_available_periods_offers_no_semester_option_before_it_has_started(): void
    {
        $today = ClaimDay::today();

        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [
                ['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3],
            ],
        ]);

        Semester::create([
            'external_id' => 3,
            'name' => 'Future semester',
            'start_date' => $today->copy()->addMonth()->toDateString(),
            'end_date' => $today->copy()->addMonths(4)->toDateString(),
            'status' => 'upcoming',
        ]);

        $periods = (new ClaimSessionExpander(app(TimetableApiClient::class)))->availablePeriods('enkhoma');

        $this->assertCount(0, $periods->where('type', 'semester'));
    }

    public function test_available_periods_dedupes_stale_duplicate_semesters_and_cleans_malformed_names(): void
    {
        // A stale semester record sharing the same (malformed) name and exact
        // date range as a real one — the picker must show it once, not twice,
        // and the display name must have the stray comma stripped.
        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [
                ['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 2],
                ['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 99],
            ],
        ]);

        Semester::create(['external_id' => 2, 'name' => 'Semester , 2025/2026', 'start_date' => '2025-01-01', 'end_date' => '2025-05-01', 'status' => 'closed']);
        Semester::create(['external_id' => 99, 'name' => 'Semester , 2025/2026', 'start_date' => '2025-01-01', 'end_date' => '2025-05-01', 'status' => 'closed']);

        $periods = (new ClaimSessionExpander(app(TimetableApiClient::class)))->availablePeriods('enkhoma');

        $semesterOptions = $periods->where('type', 'semester');

        $this->assertCount(1, $semesterOptions);
        $this->assertSame('Semester 2025/2026 (01 Jan – 01 May 2025)', $semesterOptions->first()['label']);
    }

    public function test_available_periods_keeps_genuinely_different_semesters_separate_after_cleaning(): void
    {
        // Same cleaned name, but different date ranges — these are not
        // duplicates and must both survive.
        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [
                ['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 2],
                ['module_code' => 'IS201', 'class_code' => 'BIS4', 'semester_id' => 5],
            ],
        ]);

        Semester::create(['external_id' => 2, 'name' => 'Semester , 2024/2025', 'start_date' => '2024-01-01', 'end_date' => '2024-05-01', 'status' => 'closed']);
        Semester::create(['external_id' => 5, 'name' => 'Semester , 2024/2025', 'start_date' => '2024-06-01', 'end_date' => '2024-10-01', 'status' => 'closed']);

        $periods = (new ClaimSessionExpander(app(TimetableApiClient::class)))->availablePeriods('enkhoma');

        $this->assertCount(2, $periods->where('type', 'semester'));
    }

    public function test_available_periods_labels_a_numbered_ended_semester_exactly(): void
    {
        // Time-travel so this semester (MUBAS's real current date range) is
        // genuinely over, regardless of what "today" actually is when the
        // suite runs — per the fixture-not-live-data rule, the semester
        // path must stay covered even while it's still live/ongoing in dev.
        $this->travelTo(Carbon::parse('2026-11-15'));

        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [
                ['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3],
            ],
        ]);

        Semester::create([
            'external_id' => 3,
            'name' => 'Semester , 2026/2027',
            'start_date' => '2026-08-02',
            'end_date' => '2026-10-29',
            'status' => 'closed',
            'semester_number' => 1,
        ]);

        $periods = (new ClaimSessionExpander(app(TimetableApiClient::class)))->availablePeriods('enkhoma');

        $semesterOptions = $periods->where('type', 'semester');

        $this->assertCount(1, $semesterOptions);
        $this->assertSame('Semester 1, 2026/2027 (02 Aug – 29 Oct 2026)', $semesterOptions->first()['label']);

        $this->travelBack();
    }

    public function test_student_counts_apply_to_every_session_of_that_class_and_module(): void
    {
        $expander = new ClaimSessionExpander(app(TimetableApiClient::class));

        $sessions = collect([
            ['session_date' => Carbon::parse('2026-09-01'), 'class_code' => 'BSE1', 'module_code' => 'CIS-ISE-111', 'hours' => 2.0],
            ['session_date' => Carbon::parse('2026-09-08'), 'class_code' => 'BSE1', 'module_code' => 'CIS-ISE-111', 'hours' => 2.0],
            ['session_date' => Carbon::parse('2026-09-01'), 'class_code' => 'BSE1', 'module_code' => 'CIS-CCS-121', 'hours' => 2.0],
        ]);

        $applied = $expander->applyStudentCounts($sessions, ['BSE1|CIS-ISE-111' => 45]);

        $this->assertSame(45, $applied[0]['student_count']);
        $this->assertSame(45, $applied[1]['student_count']);
        $this->assertNull($applied[2]['student_count']);
    }

    public function test_distinct_classes_are_derived_from_sessions_keyed_on_class_and_module(): void
    {
        $expander = new ClaimSessionExpander(app(TimetableApiClient::class));

        $sessions = collect([
            ['class_code' => 'BSE1', 'module_code' => 'CIS-ISE-111', 'module_name' => 'Intro to SE'],
            ['class_code' => 'BSE1', 'module_code' => 'CIS-ISE-111', 'module_name' => 'Intro to SE'],
            ['class_code' => 'BSE1', 'module_code' => 'CIS-CCS-121', 'module_name' => 'Comp Sec'],
        ]);

        $classes = $expander->distinctClasses($sessions);

        $this->assertCount(2, $classes);
        $this->assertEqualsCanonicalizing(
            ['CIS-CCS-121', 'CIS-ISE-111'],
            $classes->pluck('module_code')->all()
        );
    }

    public function test_a_dated_duty_overlapping_a_confirmed_session_is_detected_but_never_blocking(): void
    {
        $expander = new ClaimSessionExpander(app(TimetableApiClient::class));

        $sessions = collect([
            ['session_date' => Carbon::parse('2026-09-01')],
        ]);

        $this->assertTrue($expander->dutyOverlapsSession('2026-09-01', $sessions));
        $this->assertFalse($expander->dutyOverlapsSession('2026-09-02', $sessions));
        $this->assertFalse($expander->dutyOverlapsSession(null, $sessions));
    }
}
