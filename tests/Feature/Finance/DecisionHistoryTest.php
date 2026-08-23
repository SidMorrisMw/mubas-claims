<?php

namespace Tests\Feature\Finance;

use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DecisionHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function makeFinance(): User
    {
        return User::factory()->create(['role' => UserRole::Finance]);
    }

    /**
     * A dean_approved claim with decided HOD and Dean rows, and a Finance
     * row decided by the given user — paid or rejected as requested.
     */
    protected function makeDecidedClaim(User $finance, string $decision, \DateTimeInterface $decidedAt, array $overrides = []): Claim
    {
        $lecturer = User::factory()->create(['role' => UserRole::Lecturer, 'department_code' => 'CSIS']);
        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CSIS']);
        $dean = User::factory()->create(['role' => UserRole::Dean]);

        $claim = Claim::create(array_merge([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'period_label' => 'August 2026',
            'status' => $decision === 'approved' ? 'paid' : 'rejected',
            'total_hours' => 10,
            'total_amount' => 80000,
            'reference' => 'CLM-2026-08-'.random_int(1000, 9999),
            'submitted_at' => $decidedAt,
            'paid_at' => $decision === 'approved' ? $decidedAt : null,
        ], $overrides));

        ClaimApproval::create([
            'claim_id' => $claim->id,
            'approver_id' => $hod->id,
            'stage' => ApprovalStage::Hod,
            'decision' => 'approved',
            'comment' => null,
            'decided_at' => now()->subDays(3),
        ]);

        ClaimApproval::create([
            'claim_id' => $claim->id,
            'approver_id' => $dean->id,
            'stage' => ApprovalStage::Dean,
            'decision' => 'approved',
            'comment' => null,
            'decided_at' => now()->subDays(2),
        ]);

        ClaimApproval::create([
            'claim_id' => $claim->id,
            'approver_id' => $finance->id,
            'stage' => ApprovalStage::Finance,
            'decision' => $decision,
            'comment' => $decision === 'rejected' ? 'Bank details do not match.' : null,
            'decided_at' => $decidedAt,
        ]);

        return $claim;
    }

    public function test_history_shows_period_and_total_for_each_claim(): void
    {
        $finance = $this->makeFinance();
        $claim = $this->makeDecidedClaim($finance, 'approved', now()->subDay());

        $response = $this->actingAs($finance)->get(route('finance.approvals.history'));

        $response->assertOk();
        $response->assertSee($claim->period_label);
        $response->assertSee('MWK '.number_format((float) $claim->total_amount, 2), false);
    }

    public function test_history_is_ordered_by_most_recent_decision_first(): void
    {
        $finance = $this->makeFinance();

        $older = $this->makeDecidedClaim($finance, 'approved', now()->subDays(5));
        $newer = $this->makeDecidedClaim($finance, 'rejected', now()->subDay());

        $response = $this->actingAs($finance)->get(route('finance.approvals.history'));

        $response->assertOk();
        $response->assertSeeInOrder([$newer->reference, $older->reference]);
    }

    public function test_finance_sees_only_decisions_they_personally_made(): void
    {
        $financeA = $this->makeFinance();
        $financeB = $this->makeFinance();
        $claimByA = $this->makeDecidedClaim($financeA, 'approved', now());

        $response = $this->actingAs($financeB)->get(route('finance.approvals.history'));

        $response->assertOk();
        $response->assertDontSee($claimByA->reference);
    }

    public function test_history_links_through_to_the_claim_detail(): void
    {
        $finance = $this->makeFinance();
        $claim = $this->makeDecidedClaim($finance, 'approved', now());

        $response = $this->actingAs($finance)->get(route('finance.approvals.history'));

        $response->assertOk();
        $response->assertSee(route('finance.approvals.show', $claim), false);
    }

    public function test_the_empty_state_shows_when_nothing_has_been_decided(): void
    {
        $finance = $this->makeFinance();

        $response = $this->actingAs($finance)->get(route('finance.approvals.history'));

        $response->assertOk();
        $response->assertSee("haven't marked a claim as paid or rejected it yet", false);
    }
}
