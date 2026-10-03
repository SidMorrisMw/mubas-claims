<?php

namespace Tests\Feature\Lecturer;

use App\Enums\UserRole;
use App\Models\HourlyRate;
use App\Models\Semester;
use App\Models\TimetableLecturer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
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

    public function test_session_badge_shows_the_short_semester_label_once_numbered(): void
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
        $response->assertSee('Sem 1');
        // Full detail still available (as a hover tooltip), not just the short form.
        $response->assertSee('Semester 1 (2026/2027)', false);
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
