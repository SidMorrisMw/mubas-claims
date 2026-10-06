<?php

namespace Tests\Feature\Lecturer;

use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\HourlyRate;
use App\Models\Module;
use App\Models\SchoolClass;
use App\Models\Semester;
use App\Models\TimetableLecturer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * How an ODeL session is entered and what is allowed through: dates must
 * sit inside the claim period and not in the future, modules and classes
 * come from the synced master data, and no semester is asked for (the
 * claim period already fixes it).
 */
class OdelEntryTest extends TestCase
{
    use RefreshDatabase;

    protected User $lecturer;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        config(['services.timetable.base_url' => 'https://timetable.test/api/v1']);
        Carbon::setTestNow('2026-08-20 10:00:00');

        $this->lecturer = User::factory()->create([
            'role' => UserRole::Lecturer,
            'timetable_username' => 'enkhoma',
            'qualification' => 'Bachelors',
            'department_code' => 'CSIS',
            'teaches_odel' => true,
            'bank_name' => 'National Bank of Malawi',
            'bank_branch' => 'Chichiri',
            'account_number' => '1234567890',
            'account_holder_name' => 'Enock Nkhoma',
        ]);

        HourlyRate::create([
            'qualification' => 'Bachelors',
            'rate_per_hour' => 8000,
            'effective_from' => '2025-01-01',
            'created_by' => User::factory()->admin()->create()->id,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function makeDraftWithOdelSession(?string $sessionDate): Claim
    {
        $claim = Claim::create([
            'lecturer_id' => $this->lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'period_label' => 'August 2026',
            'status' => 'draft',
        ]);

        $claim->sessions()->create([
            'source' => 'manual', 'activity_type' => 'other', 'is_odel' => true,
            'session_date' => $sessionDate, 'module_code' => 'CIS-DMS-321',
            'module_name' => 'Database Management Systems', 'class_code' => 'BIS2',
            'hours' => 3, 'confirmed' => true,
        ]);

        return $claim;
    }

    protected function submit(Claim $claim)
    {
        return $this->actingAs($this->lecturer)->post(route('lecturer.claims.submit', $claim));
    }

    // Date rule

    public function test_an_odel_session_inside_the_period_and_in_the_past_can_be_submitted(): void
    {
        $claim = $this->makeDraftWithOdelSession('2026-08-15');

        $this->submit($claim)->assertRedirect(route('lecturer.dashboard'));

        $this->assertSame('submitted', $claim->fresh()->status->value);
    }

    public function test_an_odel_session_on_the_last_day_of_the_period_is_allowed_once_that_day_has_passed(): void
    {
        Carbon::setTestNow('2026-09-02 10:00:00');
        $claim = $this->makeDraftWithOdelSession('2026-08-31');

        $this->submit($claim)->assertRedirect(route('lecturer.dashboard'));

        $this->assertSame('submitted', $claim->fresh()->status->value);
    }

    public function test_an_odel_session_before_the_period_is_refused(): void
    {
        $claim = $this->makeDraftWithOdelSession('2026-07-31');

        $response = $this->submit($claim);

        $response->assertRedirect(route('lecturer.claims.summary', $claim));
        $response->assertSessionHas('submission_error', fn ($message) => str_contains($message, 'falls outside this claim'));
        $this->assertSame('draft', $claim->fresh()->status->value);
    }

    public function test_an_odel_session_after_the_period_is_refused(): void
    {
        Carbon::setTestNow('2026-10-06 10:00:00');
        $claim = $this->makeDraftWithOdelSession('2026-10-07');

        $response = $this->submit($claim);

        $response->assertSessionHas('submission_error', fn ($message) => str_contains($message, 'falls outside this claim'));
        $this->assertSame('draft', $claim->fresh()->status->value);
    }

    public function test_an_odel_session_dated_in_the_future_inside_the_period_is_refused(): void
    {
        $claim = $this->makeDraftWithOdelSession('2026-08-25');

        $response = $this->submit($claim);

        $response->assertSessionHas('submission_error', fn ($message) => str_contains($message, 'is in the future'));
        $this->assertSame('draft', $claim->fresh()->status->value);
    }

    public function test_an_odel_session_with_no_date_is_refused(): void
    {
        $claim = $this->makeDraftWithOdelSession(null);

        $response = $this->submit($claim);

        $response->assertSessionHas('submission_error', fn ($message) => str_contains($message, 'has no date'));
        $this->assertSame('draft', $claim->fresh()->status->value);
    }

    public function test_a_refused_submission_opens_no_hod_approval(): void
    {
        $claim = $this->makeDraftWithOdelSession('2026-07-31');

        $this->submit($claim);

        $this->assertSame(0, $claim->approvals()->count());
    }

    public function test_the_refusal_links_back_to_the_odel_sessions(): void
    {
        $claim = $this->makeDraftWithOdelSession('2026-07-31');

        $response = $this->submit($claim);

        $response->assertSessionHas('submission_error_action.label', 'Edit your ODeL sessions');
    }

    // Entry form

    protected function openBuilder()
    {
        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3]],
        ]);
        Semester::create([
            'external_id' => 3, 'name' => 'Semester 1', 'start_date' => '2026-08-01',
            'end_date' => '2026-12-15', 'status' => 'active', 'semester_number' => 1,
        ]);
        Http::fake([
            'https://timetable.test/api/v1/class-timetable/BSE1/3' => Http::response([
                'data' => [
                    ['lecturer' => 'enkhoma', 'day' => 'Monday', 'time' => '07:30 - 09:20', 'module_code' => 'CS101', 'name' => 'Intro to SE', 'room' => 'NT-4'],
                ],
            ]),
        ]);

        return $this->actingAs($this->lecturer)->get(route('lecturer.claims.sessions', ['period' => 'monthly|2026-08-01|2026-08-31|August 2026']));
    }

    public function test_the_form_suggests_modules_and_classes_from_the_synced_data(): void
    {
        Module::create(['id' => 1, 'code' => 'CIS-DMS-321', 'name' => 'Database Management Systems', 'department_code' => 'CSIS']);
        SchoolClass::create(['id' => 1, 'code' => 'BIS2', 'name' => 'BIS2']);

        $response = $this->openBuilder();

        $response->assertOk();
        $response->assertSee('<option value="CIS-DMS-321">Database Management Systems</option>', false);
        $response->assertSee('<option value="BIS2O"></option>', false);
    }

    public function test_the_lecturers_own_department_modules_are_suggested_first(): void
    {
        Module::create(['id' => 1, 'code' => 'ACC-AAS-411', 'name' => 'Auditing', 'department_code' => 'ACC']);
        Module::create(['id' => 2, 'code' => 'CIS-DMS-321', 'name' => 'Database Management Systems', 'department_code' => 'CSIS']);

        $response = $this->openBuilder();

        $response->assertSeeInOrder(['value="CIS-DMS-321"', 'value="ACC-AAS-411"'], false);
    }

    public function test_the_form_no_longer_asks_for_a_semester_on_an_odel_session(): void
    {
        $response = $this->openBuilder();

        $response->assertOk();
        $response->assertDontSee('odel-semester', false);
        $response->assertDontSee('Select semester');
    }

    public function test_a_lecturer_who_does_not_teach_odel_gets_no_odel_suggestions(): void
    {
        $this->lecturer->update(['teaches_odel' => false]);
        Module::create(['id' => 1, 'code' => 'CIS-DMS-321', 'name' => 'Database Management Systems', 'department_code' => 'CSIS']);

        $response = $this->openBuilder();

        $response->assertOk();
        $response->assertDontSee('odel-module-list', false);
    }

    // ODeL class codes: the regular class with an O added

    protected function autosaveOdelClass(string $classCode): string
    {
        $claim = Claim::create([
            'lecturer_id' => $this->lecturer->id, 'period_type' => 'monthly',
            'period_start' => '2026-08-01', 'period_end' => '2026-08-31', 'status' => 'draft',
        ]);

        $this->actingAs($this->lecturer)->postJson(route('lecturer.claims.autosave', $claim), [
            'odel_sessions' => [[
                'client_id' => 'oc1', 'id' => null, 'date' => '2026-08-10', 'hours' => 3,
                'module_code' => 'CIS-DMS-321', 'module_name' => 'Database Management Systems',
                'class_code' => $classCode,
            ]],
        ])->assertOk();

        return $claim->sessions()->where('is_odel', true)->sole()->class_code;
    }

    public function test_the_form_suggests_the_odel_version_of_each_class(): void
    {
        SchoolClass::create(['id' => 1, 'code' => 'BIS2', 'name' => 'BIS2']);

        $response = $this->openBuilder();

        $response->assertSee('<option value="BIS2O"></option>', false);
        $response->assertDontSee('<option value="BIS2"></option>', false);
    }

    public function test_a_regular_class_code_is_saved_as_its_odel_class(): void
    {
        SchoolClass::create(['id' => 1, 'code' => 'BIS2', 'name' => 'BIS2']);

        $this->assertSame('BIS2O', $this->autosaveOdelClass('BIS2'));
    }

    public function test_a_class_code_already_ending_in_o_is_left_alone(): void
    {
        SchoolClass::create(['id' => 1, 'code' => 'BIS2', 'name' => 'BIS2']);

        $this->assertSame('BIS2O', $this->autosaveOdelClass('BIS2O'));
    }

    public function test_a_lowercase_class_code_is_saved_in_uppercase(): void
    {
        SchoolClass::create(['id' => 1, 'code' => 'BIS2', 'name' => 'BIS2']);

        $this->assertSame('BIS2O', $this->autosaveOdelClass('bis2o'));
    }

    public function test_a_lowercase_regular_class_code_still_gets_the_o_added(): void
    {
        SchoolClass::create(['id' => 1, 'code' => 'BIS2', 'name' => 'BIS2']);

        $this->assertSame('BIS2O', $this->autosaveOdelClass('bis2'));
    }

    public function test_a_class_not_in_the_synced_data_is_kept_as_typed_in_uppercase(): void
    {
        $this->assertSame('XYZ9O', $this->autosaveOdelClass('xyz9o'));
    }

    public function test_the_module_code_is_saved_in_uppercase(): void
    {
        $claim = Claim::create([
            'lecturer_id' => $this->lecturer->id, 'period_type' => 'monthly',
            'period_start' => '2026-08-01', 'period_end' => '2026-08-31', 'status' => 'draft',
        ]);

        $this->actingAs($this->lecturer)->postJson(route('lecturer.claims.autosave', $claim), [
            'odel_sessions' => [[
                'client_id' => 'oc1', 'id' => null, 'date' => '2026-08-10', 'hours' => 3,
                'module_code' => ' cis-dms-321 ', 'module_name' => 'Database Management Systems', 'class_code' => 'BIS2O',
            ]],
        ])->assertOk();

        $this->assertSame('CIS-DMS-321', $claim->sessions()->where('is_odel', true)->sole()->module_code);
    }
}
