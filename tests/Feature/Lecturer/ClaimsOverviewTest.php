<?php

namespace Tests\Feature\Lecturer;

use App\Enums\ApprovalDecision;
use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\Semester;
use App\Models\TimetableLecturer;
use App\Models\User;
use App\Services\LecturerClaimsOverviewBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The lecturer's "My claims" summary and the search and filter on their
 * claims list. "Today" is 15 Nov 2026.
 */
class ClaimsOverviewTest extends TestCase
{
    use RefreshDatabase;

    protected User $lecturer;

    protected int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-15 10:00:00');

        Semester::create(['external_id' => 2, 'name' => 'Semester 2, 2025/2026', 'start_date' => '2026-02-02', 'end_date' => '2026-06-12', 'status' => 'closed', 'semester_number' => 2]);
        Semester::create(['external_id' => 3, 'name' => 'Semester 1, 2026/2027', 'start_date' => '2026-08-03', 'end_date' => '2026-12-18', 'status' => 'active', 'semester_number' => 1]);

        $this->lecturer = $this->makeLecturer('Enock Nkhoma');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function makeLecturer(string $name): User
    {
        $user = User::factory()->create([
            'role' => UserRole::Lecturer, 'name' => $name, 'qualification' => 'Bachelors', 'department_code' => 'CS',
            'timetable_username' => 'u'.(++$this->seq), 'bank_name' => 'NBM', 'bank_branch' => 'Chichiri',
            'account_number' => '1234567890', 'account_holder_name' => $name,
        ]);
        TimetableLecturer::create(['username' => $user->timetable_username, 'modules' => []]);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function claim(string $status, array $attributes = [], ?User $for = null): Claim
    {
        $this->seq++;

        $claim = Claim::create([
            'lecturer_id' => ($for ?? $this->lecturer)->id, 'period_type' => 'monthly',
            'period_start' => '2026-10-01', 'period_end' => '2026-10-31', 'period_label' => 'October 2026',
            'status' => 'draft',
        ]);

        Claim::whereKey($claim->id)->update($attributes + [
            'status' => $status,
            'qualification_snapshot' => 'Bachelors', 'rate_snapshot' => 8000,
            'total_hours' => 5, 'total_amount' => 40000,
            'reference' => $status === 'draft' ? null : sprintf('CLM-2026-10-%04d', $this->seq),
            'submitted_at' => $status === 'draft' ? null : '2026-11-05 08:00:00',
        ]);

        return $claim->fresh();
    }

    protected function paid(array $attributes = [], ?string $reference = 'PV-2026-0142'): Claim
    {
        $claim = $this->claim('paid', $attributes + ['paid_at' => '2026-11-10 09:00:00']);

        if ($reference) {
            ClaimApproval::create([
                'claim_id' => $claim->id, 'approver_id' => User::factory()->finance()->create()->id, 'stage' => ApprovalStage::Finance,
                'decision' => ApprovalDecision::Approved, 'decided_at' => $claim->paid_at, 'payment_reference' => $reference,
            ]);
        }

        return $claim;
    }

    protected function dashboard(array $query = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->lecturer)->get(route('lecturer.dashboard', $query));
    }

    // The four numbers and the strip

    public function test_each_summary_number_comes_from_the_lecturers_stored_totals(): void
    {
        $this->paid(['total_amount' => 40000]);
        $this->paid(['total_amount' => 25000, 'paid_at' => '2026-09-01 09:00:00'], 'PV-2026-0090');
        $this->paid(['period_start' => '2026-03-02', 'total_amount' => 99000, 'paid_at' => '2026-04-10 09:00:00'], 'PV-OLD');   // earlier semester
        $this->claim('submitted', ['total_amount' => 10000]);
        $this->claim('hod_approved', ['total_amount' => 20000]);
        $this->claim('dean_approved', ['total_amount' => 30000]);
        // A returned claim for a period no newer claim covers.
        $this->claim('rejected', ['period_start' => '2026-06-01', 'period_end' => '2026-06-30']);
        $this->claim('draft');
        $this->claim('draft');

        $data = app(LecturerClaimsOverviewBuilder::class)->build($this->lecturer);

        $this->assertSame(65000.0, $data->paidThisSemester);
        $this->assertSame(2, $data->paidThisSemesterCount);
        $this->assertSame(60000.0, $data->waitingAmount);
        $this->assertSame(3, $data->waitingCount);
        $this->assertSame(1, $data->rejectedCount);
        $this->assertSame(2, $data->draftCount);
        $this->assertSame(['amount' => 40000.0, 'paid_on' => '10 Nov 2026', 'reference' => 'PV-2026-0142'], $data->lastPayment);
        $this->assertSame(
            ['draft' => 2, 'with_hod' => 1, 'with_dean' => 1, 'with_finance' => 1, 'paid' => 3, 'rejected' => 1],
            $data->statusCounts
        );

        $this->dashboard()->assertOk()
            ->assertSee('MWK 65,000.00', false)
            ->assertSee('MWK 60,000.00', false)
            ->assertSee('1 returned')
            ->assertSee('2 drafts')
            ->assertSee(route('lecturer.dashboard', ['status' => 'rejected']), false)
            ->assertSee(route('lecturer.dashboard', ['status' => 'draft']), false)
            ->assertSee('Paid on 10 Nov 2026')
            ->assertSee('Payment reference PV-2026-0142');
    }

    public function test_an_empty_lecturer_renders_in_plain_words(): void
    {
        $this->dashboard()->assertOk()
            ->assertSee('No payments yet.')
            ->assertSee('Nothing needs your action.')
            ->assertSee("You haven't started any claims yet.", false)
            ->assertSee('Nothing has been paid to you in the last 6 months.');
    }

    public function test_a_payment_with_no_reference_still_shows_its_amount_and_date(): void
    {
        $this->paid(['total_amount' => 12000], reference: null);

        $this->dashboard()->assertOk()->assertSee('MWK 12,000.00', false)->assertSee('Paid on 10 Nov 2026')->assertDontSee('Payment reference');
    }

    // Rejected claims

    public function test_a_rejected_claim_shows_who_and_why_with_a_fix_link(): void
    {
        $claim = $this->claim('rejected', ['period_label' => 'October 2026']);
        $hod = User::factory()->hod()->create(['name' => 'Hana Hod']);
        ClaimApproval::create([
            'claim_id' => $claim->id, 'approver_id' => $hod->id, 'stage' => ApprovalStage::Hod,
            'decision' => ApprovalDecision::Rejected, 'comment' => 'Week 2 dates do not match.', 'decided_at' => '2026-11-12 09:00:00',
        ]);

        $this->dashboard()->assertOk()
            ->assertSee('Returned by Hana Hod, Head of Department')
            ->assertSee('Week 2 dates do not match.')
            ->assertSee('Fix and resubmit')
            ->assertSee(route('lecturer.claims.sessions', ['period' => $claim->periodKey()]), false);
    }

    // Other lecturers

    public function test_another_lecturers_claims_are_never_counted_or_searchable(): void
    {
        $other = $this->makeLecturer('Grace Banda');
        $theirs = $this->claim('paid', ['total_amount' => 900000, 'paid_at' => '2026-11-10 09:00:00'], $other);
        $this->claim('rejected', [], $other);
        $this->claim('draft', [], $other);
        $mine = $this->claim('submitted', ['total_amount' => 10000]);

        $data = app(LecturerClaimsOverviewBuilder::class)->build($this->lecturer);
        $this->assertSame(0.0, $data->paidThisSemester);
        $this->assertSame(10000.0, $data->waitingAmount);
        $this->assertSame(0, $data->rejectedCount);
        $this->assertSame(0, $data->draftCount);
        $this->assertNull($data->lastPayment);
        $this->assertSame(0.0, $data->maxMonthlyPaid);

        $this->dashboard(['q' => $theirs->reference])->assertOk()
            ->assertDontSee('900,000')
            ->assertSee('No claims match');
        $this->dashboard(['q' => $mine->reference])->assertOk()->assertSee($mine->reference);
    }

    public function test_other_roles_get_403_on_the_lecturer_dashboard(): void
    {
        foreach ([UserRole::Hod, UserRole::Dean, UserRole::Finance, UserRole::Admin] as $role) {
            $user = User::factory()->create(['role' => $role, 'department_code' => 'CS', 'school_code' => 'SCI']);

            $this->actingAs($user)->get(route('lecturer.dashboard', ['q' => 'a', 'status' => 'paid']))->assertForbidden();
        }
    }

    // Search and filter

    public function test_search_matches_reference_and_period_label_partial_and_case_insensitive(): void
    {
        $october = $this->claim('submitted', ['period_label' => 'October 2026']);
        $september = $this->claim('submitted', ['period_label' => 'September 2026']);

        $this->dashboard(['q' => 'OCTOB'])->assertSee($october->reference)->assertDontSee($september->reference);
        $this->dashboard(['q' => strtolower($september->reference)])->assertSee($september->reference)->assertDontSee($october->reference);
        // Only reference and period: the lecturer's own name matches nothing.
        $this->dashboard(['q' => 'nkhoma'])->assertSee('No claims match');
    }

    public function test_wildcards_are_literal_and_the_empty_message_is_escaped(): void
    {
        $claim = $this->claim('submitted');

        $this->dashboard(['q' => '%'])->assertSee('No claims match "%".', false);
        $this->dashboard(['q' => 'CLM-2026-10-000_'])->assertDontSee($claim->reference);
        $this->dashboard(['q' => '<script>alert(1)</script>'])
            ->assertSee('No claims match "&lt;script&gt;alert(1)&lt;/script&gt;".', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_pagination_keeps_the_search_and_the_status_filter_combines_with_it(): void
    {
        foreach (range(1, 20) as $i) {
            $this->claim('submitted', ['period_label' => "Searchable month {$i}"]);
        }
        $paid = $this->paid(['period_label' => 'Searchable paid month']);
        $draft = $this->claim('draft', ['period_label' => 'Searchable draft']);

        $page1 = $this->dashboard(['q' => 'searchable'])->assertOk();
        $page1->assertSee('q=searchable', false);
        $this->dashboard(['q' => 'searchable', 'page' => 2])->assertSee('Page 2 of 2');

        $this->dashboard(['status' => 'paid'])->assertSee($paid->reference)->assertDontSee($draft->period_label);
        $this->dashboard(['status' => 'draft', 'q' => 'searchable'])->assertSee('Searchable draft')->assertDontSee($paid->reference);
        $this->dashboard(['status' => 'rejected', 'q' => 'searchable'])->assertSee('No claims match "searchable".', false);
        $this->dashboard(['status' => 'in_approval'])->assertSee('You have no claims with this status.');
    }

    public function test_the_summary_ignores_the_search(): void
    {
        $this->claim('submitted', ['total_amount' => 10000]);

        $this->dashboard(['q' => 'zzz-no-match'])->assertOk()->assertSee('MWK 10,000.00', false)->assertSee('No claims match');
    }

    // Months

    public function test_amount_paid_covers_six_blantyre_months(): void
    {
        $this->paid(['paid_at' => '2026-10-31 23:30:00', 'total_amount' => 40000]);   // 1 Nov in Blantyre
        $this->paid(['paid_at' => '2026-10-31 21:30:00', 'total_amount' => 10000], 'PV-B');   // 31 Oct
        $this->paid(['paid_at' => '2026-06-20 09:00:00', 'total_amount' => 25000], 'PV-C');   // oldest month in range
        $this->paid(['paid_at' => '2026-05-20 09:00:00', 'total_amount' => 99999], 'PV-D');   // outside

        $months = app(LecturerClaimsOverviewBuilder::class)->build($this->lecturer)->monthlyPaid->pluck('amount', 'label');

        $this->assertCount(6, $months);
        $this->assertSame(40000.0, $months['Nov 2026']);
        $this->assertSame(10000.0, $months['Oct 2026']);
        $this->assertSame(25000.0, $months['Jun 2026']);
        $this->assertArrayNotHasKey('May 2026', $months->all());
    }

    // Efficiency

    public function test_the_query_count_stays_flat_as_claims_grow(): void
    {
        $hod = User::factory()->hod()->create();
        $make = function (string $status) use ($hod) {
            $claim = $this->claim($status, ['paid_at' => '2026-11-10 09:00:00']);

            if ($status === 'rejected') {
                ClaimApproval::create(['claim_id' => $claim->id, 'approver_id' => $hod->id, 'stage' => ApprovalStage::Hod, 'decision' => ApprovalDecision::Rejected, 'comment' => 'No.', 'decided_at' => '2026-11-12 09:00:00']);
            }
            if ($status === 'paid') {
                ClaimApproval::create(['claim_id' => $claim->id, 'approver_id' => User::factory()->finance()->create()->id, 'stage' => ApprovalStage::Finance, 'decision' => ApprovalDecision::Approved, 'decided_at' => '2026-11-10 09:00:00', 'payment_reference' => 'PV-'.$claim->id]);
            }
        };

        // One of each kind first, so the fixed eager loads already run.
        foreach (['paid', 'rejected', 'draft', 'submitted'] as $status) {
            $make($status);
        }

        // The first request warms the timetable cache; measure the second.
        $this->dashboard()->assertOk();

        DB::enableQueryLog();
        $this->dashboard()->assertOk();
        $few = count(DB::getQueryLog());

        foreach (range(1, 19) as $i) {
            $make(['paid', 'rejected', 'draft', 'submitted'][$i % 4]);
        }

        DB::flushQueryLog();
        $this->dashboard()->assertOk();
        $many = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($few, $many, 'queries must not grow with the number of claims');
    }

    public function test_the_search_box_only_promises_what_it_matches(): void
    {
        $this->dashboard()->assertOk()
            ->assertSee('Claim reference or period', false)
            ->assertDontSee('Lecturer name', false)
            ->assertDontSee('APR-', false);
    }

    public function test_the_status_strip_adds_up_to_the_total_claim_count(): void
    {
        foreach (['draft', 'draft', 'submitted', 'hod_approved', 'hod_approved', 'dean_approved', 'rejected'] as $status) {
            $this->claim($status, $status === 'rejected' ? ['period_start' => '2026-06-01', 'period_end' => '2026-06-30'] : []);
        }
        $this->paid();
        $this->paid(reference: 'PV-B');
        // Someone else's claims are not part of this lecturer's total.
        $this->claim('paid', [], $this->makeLecturer('Grace Banda'));

        $counts = app(LecturerClaimsOverviewBuilder::class)->build($this->lecturer)->statusCounts;

        $this->assertSame(['draft', 'with_hod', 'with_dean', 'with_finance', 'paid', 'rejected'], array_keys($counts));
        $this->assertSame($this->lecturer->claims()->count(), array_sum($counts));
        $this->assertSame(9, array_sum($counts));

        // The strip has no overlapping "Submitted" chip (the filter option is separate).
        $this->dashboard()->assertOk()->assertDontSee('Submitted <span', false)->assertSee('With HOD <span', false);
    }
}
