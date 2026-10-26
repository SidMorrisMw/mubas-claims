<?php

namespace Tests\Feature\Dean;

use App\Enums\ApprovalDecision;
use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\Department;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The Dean's queue grouped by department, with search and history. The
 * school-wide figures are on the Reports page. "Today" is 15 Nov 2026.
 */
class SchoolOverviewTest extends TestCase
{
    use RefreshDatabase;

    protected User $dean;

    protected int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-15 10:00:00');

        Department::create(['id' => 1, 'code' => 'CS', 'name' => 'Computer Science', 'school_code' => 'SCI']);
        Department::create(['id' => 2, 'code' => 'IS', 'name' => 'Information Systems', 'school_code' => 'SCI']);
        Department::create(['id' => 3, 'code' => 'EN', 'name' => 'Engineering', 'school_code' => 'ENG']);

        $this->dean = User::factory()->create(['role' => UserRole::Dean, 'school_code' => 'SCI']);

        Semester::create(['external_id' => 2, 'name' => 'Semester 2, 2025/2026', 'start_date' => '2026-02-02', 'end_date' => '2026-06-12', 'status' => 'closed', 'semester_number' => 2]);
        Semester::create(['external_id' => 3, 'name' => 'Semester 1, 2026/2027', 'start_date' => '2026-08-03', 'end_date' => '2026-12-18', 'status' => 'active', 'semester_number' => 1]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function lecturer(string $name, string $dept = 'CS'): User
    {
        return User::factory()->create(['role' => UserRole::Lecturer, 'department_code' => $dept, 'name' => $name, 'qualification' => 'Bachelors']);
    }

    /**
     * A claim at the given status with the approvals a real one would have
     * at that point. $hodApprovedAt is when the HOD approved it.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function claim(User $lecturer, string $status = 'hod_approved', array $attributes = [], string $hodApprovedAt = '2026-11-10 08:00:00', ?string $paymentRef = null, bool $deanDecided = false, ?User $by = null): Claim
    {
        $this->seq++;

        $claim = Claim::create([
            'lecturer_id' => $lecturer->id, 'period_type' => 'monthly',
            'period_start' => '2026-10-01', 'period_end' => '2026-10-31', 'period_label' => 'October 2026',
            'status' => 'draft',
        ]);

        Claim::whereKey($claim->id)->update($attributes + [
            'status' => $status,
            'qualification_snapshot' => 'Bachelors', 'rate_snapshot' => 8000,
            'total_hours' => 5, 'total_amount' => 40000,
            'reference' => sprintf('CLM-2026-10-%04d', $this->seq),
            'submitted_at' => '2026-11-05 08:00:00',
        ]);

        if ($status !== 'submitted') {
            ClaimApproval::create([
                'claim_id' => $claim->id, 'approver_id' => User::factory()->create(['role' => UserRole::Hod, 'department_code' => $lecturer->department_code])->id,
                'stage' => ApprovalStage::Hod, 'decision' => ApprovalDecision::Approved,
                'decided_at' => $hodApprovedAt, 'reference' => sprintf('APR-2026-10-%04d', $this->seq),
            ]);
        }

        if ($status === 'hod_approved') {
            ClaimApproval::create(['claim_id' => $claim->id, 'approver_id' => null, 'stage' => ApprovalStage::Dean, 'decision' => null]);
        }

        if ($deanDecided || in_array($status, ['dean_approved', 'paid'], true)) {
            ClaimApproval::create([
                'claim_id' => $claim->id, 'approver_id' => ($by ?? $this->dean)->id, 'stage' => ApprovalStage::Dean,
                'decision' => $status === 'rejected' ? ApprovalDecision::Rejected : ApprovalDecision::Approved,
                'comment' => 'Fine.', 'decided_at' => '2026-11-12 09:00:00', 'reference' => sprintf('APR-2026-11-%04d', $this->seq),
            ]);
        }

        if ($paymentRef !== null) {
            ClaimApproval::create([
                'claim_id' => $claim->id, 'approver_id' => User::factory()->finance()->create()->id, 'stage' => ApprovalStage::Finance,
                'decision' => ApprovalDecision::Approved, 'decided_at' => '2026-11-14 09:00:00', 'payment_reference' => $paymentRef,
            ]);
        }

        return $claim->fresh();
    }

    /** The queue row's review link: the one place a claim row differs from the summary lists. */
    protected function link(Claim $claim): string
    {
        return route('dean.approvals.show', $claim);
    }

    protected function queue(array $query = [])
    {
        return $this->actingAs($this->dean)->get(route('dean.approvals', $query));
    }

    protected function history(array $query = [])
    {
        return $this->actingAs($this->dean)->get(route('dean.approvals.history', $query));
    }

    // Scope and access

    public function test_another_schools_claims_never_appear_anywhere(): void
    {
        $other = $this->claim($this->lecturer('Other School Person', 'EN'), 'hod_approved');
        $otherPaid = $this->claim($this->lecturer('Other Paid Person', 'EN'), 'paid', ['paid_at' => '2026-11-10 09:00:00', 'total_amount' => 900000], paymentRef: 'PV-OTHER-1', by: User::factory()->create(['role' => UserRole::Dean, 'school_code' => 'ENG']));
        $own = $this->claim($this->lecturer('Own Person'), 'hod_approved');

        $this->queue()->assertOk()->assertSee($this->link($own), false)->assertDontSee($other->reference)->assertDontSee('Other School Person')->assertDontSee('900,000');
        $this->history()->assertOk()->assertDontSee($otherPaid->reference);
        $this->queue(['q' => $other->reference])->assertOk()->assertDontSee($this->link($other), false)->assertSee('No claims match');
        $this->history(['q' => 'PV-OTHER-1'])->assertOk()->assertDontSee($otherPaid->reference);
    }

    public function test_other_roles_get_403(): void
    {
        foreach ([UserRole::Hod, UserRole::Lecturer, UserRole::Finance, UserRole::Admin] as $role) {
            $user = User::factory()->create(['role' => $role, 'department_code' => 'CS', 'school_code' => 'SCI']);

            $this->actingAs($user)->get(route('dean.approvals', ['q' => 'a']))->assertForbidden();
            $this->actingAs($user)->get(route('dean.approvals.history', ['q' => 'a', 'status' => 'paid']))->assertForbidden();
        }
    }

    // Grouped queue

    public function test_the_queue_is_grouped_by_department_oldest_waiting_first_with_totals_in_the_header(): void
    {
        $this->claim($this->lecturer('Is Person', 'IS'), 'hod_approved', ['total_amount' => 10000], '2026-11-02 08:00:00');
        $this->claim($this->lecturer('Cs Person A', 'CS'), 'hod_approved', ['total_amount' => 40000], '2026-11-12 08:00:00');
        $this->claim($this->lecturer('Cs Person B', 'CS'), 'hod_approved', ['total_amount' => 25000], '2026-11-13 08:00:00');

        $response = $this->queue()->assertOk();

        // Information Systems has the oldest waiting claim, so it comes first.
        $response->assertSeeInOrder(['Information Systems', 'Computer Science']);
        $response->assertSee('2 claims', false);
        $response->assertSee('MWK 65,000.00', false);
        $response->assertSee('oldest waiting 13 days', false);
        $response->assertSee('<details', false);
    }

    public function test_search_shows_only_matching_departments_opened_and_leaves_the_summary_alone(): void
    {
        $cs = $this->claim($this->lecturer('Enock Nkhoma', 'CS'), 'hod_approved');
        $is = $this->claim($this->lecturer('Grace Banda', 'IS'), 'hod_approved');

        $closed = $this->queue()->assertOk();
        $this->assertDoesNotMatchRegularExpression('/<details[^>]*\sopen/', $closed->getContent());

        $response = $this->queue(['q' => 'nkhoma'])->assertOk();
        $response->assertSee($this->link($cs), false)->assertDontSee($this->link($is), false);
        $this->assertMatchesRegularExpression('/<details[^>]*\sopen/', $response->getContent());
    }

    // Summary

    public function test_the_dashboard_shows_the_queue_and_count_but_no_analytics(): void
    {
        $this->claim($this->lecturer('Enock Nkhoma'), 'hod_approved');
        $this->claim($this->lecturer('Grace Banda', 'IS'), 'dean_approved');
        $this->claim($this->lecturer('Paula Paid'), 'paid', ['paid_at' => '2026-11-10 09:00:00']);

        $this->queue()->assertOk()
            ->assertSee('Waiting for your decision')
            ->assertSee('1 claim')
            ->assertSee(route('reports.show'), false)
            ->assertDontSee('Your school')
            ->assertDontSee('Committed spend')
            ->assertDontSee('Hours by duty type')
            ->assertDontSee('last 6 months')
            ->assertDontSee('by days since HOD approval');
    }

    public function test_an_empty_school_renders_in_plain_words(): void
    {
        $this->queue()->assertOk()->assertSee('Nothing is waiting on you right now.');

        $noSchool = User::factory()->create(['role' => UserRole::Dean, 'school_code' => null]);
        $this->actingAs($noSchool)->get(route('dean.approvals'))->assertOk();
        $this->actingAs($noSchool)->get(route('dean.approvals.history'))->assertOk();
    }

    // Search

    public function test_search_matches_name_reference_approval_id_and_payment_reference(): void
    {
        $byName = $this->claim($this->lecturer('Enock Nkhoma'), 'hod_approved');
        $other = $this->claim($this->lecturer('Grace Banda'), 'hod_approved');

        $this->queue(['q' => 'NKHO'])->assertSee($this->link($byName), false)->assertDontSee($this->link($other), false);
        $this->queue(['q' => strtolower($byName->reference)])->assertSee($this->link($byName), false)->assertDontSee($this->link($other), false);

        $paid = $this->claim($this->lecturer('Paula Paid'), 'paid', ['paid_at' => '2026-11-14 09:00:00'], paymentRef: 'PV-2026-0142');
        $this->history(['q' => 'apr-2026-11-' . sprintf('%04d', 3)])->assertSee($paid->reference);
        $this->history(['q' => 'pv-2026-014'])->assertSee($paid->reference);
        $this->history(['q' => 'PV-2026-099'])->assertDontSee($paid->reference);
    }

    public function test_wildcards_are_literal_and_the_empty_message_is_escaped(): void
    {
        $claim = $this->claim($this->lecturer('Enock Nkhoma'), 'hod_approved');

        $this->queue(['q' => '%'])->assertOk()->assertSee('No claims match "%".', false);
        $this->queue(['q' => 'CLM-2026-10-000_'])->assertOk()->assertDontSee($this->link($claim), false);
        $this->queue(['q' => '<script>alert(1)</script>'])->assertOk()
            ->assertSee('No claims match "&lt;script&gt;alert(1)&lt;/script&gt;".', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_pagination_keeps_the_search_and_the_status_filter_combines_with_it(): void
    {
        foreach (range(1, 20) as $i) {
            $this->claim($this->lecturer("Searchable Person {$i}"), 'hod_approved');
        }

        $page1 = $this->queue(['q' => 'searchable'])->assertOk()->assertSee('20 claims');
        $page1->assertSee('q=searchable', false);
        $this->queue(['q' => 'searchable', 'page' => 2])->assertSee('Page 2 of 2');

        $this->claim($this->lecturer('Anna Approved'), 'dean_approved');
        $this->claim($this->lecturer('Rita Rejected'), 'rejected', deanDecided: true);
        $this->claim($this->lecturer('Paula Paid'), 'paid', ['paid_at' => '2026-11-10 09:00:00']);

        $this->history(['status' => 'rejected'])->assertSee('Rita Rejected')->assertDontSee('Anna Approved');
        $this->history(['status' => 'paid'])->assertSee('Paula Paid')->assertDontSee('Rita Rejected');
        $this->history(['status' => 'approved', 'q' => 'anna'])->assertSee('Anna Approved')->assertDontSee('Paula Paid');
        $this->history(['status' => 'rejected', 'q' => 'anna'])->assertSee('No claims match "anna".', false);
    }

    // Blantyre months (shared by the HOD and Dean builders)

    // Efficiency

    public function test_the_query_count_stays_flat_as_claims_grow(): void
    {
        $lecturers = collect(range(1, 5))->map(fn ($i) => $this->lecturer("Lecturer {$i}", $i % 2 ? 'CS' : 'IS'));
        $this->claim($lecturers[0], 'hod_approved');

        DB::enableQueryLog();
        $this->queue()->assertOk();
        $few = count(DB::getQueryLog());

        foreach (range(1, 19) as $i) {
            $this->claim($lecturers[$i % 5], $i % 3 === 0 ? 'paid' : 'hod_approved', ['paid_at' => '2026-11-12 09:00:00']);
        }

        DB::flushQueryLog();
        $this->queue()->assertOk();
        $many = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($few, $many, 'queries must not grow with the number of claims');
    }
}
