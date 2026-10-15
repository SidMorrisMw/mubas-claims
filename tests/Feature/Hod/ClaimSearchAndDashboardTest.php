<?php

namespace Tests\Feature\Hod;

use App\Enums\ApprovalDecision;
use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\Department;
use App\Models\Semester;
use App\Models\User;
use App\Services\HodDashboardBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * HOD search (queue and history) and department analytics. "Today" is
 * 15 Nov 2026.
 */
class ClaimSearchAndDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected User $hod;

    protected int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-15 10:00:00');

        Department::create(['id' => 1, 'code' => 'CS', 'name' => 'Computer Science', 'school_code' => 'SCI']);
        Department::create(['id' => 2, 'code' => 'IS', 'name' => 'Information Systems', 'school_code' => 'SCI']);

        $this->hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CS']);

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
     * @param  array<string, mixed>  $attributes
     */
    protected function claim(User $lecturer, string $status = 'submitted', array $attributes = [], bool $decidedByHod = false, ?string $approvalRef = null, ?string $paymentRef = null): Claim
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
            'submitted_at' => '2026-11-10 08:00:00',
        ]);

        if ($decidedByHod) {
            ClaimApproval::create([
                'claim_id' => $claim->id, 'approver_id' => $this->hod->id, 'stage' => ApprovalStage::Hod,
                'decision' => $status === 'rejected' ? ApprovalDecision::Rejected : ApprovalDecision::Approved,
                'comment' => 'Checked.', 'decided_at' => '2026-11-11 09:00:00',
                'reference' => $approvalRef ?? sprintf('APR-2026-10-%04d', $this->seq),
            ]);
        } elseif ($status === 'submitted') {
            ClaimApproval::create(['claim_id' => $claim->id, 'approver_id' => null, 'stage' => ApprovalStage::Hod, 'decision' => null]);
        }

        if ($paymentRef !== null) {
            ClaimApproval::create([
                'claim_id' => $claim->id, 'approver_id' => User::factory()->finance()->create()->id, 'stage' => ApprovalStage::Finance,
                'decision' => ApprovalDecision::Approved, 'decided_at' => '2026-11-13 09:00:00', 'payment_reference' => $paymentRef,
            ]);
        }

        return $claim->fresh();
    }

    protected function queue(array $query = [])
    {
        return $this->actingAs($this->hod)->get(route('hod.approvals', $query));
    }

    protected function history(array $query = [])
    {
        return $this->actingAs($this->hod)->get(route('hod.approvals.history', $query));
    }

    // Search: fields

    public function test_the_queue_finds_a_claim_by_lecturer_name_partial_and_case_insensitive(): void
    {
        $enock = $this->claim($this->lecturer('Enock Nkhoma'));
        $grace = $this->claim($this->lecturer('Grace Banda'));

        // Claim references only appear in the queue list, not in the analytics.
        $this->queue(['q' => 'NKHO'])->assertOk()->assertSee($enock->reference)->assertDontSee($grace->reference);
    }

    public function test_the_queue_finds_a_claim_by_its_reference(): void
    {
        $wanted = $this->claim($this->lecturer('Enock Nkhoma'));
        $other = $this->claim($this->lecturer('Grace Banda'));

        $this->queue(['q' => strtolower($wanted->reference)])->assertOk()->assertSee($wanted->reference)->assertDontSee($other->reference);
    }

    public function test_history_finds_a_claim_by_approval_id(): void
    {
        $this->claim($this->lecturer('Enock Nkhoma'), 'hod_approved', decidedByHod: true, approvalRef: 'APR-2026-10-0777');
        $this->claim($this->lecturer('Grace Banda'), 'hod_approved', decidedByHod: true, approvalRef: 'APR-2026-10-0001');

        $this->history(['q' => 'apr-2026-10-077'])->assertOk()->assertSee('Enock Nkhoma')->assertDontSee('Grace Banda');
    }

    public function test_history_finds_a_claim_by_payment_reference(): void
    {
        $this->claim($this->lecturer('Enock Nkhoma'), 'paid', ['paid_at' => '2026-11-13 09:00:00'], decidedByHod: true, paymentRef: 'PV-2026-0142');
        $this->claim($this->lecturer('Grace Banda'), 'paid', ['paid_at' => '2026-11-13 09:00:00'], decidedByHod: true, paymentRef: 'PV-2026-0999');

        $this->history(['q' => 'pv-2026-014'])->assertOk()->assertSee('Enock Nkhoma')->assertDontSee('Grace Banda');
    }

    public function test_wildcards_are_treated_literally(): void
    {
        $claim = $this->claim($this->lecturer('Enock Nkhoma'));

        $this->queue(['q' => '%'])->assertOk()->assertSee('No claims match "%".', false);
        $this->queue(['q' => '_'])->assertOk()->assertSee('No claims match "_".', false);
        // The underscore is a literal, so it does not stand in for the final digit.
        $this->queue(['q' => 'CLM-2026-10-000_'])->assertOk()->assertDontSee($claim->reference);
    }

    public function test_an_empty_or_blank_search_changes_nothing(): void
    {
        $enock = $this->claim($this->lecturer('Enock Nkhoma'));
        $grace = $this->claim($this->lecturer('Grace Banda'));

        $this->queue(['q' => '   '])->assertOk()->assertSee($enock->reference)->assertSee($grace->reference);
    }

    public function test_the_search_text_is_capped_at_100_characters(): void
    {
        $this->queue(['q' => str_repeat('a', 150)])->assertOk()
            ->assertSee('value="'.str_repeat('a', 100).'"', false)
            ->assertDontSee(str_repeat('a', 101), false);
    }

    // Visibility

    public function test_another_departments_claim_is_never_found_even_by_exact_reference(): void
    {
        $other = $this->claim($this->lecturer('Other Person', 'IS'));
        $this->claim($this->lecturer('Enock Nkhoma'), 'hod_approved', decidedByHod: true);

        $this->queue(['q' => $other->reference])->assertOk()->assertDontSee('Other Person')->assertSee('No claims match');
        $this->history(['q' => $other->reference])->assertOk()->assertDontSee('Other Person');
        $this->queue(['q' => 'Other Person'])->assertOk()->assertDontSee($other->reference)->assertSee('No claims match');
    }

    public function test_other_roles_cannot_use_these_routes(): void
    {
        foreach ([UserRole::Lecturer, UserRole::Dean, UserRole::Finance, UserRole::Admin] as $role) {
            $user = User::factory()->create(['role' => $role]);

            $this->actingAs($user)->get(route('hod.approvals', ['q' => 'a']))->assertForbidden();
            $this->actingAs($user)->get(route('hod.approvals.history', ['q' => 'a', 'status' => 'paid']))->assertForbidden();
        }
    }

    // Pagination, status, escaping, clear

    public function test_pagination_keeps_the_search_text(): void
    {
        foreach (range(1, 20) as $i) {
            $this->claim($this->lecturer("Searchable Person {$i}"));
        }
        $this->claim($this->lecturer('Someone Else'));

        $page1 = $this->queue(['q' => 'searchable'])->assertOk()->assertSee('20 claims');
        $page1->assertSee('q=searchable', false);
        $this->assertStringContainsString('page=2', $page1->getContent());

        $this->queue(['q' => 'searchable', 'page' => 2])->assertOk()->assertSee('Page 2 of 2');
    }

    public function test_the_status_filter_combines_with_the_search(): void
    {
        $approved = $this->claim($this->lecturer('Anna Approved'), 'hod_approved', decidedByHod: true);
        $rejected = $this->claim($this->lecturer('Rita Rejected'), 'rejected', decidedByHod: true);
        $paid = $this->claim($this->lecturer('Paula Paid'), 'paid', ['paid_at' => '2026-11-13 09:00:00'], decidedByHod: true, paymentRef: 'PV-1');

        $this->history()->assertSee('Anna Approved')->assertSee('Rita Rejected')->assertSee('Paula Paid');
        $this->history(['status' => 'rejected'])->assertSee('Rita Rejected')->assertDontSee('Anna Approved')->assertDontSee('Paula Paid');
        $this->history(['status' => 'paid'])->assertSee('Paula Paid')->assertDontSee('Rita Rejected');
        $this->history(['status' => 'approved'])->assertSee('Anna Approved')->assertSee('Paula Paid')->assertDontSee('Rita Rejected');
        $this->history(['status' => 'approved', 'q' => 'anna'])->assertSee('Anna Approved')->assertDontSee('Paula Paid');
        $this->history(['status' => 'rejected', 'q' => 'anna'])->assertDontSee('Anna Approved')->assertSee('No claims match "anna".', false);
    }

    public function test_html_in_the_search_is_escaped_in_the_empty_message_and_the_box(): void
    {
        $response = $this->queue(['q' => '<script>alert(1)</script>'])->assertOk();

        $response->assertSee('No claims match "&lt;script&gt;alert(1)&lt;/script&gt;".', false);
        $response->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_clear_appears_only_when_a_search_is_set(): void
    {
        $this->claim($this->lecturer('Enock Nkhoma'));

        $this->queue()->assertOk()->assertDontSee('>Clear<', false);
        $this->queue(['q' => 'enock'])->assertOk()->assertSee('>Clear<', false);
    }

    // Analytics

    public function test_claims_by_status_are_counted_for_the_selected_semester_only(): void
    {
        $lecturer = $this->lecturer('Enock Nkhoma');
        $this->claim($lecturer, 'submitted');
        $this->claim($lecturer, 'submitted', ['period_start' => '2026-09-01']);
        $this->claim($lecturer, 'hod_approved', decidedByHod: true);
        $this->claim($lecturer, 'rejected', decidedByHod: true);
        $this->claim($lecturer, 'paid', ['paid_at' => '2026-11-13 09:00:00']);
        // The earlier semester.
        $this->claim($lecturer, 'paid', ['period_start' => '2026-03-02', 'period_end' => '2026-03-31', 'paid_at' => '2026-04-10 09:00:00']);

        $current = app(HodDashboardBuilder::class)->build($this->hod);
        $this->assertSame(3, $current->selectedSemester['id']);
        $this->assertSame(['submitted' => 2, 'hod_approved' => 1, 'dean_approved' => 0, 'paid' => 1, 'rejected' => 1], $current->statusCounts);

        $earlier = app(HodDashboardBuilder::class)->build($this->hod, 2);
        $this->assertSame(2, $earlier->selectedSemester['id']);
        $this->assertSame(1, $earlier->statusCounts['paid']);
        $this->assertSame(0, $earlier->statusCounts['submitted']);

        $this->assertSame([3, 2], $current->semesters->pluck('id')->all());
    }

    public function test_another_departments_claims_are_never_counted(): void
    {
        $this->claim($this->lecturer('Enock Nkhoma'), 'submitted');
        $this->claim($this->lecturer('Other Person', 'IS'), 'paid', ['paid_at' => '2026-11-13 09:00:00']);
        $this->claim($this->lecturer('Other Person Two', 'IS'), 'submitted');

        $data = app(HodDashboardBuilder::class)->build($this->hod);

        $this->assertSame(1, $data->statusCounts['submitted']);
        $this->assertSame(0, $data->statusCounts['paid']);
        $this->assertSame(0.0, $data->maxMonthlyPaid);
        $this->assertCount(1, $data->waitingByLecturer);
        $this->assertSame('Enock Nkhoma', $data->waitingByLecturer->first()['name']);
    }

    public function test_amount_paid_covers_the_last_six_months_from_stored_totals(): void
    {
        $lecturer = $this->lecturer('Enock Nkhoma');
        $this->claim($lecturer, 'paid', ['paid_at' => '2026-11-10 09:00:00', 'total_amount' => 40000]);
        $this->claim($lecturer, 'paid', ['paid_at' => '2026-11-12 09:00:00', 'total_amount' => 10000]);
        $this->claim($lecturer, 'paid', ['paid_at' => '2026-06-20 09:00:00', 'total_amount' => 25000]); // oldest month in range
        $this->claim($lecturer, 'paid', ['paid_at' => '2026-05-20 09:00:00', 'total_amount' => 99999]); // outside the window

        $months = app(HodDashboardBuilder::class)->build($this->hod)->monthlyPaid;

        $this->assertCount(6, $months);
        $this->assertSame('Jun 2026', $months->first()['label']);
        $this->assertSame('Nov 2026', $months->last()['label']);
        $this->assertSame(25000.0, $months->first()['amount']);
        $this->assertSame(50000.0, $months->last()['amount']);
        $this->assertSame(0.0, $months[2]['amount']);
    }

    public function test_average_days_to_paid_uses_paid_claims_in_the_semester(): void
    {
        $lecturer = $this->lecturer('Enock Nkhoma');
        $this->claim($lecturer, 'paid', ['submitted_at' => '2026-11-01 08:00:00', 'paid_at' => '2026-11-03 08:00:00']); // 2 days
        $this->claim($lecturer, 'paid', ['submitted_at' => '2026-11-01 08:00:00', 'paid_at' => '2026-11-05 08:00:00']); // 4 days
        $this->claim($lecturer, 'submitted');

        $this->assertSame(3.0, app(HodDashboardBuilder::class)->build($this->hod)->averageDaysToPaid);
        $this->queue()->assertOk()->assertSee('3 days');
    }

    public function test_average_days_shows_plain_words_when_nothing_is_paid(): void
    {
        $this->claim($this->lecturer('Enock Nkhoma'), 'submitted');

        $this->assertNull(app(HodDashboardBuilder::class)->build($this->hod)->averageDaysToPaid);
        $this->queue()->assertOk()->assertSee('No paid claims yet.');
    }

    public function test_lecturers_with_claims_waiting_show_count_and_oldest_age(): void
    {
        $enock = $this->lecturer('Enock Nkhoma');
        $grace = $this->lecturer('Grace Banda');
        $this->claim($enock, 'submitted', ['submitted_at' => '2026-11-05 08:00:00']); // 10 days
        $this->claim($enock, 'submitted', ['submitted_at' => '2026-11-13 08:00:00']);
        $this->claim($grace, 'submitted', ['submitted_at' => '2026-11-14 08:00:00']);
        $this->claim($grace, 'hod_approved', decidedByHod: true); // not waiting at HOD

        $waiting = app(HodDashboardBuilder::class)->build($this->hod)->waitingByLecturer;

        $this->assertSame(['name' => 'Enock Nkhoma', 'count' => 2, 'oldest_days' => 10], $waiting->first());
        $this->assertSame(1, $waiting->last()['count']);
        $this->queue()->assertSee('2 claims, oldest 10 days');
    }

    public function test_empty_states_use_plain_words(): void
    {
        $this->queue()->assertOk()
            ->assertSee('No claims have been submitted from your department yet.')
            ->assertSee('Nothing has been paid from your department in the last 6 months.')
            ->assertSee('No lecturer has a claim waiting on you.');
    }

    public function test_the_query_count_stays_flat_as_claims_grow(): void
    {
        $lecturers = collect(range(1, 5))->map(fn ($i) => $this->lecturer("Lecturer {$i}"));
        $this->claim($lecturers[0], 'submitted');

        DB::enableQueryLog();
        $this->queue()->assertOk();
        $few = count(DB::getQueryLog());
        DB::flushQueryLog();

        foreach (range(1, 19) as $i) {
            $this->claim($lecturers[$i % 5], $i % 3 === 0 ? 'paid' : 'submitted', ['paid_at' => '2026-11-12 09:00:00']);
        }

        DB::flushQueryLog();
        $this->queue()->assertOk();
        $many = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($few, $many, 'queries must not grow with the number of claims');
    }
}
