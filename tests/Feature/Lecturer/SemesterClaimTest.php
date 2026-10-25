<?php

namespace Tests\Feature\Lecturer;

use App\Enums\ClaimStatus;
use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\HourlyRate;
use App\Models\Semester;
use App\Models\TimetableLecturer;
use App\Models\User;
use App\Services\ClaimDocumentBuilder;
use App\Services\ClaimDraftService;
use App\Services\ClaimOverlapGuard;
use App\Services\ClaimSessionExpander;
use App\Services\ClaimSubmissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SemesterClaimTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function lecturer(): User
    {
        $user = User::factory()->create([
            'role' => UserRole::Lecturer,
            'timetable_username' => 'enkhoma',
            'department_code' => 'CS',
            'qualification' => 'Bachelors',
            'bank_name' => 'National Bank', 'bank_branch' => 'Chichiri',
            'account_number' => '1234567890', 'account_holder_name' => 'Enock Nkhoma',
        ]);

        HourlyRate::create(['qualification' => 'Bachelors', 'rate_per_hour' => 8000, 'effective_from' => '2025-01-01', 'created_by' => User::factory()->admin()->create()->id]);

        return $user;
    }

    protected function semester(int $externalId, string $end, int $number = 1): Semester
    {
        return Semester::create([
            'external_id' => $externalId, 'name' => "Semester {$number}, 2026/2027",
            'start_date' => '2026-02-01', 'end_date' => $end, 'status' => 'active', 'semester_number' => $number,
        ]);
    }

    protected function semesterClaim(User $lecturer, string $label = 'Semester 1 (2026/2027)'): Claim
    {
        return Claim::create([
            'lecturer_id' => $lecturer->id, 'period_type' => 'semester', 'period_start' => '2026-02-01',
            'period_end' => '2026-06-30', 'period_label' => $label, 'status' => 'draft',
        ]);
    }

    protected function teaching(Claim $claim, string $date, float $hours = 2, array $extra = []): void
    {
        $claim->sessions()->create(array_merge([
            'source' => 'timetable', 'activity_type' => 'teaching', 'session_date' => $date, 'day' => 'Monday',
            'time' => '07:30 - 09:20', 'module_code' => 'CS101', 'module_name' => 'Intro', 'class_code' => 'BSE1',
            'semester_id' => 3, 'hours' => $hours, 'confirmed' => true,
        ], $extra));
    }

    protected function cacheSessions(array $dates = ['Monday']): void
    {
        Cache::put('timetable:sessions:enkhoma', collect($dates)->map(fn ($day) => [
            'day' => $day, 'time' => '07:30 - 09:20', 'hours' => 2.0, 'module_code' => 'CS101', 'module_name' => 'Intro',
            'class_code' => 'BSE1', 'room' => 'R1', 'semester_id' => 3, 'semester_name' => 'Semester 1, 2026/2027', 'semester_short' => 'S1',
        ])->all(), now()->addDay());
    }

    public function test_the_whole_semester_option_only_appears_after_the_end_date(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-30 10:00:00', 'Africa/Blantyre'));
        $user = $this->lecturer();
        TimetableLecturer::create(['username' => 'enkhoma', 'modules' => [['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3]]]);
        $this->semester(3, '2026-06-30');
        $this->cacheSessions();

        // On the end date itself it is not open: no group, no "opens" entry.
        $page = $this->actingAs($user)->get(route('lecturer.claims.create'))->assertOk();
        $page->assertDontSee('Whole semester');
        $page->assertDontSee('opens');
        $page->assertDontSee('value="semester|', false);
        $this->assertFalse(app(ClaimSessionExpander::class)->isOffered('enkhoma', 'semester', Carbon::parse('2026-02-01'), Carbon::parse('2026-06-30')));

        // The next day (Blantyre) it is selectable.
        Carbon::setTestNow(Carbon::parse('2026-07-01 08:00:00', 'Africa/Blantyre'));
        $page = $this->actingAs($user)->get(route('lecturer.claims.create'))->assertOk();
        $page->assertSee('Whole semester');
        $page->assertSee('value="semester|2026-02-01|2026-06-30|Semester 1 (2026/2027)"', false);
        $this->assertTrue(app(ClaimSessionExpander::class)->isOffered('enkhoma', 'semester', Carbon::parse('2026-02-01'), Carbon::parse('2026-06-30')));
    }

    public function test_a_semester_with_nothing_left_to_claim_is_not_offered(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-01 08:00:00', 'Africa/Blantyre'));
        $user = $this->lecturer();
        TimetableLecturer::create(['username' => 'enkhoma', 'modules' => [['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3]]]);
        Semester::create(['external_id' => 3, 'name' => 'Semester 1, 2026/2027', 'start_date' => '2026-02-02', 'end_date' => '2026-02-08', 'status' => 'active', 'semester_number' => 1]);
        $this->cacheSessions();

        $this->actingAs($user)->get(route('lecturer.claims.create'))->assertSee('value="semester|2026-02-02|2026-02-08|', false);

        // The semester's only Monday session is ticked on a live claim.
        $monthly = Claim::create(['lecturer_id' => $user->id, 'period_type' => 'monthly', 'period_start' => '2026-02-01', 'period_end' => '2026-02-28', 'status' => ClaimStatus::Draft]);
        $this->teaching($monthly, '2026-02-02');

        $page = $this->actingAs($user)->get(route('lecturer.claims.create'))->assertOk();
        $page->assertDontSee('Whole semester');
        $page->assertDontSee('value="semester|', false);
    }

    public function test_identical_semester_records_collapse_to_one_option(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-01 08:00:00', 'Africa/Blantyre'));
        $user = $this->lecturer();
        TimetableLecturer::create(['username' => 'enkhoma', 'modules' => [
            ['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3],
            ['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 4],
        ]]);
        $this->semester(3, '2026-06-30');
        $this->semester(4, '2026-06-30');
        $this->cacheSessions();

        $page = $this->actingAs($user)->get(route('lecturer.claims.create'))->assertOk();

        $this->assertSame(1, substr_count($page->getContent(), 'value="semester|'));
    }

    public function test_a_semester_claim_is_allowed_beside_a_monthly_claim_and_leaves_its_sessions_out(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-15 10:00:00', 'Africa/Blantyre'));
        $user = $this->lecturer();
        $this->semester(3, '2026-06-30');
        $this->semester(4, '2026-06-30', 2);

        $monthly = Claim::create(['lecturer_id' => $user->id, 'period_type' => 'monthly', 'period_start' => '2026-03-01', 'period_end' => '2026-03-31', 'status' => ClaimStatus::Draft]);
        $this->teaching($monthly, '2026-03-02');
        $monthly->update(['status' => ClaimStatus::Submitted, 'reference' => 'CLM-X-1']);

        $guard = app(ClaimOverlapGuard::class);
        $this->assertFalse($guard->overlaps($user, Carbon::parse('2026-02-01'), Carbon::parse('2026-06-30'), null, 'semester', 'Semester 1 (2026/2027)'));
        // ...but a monthly claim over the same dates is still refused.
        $this->assertTrue($guard->overlaps($user, Carbon::parse('2026-03-01'), Carbon::parse('2026-03-31')));

        $claim = app(ClaimDraftService::class)->startOrResume($user, 'semester', Carbon::parse('2026-02-01'), Carbon::parse('2026-06-30'), 'Semester 1 (2026/2027)');

        $row = fn (string $date, int $semester) => ['session_date' => Carbon::parse($date), 'module_code' => 'CS101', 'class_code' => 'BSE1', 'time' => '07:30 - 09:20', 'semester_id' => $semester];
        $fresh = collect([$row('2026-03-02', 3), $row('2026-03-09', 3), $row('2026-04-06', 3), $row('2026-04-06', 4)]);

        $kept = app(ClaimDraftService::class)->limitToClaim($claim, $fresh)->map(fn ($s) => $s['session_date']->toDateString().'/'.$s['semester_id'])->all();

        // 2 Mar is on the monthly claim; the semester 2 session is another semester's.
        $this->assertSame(['2026-03-09/3', '2026-04-06/3'], $kept);

        // A second semester claim for the same semester is blocked; a concurrent semester's is not.
        $this->assertTrue($guard->overlaps($user, Carbon::parse('2026-02-01'), Carbon::parse('2026-06-30'), null, 'semester', 'Semester 1 (2026/2027)'));
        $this->assertFalse($guard->overlaps($user, Carbon::parse('2026-02-01'), Carbon::parse('2026-06-30'), null, 'semester', 'Semester 2 (2026/2027)'));
    }

    public function test_submitting_gives_one_reference_one_approval_chain_and_keeps_the_reference_on_resubmission(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-15 10:00:00', 'Africa/Blantyre'));
        $user = $this->lecturer();
        $this->semester(3, '2026-06-30');
        $claim = $this->semesterClaim($user);
        $this->teaching($claim, '2026-03-02');
        $this->teaching($claim, '2026-04-06');

        $service = app(ClaimSubmissionService::class);
        $claim = $service->submit($claim, $user);

        $this->assertNotEmpty($claim->reference);
        $this->assertSame(1, $claim->approvals()->count());
        $this->assertEquals(4.0, (float) $claim->total_hours);
        $this->assertEquals(32000.0, (float) $claim->total_amount);

        $reference = $claim->reference;
        $claim->update(['status' => ClaimStatus::Rejected]);
        $claim->approvals()->update(['decision' => 'rejected', 'decided_at' => now()]);

        $again = $service->submit($claim->fresh(), $user);

        $this->assertSame($reference, $again->reference);
        $this->assertSame(1, Claim::count());
        $this->assertSame(2, $again->approvals()->count());
        $this->assertSame(1, $again->approvals()->whereNull('decision')->count());
    }

    public function test_a_session_ticked_on_another_claim_cannot_be_submitted_twice(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-15 10:00:00', 'Africa/Blantyre'));
        $user = $this->lecturer();
        $monthly = Claim::create(['lecturer_id' => $user->id, 'period_type' => 'monthly', 'period_start' => '2026-03-01', 'period_end' => '2026-03-31', 'status' => ClaimStatus::Draft]);
        $this->teaching($monthly, '2026-03-02');
        $monthly->update(['status' => ClaimStatus::Submitted, 'reference' => 'CLM-X-1']);

        $claim = $this->semesterClaim($user);
        $this->teaching($claim, '2026-03-02');

        $this->expectException(\App\Exceptions\ClaimOverlapException::class);
        app(ClaimSubmissionService::class)->submit($claim, $user);
    }

    public function test_months_carry_subtotals_that_add_up_to_the_grand_total(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-15 10:00:00', 'Africa/Blantyre'));
        $user = $this->lecturer();
        $this->semester(3, '2026-06-30');
        \App\Models\AppSetting::set('scripts_per_hour', '10');
        $claim = $this->semesterClaim($user);
        $this->teaching($claim, '2026-03-02', 2);
        $this->teaching($claim, '2026-03-09', 2);
        $this->teaching($claim, '2026-04-06', 1.5);
        $claim->sessions()->create(['source' => 'manual', 'activity_type' => 'invigilation', 'invigilation_type' => 'exam', 'session_date' => '2026-05-12', 'hours' => 3, 'confirmed' => true]);
        // 25 scripts in March, 25 undated (falls in June, the claim's last month) at 10 per hour.
        $claim->sessions()->create(['source' => 'manual', 'activity_type' => 'marking', 'session_date' => '2026-03-20', 'script_count' => 25, 'hours' => 0, 'confirmed' => true]);
        $claim->sessions()->create(['source' => 'manual', 'activity_type' => 'marking', 'script_count' => 25, 'hours' => 0, 'confirmed' => true]);

        $claim = app(ClaimSubmissionService::class)->submit($claim, $user);

        $lecturerPage = $this->actingAs($user)->get(route('lecturer.claims.show', $claim))->assertOk();
        $lecturerPage->assertSee('Claim by month')->assertSee('March 2026')->assertSee('June 2026')->assertSee('Grand total');

        $months = app(\App\Services\ClaimReviewBuilder::class)->build($claim)->months;

        $this->assertSame(['March 2026', 'April 2026', 'May 2026', 'June 2026'], $months->pluck('label')->all());
        // March: 4 teaching + 3 marking hours (25 scripts); June: 2 marking (50 scripts = 5 in total, once rounded).
        $this->assertEquals([7.0, 1.5, 3.0, 2.0], $months->pluck('hours')->all());
        $this->assertEquals((float) $claim->total_hours, $months->sum('hours'));
        $this->assertEquals((float) $claim->total_amount, $months->sum('amount'));
    }

    public function test_the_dean_and_finance_screens_show_the_month_card(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-15 10:00:00', 'Africa/Blantyre'));
        $user = $this->lecturer();
        $this->semester(3, '2026-06-30');
        \App\Models\School::create(['id' => 1, 'code' => 'SCI', 'name' => 'Science']);
        \App\Models\Department::create(['id' => 1, 'code' => 'CS', 'name' => 'Computer Science', 'school_code' => 'SCI']);
        $claim = $this->semesterClaim($user);
        $this->teaching($claim, '2026-03-02');
        $this->teaching($claim, '2026-04-06');
        $claim = app(ClaimSubmissionService::class)->submit($claim, $user);

        $dean = User::factory()->create(['role' => UserRole::Dean, 'school_code' => 'SCI']);
        $claim->update(['status' => ClaimStatus::HodApproved]);
        $this->actingAs($dean)->get(route('dean.approvals.show', $claim))->assertOk()
            ->assertSee('Claim by month')->assertSee('March 2026')->assertSee('April 2026')->assertSee('Grand total');

        $finance = User::factory()->create(['role' => UserRole::Finance]);
        $claim->update(['status' => ClaimStatus::DeanApproved]);
        $this->actingAs($finance)->get(route('finance.approvals.show', $claim))->assertOk()
            ->assertSee('Claim by month')->assertSee('March 2026')->assertSee('April 2026')->assertSee('Grand total');
    }

    public function test_reviewers_see_the_months_and_the_pdf_has_a_summary_and_one_section_per_month(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-15 10:00:00', 'Africa/Blantyre'));
        $user = $this->lecturer();
        $this->semester(3, '2026-06-30');
        $claim = $this->semesterClaim($user);
        $this->teaching($claim, '2026-03-02');
        $this->teaching($claim, '2026-04-06');
        $claim = app(ClaimSubmissionService::class)->submit($claim, $user);

        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CS']);
        $this->actingAs($hod)->get(route('hod.approvals.show', $claim))->assertOk()
            ->assertSee('Claim by month')->assertSee('March 2026')->assertSee('April 2026')->assertSee('Grand total');

        $response = $this->actingAs($user)->get(route('claims.document', $claim));
        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));

        $builder = app(ClaimDocumentBuilder::class);
        $data = $builder->build($claim->fresh());
        $html = view('documents.semester-claim-form', ['data' => $data])->render();

        $this->assertStringContainsString('Whole semester claim: summary', $html);
        $this->assertSame(2, substr_count($html, 'class="month-section"'));
        $this->assertSame(1, substr_count($html, 'class="qr"'));
        $this->assertSame(1 + 2, $builder->pdf($data)->getDomPDF()->getCanvas()->get_page_count());
    }
}
