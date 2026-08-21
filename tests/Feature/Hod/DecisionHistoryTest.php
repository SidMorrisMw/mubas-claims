<?php

namespace Tests\Feature\Hod;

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

    protected function makeHod(string $departmentCode): User
    {
        return User::factory()->create([
            'role' => UserRole::Hod,
            'department_code' => $departmentCode,
        ]);
    }

    protected function makeDecidedClaim(User $hod, string $departmentCode, string $decision, \DateTimeInterface $decidedAt, array $overrides = []): Claim
    {
        $lecturer = User::factory()->create(['role' => UserRole::Lecturer, 'department_code' => $departmentCode]);

        $claim = Claim::create(array_merge([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'period_label' => 'August 2026',
            'status' => $decision === 'approved' ? 'hod_approved' : 'rejected',
            'total_hours' => 10,
            'total_amount' => 80000,
            'reference' => 'CLM-2026-08-'.random_int(1000, 9999),
            'submitted_at' => $decidedAt,
        ], $overrides));

        ClaimApproval::create([
            'claim_id' => $claim->id,
            'approver_id' => $hod->id,
            'stage' => ApprovalStage::Hod,
            'decision' => $decision,
            'comment' => $decision === 'rejected' ? 'Fix the dates.' : null,
            'decided_at' => $decidedAt,
        ]);

        if ($decision === 'approved') {
            ClaimApproval::create([
                'claim_id' => $claim->id,
                'approver_id' => null,
                'stage' => ApprovalStage::Dean,
                'decision' => null,
                'comment' => null,
                'decided_at' => null,
            ]);
        }

        return $claim;
    }

    public function test_history_shows_period_and_total_for_each_claim(): void
    {
        $hod = $this->makeHod('CS');
        $claim = $this->makeDecidedClaim($hod, 'CS', 'approved', now()->subDay());

        $response = $this->actingAs($hod)->get(route('hod.approvals.history'));

        $response->assertOk();
        $response->assertSee($claim->period_label);
        $response->assertSee('MWK '.number_format((float) $claim->total_amount, 2), false);
    }

    public function test_history_is_ordered_by_most_recent_decision_first(): void
    {
        $hod = $this->makeHod('CS');

        $older = $this->makeDecidedClaim($hod, 'CS', 'approved', now()->subDays(5));
        $newer = $this->makeDecidedClaim($hod, 'CS', 'rejected', now()->subDay());

        // The older claim progresses further afterwards, so its
        // updated_at ends up MORE recent than the newer decision's —
        // sorting by updated_at (instead of the decision's decided_at)
        // would wrongly put it first.
        $older->touch();

        $response = $this->actingAs($hod)->get(route('hod.approvals.history'));

        $response->assertOk();
        $response->assertSeeInOrder([$newer->reference, $older->reference]);
    }

    public function test_a_hod_sees_only_decisions_they_personally_made(): void
    {
        $hodA = $this->makeHod('CS');
        $hodB = $this->makeHod('IS');
        $claimByA = $this->makeDecidedClaim($hodA, 'CS', 'approved', now());

        $response = $this->actingAs($hodB)->get(route('hod.approvals.history'));

        $response->assertOk();
        $response->assertDontSee($claimByA->reference);
    }

    public function test_history_links_through_to_the_claim_detail(): void
    {
        $hod = $this->makeHod('CS');
        $claim = $this->makeDecidedClaim($hod, 'CS', 'approved', now());

        $response = $this->actingAs($hod)->get(route('hod.approvals.history'));

        $response->assertOk();
        $response->assertSee(route('hod.approvals.show', $claim), false);
    }

    public function test_history_shows_the_claims_current_status_not_just_the_decision(): void
    {
        $hod = $this->makeHod('CS');
        $claim = $this->makeDecidedClaim($hod, 'CS', 'approved', now());
        $claim->update(['status' => 'paid']);

        $response = $this->actingAs($hod)->get(route('hod.approvals.history'));

        $response->assertOk();
        $response->assertSee('Paid');
    }

    public function test_the_empty_state_shows_when_nothing_has_been_decided(): void
    {
        $hod = $this->makeHod('CS');

        $response = $this->actingAs($hod)->get(route('hod.approvals.history'));

        $response->assertOk();
        $response->assertSee("haven't approved or rejected a claim yet", false);
    }
}
