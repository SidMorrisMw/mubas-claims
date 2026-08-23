<?php

namespace Tests\Feature\Dean;

use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DecisionHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected int $nextDepartmentId = 1;

    protected function makeDean(string $schoolCode): User
    {
        return User::factory()->create([
            'role' => UserRole::Dean,
            'school_code' => $schoolCode,
        ]);
    }

    protected function ensureDepartment(string $departmentCode, string $schoolCode): void
    {
        Department::firstOrCreate(
            ['code' => $departmentCode],
            ['id' => $this->nextDepartmentId++, 'name' => $departmentCode, 'school_code' => $schoolCode]
        );
    }

    /**
     * An hod_approved claim with a decided HOD row and a Dean row decided
     * by the given user — approved (chain continues to Finance) or
     * rejected, as requested.
     */
    protected function makeDecidedClaim(User $dean, string $schoolCode, string $decision, \DateTimeInterface $decidedAt, array $overrides = []): Claim
    {
        $departmentCode = 'DEPT'.$this->nextDepartmentId;
        $this->ensureDepartment($departmentCode, $schoolCode);

        $lecturer = User::factory()->create(['role' => UserRole::Lecturer, 'department_code' => $departmentCode]);
        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => $departmentCode]);

        $claim = Claim::create(array_merge([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'period_label' => 'August 2026',
            'status' => $decision === 'approved' ? 'dean_approved' : 'rejected',
            'total_hours' => 10,
            'total_amount' => 80000,
            'reference' => 'CLM-2026-08-'.random_int(1000, 9999),
            'submitted_at' => $decidedAt,
        ], $overrides));

        ClaimApproval::create([
            'claim_id' => $claim->id,
            'approver_id' => $hod->id,
            'stage' => ApprovalStage::Hod,
            'decision' => 'approved',
            'comment' => null,
            'decided_at' => now()->subDays(2),
        ]);

        ClaimApproval::create([
            'claim_id' => $claim->id,
            'approver_id' => $dean->id,
            'stage' => ApprovalStage::Dean,
            'decision' => $decision,
            'comment' => $decision === 'rejected' ? 'Fix the dates.' : null,
            'decided_at' => $decidedAt,
        ]);

        if ($decision === 'approved') {
            ClaimApproval::create([
                'claim_id' => $claim->id,
                'approver_id' => null,
                'stage' => ApprovalStage::Finance,
                'decision' => null,
                'comment' => null,
                'decided_at' => null,
            ]);
        }

        return $claim;
    }

    public function test_history_shows_period_and_total_for_each_claim(): void
    {
        $dean = $this->makeDean('SOST');
        $claim = $this->makeDecidedClaim($dean, 'SOST', 'approved', now()->subDay());

        $response = $this->actingAs($dean)->get(route('dean.approvals.history'));

        $response->assertOk();
        $response->assertSee($claim->period_label);
        $response->assertSee('MWK '.number_format((float) $claim->total_amount, 2), false);
    }

    public function test_history_is_ordered_by_most_recent_decision_first(): void
    {
        $dean = $this->makeDean('SOST');

        $older = $this->makeDecidedClaim($dean, 'SOST', 'approved', now()->subDays(5));
        $newer = $this->makeDecidedClaim($dean, 'SOST', 'rejected', now()->subDay());

        // The older claim progresses further afterwards, so its
        // updated_at ends up MORE recent than the newer decision's —
        // sorting by updated_at (instead of the decision's decided_at)
        // would wrongly put it first.
        $older->touch();

        $response = $this->actingAs($dean)->get(route('dean.approvals.history'));

        $response->assertOk();
        $response->assertSeeInOrder([$newer->reference, $older->reference]);
    }

    public function test_a_dean_sees_only_decisions_they_personally_made(): void
    {
        $deanA = $this->makeDean('SOST');
        $deanB = $this->makeDean('SOE');
        $claimByA = $this->makeDecidedClaim($deanA, 'SOST', 'approved', now());

        $response = $this->actingAs($deanB)->get(route('dean.approvals.history'));

        $response->assertOk();
        $response->assertDontSee($claimByA->reference);
    }

    public function test_history_links_through_to_the_claim_detail(): void
    {
        $dean = $this->makeDean('SOST');
        $claim = $this->makeDecidedClaim($dean, 'SOST', 'approved', now());

        $response = $this->actingAs($dean)->get(route('dean.approvals.history'));

        $response->assertOk();
        $response->assertSee(route('dean.approvals.show', $claim), false);
    }

    public function test_history_shows_the_claims_current_status_not_just_the_decision(): void
    {
        $dean = $this->makeDean('SOST');
        $claim = $this->makeDecidedClaim($dean, 'SOST', 'approved', now());
        $claim->update(['status' => 'paid']);

        $response = $this->actingAs($dean)->get(route('dean.approvals.history'));

        $response->assertOk();
        $response->assertSee('Paid');
    }

    public function test_the_empty_state_shows_when_nothing_has_been_decided(): void
    {
        $dean = $this->makeDean('SOST');

        $response = $this->actingAs($dean)->get(route('dean.approvals.history'));

        $response->assertOk();
        $response->assertSee("haven't approved or rejected a claim yet", false);
    }
}
