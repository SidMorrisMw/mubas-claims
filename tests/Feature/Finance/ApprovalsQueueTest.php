<?php

namespace Tests\Feature\Finance;

use App\Enums\ApprovalDecision;
use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApprovalsQueueTest extends TestCase
{
    use RefreshDatabase;

    protected function makeFinance(): User
    {
        return User::factory()->create(['role' => UserRole::Finance]);
    }

    /**
     * A dean_approved claim, with the HOD's and Dean's decided approval
     * rows and a pending Finance row already in place. The lecturer's
     * CURRENT bank details deliberately differ from the claim's snapshot,
     * so tests can prove Finance sees the frozen figures, not the live ones.
     */
    protected function makeDeanApprovedClaim(string $departmentCode = 'CSIS'): Claim
    {
        $lecturer = User::factory()->create([
            'role' => UserRole::Lecturer,
            'department_code' => $departmentCode,
            'qualification' => 'Bachelors',
            'bank_name' => 'Current Bank (changed since submission)',
            'bank_branch' => 'Current Branch',
            'account_number' => '9999999999',
            'account_holder_name' => 'Current Account Name',
        ]);

        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => $departmentCode]);
        $dean = User::factory()->create(['role' => UserRole::Dean]);

        $claim = Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'period_label' => 'August 2026',
            'status' => 'dean_approved',
            'qualification_snapshot' => 'Bachelors',
            'rate_snapshot' => 8000,
            'bank_name_snapshot' => 'Original Snapshot Bank',
            'bank_branch_snapshot' => 'Original Snapshot Branch',
            'account_number_snapshot' => '1111111111',
            'account_holder_name_snapshot' => 'Original Snapshot Name',
            'total_hours' => 10,
            'total_amount' => 80000,
            'reference' => 'CLM-2026-08-'.random_int(1000, 9999),
            'submitted_at' => now(),
        ]);

        ClaimApproval::create([
            'claim_id' => $claim->id,
            'approver_id' => $hod->id,
            'stage' => ApprovalStage::Hod,
            'decision' => ApprovalDecision::Approved,
            'comment' => 'Looks correct.',
            'decided_at' => now()->subDays(2),
        ]);

        ClaimApproval::create([
            'claim_id' => $claim->id,
            'approver_id' => $dean->id,
            'stage' => ApprovalStage::Dean,
            'decision' => ApprovalDecision::Approved,
            'comment' => null,
            'decided_at' => now()->subDay(),
        ]);

        ClaimApproval::create([
            'claim_id' => $claim->id,
            'approver_id' => null,
            'stage' => ApprovalStage::Finance,
            'decision' => null,
            'comment' => null,
            'decided_at' => null,
        ]);

        return $claim;
    }

    public function test_the_queue_is_empty_when_nothing_is_pending(): void
    {
        $finance = $this->makeFinance();

        $response = $this->actingAs($finance)->get(route('finance.approvals'));

        $response->assertOk();
        $response->assertSee('Nothing is waiting on you right now', false);
    }

    public function test_finance_sees_claims_from_every_school_with_no_scoping(): void
    {
        $finance = $this->makeFinance();

        $claimA = $this->makeDeanApprovedClaim('CSIS');
        $claimB = $this->makeDeanApprovedClaim('EDU');

        $response = $this->actingAs($finance)->get(route('finance.approvals'));

        $response->assertOk();
        $response->assertSee($claimA->reference);
        $response->assertSee($claimB->reference);
    }

    public function test_the_detail_view_shows_the_claims_bank_snapshot_not_the_lecturers_current_details(): void
    {
        $finance = $this->makeFinance();
        $claim = $this->makeDeanApprovedClaim();

        $response = $this->actingAs($finance)->get(route('finance.approvals.show', $claim));

        $response->assertOk();
        $response->assertSee('Original Snapshot Bank');
        $response->assertSee('Original Snapshot Branch');
        $response->assertSee('1111111111');
        $response->assertSee('Original Snapshot Name');

        $response->assertDontSee('Current Bank (changed since submission)');
        $response->assertDontSee('Current Branch');
        $response->assertDontSee('9999999999');
        $response->assertDontSee('Current Account Name');
    }

    public function test_the_detail_view_shows_the_full_approval_history(): void
    {
        $finance = $this->makeFinance();
        $claim = $this->makeDeanApprovedClaim();

        $response = $this->actingAs($finance)->get(route('finance.approvals.show', $claim));

        $response->assertOk();
        $response->assertSee('Approval history', false);
        $response->assertSee('Looks correct.');
    }
}
