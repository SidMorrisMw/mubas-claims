<?php

namespace Tests\Feature\Approvals;

use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Mail\ClaimPaidMail;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\ClaimView;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BulkApprovalTest extends TestCase
{
    use RefreshDatabase;

    protected int $nextDepartmentId = 1;

    protected function makeHod(string $departmentCode = 'CS'): User
    {
        return User::factory()->create(['role' => UserRole::Hod, 'department_code' => $departmentCode]);
    }

    protected function ensureDepartment(string $departmentCode, string $schoolCode): void
    {
        Department::firstOrCreate(
            ['code' => $departmentCode],
            ['id' => $this->nextDepartmentId++, 'name' => $departmentCode, 'school_code' => $schoolCode]
        );
    }

    /**
     * A submitted claim with a pending HOD-stage row — exactly what a
     * HOD's queue holds.
     */
    protected function makeSubmittedClaim(string $departmentCode = 'CS', array $overrides = []): Claim
    {
        $lecturer = User::factory()->create(['role' => UserRole::Lecturer, 'department_code' => $departmentCode]);

        $claim = Claim::create(array_merge([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'period_label' => 'August 2026',
            'status' => 'submitted',
            'total_hours' => 10,
            'total_amount' => 80000,
            'reference' => 'CLM-2026-08-'.random_int(100000, 999999),
            'submitted_at' => now(),
        ], $overrides));

        ClaimApproval::create([
            'claim_id' => $claim->id,
            'approver_id' => null,
            'stage' => ApprovalStage::Hod,
            'decision' => null,
            'comment' => null,
            'decided_at' => null,
        ]);

        return $claim;
    }

    /**
     * A dean_approved claim with a pending Finance-stage row.
     */
    protected function makeDeanApprovedClaim(array $overrides = []): Claim
    {
        $lecturer = User::factory()->create(['role' => UserRole::Lecturer]);
        $hod = User::factory()->create(['role' => UserRole::Hod]);
        $dean = User::factory()->create(['role' => UserRole::Dean]);

        $claim = Claim::create(array_merge([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'period_label' => 'August 2026',
            'status' => 'dean_approved',
            'total_hours' => 10,
            'total_amount' => 80000,
            'reference' => 'CLM-2026-08-'.random_int(100000, 999999),
            'submitted_at' => now(),
        ], $overrides));

        ClaimApproval::create(['claim_id' => $claim->id, 'approver_id' => $hod->id, 'stage' => ApprovalStage::Hod, 'decision' => 'approved', 'decided_at' => now()->subDays(2)]);
        ClaimApproval::create(['claim_id' => $claim->id, 'approver_id' => $dean->id, 'stage' => ApprovalStage::Dean, 'decision' => 'approved', 'decided_at' => now()->subDay()]);
        ClaimApproval::create(['claim_id' => $claim->id, 'approver_id' => null, 'stage' => ApprovalStage::Finance, 'decision' => null, 'decided_at' => null]);

        return $claim;
    }

    protected function markViewed(Claim $claim, User $approver): void
    {
        ClaimView::create(['claim_id' => $claim->id, 'user_id' => $approver->id, 'viewed_at' => now()]);
    }

    public function test_opening_a_claims_detail_page_records_a_view(): void
    {
        $hod = $this->makeHod();
        $claim = $this->makeSubmittedClaim();

        $this->assertDatabaseMissing('claim_views', ['claim_id' => $claim->id, 'user_id' => $hod->id]);

        $this->actingAs($hod)->get(route('hod.approvals.show', $claim));

        $this->assertDatabaseHas('claim_views', ['claim_id' => $claim->id, 'user_id' => $hod->id]);
    }

    public function test_a_claim_the_approver_has_not_opened_cannot_be_included_even_when_posted_directly(): void
    {
        Mail::fake();
        $hod = $this->makeHod();
        $claim = $this->makeSubmittedClaim(); // never viewed

        $response = $this->actingAs($hod)->post(route('hod.approvals.bulkApprove'), [
            'claim_ids' => [$claim->id],
        ]);

        $response->assertRedirect(route('hod.approvals'));
        $result = session('bulk_approval_result');
        $this->assertSame(0, $result['succeeded']);
        $this->assertCount(1, $result['failed']);
        $this->assertSame($claim->id, $result['failed'][0]['claim_id']);

        $this->assertSame('submitted', $claim->fresh()->status->value);
        $approval = ClaimApproval::where('claim_id', $claim->id)->where('stage', 'hod')->first();
        $this->assertNull($approval->decision);
        Mail::assertNothingSent();
    }

    public function test_a_view_by_one_approver_does_not_make_the_claim_eligible_for_a_different_approver(): void
    {
        Mail::fake();
        $hodA = $this->makeHod('CS');
        $hodB = $this->makeHod('CS');
        $claim = $this->makeSubmittedClaim('CS');

        $this->markViewed($claim, $hodA);

        $response = $this->actingAs($hodB)->post(route('hod.approvals.bulkApprove'), [
            'claim_ids' => [$claim->id],
        ]);

        $result = session('bulk_approval_result');
        $this->assertSame(0, $result['succeeded']);
        $this->assertCount(1, $result['failed']);
        $this->assertSame('submitted', $claim->fresh()->status->value);
    }

    public function test_a_claim_outside_the_hods_department_cannot_be_included_even_if_marked_viewed(): void
    {
        Mail::fake();
        $hod = $this->makeHod('CS');
        $claim = $this->makeSubmittedClaim('IS');

        // Simulates a tampered request naming a claim this HOD somehow has
        // a view row for (e.g. viewed before a departmental reassignment)
        // — the department check must still refuse it independently of
        // view-eligibility.
        $this->markViewed($claim, $hod);

        $response = $this->actingAs($hod)->post(route('hod.approvals.bulkApprove'), [
            'claim_ids' => [$claim->id],
        ]);

        $result = session('bulk_approval_result');
        $this->assertSame(0, $result['succeeded']);
        $this->assertCount(1, $result['failed']);
        $this->assertSame('submitted', $claim->fresh()->status->value);
    }

    public function test_a_claim_outside_the_deans_school_cannot_be_included(): void
    {
        Mail::fake();
        $this->ensureDepartment('CS', 'SOST');
        $this->ensureDepartment('EDU', 'SOE');

        $dean = User::factory()->create(['role' => UserRole::Dean, 'school_code' => 'SOST']);

        $lecturer = User::factory()->create(['role' => UserRole::Lecturer, 'department_code' => 'EDU']);
        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'EDU']);

        $claim = Claim::create([
            'lecturer_id' => $lecturer->id, 'period_type' => 'monthly',
            'period_start' => '2026-08-01', 'period_end' => '2026-08-31', 'period_label' => 'August 2026',
            'status' => 'hod_approved', 'total_hours' => 10, 'total_amount' => 80000,
            'reference' => 'CLM-2026-08-999001', 'submitted_at' => now(),
        ]);
        ClaimApproval::create(['claim_id' => $claim->id, 'approver_id' => $hod->id, 'stage' => ApprovalStage::Hod, 'decision' => 'approved', 'decided_at' => now()->subDay()]);
        ClaimApproval::create(['claim_id' => $claim->id, 'approver_id' => null, 'stage' => ApprovalStage::Dean, 'decision' => null, 'decided_at' => null]);

        $this->markViewed($claim, $dean);

        $this->actingAs($dean)->post(route('dean.approvals.bulkApprove'), ['claim_ids' => [$claim->id]]);

        $result = session('bulk_approval_result');
        $this->assertSame(0, $result['succeeded']);
        $this->assertCount(1, $result['failed']);
        $this->assertSame('hod_approved', $claim->fresh()->status->value);
    }

    public function test_bulk_approval_creates_the_correct_approval_row_status_and_next_stage_row_for_every_claim(): void
    {
        Mail::fake();
        $hod = $this->makeHod('CS');
        $claimA = $this->makeSubmittedClaim('CS');
        $claimB = $this->makeSubmittedClaim('CS');

        $this->markViewed($claimA, $hod);
        $this->markViewed($claimB, $hod);

        $response = $this->actingAs($hod)->post(route('hod.approvals.bulkApprove'), [
            'claim_ids' => [$claimA->id, $claimB->id],
        ]);

        $response->assertRedirect(route('hod.approvals'));
        $this->assertSame(2, session('bulk_approval_result')['succeeded']);

        foreach ([$claimA, $claimB] as $claim) {
            $claim->refresh();
            $this->assertSame('hod_approved', $claim->status->value);

            $hodApproval = $claim->approvals()->where('stage', 'hod')->first();
            $this->assertSame('approved', $hodApproval->decision->value);
            $this->assertSame($hod->id, $hodApproval->approver_id);
            $this->assertNotNull($hodApproval->decided_at);

            $deanPending = $claim->approvals()->where('stage', 'dean')->first();
            $this->assertNotNull($deanPending);
            $this->assertNull($deanPending->decision);
        }
    }

    public function test_every_lecturer_in_the_batch_is_notified_when_finance_bulk_approves(): void
    {
        Mail::fake();
        $finance = User::factory()->create(['role' => UserRole::Finance]);
        $claimA = $this->makeDeanApprovedClaim();
        $claimB = $this->makeDeanApprovedClaim();

        $this->markViewed($claimA, $finance);
        $this->markViewed($claimB, $finance);

        $this->actingAs($finance)->post(route('finance.approvals.bulkApprove'), [
            'claim_ids' => [$claimA->id, $claimB->id],
            'payment_reference' => 'PV-2026-0142',
        ]);

        $this->assertSame(2, session('bulk_approval_result')['succeeded']);

        Mail::assertSent(ClaimPaidMail::class, fn ($mail) => $mail->hasTo($claimA->lecturer->email));
        Mail::assertSent(ClaimPaidMail::class, fn ($mail) => $mail->hasTo($claimB->lecturer->email));
        Mail::assertSent(ClaimPaidMail::class, 2);

        $this->assertSame('paid', $claimA->fresh()->status->value);
        $this->assertNotNull($claimA->fresh()->paid_at);
    }

    public function test_the_batch_continues_past_a_failing_claim_and_reports_both_outcomes(): void
    {
        Mail::fake();
        $hod = $this->makeHod('CS');
        $viewedClaim = $this->makeSubmittedClaim('CS');
        $unviewedClaim = $this->makeSubmittedClaim('CS');

        $this->markViewed($viewedClaim, $hod);
        // $unviewedClaim deliberately left unviewed.

        $response = $this->actingAs($hod)->post(route('hod.approvals.bulkApprove'), [
            'claim_ids' => [$viewedClaim->id, $unviewedClaim->id],
        ]);

        $result = session('bulk_approval_result');
        $this->assertSame(1, $result['succeeded']);
        $this->assertCount(1, $result['failed']);
        $this->assertSame($unviewedClaim->id, $result['failed'][0]['claim_id']);

        // The eligible claim went through completely, unaffected by the
        // other one's failure.
        $this->assertSame('hod_approved', $viewedClaim->fresh()->status->value);
        $this->assertNotNull(
            $viewedClaim->approvals()->where('stage', 'hod')->first()->decision
        );

        // The ineligible one was never touched.
        $this->assertSame('submitted', $unviewedClaim->fresh()->status->value);
        $this->assertNull(
            $unviewedClaim->approvals()->where('stage', 'hod')->first()->decision
        );
    }

    public function test_a_disabled_checkbox_cannot_be_bypassed_by_posting_a_claim_ids_array_with_unrelated_ids(): void
    {
        Mail::fake();
        $hod = $this->makeHod('CS');
        $realClaim = $this->makeSubmittedClaim('CS');
        $this->markViewed($realClaim, $hod);

        $response = $this->actingAs($hod)->post(route('hod.approvals.bulkApprove'), [
            'claim_ids' => [$realClaim->id, 999999],
        ]);

        $result = session('bulk_approval_result');
        $this->assertSame(1, $result['succeeded']);
        $this->assertCount(1, $result['failed']);
        $this->assertSame(999999, $result['failed'][0]['claim_id']);
    }
}
