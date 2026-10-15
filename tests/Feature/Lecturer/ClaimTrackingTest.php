<?php

namespace Tests\Feature\Lecturer;

use App\Enums\ApprovalDecision;
use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClaimTrackingTest extends TestCase
{
    use RefreshDatabase;

    protected function makeLecturer(array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'role' => UserRole::Lecturer,
            'department_code' => 'CS',
        ], $overrides));
    }

    protected function makeClaim(User $lecturer, array $overrides = []): Claim
    {
        return Claim::create(array_merge([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'period_label' => 'August 2026',
            'status' => 'submitted',
            'qualification_snapshot' => 'Bachelors',
            'rate_snapshot' => 8000,
            'bank_name_snapshot' => 'National Bank of Malawi',
            'bank_branch_snapshot' => 'Chichiri',
            'account_number_snapshot' => '1234567890',
            'account_holder_name_snapshot' => $lecturer->name,
            'total_hours' => 10,
            'total_amount' => 80000,
            'reference' => 'CLM-2026-08-'.random_int(1000, 9999),
            'submitted_at' => now()->subDays(2),
        ], $overrides));
    }

    public function test_a_mid_chain_claim_shows_completed_current_and_upcoming_stages_correctly(): void
    {
        $lecturer = $this->makeLecturer();
        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CS']);
        $claim = $this->makeClaim($lecturer, ['status' => 'hod_approved']);

        ClaimApproval::create([
            'claim_id' => $claim->id,
            'approver_id' => $hod->id,
            'stage' => ApprovalStage::Hod,
            'decision' => ApprovalDecision::Approved,
            'comment' => 'Hours check out.',
            'decided_at' => now()->subDay(),
        ]);

        ClaimApproval::create([
            'claim_id' => $claim->id,
            'approver_id' => null,
            'stage' => ApprovalStage::Dean,
            'decision' => null,
            'comment' => null,
            'decided_at' => null,
        ]);

        $response = $this->actingAs($lecturer)->get(route('lecturer.claims.show', $claim));

        $response->assertOk();

        // Submitted and HOD: completed.
        $response->assertSee('Submitted');
        $response->assertSee('Approved by '.$hod->name);
        $response->assertSee('Hours check out.');

        // Dean: current.
        $response->assertSee('Dean of School');
        $response->assertSee('In progress');
        $response->assertSee('It is now with the Dean of your school for review', false);

        // Finance: upcoming, muted, no decision to show.
        $response->assertSee('Finance');
        $response->assertSee("This claim hasn't reached Finance yet");
        $response->assertDontSee('Marked as paid by');
    }

    public function test_a_rejected_claim_shows_the_rejected_stage_with_the_reason_and_revise_action(): void
    {
        $lecturer = $this->makeLecturer();
        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CS']);
        $claim = $this->makeClaim($lecturer, ['status' => 'rejected']);

        ClaimApproval::create([
            'claim_id' => $claim->id,
            'approver_id' => $hod->id,
            'stage' => ApprovalStage::Hod,
            'decision' => ApprovalDecision::Rejected,
            'comment' => 'Please double-check the dates in week 2.',
            'decided_at' => now()->subDay(),
        ]);

        $response = $this->actingAs($lecturer)->get(route('lecturer.claims.show', $claim));

        $response->assertOk();
        $response->assertSee('Returned');
        $response->assertSee('Rejected by '.$hod->name);
        $response->assertSee('Please double-check the dates in week 2.');
        $response->assertSee('This is where the review stopped', false);
        $response->assertSee('Revise and resubmit', false);
    }

    public function test_a_paid_claim_offers_the_pdf_and_only_the_payment_facts(): void
    {
        $lecturer = $this->makeLecturer();
        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CS']);
        $dean = User::factory()->create(['role' => UserRole::Dean]);
        $finance = User::factory()->create(['role' => UserRole::Finance]);

        $claim = $this->makeClaim($lecturer, [
            'status' => 'paid',
            'paid_at' => '2026-08-20 10:00:00',
        ]);

        ClaimApproval::create([
            'claim_id' => $claim->id, 'approver_id' => $hod->id, 'stage' => ApprovalStage::Hod,
            'decision' => ApprovalDecision::Approved, 'comment' => null, 'decided_at' => now()->subDays(3),
        ]);
        ClaimApproval::create([
            'claim_id' => $claim->id, 'approver_id' => $dean->id, 'stage' => ApprovalStage::Dean,
            'decision' => ApprovalDecision::Approved, 'comment' => null, 'decided_at' => now()->subDays(2),
        ]);
        ClaimApproval::create([
            'claim_id' => $claim->id, 'approver_id' => $finance->id, 'stage' => ApprovalStage::Finance,
            'decision' => ApprovalDecision::Approved, 'comment' => null, 'decided_at' => '2026-08-20 10:00:00',
        ]);

        $response = $this->actingAs($lecturer)->get(route('lecturer.claims.show', $claim));

        $response->assertOk();
        $response->assertSee('Download PDF', false);
        // The paid date is shown; the timeline and status details are not.
        $response->assertSee('Paid on');
        $response->assertSee('20 Aug 2026');
        $response->assertDontSee('Where your claim is');
        $response->assertDontSee('Back to dashboard');
    }

    /**
     * Once paid, the approval process and claim breakdown are settled — the
     * lecturer's own page collapses to just the reference and a PDF
     * download, per the supervisor's Sept and Oct 2026 review feedback.
     */
    public function test_a_paid_claim_hides_the_timeline_and_claim_breakdown(): void
    {
        $lecturer = $this->makeLecturer();
        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CS']);
        $dean = User::factory()->create(['role' => UserRole::Dean]);
        $finance = User::factory()->create(['role' => UserRole::Finance]);

        $claim = $this->makeClaim($lecturer, [
            'status' => 'paid',
            'paid_at' => '2026-08-20 10:00:00',
        ]);

        ClaimApproval::create([
            'claim_id' => $claim->id, 'approver_id' => $hod->id, 'stage' => ApprovalStage::Hod,
            'decision' => ApprovalDecision::Approved, 'comment' => null, 'decided_at' => now()->subDays(3),
        ]);
        ClaimApproval::create([
            'claim_id' => $claim->id, 'approver_id' => $dean->id, 'stage' => ApprovalStage::Dean,
            'decision' => ApprovalDecision::Approved, 'comment' => null, 'decided_at' => now()->subDays(2),
        ]);
        ClaimApproval::create([
            'claim_id' => $claim->id, 'approver_id' => $finance->id, 'stage' => ApprovalStage::Finance,
            'decision' => ApprovalDecision::Approved, 'comment' => null, 'decided_at' => '2026-08-20 10:00:00',
        ]);

        $response = $this->actingAs($lecturer)->get(route('lecturer.claims.show', $claim));

        $response->assertOk();
        $response->assertDontSee('Where your claim is');
        $response->assertDontSee('Marked as paid by '.$finance->name);
        $response->assertDontSee('locked while it is under review', false);
    }

    public function test_a_claim_revised_after_rejection_shows_its_earlier_attempts(): void
    {
        $lecturer = $this->makeLecturer();
        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CS']);
        $claim = $this->makeClaim($lecturer, ['status' => 'submitted']);

        // Closed first attempt: rejected by the HOD.
        ClaimApproval::create([
            'claim_id' => $claim->id, 'approver_id' => $hod->id, 'stage' => ApprovalStage::Hod,
            'decision' => ApprovalDecision::Rejected, 'comment' => 'Missing a module code.', 'decided_at' => now()->subDays(3),
        ]);

        // Current, second attempt: resubmitted, awaiting the HOD again.
        ClaimApproval::create([
            'claim_id' => $claim->id, 'approver_id' => null, 'stage' => ApprovalStage::Hod,
            'decision' => null, 'comment' => null, 'decided_at' => null,
        ]);

        $response = $this->actingAs($lecturer)->get(route('lecturer.claims.show', $claim));

        $response->assertOk();
        $response->assertSee('Show earlier attempts (1)', false);
        $response->assertSee('Attempt 1');
        $response->assertSee('Rejected by '.$hod->name);
        $response->assertSee('Missing a module code.');
    }

    public function test_bank_details_are_masked_on_the_tracking_page(): void
    {
        $lecturer = $this->makeLecturer();
        $claim = $this->makeClaim($lecturer, ['account_number_snapshot' => '1234567890']);

        ClaimApproval::create([
            'claim_id' => $claim->id, 'approver_id' => null, 'stage' => ApprovalStage::Hod,
            'decision' => null, 'comment' => null, 'decided_at' => null,
        ]);

        $response = $this->actingAs($lecturer)->get(route('lecturer.claims.show', $claim));

        $response->assertOk();
        $response->assertSee('••••••7890');
        $response->assertDontSee('1234567890');
    }

    public function test_a_lecturer_cannot_view_another_lecturers_claim(): void
    {
        $owner = $this->makeLecturer();
        $claim = $this->makeClaim($owner);

        ClaimApproval::create([
            'claim_id' => $claim->id, 'approver_id' => null, 'stage' => ApprovalStage::Hod,
            'decision' => null, 'comment' => null, 'decided_at' => null,
        ]);

        $stranger = $this->makeLecturer(['department_code' => 'IS']);

        $response = $this->actingAs($stranger)->get(route('lecturer.claims.show', $claim));

        $response->assertForbidden();
    }
}
