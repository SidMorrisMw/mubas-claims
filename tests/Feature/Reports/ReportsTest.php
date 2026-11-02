<?php

namespace Tests\Feature\Reports;

use App\Enums\ApprovalDecision;
use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\Department;
use App\Models\School;
use App\Models\Semester;
use App\Models\User;
use App\Services\Days;
use App\Services\ReportBuilder;
use App\Services\ReportFilters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The Reports page and PDF. "Today" is 15 Nov 2026, 10:00.
 */
class ReportsTest extends TestCase
{
    use RefreshDatabase;

    protected User $lecturer;

    protected User $otherLecturer;

    protected User $hod;

    protected User $dean;

    protected User $finance;

    protected User $admin;

    protected int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-15 10:00:00');

        School::create(['id' => 1, 'code' => 'SCI', 'name' => 'School of Science']);
        School::create(['id' => 2, 'code' => 'ART', 'name' => 'School of Arts']);
        Department::create(['id' => 1, 'code' => 'CS', 'name' => 'Computer Science', 'school_code' => 'SCI']);
        Department::create(['id' => 2, 'code' => 'IS', 'name' => 'Information Systems', 'school_code' => 'SCI']);
        Department::create(['id' => 3, 'code' => 'LIT', 'name' => 'Literature', 'school_code' => 'ART']);

        Semester::create(['external_id' => 1, 'name' => 'Semester 1, 2026/2027', 'start_date' => '2026-09-01', 'end_date' => '2026-12-31', 'semester_number' => 1]);
        Semester::create(['external_id' => 2, 'name' => 'Semester 2, 2026/2027', 'start_date' => '2027-01-01', 'end_date' => '2027-05-31', 'semester_number' => 2]);

        $this->lecturer = $this->lecturer('Lecturer One', 'CS');
        $this->otherLecturer = $this->lecturer('Lecturer Two', 'CS');
        $this->hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CS', 'name' => 'Head CS']);
        $this->dean = User::factory()->create(['role' => UserRole::Dean, 'school_code' => 'SCI', 'name' => 'Dean Science']);
        $this->finance = User::factory()->create(['role' => UserRole::Finance, 'name' => 'Finance Officer']);
        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'name' => 'Admin']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function lecturer(string $name, string $dept): User
    {
        return User::factory()->create(['role' => UserRole::Lecturer, 'department_code' => $dept, 'name' => $name, 'qualification' => 'Bachelors']);
    }

    /**
     * A claim with one confirmed timetable session on $workDate in the
     * given semester, and the approvals its status implies.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function claim(User $lecturer, string $status, int $amount = 40000, string $workDate = '2026-10-10', int $semester = 1, array $attributes = [], ?string $paymentRef = null): Claim
    {
        $this->seq++;

        // hod_at and dean_at are approval dates, not claim columns.
        $approvalDates = array_intersect_key($attributes, ['hod_at' => 1, 'dean_at' => 1]);
        $attributes = array_diff_key($attributes, $approvalDates);

        $claim = Claim::create([
            'lecturer_id' => $lecturer->id, 'period_type' => 'monthly',
            'period_start' => $workDate, 'period_end' => $workDate, 'period_label' => 'Period '.$this->seq,
            'status' => 'draft',
        ]);

        Claim::whereKey($claim->id)->update($attributes + [
            'status' => $status,
            'qualification_snapshot' => 'Bachelors', 'rate_snapshot' => 8000,
            'total_hours' => 5, 'total_amount' => $amount,
            'reference' => sprintf('CLM-T-%04d', $this->seq),
            'submitted_at' => Carbon::now()->subDays(30),
        ]);

        DB::table('claim_sessions')->insert([
            'claim_id' => $claim->id, 'source' => 'timetable', 'activity_type' => 'teaching',
            'session_date' => $workDate, 'semester_id' => $semester, 'hours' => 5, 'confirmed' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $decide = fn (ApprovalStage $stage, $at, ?string $pay = null) => ClaimApproval::create([
            'claim_id' => $claim->id, 'approver_id' => User::factory()->create(['role' => UserRole::Hod])->id,
            'stage' => $stage, 'decision' => ApprovalDecision::Approved, 'decided_at' => $at, 'payment_reference' => $pay,
        ]);
        $pending = fn (ApprovalStage $stage) => ClaimApproval::create(['claim_id' => $claim->id, 'approver_id' => null, 'stage' => $stage, 'decision' => null]);

        match ($status) {
            'submitted' => $pending(ApprovalStage::Hod),
            'hod_approved' => [$decide(ApprovalStage::Hod, $approvalDates['hod_at'] ?? Carbon::now()->subDays(2)), $pending(ApprovalStage::Dean)],
            'dean_approved' => [
                $decide(ApprovalStage::Hod, Carbon::now()->subDays(25)),
                $decide(ApprovalStage::Dean, $approvalDates['dean_at'] ?? Carbon::now()->subDays(3)),
                $pending(ApprovalStage::Finance),
            ],
            'paid' => [
                $decide(ApprovalStage::Hod, Carbon::now()->subDays(25)),
                $decide(ApprovalStage::Dean, Carbon::now()->subDays(20)),
                $decide(ApprovalStage::Finance, $attributes['paid_at'] ?? Carbon::now()->subDays(5), $paymentRef ?? 'PV-'.$this->seq),
            ],
            'rejected' => ClaimApproval::create([
                'claim_id' => $claim->id, 'approver_id' => $this->hod->id, 'stage' => ApprovalStage::Hod,
                'decision' => ApprovalDecision::Rejected, 'decided_at' => Carbon::now()->subDays(4), 'comment' => 'Hours do not match the timetable',
            ]),
            default => null,
        };

        return $claim->fresh();
    }

    protected function report(User $user, ReportFilters $filters = new ReportFilters): array
    {
        return app(ReportBuilder::class)->build($user, $filters)->body;
    }

    // Role scoping

    public function test_a_lecturer_sees_only_their_own_claims(): void
    {
        $own = $this->claim($this->lecturer, 'paid', 30000);
        $this->claim($this->lecturer, 'submitted', 12000);
        $other = $this->claim($this->otherLecturer, 'paid', 99000);

        $this->actingAs($this->lecturer)->get(route('reports.show'))
            ->assertOk()->assertSee($own->reference)->assertDontSee($other->reference);

        $body = $this->report($this->lecturer);

        $this->assertSame(30000.0, $body['paid_amount']);
        $this->assertSame(12000.0, $body['pending_amount']);
        $this->assertCount(2, $body['claims']);
    }

    public function test_a_lecturer_average_days_from_submitted_to_paid(): void
    {
        $this->claim($this->lecturer, 'paid', 1000, attributes: ['submitted_at' => '2026-11-01 08:00:00', 'paid_at' => '2026-11-05 08:00:00']);
        $this->claim($this->lecturer, 'paid', 1000, attributes: ['submitted_at' => '2026-11-01 08:00:00', 'paid_at' => '2026-11-07 08:00:00']);

        $this->assertSame(5.0, $this->report($this->lecturer)['average_days_to_paid']);
    }

    public function test_a_hod_sees_only_their_department(): void
    {
        $mine = $this->claim($this->lecturer, 'submitted', 20000);
        $isLecturer = $this->lecturer('Lecturer IS', 'IS');
        $theirs = $this->claim($isLecturer, 'submitted', 50000);

        $this->actingAs($this->hod)->get(route('reports.show'))
            ->assertOk()->assertSee($mine->reference)->assertDontSee($theirs->reference)
            ->assertSee('Computer Science (CS)');

        $body = $this->report($this->hod);

        $this->assertSame(20000.0, $body['totals']['amount']);
        $this->assertCount(1, $body['waiting']);
    }

    public function test_a_hod_waiting_list_is_oldest_first_and_rejection_reasons_show_when_stored(): void
    {
        $this->claim($this->lecturer, 'submitted', 1000, attributes: ['submitted_at' => Carbon::now()->subDays(3)]);
        $this->claim($this->otherLecturer, 'submitted', 1000, attributes: ['submitted_at' => Carbon::now()->subDays(9)]);
        $this->claim($this->lecturer, 'rejected', 1000);

        $body = $this->report($this->hod);

        $this->assertSame([9, 3], $body['waiting']->pluck('days')->all());
        $this->assertSame(1, $body['rejection_count']);
        $this->assertSame('Hours do not match the timetable', $body['rejections'][0]['reason']);
    }

    public function test_a_dean_sees_only_their_school(): void
    {
        $mine = $this->claim($this->lecturer, 'hod_approved', 20000);
        $arts = $this->lecturer('Lecturer Arts', 'LIT');
        $theirs = $this->claim($arts, 'hod_approved', 50000);

        $this->actingAs($this->dean)->get(route('reports.show'))
            ->assertOk()->assertSee($mine->reference)->assertDontSee($theirs->reference)
            ->assertSee('School of Science (SCI)')->assertDontSee('Literature (LIT)');

        $body = $this->report($this->dean);

        $this->assertSame(20000.0, $body['totals']['amount']);
        $this->assertSame(1, $body['stages']['With the Dean']);
    }

    public function test_finance_sees_every_school(): void
    {
        $this->claim($this->lecturer, 'dean_approved', 20000);
        $this->claim($this->lecturer('Lecturer Arts', 'LIT'), 'dean_approved', 50000);

        $this->actingAs($this->finance)->get(route('reports.show'))->assertOk();

        $this->assertSame(70000.0, $this->report($this->finance)['backlog_amount']);
    }

    // Filters

    public function test_the_month_claimed_for_filter_changes_the_totals(): void
    {
        $this->claim($this->lecturer, 'paid', 10000, '2026-10-10');
        $this->claim($this->lecturer, 'paid', 25000, '2026-11-03');

        $this->assertSame(35000.0, $this->report($this->lecturer)['paid_amount']);
        $this->assertSame(10000.0, $this->report($this->lecturer, new ReportFilters(month: '2026-10'))['paid_amount']);
        $this->assertSame(25000.0, $this->report($this->lecturer, new ReportFilters(month: '2026-11'))['paid_amount']);
    }

    public function test_the_month_paid_filter_uses_the_payment_date_not_the_work_date(): void
    {
        $this->claim($this->lecturer, 'paid', 10000, '2026-09-10', attributes: ['paid_at' => '2026-10-20 08:00:00']);
        $this->claim($this->lecturer, 'paid', 25000, '2026-10-10', attributes: ['paid_at' => '2026-11-04 08:00:00']);

        $paidOct = new ReportFilters(month: '2026-10', basis: ReportFilters::BASIS_PAID);
        $claimedOct = new ReportFilters(month: '2026-10', basis: ReportFilters::BASIS_CLAIMED);

        $this->assertSame(10000.0, $this->report($this->finance, $paidOct)['paid_amount']);
        $this->assertSame(25000.0, $this->report($this->finance, $claimedOct)['paid_amount']);
    }

    public function test_a_month_paid_filter_does_not_empty_the_open_backlog(): void
    {
        $this->claim($this->lecturer, 'dean_approved', 15000);

        $body = $this->report($this->finance, new ReportFilters(month: '2026-10', basis: ReportFilters::BASIS_PAID));

        $this->assertSame(1, $body['backlog_count']);
    }

    public function test_all_semesters_combines_two_semesters(): void
    {
        $this->claim($this->lecturer, 'paid', 10000, '2026-10-10', semester: 1);
        $this->claim($this->lecturer, 'paid', 25000, '2027-02-10', semester: 2);

        $all = $this->report($this->lecturer);
        $first = $this->report($this->lecturer, new ReportFilters(semester: 1));
        $second = $this->report($this->lecturer, new ReportFilters(semester: 2));

        $this->assertSame(35000.0, $all['paid_amount']);
        $this->assertSame(10000.0, $first['paid_amount']);
        $this->assertSame(25000.0, $second['paid_amount']);
        $this->assertSame($all['paid_amount'], $first['paid_amount'] + $second['paid_amount']);
    }

    public function test_the_department_filter_narrows_dean_and_finance_but_never_widens_a_dean(): void
    {
        $this->claim($this->lecturer, 'paid', 10000);
        $this->claim($this->lecturer('Lecturer IS', 'IS'), 'paid', 25000);
        $this->claim($this->lecturer('Lecturer Arts', 'LIT'), 'paid', 70000);

        $this->assertSame(10000.0, $this->report($this->dean, new ReportFilters(department: 'CS'))['totals']['amount']);
        $this->assertSame(35000.0, $this->report($this->dean, new ReportFilters(department: 'LIT'))['totals']['amount'], 'a department outside the school is ignored');
        $this->assertSame(70000.0, $this->report($this->finance, new ReportFilters(department: 'LIT'))['paid_amount']);
    }

    public function test_a_hod_cannot_widen_their_report_with_a_department_parameter(): void
    {
        $this->claim($this->lecturer('Lecturer IS', 'IS'), 'submitted', 25000);

        $this->actingAs($this->hod)->get(route('reports.show', ['department' => 'IS']))->assertOk();

        $this->assertSame(0, $this->report($this->hod, new ReportFilters(department: 'IS'))['totals']['claims']);
    }

    // Finance figures

    public function test_the_backlog_total_and_ageing_buckets(): void
    {
        $now = Carbon::now();

        foreach ([[0, 1000], [7, 2000], [8, 4000], [14, 8000], [15, 16000], [40, 32000]] as [$daysAgo, $amount]) {
            $this->claim($this->lecturer, 'dean_approved', $amount, attributes: ['dean_at' => $now->copy()->subDays($daysAgo)]);
        }
        $this->claim($this->lecturer, 'paid', 99999);

        $body = $this->report($this->finance);

        $this->assertSame(6, $body['backlog_count']);
        $this->assertSame(63000.0, $body['backlog_amount']);
        $this->assertSame(['count' => 2, 'amount' => 3000.0], $body['buckets']['0-7 days']);
        $this->assertSame(['count' => 2, 'amount' => 12000.0], $body['buckets']['8-14 days']);
        $this->assertSame(['count' => 2, 'amount' => 48000.0], $body['buckets']['15+ days']);
        $this->assertSame([40, 15, 14, 8, 7, 0], $body['backlog']->pluck('days')->all());
    }

    public function test_paid_summary_and_reconciliation_rows(): void
    {
        $this->claim($this->lecturer, 'paid', 10000, attributes: ['paid_at' => '2026-10-20 08:00:00'], paymentRef: 'PV-100');
        $this->claim($this->lecturer('Lecturer IS', 'IS'), 'paid', 25000, attributes: ['paid_at' => '2026-11-04 08:00:00'], paymentRef: 'PV-200');

        $body = $this->report($this->finance);

        $this->assertSame(2, $body['paid_count']);
        $this->assertSame(35000.0, $body['paid_amount']);
        $this->assertSame(['October 2026', 'November 2026'], $body['paid_by_month']->pluck('month')->all());
        $this->assertSame(['Computer Science (CS)', 'Information Systems (IS)'], $body['paid_by_department']->pluck('department')->all());
        $this->assertSame(['PV-100', 'PV-200'], $body['reconciliation']->pluck('payment_reference')->all());
        $this->assertSame('Lecturer One', $body['reconciliation'][0]['lecturer']);
    }

    public function test_the_dean_report_counts_stages_and_ages_the_oldest_waiting_claim(): void
    {
        $this->claim($this->lecturer, 'submitted');
        $this->claim($this->lecturer, 'hod_approved', attributes: ['hod_at' => Carbon::now()->subDays(6)]);
        $this->claim($this->otherLecturer, 'hod_approved', attributes: ['hod_at' => Carbon::now()->subDays(12)]);
        $this->claim($this->lecturer, 'dean_approved');
        $this->claim($this->lecturer, 'paid');

        $body = $this->report($this->dean);

        $this->assertSame(['With the HOD' => 1, 'With the Dean' => 2, 'With Finance' => 1, 'Paid' => 1], $body['stages']);
        $this->assertSame([12, 6], $body['oldest']->pluck('days')->all());
        $this->assertSame('Computer Science (CS)', $body['oldest'][0]['department']);
    }

    // Figures that used to sit on the dashboards

    public function test_the_lecturer_report_carries_the_last_payment_with_its_reference_and_paid_by_month(): void
    {
        $this->claim($this->lecturer, 'paid', 40000, attributes: ['paid_at' => '2026-10-31 23:30:00'], paymentRef: 'PV-NEW');   // 1 Nov in Blantyre
        $this->claim($this->lecturer, 'paid', 10000, attributes: ['paid_at' => '2026-10-31 21:30:00'], paymentRef: 'PV-OLD');   // 31 Oct in Blantyre
        $this->claim($this->lecturer, 'submitted', 5000);
        $this->claim($this->otherLecturer, 'paid', 900000, attributes: ['paid_at' => '2026-11-10 09:00:00'], paymentRef: 'PV-OTHER');

        $body = $this->report($this->lecturer);

        $this->assertSame(['amount' => 40000.0, 'paid_on' => '1 Nov 2026', 'payment_reference' => 'PV-NEW'], $body['last_payment']);
        $this->assertSame(['October 2026' => 10000.0, 'November 2026' => 40000.0], $body['paid_by_month']->pluck('amount', 'month')->all());
        $this->assertContains('PV-OLD', $body['claims']->pluck('payment_reference')->all());

        $this->actingAs($this->lecturer)->get(route('reports.show'))->assertOk()
            ->assertSee('Last payment')->assertSee('payment reference PV-NEW')->assertSee('Payment reference')->assertSee('November 2026');
    }

    public function test_a_lecturer_with_no_payments_has_no_last_payment(): void
    {
        $this->claim($this->lecturer, 'submitted');

        $this->assertNull($this->report($this->lecturer)['last_payment']);
        $this->actingAs($this->lecturer)->get(route('reports.show'))->assertOk()->assertSee('No payments yet');
    }

    public function test_the_hod_report_carries_waiting_by_lecturer_status_totals_average_days_and_paid_by_month(): void
    {
        $this->claim($this->lecturer, 'submitted', attributes: ['submitted_at' => Carbon::now()->subDays(10)]);
        $this->claim($this->lecturer, 'submitted', attributes: ['submitted_at' => Carbon::now()->subDays(2)]);
        $this->claim($this->otherLecturer, 'submitted', attributes: ['submitted_at' => Carbon::now()->subDays(4)]);
        $this->claim($this->otherLecturer, 'hod_approved');
        $this->claim($this->lecturer, 'paid', attributes: ['submitted_at' => '2026-11-01 08:00:00', 'paid_at' => '2026-11-03 08:00:00']);
        $this->claim($this->lecturer, 'paid', attributes: ['submitted_at' => '2026-11-01 08:00:00', 'paid_at' => '2026-11-05 08:00:00']);
        // Another department never counts.
        $this->claim($this->lecturer('Outsider', 'IS'), 'submitted');

        $body = $this->report($this->hod);

        $this->assertSame(
            [['lecturer' => 'Lecturer One', 'claims' => 2, 'oldest_days' => 10], ['lecturer' => 'Lecturer Two', 'claims' => 1, 'oldest_days' => 4]],
            $body['waiting_by_lecturer']->all()
        );
        $this->assertSame(['Submitted' => 3, 'Approved by HOD' => 1, 'Paid' => 2], $body['by_status']->pluck('claims', 'status')->all());
        $this->assertSame(3.0, $body['average_days_to_paid']);
        $this->assertSame(['November 2026' => 80000.0], $body['paid_by_month']->pluck('amount', 'month')->all());

        $this->actingAs($this->hod)->get(route('reports.show'))->assertOk()
            ->assertSee('Waiting for the HOD, by lecturer')->assertSee('Claims by status')->assertSee('3 days');
    }

    public function test_the_hod_report_average_days_is_empty_when_nothing_is_paid(): void
    {
        $this->claim($this->lecturer, 'submitted');

        $body = $this->report($this->hod);

        $this->assertNull($body['average_days_to_paid']);
        $this->assertTrue($body['paid_by_month']->isEmpty());
    }

    public function test_the_dean_report_carries_committed_spend_and_paid_by_month(): void
    {
        $this->claim($this->lecturer, 'dean_approved', 40000);
        $this->claim($this->lecturer('Is Person', 'IS'), 'dean_approved', 24000);
        $this->claim($this->lecturer, 'paid', 50000, attributes: ['paid_at' => '2026-10-31 23:30:00']);
        $this->claim($this->lecturer, 'rejected', 30000);
        $this->claim($this->lecturer, 'hod_approved', 10000);
        $this->claim($this->lecturer('Other School', 'LIT'), 'dean_approved', 999000);

        $body = $this->report($this->dean);

        $this->assertSame(64000.0, $body['committed_total']);
        $this->assertSame(['Computer Science (CS)' => 40000.0, 'Information Systems (IS)' => 24000.0], $body['committed']->pluck('amount', 'department')->all());
        $this->assertSame(['November 2026' => 50000.0], $body['paid_by_month']->pluck('amount', 'month')->all());

        $this->actingAs($this->dean)->get(route('reports.show'))->assertOk()
            ->assertSee('Committed, approved by the Dean')->assertSee('MWK 64,000.00')->assertSee('Hours by duty type')->assertSee('Paid by month');
    }

    public function test_the_dean_report_hours_by_type_use_stored_rows_and_round_marking_once_per_claim(): void
    {
        $claim = Claim::create(['lecturer_id' => $this->lecturer->id, 'period_type' => 'monthly', 'period_start' => '2026-10-01', 'period_end' => '2026-10-31', 'status' => 'draft']);
        foreach ([
            ['source' => 'timetable', 'activity_type' => 'teaching', 'hours' => 4],
            ['source' => 'manual', 'activity_type' => 'marking', 'script_count' => 10, 'hours' => 0],
            ['source' => 'manual', 'activity_type' => 'marking', 'script_count' => 20, 'hours' => 0],
            ['source' => 'manual', 'activity_type' => 'invigilation', 'hours' => 3, 'invigilation_type' => 'exam', 'session_date' => '2026-10-05'],
            ['source' => 'manual', 'activity_type' => 'consultation', 'hours' => 2],
            ['source' => 'manual', 'activity_type' => 'other', 'hours' => 6, 'is_odel' => true],
        ] as $row) {
            $claim->sessions()->create($row + ['confirmed' => true]);
        }
        Claim::whereKey($claim->id)->update(['status' => 'submitted', 'scripts_per_hour_snapshot' => 6, 'reference' => 'CLM-X', 'total_hours' => 20, 'total_amount' => 160000]);
        // A claim in another school adds nothing.
        $other = Claim::create(['lecturer_id' => $this->lecturer('Other School', 'LIT')->id, 'period_type' => 'monthly', 'period_start' => '2026-10-01', 'period_end' => '2026-10-31', 'status' => 'draft']);
        $other->sessions()->create(['source' => 'timetable', 'activity_type' => 'teaching', 'hours' => 50, 'confirmed' => true]);
        Claim::whereKey($other->id)->update(['status' => 'submitted', 'reference' => 'CLM-Y']);

        $hours = $this->report($this->dean)['hours_by_type'];

        $this->assertSame(4.0, $hours['teaching']);
        $this->assertSame(5.0, $hours['marking']);   // 30 scripts / 6, rounded once, not 2 + 3
        $this->assertSame(3.0, $hours['invigilation']);
        $this->assertSame(6.0, $hours['odel']);
        $this->assertSame(2.0, $hours['other']);
    }

    // Page and PDF access

    public function test_the_pdf_is_returned_for_the_four_roles(): void
    {
        $this->claim($this->lecturer, 'paid');
        $this->claim($this->lecturer, 'dean_approved');

        foreach ([$this->lecturer, $this->hod, $this->dean, $this->finance] as $user) {
            $response = $this->actingAs($user)->get(route('reports.pdf', ['semester' => 1, 'month' => '2026-10']));

            $response->assertOk();
            $this->assertStringStartsWith('application/pdf', $response->headers->get('Content-Type'), $user->role->value);
            $this->assertStringStartsWith('%PDF', $response->getContent());
        }
    }

    public function test_an_admin_is_forbidden_from_the_page_and_the_pdf(): void
    {
        $this->actingAs($this->admin)->get(route('reports.show'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('reports.pdf'))->assertForbidden();
    }

    public function test_a_guest_is_sent_to_login(): void
    {
        $this->get(route('reports.show'))->assertRedirect(route('login'));
        $this->get(route('reports.pdf'))->assertRedirect(route('login'));
    }

    public function test_the_sidebar_has_a_reports_link_for_the_four_roles_but_not_admin(): void
    {
        $this->claim($this->lecturer, 'paid');

        foreach ([$this->lecturer, $this->hod, $this->dean, $this->finance] as $user) {
            $this->actingAs($user)->get(route('reports.show'))->assertSee(route('reports.show'), false);
        }

        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->assertDontSee(route('reports.show'), false);
    }

    public function test_the_page_download_link_carries_the_chosen_filters(): void
    {
        $this->claim($this->lecturer, 'paid');

        $this->actingAs($this->finance)->get(route('reports.show', ['semester' => 1, 'month' => '2026-10', 'basis' => 'paid', 'department' => 'CS']))
            ->assertOk()
            ->assertSee(e(route('reports.pdf', ['semester' => 1, 'month' => '2026-10', 'basis' => 'paid', 'department' => 'CS'])), false);
    }

    // Charts and honest labels

    public function test_every_role_page_carries_its_charts_and_the_pdf_still_generates(): void
    {
        $this->claim($this->lecturer, 'paid', 30000, attributes: ['paid_at' => Carbon::now()->subDays(5)]);
        $this->claim($this->lecturer, 'submitted', 12000);
        $this->claim($this->lecturer, 'hod_approved', 8000);
        $this->claim($this->lecturer, 'dean_approved', 9000, attributes: ['dean_at' => Carbon::now()->subDays(20)]);
        $this->claim($this->lecturer, 'rejected', 5000);

        $charts = [
            'lecturer' => [$this->lecturer, ['Claims per status', 'Amount paid per month, in MWK']],
            'hod' => [$this->hod, ['Claims per status', 'Amount paid per month, in MWK']],
            'dean' => [$this->dean, ['Claims per stage', 'Average days per completed stage', 'Amount paid per month, in MWK', 'Amount per department, largest first, in MWK']],
            'finance' => [$this->finance, ['Amount awaiting payment by age since Dean approval, in MWK', 'Amount paid per month, in MWK', 'Amount paid per department, largest first, in MWK']],
        ];

        foreach ($charts as $role => [$user, $captions]) {
            $page = $this->actingAs($user)->get(route('reports.show'))->assertOk();

            foreach ($captions as $caption) {
                $page->assertSee($caption);
            }
            $page->assertSee('class="rb-bar', false)->assertDontSee('No data yet');

            $pdf = $this->actingAs($user)->get(route('reports.pdf'));
            $pdf->assertOk();
            $this->assertStringStartsWith('application/pdf', $pdf->headers->get('Content-Type'), $role);
            $this->assertStringStartsWith('%PDF', $pdf->getContent(), $role);
        }
    }

    public function test_the_finance_backlog_chart_uses_the_warning_colour_only_for_the_oldest_bucket(): void
    {
        $this->claim($this->lecturer, 'dean_approved', 9000, attributes: ['dean_at' => Carbon::now()->subDays(20)]);

        $html = $this->actingAs($this->finance)->get(route('reports.show'))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'rb-bar warn'));
        $this->assertMatchesRegularExpression('#15\+ days</td>\s*<td class="rb-track">\s*<div class="rb-bar warn"#', $html);
    }

    public function test_empty_selections_show_no_data_yet_and_the_paid_sections_do_not_vanish(): void
    {
        foreach ([$this->lecturer, $this->hod, $this->dean, $this->finance] as $user) {
            $this->actingAs($user)->get(route('reports.show'))->assertOk()
                ->assertSee('Paid by month')
                ->assertSee('No data yet')
                ->assertSee('Nothing has been paid in this selection.');
        }

        $this->actingAs($this->finance)->get(route('reports.show'))->assertSee('Paid by department');
    }

    public function test_averages_say_how_many_claims_they_are_based_on(): void
    {
        $this->claim($this->lecturer, 'paid', 30000, attributes: ['paid_at' => Carbon::now()->subDays(5)]);
        $this->claim($this->lecturer, 'paid', 20000, '2026-10-11', attributes: ['paid_at' => Carbon::now()->subDays(4)]);

        $this->assertSame(2, $this->report($this->lecturer)['average_days_to_paid_count']);
        $this->assertSame(2, $this->report($this->hod)['average_days_to_paid_count']);
        $this->assertSame(2, $this->report($this->dean)['stage_days_claims']['HOD']);

        $this->actingAs($this->lecturer)->get(route('reports.show'))->assertSee('based on 2 claims');
        $this->actingAs($this->hod)->get(route('reports.show'))->assertSee('based on 2 claims');
        $this->actingAs($this->dean)->get(route('reports.show'))
            ->assertSee('based on 2 claims')
            ->assertSee('Counts completed stages only');
    }

    public function test_a_stage_with_no_completed_claims_says_so_instead_of_showing_zero(): void
    {
        $this->claim($this->lecturer, 'hod_approved', 12000);

        $this->assertSame(0, $this->report($this->dean)['stage_days_claims']['Finance']);
        $this->actingAs($this->dean)->get(route('reports.show'))->assertOk()->assertSee('(no completed claims)');
    }

    public function test_the_hod_rejection_line_counts_rejections_and_those_with_a_reason(): void
    {
        $claim = $this->claim($this->lecturer, 'rejected', 5000);
        ClaimApproval::create([
            'claim_id' => $claim->id, 'approver_id' => $this->hod->id, 'stage' => ApprovalStage::Hod,
            'decision' => ApprovalDecision::Rejected, 'decided_at' => Carbon::now()->subDays(1), 'comment' => null,
        ]);

        $this->actingAs($this->hod)->get(route('reports.show'))->assertOk()->assertSee('2 rejections, 1 with a recorded reason.');
    }

    public function test_the_month_paid_basis_explains_that_open_claim_sections_ignore_the_month(): void
    {
        $this->claim($this->lecturer, 'submitted', 12000);
        $query = ['month' => '2026-10', 'basis' => 'paid'];

        foreach ([$this->hod, $this->dean, $this->finance] as $user) {
            $this->actingAs($user)->get(route('reports.show', $query))->assertOk()
                ->assertSee('Filter by is set to month paid')
                ->assertSee('not only those of the month');
            $this->actingAs($user)->get(route('reports.show', ['month' => '2026-10']))->assertDontSee('Filter by is set to month paid');
            $this->actingAs($user)->get(route('reports.show', ['basis' => 'paid']))->assertDontSee('Filter by is set to month paid');
        }
    }

    public function test_a_claim_worked_in_august_and_paid_in_october_follows_the_chosen_basis(): void
    {
        $this->claim($this->lecturer, 'paid', 30000, '2026-08-12', attributes: ['paid_at' => '2026-10-15 08:00:00']);
        $builder = app(ReportBuilder::class);

        $august = new ReportFilters(month: '2026-08');
        $octoberClaimed = new ReportFilters(month: '2026-10');
        $octoberPaid = new ReportFilters(month: '2026-10', basis: ReportFilters::BASIS_PAID);
        $augustPaid = new ReportFilters(month: '2026-08', basis: ReportFilters::BASIS_PAID);

        // Claimed for August: found in August, paid in October, and not found in October.
        $body = $builder->build($this->finance, $august)->body;
        $this->assertSame(1, $body['paid_count']);
        $this->assertSame('October 2026', $body['paid_by_month']->first()['month']);
        $this->assertSame(0, $builder->build($this->finance, $octoberClaimed)->body['paid_count']);

        // Paid in October: found in October, not in August.
        $body = $builder->build($this->finance, $octoberPaid)->body;
        $this->assertSame(1, $body['paid_count']);
        $this->assertSame(30000.0, $body['paid_amount']);
        $this->assertCount(1, $body['reconciliation']);
        $this->assertSame(1, $builder->build($this->hod, $octoberPaid)->body['totals']['claims']);
        $this->assertSame(0, $builder->build($this->finance, $augustPaid)->body['paid_count']);
        $this->assertSame(0, $builder->build($this->hod, $augustPaid)->body['totals']['claims']);

        $this->assertSame('Showing claims claimed for August 2026.', $builder->build($this->finance, $august)->filterSentence);
        $this->assertSame('Showing claims paid in October 2026.', $builder->build($this->finance, $octoberPaid)->filterSentence);
        $this->assertSame('Month paid', $builder->build($this->finance, $octoberPaid)->filterSummary['Filter by']);

        // The page: the claimed basis explains the payment month, the paid basis states the filter.
        $this->actingAs($this->finance)->get(route('reports.show', ['month' => '2026-08']))->assertOk()
            ->assertSee('When these claims were paid')
            ->assertSee('Showing claims claimed for August 2026.')
            ->assertSee('October 2026');
        $this->actingAs($this->finance)->get(route('reports.show', ['month' => '2026-10', 'basis' => 'paid']))->assertOk()
            ->assertSee('Showing claims paid in October 2026.')
            ->assertDontSee('When these claims were paid')
            ->assertSee('Paid by month')
            ->assertSee('Filter by');
        $this->actingAs($this->finance)->get(route('reports.pdf', ['month' => '2026-10', 'basis' => 'paid']))->assertOk();
    }

    public function test_the_pdf_generates_with_the_month_paid_basis_and_empty_data(): void
    {
        foreach ([$this->lecturer, $this->hod, $this->dean, $this->finance] as $user) {
            $response = $this->actingAs($user)->get(route('reports.pdf', ['month' => '2026-10', 'basis' => 'paid']));

            $response->assertOk();
            $this->assertStringStartsWith('%PDF', $response->getContent());
        }
    }

    public function test_the_report_pdf_embeds_only_the_glyphs_it_uses_so_it_stays_small(): void
    {
        $this->claim($this->lecturer, 'paid', 30000, attributes: ['paid_at' => Carbon::now()->subDays(5)]);

        foreach ([$this->lecturer, $this->hod, $this->dean, $this->finance] as $user) {
            $pdf = $this->actingAs($user)->get(route('reports.pdf'))->assertOk()->getContent();

            // Whole DejaVu fonts made this about 880 KB; subsetted it is about 30 KB, plus the small crest.
            $this->assertLessThan(100000, strlen($pdf), $user->role->value.' report PDF is '.strlen($pdf).' bytes');
        }
    }

    // Masthead, needs attention, headline figures, change and tidy-up

    public function test_the_masthead_carries_the_crest_on_the_page_and_in_every_pdf(): void
    {
        $this->claim($this->lecturer, 'paid', 30000, attributes: ['paid_at' => Carbon::now()->subDays(5)]);

        foreach ([$this->lecturer, $this->hod, $this->dean, $this->finance] as $user) {
            $this->actingAs($user)->get(route('reports.show'))->assertOk()
                ->assertSee(asset('images/MUBAS new logo-pdf.png'), false);

            $pdf = $this->actingAs($user)->get(route('reports.pdf'))->assertOk()->getContent();
            $this->assertStringContainsString('/Subtype /Image', $pdf, $user->role->value.' PDF has no crest');
        }
    }

    public function test_the_report_header_puts_a_space_between_generated_and_the_date(): void
    {
        $this->actingAs($this->finance)->get(route('reports.show'))->assertOk()
            ->assertSee('Generated 15 November 2026')->assertDontSee('Generated15');

        $report = app(ReportBuilder::class)->build($this->finance, new ReportFilters);
        $html = view('reports.pdf', ['report' => $report])->render();

        $this->assertStringContainsString('Generated 15 November 2026', $html);
        $this->assertStringNotContainsString('Generated15', $html);
    }

    public function test_needs_attention_is_role_aware_and_hidden_when_there_is_nothing_to_flag(): void
    {
        foreach ([$this->lecturer, $this->hod, $this->dean, $this->finance] as $user) {
            $this->actingAs($user)->get(route('reports.show'))->assertOk()->assertDontSee('Needs attention');
        }

        $waiting = $this->claim($this->lecturer, 'submitted', 12000);
        $this->claim($this->lecturer, 'rejected', 5000);
        $deanClaim = $this->claim($this->otherLecturer, 'hod_approved', 8000, attributes: ['hod_at' => Carbon::now()->subDays(12)]);
        $payClaim = $this->claim($this->otherLecturer, 'dean_approved', 9000, attributes: ['dean_at' => Carbon::now()->subDays(20)]);

        $this->actingAs($this->lecturer)->get(route('reports.show'))->assertSee('Needs attention')
            ->assertSee("Your oldest unpaid claim, {$waiting->reference}, has been waiting 30 days.")
            ->assertSee('One claim was returned for changes. Fix it and submit it again.');

        $this->actingAs($this->hod)->get(route('reports.show'))->assertSee('Needs attention')
            ->assertSee("Claim {$waiting->reference} from Lecturer One has been waiting for you for 30 days.")
            ->assertSee('One claim is returned to its lecturer and not submitted again yet.');

        $this->actingAs($this->dean)->get(route('reports.show'))->assertSee('Needs attention')
            ->assertSee("Claim {$deanClaim->reference} from Lecturer Two has been waiting for you for 12 days.");

        $this->actingAs($this->finance)->get(route('reports.show'))->assertSee('Needs attention')
            ->assertSee('1 claim worth MWK 9,000.00 has waited more than 7 days for payment. The oldest is '.$payClaim->reference.', 20 days.');

        foreach ([$this->lecturer, $this->hod, $this->dean, $this->finance] as $user) {
            $this->assertLessThanOrEqual(3, count($this->report($user)['attention']));
        }
    }

    public function test_a_claim_waiting_seven_days_or_less_is_not_flagged(): void
    {
        $this->claim($this->lecturer, 'submitted', 12000, attributes: ['submitted_at' => Carbon::now()->subDays(7)]);
        $this->claim($this->otherLecturer, 'dean_approved', 9000, attributes: ['dean_at' => Carbon::now()->subDays(7)]);

        $this->assertSame([], $this->report($this->lecturer)['attention']);
        $this->assertSame([], $this->report($this->hod)['attention']);
        $this->assertSame([], $this->report($this->finance)['attention']);
    }

    public function test_the_dean_report_has_the_headline_figures_the_hod_has(): void
    {
        $this->claim($this->lecturer, 'submitted', 12000);
        $this->claim($this->lecturer, 'rejected', 5000);

        $body = $this->report($this->dean);
        $this->assertSame(2, $body['totals']['claims']);
        $this->assertSame(1, $body['rejection_count']);

        $this->actingAs($this->dean)->get(route('reports.show'))->assertOk()
            ->assertSeeInOrder(['Headline figures', 'Claims waiting for the Dean', 'Claims in the school', 'Total hours', 'Total amount', 'Rejections'])
            ->assertSee('MWK 12,000.00');
    }

    public function test_change_against_the_previous_month_shows_only_when_there_is_something_to_compare(): void
    {
        $this->claim($this->lecturer, 'submitted', 40000, '2026-10-10');
        $this->claim($this->lecturer, 'submitted', 60000, '2026-11-05');
        $this->claim($this->lecturer, 'submitted', 10000, '2026-11-06');

        foreach ([$this->hod, $this->dean] as $user) {
            $page = $this->actingAs($user)->get(route('reports.show', ['month' => '2026-11']))->assertOk();
            $page->assertSee('up 75% from October 2026')->assertSee('up 1 from October 2026');

            // Nothing before October, and no month at all: no comparison.
            $this->actingAs($user)->get(route('reports.show', ['month' => '2026-10']))->assertOk()->assertDontSee('from September 2026');
            $this->actingAs($user)->get(route('reports.show'))->assertOk()->assertDontSee(' from October 2026');
        }

        $this->assertNull($this->report($this->hod)['change']);
        $this->assertSame(['current' => 2, 'previous' => 1], $this->report($this->hod, new ReportFilters(month: '2026-11'))['change']['claims']);
    }

    public function test_the_hod_report_has_the_average_days_per_stage_section(): void
    {
        $this->claim($this->lecturer, 'paid', 30000, attributes: ['paid_at' => Carbon::now()->subDays(5)]);

        $this->actingAs($this->hod)->get(route('reports.show'))->assertOk()
            ->assertSee('Average days per stage')
            ->assertSee('Counts completed stages only')
            ->assertSee('based on 1 claim');
    }

    public function test_negative_or_missing_durations_show_a_dash_not_a_number(): void
    {
        // Paid 40 days ago but submitted 30 days ago: impossible, so left out of the averages.
        $this->claim($this->lecturer, 'paid', 30000, attributes: ['paid_at' => Carbon::now()->subDays(40)]);

        $this->assertNull($this->report($this->lecturer)['average_days_to_paid']);
        $this->assertSame(0, $this->report($this->lecturer)['average_days_to_paid_count']);
        $this->assertNull($this->report($this->dean)['stage_days']['Finance']);

        $page = $this->actingAs($this->hod)->get(route('reports.show'))->assertOk();
        $page->assertDontSee('-10 days')->assertSee('- (no completed claims)');
        $this->assertMatchesRegularExpression('#Average days from submitted to paid</td><td class="value">-</td>#', $page->getContent());
    }

    public function test_counts_are_charts_only_and_amounts_keep_their_table(): void
    {
        $this->claim($this->lecturer, 'paid', 30000, attributes: ['paid_at' => Carbon::now()->subDays(5)]);
        $this->claim($this->lecturer, 'submitted', 12000);

        // Status and stage counts are drawn once, as bars, with no repeating table.
        foreach ([$this->lecturer, $this->hod] as $user) {
            $html = $this->actingAs($user)->get(route('reports.show'))->getContent();
            $this->assertStringNotContainsString('<thead><tr><th>Status</th><th class="num">Claims</th></tr></thead>', $html);
            $this->assertStringContainsString('Claims per status', $html);
        }

        $html = $this->actingAs($this->dean)->get(route('reports.show'))->getContent();
        $this->assertStringNotContainsString('<td class="label">With the HOD</td>', $html);
        $this->assertStringNotContainsString('<td class="label">HOD</td>', $html);

        // Money and hours keep their tables beside the chart.
        $this->assertStringContainsString('<th class="num">Amount</th>', $html);
        $this->assertStringContainsString('Amount per department, largest first, in MWK', $html);
        $this->assertStringContainsString('<td class="label">Teaching</td>', $html);
    }

    public function test_titles_and_empty_messages_use_the_plain_wording(): void
    {
        foreach ([$this->lecturer, $this->hod, $this->dean, $this->finance] as $user) {
            $this->actingAs($user)->get(route('reports.show'))->assertOk()
                ->assertSee('Paid by month')->assertDontSee('Paid by month paid');
        }

        $this->actingAs($this->finance)->get(route('reports.show'))->assertSee('Nothing awaiting payment')->assertDontSee('Backlog list');

        $this->claim($this->lecturer, 'dean_approved', 9000);
        $this->actingAs($this->finance)->get(route('reports.show'))->assertDontSee('Nothing awaiting payment')->assertSee('Backlog list, oldest first');
    }

    public function test_sections_are_kept_together_and_headings_never_stand_alone_in_the_pdf_styles(): void
    {
        $this->claim($this->lecturer, 'paid', 30000, attributes: ['paid_at' => Carbon::now()->subDays(5)]);

        foreach ([$this->lecturer, $this->hod, $this->dean, $this->finance] as $user) {
            $html = $this->actingAs($user)->get(route('reports.show'))->getContent();

            $this->assertStringContainsString('.report .keep { page-break-inside: avoid; }', $html);
            $this->assertStringContainsString('page-break-after: avoid;', $html);
            $this->assertStringContainsString('<div class="keep">', $html);
            // The chart and its table share one kept block under the heading.
            $this->assertMatchesRegularExpression('#<div class="keep">\s*<h2>Paid by month</h2>.*?rb-wrap.*?<table>#s', $html, $user->role->value);
        }
    }

    public function test_the_lecturer_report_has_the_crest_headline_and_plain_headings(): void
    {
        $this->claim($this->lecturer, 'paid', 30000, attributes: ['paid_at' => Carbon::now()->subDays(5)]);

        $this->actingAs($this->lecturer)->get(route('reports.show'))->assertOk()
            ->assertSee(asset('images/MUBAS new logo-pdf.png'), false)
            ->assertSeeInOrder(['Headline figures', 'Claims by status', 'Paid by month', 'All claims']);
    }

    public function test_rejected_claims_are_left_out_of_every_total_so_the_report_reconciles(): void
    {
        $this->claim($this->lecturer, 'submitted', 12000);
        $this->claim($this->lecturer, 'rejected', 5000);
        $this->claim($this->otherLecturer, 'paid', 7000);

        foreach ([$this->hod, $this->dean] as $user) {
            $body = $this->report($user);

            $this->assertSame(3, $body['totals']['claims']);
            $this->assertSame(19000.0, $body['totals']['amount']);
        }

        $hod = $this->report($this->hod);
        $this->assertSame([12000.0, 7000.0], $hod['per_lecturer']->pluck('amount')->all());
        $this->assertSame($hod['totals']['amount'], (float) $hod['per_lecturer']->sum('amount'));

        $dean = $this->report($this->dean);
        $this->assertSame($dean['totals']['amount'], (float) $dean['departments']->sum('amount'));

        $this->actingAs($this->hod)->get(route('reports.show'))->assertOk()
            ->assertSee('Total amount (excluding rejected claims)')->assertSee('MWK 19,000.00')->assertDontSee('MWK 24,000.00');
    }

    public function test_the_month_comparison_also_leaves_out_rejected_claims(): void
    {
        $this->claim($this->lecturer, 'submitted', 10000, '2026-10-10');
        $this->claim($this->lecturer, 'rejected', 90000, '2026-10-11');
        $this->claim($this->lecturer, 'submitted', 20000, '2026-11-05');

        $change = $this->report($this->hod, new ReportFilters(month: '2026-11'))['change'];

        $this->assertSame(10000.0, $change['amount']['previous']);
    }

    public function test_days_are_pluralised_in_the_report(): void
    {
        $this->assertSame('1 day', Days::label(1));
        $this->assertSame('1 day', Days::label(1.0));
        $this->assertSame('2 days', Days::label(2));
        $this->assertSame('0 days', Days::label(0));
        $this->assertSame('0.4 days', Days::label(0.4));
        $this->assertSame('1.5 days', Days::label(1.5));

        $this->claim($this->lecturer, 'submitted', 12000, attributes: ['submitted_at' => Carbon::now()->subDays(8)]);
        $this->claim($this->lecturer, 'paid', 1000, attributes: ['submitted_at' => '2026-11-04 08:00:00', 'paid_at' => '2026-11-05 08:00:00']);

        $this->actingAs($this->lecturer)->get(route('reports.show'))->assertOk()
            ->assertSee('1 day, based on 1 claim', false)->assertDontSee('1 days');
        $this->actingAs($this->hod)->get(route('reports.show'))->assertOk()->assertDontSee('1 days');
    }
}
