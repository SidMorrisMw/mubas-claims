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

    /** A March monthly claim: rows are added while it is a draft, then it moves to $status. */
    protected function monthly(User $user, string $status, string $reference, callable $fill): Claim
    {
        $claim = Claim::create(['lecturer_id' => $user->id, 'period_type' => 'monthly', 'period_start' => '2026-03-01', 'period_end' => '2026-03-31', 'status' => ClaimStatus::Draft]);
        $fill($claim);
        $claim->update(['status' => $status, 'reference' => $reference]);

        return $claim;
    }

    protected function duty(Claim $claim, array $extra = []): void
    {
        $claim->sessions()->create(array_merge([
            'source' => 'manual', 'activity_type' => 'invigilation', 'invigilation_type' => 'exam',
            'session_date' => '2026-03-10', 'hours' => 3, 'confirmed' => true,
        ], $extra));
    }

    public function test_a_duty_on_a_paid_monthly_claim_is_refused_in_the_semester_draft_and_at_submit(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-15 10:00:00', 'Africa/Blantyre'));
        $user = $this->lecturer();
        $this->semester(3, '2026-06-30');
        $this->monthly($user, 'paid', 'CLM-X-1', fn ($c) => $this->duty($c));

        $claim = $this->semesterClaim($user);
        $drafts = app(ClaimDraftService::class);
        $same = ['type' => 'invigilation', 'invigilation_type' => 'exam', 'date' => '2026-03-10', 'hours' => 3, 'description' => null, 'script_count' => null, 'evidence_path' => null, 'evidence_filename' => null];

        $this->assertTrue($drafts->dutyEntryClaimed($claim, $same));
        $this->assertTrue($drafts->dutyEntryClaimed($claim, ['hours' => '3.00'] + $same));
        $this->assertFalse($drafts->dutyEntryClaimed($claim, ['date' => '2026-03-11'] + $same));
        $this->assertFalse($drafts->dutyEntryClaimed($claim, ['hours' => 2.5] + $same));
        $this->assertFalse($drafts->dutyEntryClaimed($claim, ['type' => 'consultation', 'invigilation_type' => null] + $same));
        $this->assertFalse($drafts->dutyEntryClaimed($claim, ['invigilation_type' => 'deferred'] + $same));
        $this->assertFalse($drafts->dutyEntryClaimed($claim, ['is_odel' => true] + $same));

        // Typed on the draft, it is refused before anything is saved.
        $this->actingAs($user)->postJson(route('lecturer.claims.autosave', $claim), ['duties' => [$same]])->assertStatus(422);
        $this->assertSame(0, $claim->sessions()->count());
        $this->actingAs($user)->postJson(route('lecturer.claims.autosave', $claim), ['duties' => [['hours' => 2.5] + $same]])->assertOk();
        $this->assertSame(1, $claim->sessions()->count());
        $this->assertCount(0, $drafts->claimedRowsOf($claim));

        // A row that got there some other way is refused at submit.
        $this->duty($claim);
        $this->assertCount(1, $drafts->claimedRowsOf($claim));
        $this->expectException(\App\Exceptions\ClaimOverlapException::class);
        app(ClaimSubmissionService::class)->submit($claim, $user);
    }

    public function test_marking_is_not_blocked_and_the_notice_names_the_other_claim_and_its_scripts(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-15 10:00:00', 'Africa/Blantyre'));
        $user = $this->lecturer();
        $this->semester(3, '2026-06-30');

        $claim = $this->semesterClaim($user);
        $claim->sessions()->create(['source' => 'manual', 'activity_type' => 'marking', 'script_count' => 30, 'hours' => 0, 'confirmed' => true]);
        // Even a marking row that carries a date, identical on both claims, is not blocked.
        $marked = ['activity_type' => 'marking', 'invigilation_type' => null, 'script_count' => 30];
        $this->duty($claim, $marked);
        $monthly = $this->monthly($user, 'paid', 'CLM-X-1', function ($c) use ($marked) {
            $c->sessions()->create(['source' => 'manual', 'activity_type' => 'marking', 'script_count' => 30, 'hours' => 0, 'confirmed' => true]);
            $this->duty($c, $marked);
        });

        $this->assertCount(0, app(ClaimDraftService::class)->claimedRowsOf($claim));
        $this->assertSame([['reference' => 'CLM-X-1', 'scripts' => 60]], app(ClaimDraftService::class)->markingElsewhere($claim)->all());

        $this->actingAs($user)->get(route('lecturer.claims.summary', $claim))->assertOk()
            ->assertSee('Marking is already on CLM-X-1 (60 scripts)');

        // ...and the draft page itself, with the timetable unreachable.
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response([], 500)]);
        $this->actingAs($user)->get(route('lecturer.claims.sessions', ['period' => $claim->periodKey()]))->assertOk()
            ->assertSee('Marking is already on CLM-X-1 (60 scripts)');

        // A monthly claim never gets the notice.
        $this->assertCount(0, app(ClaimDraftService::class)->markingElsewhere($monthly));
    }

    public function test_a_session_whose_time_changed_but_overlaps_is_excluded_and_a_back_to_back_one_is_not(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-15 10:00:00', 'Africa/Blantyre'));
        $user = $this->lecturer();
        $this->semester(3, '2026-06-30');
        $this->monthly($user, 'submitted', 'CLM-X-1', fn ($c) => $this->teaching($c, '2026-03-02'));
        $claim = $this->semesterClaim($user);

        $row = fn (string $date, string $time, string $module = 'CS101', string $class = 'BSE1') => ['session_date' => Carbon::parse($date), 'module_code' => $module, 'class_code' => $class, 'time' => $time, 'semester_id' => 3];
        $fresh = collect([
            $row('2026-03-02', '08:00 - 10:00'),
            $row('2026-03-02', '09:20 - 11:10'),
            $row('2026-03-02', '05:30 - 07:30'),
            $row('2026-03-02', '07:30 - 09:20', 'CS102'),
            $row('2026-03-02', '07:30 - 09:20', 'CS101', 'BSE2'),
            $row('2026-03-09', '07:30 - 09:20'),
            $row('2026-03-02', '07:30 - 09:20'),
        ]);

        $kept = app(ClaimDraftService::class)->limitToClaim($claim, $fresh)
            ->map(fn ($s) => $s['session_date']->toDateString().' '.$s['time'].' '.$s['module_code'].' '.$s['class_code'])->all();

        $this->assertSame([
            '2026-03-02 09:20 - 11:10 CS101 BSE1',
            '2026-03-02 05:30 - 07:30 CS101 BSE1',
            '2026-03-02 07:30 - 09:20 CS102 BSE1',
            '2026-03-02 07:30 - 09:20 CS101 BSE2',
            '2026-03-09 07:30 - 09:20 CS101 BSE1',
        ], $kept);

        // The same ticked row on the draft is refused at submit; a back-to-back one is not.
        $this->teaching($claim, '2026-03-02', 2, ['time' => '08:00 - 10:00']);
        $this->assertCount(1, app(ClaimDraftService::class)->claimedRowsOf($claim));
        $claim->sessions()->delete();
        $this->teaching($claim, '2026-03-02', 2, ['time' => '09:20 - 11:10']);
        $this->assertCount(0, app(ClaimDraftService::class)->claimedRowsOf($claim));
    }

    public function test_rejected_and_archived_claims_never_block_sessions_or_duties(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-15 10:00:00', 'Africa/Blantyre'));
        $user = $this->lecturer();
        $this->semester(3, '2026-06-30');
        $claim = $this->semesterClaim($user);
        $this->teaching($claim, '2026-03-02');
        $this->duty($claim);

        $this->monthly($user, 'rejected', 'CLM-X-3', function ($c) {
            $this->teaching($c, '2026-03-02');
            $this->duty($c);
        });
        $this->assertCount(0, app(ClaimDraftService::class)->claimedRowsOf($claim));

        $archived = $this->monthly($user, 'submitted', 'CLM-X-4', function ($c) {
            $this->teaching($c, '2026-03-02');
            $this->duty($c);
        });
        $archived->forceFill(['archived_at' => now()])->save();
        $this->assertCount(0, app(ClaimDraftService::class)->claimedRowsOf($claim));

        $archived->forceFill(['archived_at' => null])->save();
        $this->assertCount(2, app(ClaimDraftService::class)->claimedRowsOf($claim));
    }
}
