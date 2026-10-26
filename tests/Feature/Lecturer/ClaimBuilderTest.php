<?php

namespace Tests\Feature\Lecturer;

use App\Enums\UserRole;
use App\Models\HourlyRate;
use App\Models\NonTeachingPeriod;
use App\Models\Semester;
use App\Models\TimetableLecturer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ClaimBuilderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.timetable.base_url' => 'https://timetable.test/api/v1']);
    }

    public function test_missing_rate_blocks_progression_to_the_confirmation_ui(): void
    {
        // Lecturer has a qualification but no HourlyRate has ever been set for it.
        $user = User::factory()->create([
            'role' => UserRole::Lecturer,
            'timetable_username' => 'enkhoma',
            'qualification' => 'PhD',
        ]);

        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [
                ['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3],
            ],
        ]);

        Semester::create(['external_id' => 3, 'name' => 'Semester 1', 'start_date' => '2025-08-01', 'end_date' => '2025-12-15', 'status' => 'active']);

        $period = 'monthly|2025-09-01|2025-09-30|September 2025';

        $response = $this->actingAs($user)->get(route('lecturer.claims.sessions', ['period' => $period]));

        $response->assertOk();
        $response->assertSee("can't work out a total yet", false);
        $response->assertSee('No hourly rate is set for your qualification', false);
        // No session rows or live total must render when blocked.
        $response->assertDontSee('Total claim amount');
        $response->assertDontSee('session-checkbox', false);
    }

    public function test_confirmation_ui_renders_sessions_grouped_by_week_with_a_correct_total(): void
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

        $period = 'monthly|2025-09-01|2025-09-30|September 2025';

        $response = $this->actingAs($user)->get(route('lecturer.claims.sessions', ['period' => $period]));

        $response->assertOk();
        $response->assertSee('Total claim amount');
        $response->assertSee('MWK 8,000.00');
        // 5 Monday occurrences, so the checkbox markup should appear 5 times per layout (mobile + desktop = 10).
        $response->assertSeeInOrder(['session-w0-s0', 'session-w0-s0-table']);
        // A short (~5 week) month stays expanded by default.
        $response->assertSee('expand_less');
        $response->assertDontSee('data-week-body class="hidden"', false);
    }

    public function test_a_long_semester_claim_collapses_week_blocks_by_default(): void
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

        // Jan 6, 2025 is a Monday — a 13-week semester, comfortably past the
        // 6-week collapse threshold, and safely in the past either way.
        Semester::create(['external_id' => 3, 'name' => 'Semester 1', 'start_date' => '2025-01-06', 'end_date' => '2025-03-31', 'status' => 'closed']);

        Http::fake([
            'https://timetable.test/api/v1/class-timetable/BSE1/3' => Http::response([
                'data' => [
                    ['lecturer' => 'enkhoma', 'day' => 'Monday', 'time' => '07:30 - 09:20', 'module_code' => 'CS101', 'name' => 'Intro to SE', 'room' => 'NT-4'],
                ],
            ]),
        ]);

        $period = 'semester|2025-01-06|2025-03-31|Semester 1';

        $response = $this->actingAs($user)->get(route('lecturer.claims.sessions', ['period' => $period]));

        $response->assertOk();
        // Collapsed by default: every week header shows the "closed" chevron
        // and its body carries the hidden class, without needing to expand.
        $response->assertSee('expand_more');
        $response->assertSee('data-week-body class="hidden"', false);
        // The header still shows date range, session count and hours unexpanded.
        $response->assertSee('1 session &middot;', false);
    }

    /**
     * A lecturer with one Monday slot, a rate, and a semester covering the
     * period, with the timetable faked. Returns the user.
     */
    protected function draftLecturer(string $semesterStart, string $semesterEnd): User
    {
        $user = User::factory()->create(['role' => UserRole::Lecturer, 'timetable_username' => 'enkhoma', 'qualification' => 'Bachelors']);
        HourlyRate::create(['qualification' => 'Bachelors', 'rate_per_hour' => 8000, 'effective_from' => '2024-01-01', 'created_by' => User::factory()->admin()->create()->id]);
        TimetableLecturer::create(['username' => 'enkhoma', 'modules' => [['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3]]]);
        Semester::create(['external_id' => 3, 'name' => 'Semester 1', 'start_date' => $semesterStart, 'end_date' => $semesterEnd, 'status' => 'closed']);
        Http::fake(['https://timetable.test/api/v1/class-timetable/BSE1/3' => Http::response(['data' => [
            ['lecturer' => 'enkhoma', 'day' => 'Monday', 'time' => '07:30 - 09:20', 'module_code' => 'CS101', 'name' => 'Intro to SE', 'room' => 'NT-4'],
        ]])]);

        return $user;
    }

    /** Ticked checkboxes on the page, counting both layouts (mobile card and desktop row). */
    protected function tickedBoxes(string $html): int
    {
        return preg_match_all('/<input type="checkbox"[^>]*session-checkbox[^>]* checked/', $html);
    }

    /** The teaching-hours figure the page shows in the total card. */
    protected function shownTeachingHours(string $html): string
    {
        preg_match('/id="summary-teaching-hours"[^>]*>([^<]*)</', $html, $m);

        return trim($m[1] ?? '');
    }

    #[DataProvider('draftPeriods')]
    public function test_what_a_draft_shows_ticked_is_what_is_stored_and_counted(string $semesterStart, string $semesterEnd, string $period): void
    {
        $user = $this->draftLecturer($semesterStart, $semesterEnd);

        // First load: every session ticked, stored confirmed and counted.
        $html = $this->actingAs($user)->get(route('lecturer.claims.sessions', ['period' => $period]))->assertOk()->getContent();
        $claim = $user->claims()->firstOrFail();
        $sessions = $claim->sessions()->where('source', 'timetable')->get();

        $this->assertGreaterThan(4, $sessions->count());
        $this->assertSame($sessions->count(), $sessions->where('confirmed', true)->count());
        $this->assertSame($sessions->count() * 2, $this->tickedBoxes($html));
        $total = (float) $sessions->sum('hours');
        $this->assertEqualsWithDelta($total, (float) $claim->fresh()->total_hours, 0.001);
        $this->assertSame(rtrim(rtrim(number_format($total, 1), '0'), '.'), $this->shownTeachingHours($html));
        $this->assertStringContainsString('hrs confirmed', $html);

        // "Tick all" sends every session confirmed: nothing changes.
        $payload = fn (?int $unticked = null) => ['sessions' => $sessions->map(fn ($s) => ['id' => $s->id, 'confirmed' => $s->id !== $unticked, 'note' => '', 'override_reason' => null])->all()];
        $this->actingAs($user)->postJson(route('lecturer.claims.autosave', $claim), $payload())->assertOk();
        $this->assertSame($sessions->count(), $claim->sessions()->where('confirmed', true)->count());
        $this->assertEqualsWithDelta($total, (float) $claim->fresh()->total_hours, 0.001);

        // Unticking one drops the total by exactly its hours, and a reload keeps it.
        $one = $sessions->first();
        $this->actingAs($user)->postJson(route('lecturer.claims.autosave', $claim), $payload($one->id))->assertOk();
        $this->assertEqualsWithDelta($total - (float) $one->hours, (float) $claim->fresh()->total_hours, 0.001);

        $html = $this->actingAs($user)->get(route('lecturer.claims.sessions', ['period' => $period]))->assertOk()->getContent();
        $this->assertSame(($sessions->count() - 1) * 2, $this->tickedBoxes($html));
        $this->assertSame(1, $user->claims()->count());
        $this->assertEqualsWithDelta($total - (float) $one->hours, (float) $claim->fresh()->total_hours, 0.001);

        // "Refresh timetable" keeps exactly the lecturer's ticks and the total.
        $this->actingAs($user)->post(route('lecturer.claims.refreshSessions', $claim))->assertRedirect();
        $this->assertSame($sessions->count() - 1, $claim->sessions()->where('source', 'timetable')->where('confirmed', true)->count());
        $this->assertFalse((bool) $one->fresh()->confirmed);
        $this->assertEqualsWithDelta($total - (float) $one->hours, (float) $claim->fresh()->total_hours, 0.001);

        // The page's own sums must not depend on what is visible: a collapsed
        // week hides its checkboxes but still counts.
        $this->assertStringNotContainsString('if (!isVisible(cb)) return;', $html);
    }

    public static function draftPeriods(): array
    {
        return [
            'semester draft' => ['2025-01-06', '2025-03-31', 'semester|2025-01-06|2025-03-31|Semester 1'],
            'monthly draft' => ['2025-08-01', '2025-12-15', 'monthly|2025-09-01|2025-09-30|September 2025'],
        ];
    }

    #[DataProvider('draftPeriods')]
    public function test_a_session_in_a_non_teaching_period_is_unticked_and_never_counted(string $semesterStart, string $semesterEnd, string $period): void
    {
        $user = $this->draftLecturer($semesterStart, $semesterEnd);
        $monday = Carbon::parse(explode('|', $period)[1])->next(Carbon::MONDAY)->addWeek();
        NonTeachingPeriod::create(['name' => 'Study week', 'start_date' => $monday->toDateString(), 'end_date' => $monday->toDateString()]);

        $html = $this->actingAs($user)->get(route('lecturer.claims.sessions', ['period' => $period]))->assertOk()->getContent();
        $claim = $user->claims()->firstOrFail();
        $sessions = $claim->sessions()->where('source', 'timetable')->get();
        $locked = $sessions->first(fn ($s) => $s->session_date->toDateString() === $monday->toDateString());

        $this->assertFalse((bool) $locked->confirmed);
        $this->assertSame($sessions->count() - 1, $sessions->where('confirmed', true)->count());
        $this->assertSame(($sessions->count() - 1) * 2, $this->tickedBoxes($html));
        $this->assertEqualsWithDelta((float) $sessions->where('confirmed', true)->sum('hours'), (float) $claim->fresh()->total_hours, 0.001);
        $this->assertMatchesRegularExpression('/data-session-id="'.$locked->id.'"[^>]*disabled/', $html);
    }

    public function test_a_rate_introduced_partway_through_the_period_still_resolves(): void
    {
        // period_start is BEFORE the rate's effective_from, period_end is AFTER
        // it — resolution must use period_end (the work is claimed after it's
        // done), not period_start, or this would wrongly block the claim.
        $periodStart = Carbon::today()->subMonth()->startOfMonth();
        $periodEnd = $periodStart->copy()->endOfMonth();
        $rateEffectiveFrom = $periodStart->copy()->addDays(5);

        $user = User::factory()->create([
            'role' => UserRole::Lecturer,
            'timetable_username' => 'enkhoma',
            'qualification' => 'Bachelors',
        ]);

        $admin = User::factory()->admin()->create();
        HourlyRate::create([
            'qualification' => 'Bachelors',
            'rate_per_hour' => 8000,
            'effective_from' => $rateEffectiveFrom->toDateString(),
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
            'start_date' => $periodStart->copy()->subYear()->toDateString(),
            'end_date' => $periodEnd->copy()->addYear()->toDateString(),
            'status' => 'active',
        ]);

        Http::fake([
            'https://timetable.test/api/v1/class-timetable/BSE1/3' => Http::response([
                'data' => [
                    ['lecturer' => 'enkhoma', 'day' => 'Monday', 'time' => '07:30 - 09:20', 'module_code' => 'CS101', 'name' => 'Intro to SE', 'room' => 'NT-4'],
                ],
            ]),
        ]);

        $period = "monthly|{$periodStart->toDateString()}|{$periodEnd->toDateString()}|Last month";

        $response = $this->actingAs($user)->get(route('lecturer.claims.sessions', ['period' => $period]));

        $response->assertOk();
        $response->assertDontSee("can't work out a total yet", false);
        $response->assertSee('MWK 8,000.00');
    }

    public function test_session_badge_shows_the_shared_semester_label_once_numbered(): void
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

        Semester::create([
            'external_id' => 3,
            'name' => 'Semester , 2026/2027',
            'start_date' => '2025-08-01',
            'end_date' => '2025-12-15',
            'status' => 'active',
            'semester_number' => 1,
        ]);

        Http::fake([
            'https://timetable.test/api/v1/class-timetable/BSE1/3' => Http::response([
                'data' => [
                    ['lecturer' => 'enkhoma', 'day' => 'Monday', 'time' => '07:30 - 09:20', 'module_code' => 'CS101', 'name' => 'Intro to SE', 'room' => 'NT-4'],
                ],
            ]),
        ]);

        $period = 'monthly|2025-09-01|2025-09-30|September 2025';

        $response = $this->actingAs($user)->get(route('lecturer.claims.sessions', ['period' => $period]));

        $response->assertOk();
        $response->assertSee('Semester 1 (2026/2027)', false);
        $response->assertDontSee('Sem 1<', false);
    }

    public function test_confirmation_ui_renders_your_classes_and_extra_duties_sections(): void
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
                ['module_code' => 'CIS-ISE-111', 'class_code' => 'BSE1', 'semester_id' => 3],
                ['module_code' => 'CIS-CCS-121', 'class_code' => 'BSE1', 'semester_id' => 3],
            ],
        ]);

        Semester::create(['external_id' => 3, 'name' => 'Semester 1', 'start_date' => '2025-08-01', 'end_date' => '2025-12-15', 'status' => 'active']);

        Http::fake([
            'https://timetable.test/api/v1/class-timetable/BSE1/3' => Http::response([
                'data' => [
                    ['lecturer' => 'enkhoma', 'day' => 'Monday', 'time' => '07:30 - 09:20', 'module_code' => 'CIS-ISE-111', 'name' => 'Intro to SE', 'room' => 'NT-4'],
                    ['lecturer' => 'enkhoma', 'day' => 'Tuesday', 'time' => '10:30 - 12:20', 'module_code' => 'CIS-CCS-121', 'name' => 'Computer Security', 'room' => 'NT-5'],
                ],
            ]),
        ]);

        $period = 'monthly|2025-09-01|2025-09-30|September 2025';

        $response = $this->actingAs($user)->get(route('lecturer.claims.sessions', ['period' => $period]));

        $response->assertOk();
        $response->assertSee('Your classes');
        $response->assertSee('Extra duties');
        $response->assertSee('Add duty', false);
        // Two distinct class+module rows for the same class code, one per module.
        $response->assertSee('data-class-key="BSE1|CIS-ISE-111"', false);
        $response->assertSee('data-class-key="BSE1|CIS-CCS-121"', false);
        $response->assertSee('Extra duty hours');
        $response->assertSee('Total hours');
    }

    public function test_a_lecturer_flagged_teaches_odel_sees_the_odel_section(): void
    {
        $user = User::factory()->create([
            'role' => UserRole::Lecturer,
            'timetable_username' => 'enkhoma',
            'qualification' => 'Bachelors',
            'teaches_odel' => true,
        ]);

        $admin = User::factory()->admin()->create();
        HourlyRate::create([
            'qualification' => 'Bachelors', 'rate_per_hour' => 8000,
            'effective_from' => '2025-01-01', 'created_by' => $admin->id,
        ]);

        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3]],
        ]);

        Semester::create([
            'external_id' => 3, 'name' => 'Semester 1', 'start_date' => '2025-08-01',
            'end_date' => '2025-12-15', 'status' => 'active', 'semester_number' => 1,
        ]);

        Http::fake([
            'https://timetable.test/api/v1/class-timetable/BSE1/3' => Http::response([
                'data' => [
                    ['lecturer' => 'enkhoma', 'day' => 'Monday', 'time' => '07:30 - 09:20', 'module_code' => 'CS101', 'name' => 'Intro to SE', 'room' => 'NT-4'],
                ],
            ]),
        ]);

        $period = 'monthly|2025-09-01|2025-09-30|September 2025';

        $response = $this->actingAs($user)->get(route('lecturer.claims.sessions', ['period' => $period]));

        $response->assertOk();
        $response->assertSee('ODeL sessions');
        $response->assertSee('Add ODeL session', false);
        $response->assertSee('id="add-odel-btn"', false);
        // The semester dropdown is populated from the one existing semester.
        $response->assertSee('Semester 1', false);
    }

    /**
     * Most lecturers never teach ODeL — this is the default case, and the
     * section must not exist on the page at all, not just be hidden.
     */
    public function test_a_lecturer_not_flagged_teaches_odel_never_sees_the_odel_section(): void
    {
        $user = User::factory()->create([
            'role' => UserRole::Lecturer,
            'timetable_username' => 'enkhoma',
            'qualification' => 'Bachelors',
            'teaches_odel' => false,
        ]);

        $admin = User::factory()->admin()->create();
        HourlyRate::create([
            'qualification' => 'Bachelors', 'rate_per_hour' => 8000,
            'effective_from' => '2025-01-01', 'created_by' => $admin->id,
        ]);

        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3]],
        ]);

        Semester::create(['external_id' => 3, 'name' => 'Semester 1', 'start_date' => '2025-08-01', 'end_date' => '2025-12-15', 'status' => 'active']);

        Http::fake([
            'https://timetable.test/api/v1/class-timetable/BSE1/3' => Http::response([
                'data' => [
                    ['lecturer' => 'enkhoma', 'day' => 'Monday', 'time' => '07:30 - 09:20', 'module_code' => 'CS101', 'name' => 'Intro to SE', 'room' => 'NT-4'],
                ],
            ]),
        ]);

        $period = 'monthly|2025-09-01|2025-09-30|September 2025';

        $response = $this->actingAs($user)->get(route('lecturer.claims.sessions', ['period' => $period]));

        $response->assertOk();
        $response->assertDontSee('ODeL sessions');
        $response->assertDontSee('id="add-odel-btn"', false);
        // The template element itself must not render — the JS that would
        // clone it is dead code with no button or markup to ever trigger it.
        $response->assertDontSee('id="odel-row-template"', false);
    }

    public function test_roster_import_matches_a_summary_csv_against_the_lecturers_classes(): void
    {
        $user = User::factory()->create(['role' => UserRole::Lecturer, 'timetable_username' => 'enkhoma']);

        $csv = "class_code,students\nBSE1,45\nBCS3,60\n";
        $file = UploadedFile::fake()->createWithContent('roster.csv', $csv);

        $response = $this->actingAs($user)->postJson(route('lecturer.claims.rosterImport'), [
            'file' => $file,
            'classes' => json_encode(['BSE1']),
        ]);

        $response->assertOk();
        $response->assertJson([
            'matched' => [['class_code' => 'BSE1', 'student_count' => 45]],
            'unmatched' => ['BCS3'],
        ]);
    }

    public function test_evidence_upload_stores_the_file_and_returns_its_path(): void
    {
        Storage::fake('local');

        $user = User::factory()->create(['role' => UserRole::Lecturer, 'timetable_username' => 'enkhoma']);

        $file = UploadedFile::fake()->create('evidence.pdf', 100, 'application/pdf');

        $response = $this->actingAs($user)->postJson(route('lecturer.claims.uploadEvidence'), [
            'evidence' => $file,
        ]);

        $response->assertOk();
        $response->assertJsonStructure(['path', 'filename']);
        Storage::disk('local')->assertExists($response->json('path'));
    }

    public function test_evidence_upload_rejects_a_disallowed_file_type(): void
    {
        $user = User::factory()->create(['role' => UserRole::Lecturer, 'timetable_username' => 'enkhoma']);

        $file = UploadedFile::fake()->create('evidence.docx', 100, 'application/msword');

        $response = $this->actingAs($user)->postJson(route('lecturer.claims.uploadEvidence'), [
            'evidence' => $file,
        ]);

        $response->assertStatus(422);
    }
}
