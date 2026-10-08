<?php

namespace Tests\Feature\Finance;

use App\Enums\ApprovalDecision;
use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Mail\ClaimApprovalOverriddenMail;
use App\Mail\ClaimPaidMail;
use App\Mail\ClaimRejectedMail;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ClaimDecisionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: User, 1: User, 2: User, 3: Claim} [finance, hod, dean, claim]
     */
    protected function makeDeanApprovedClaim(): array
    {
        $lecturer = User::factory()->create([
            'role' => UserRole::Lecturer,
            'department_code' => 'CSIS',
            'qualification' => 'Bachelors',
        ]);

        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CSIS']);
        $dean = User::factory()->create(['role' => UserRole::Dean]);
        $finance = User::factory()->create(['role' => UserRole::Finance]);

        $claim = Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'period_label' => 'August 2026',
            'status' => 'dean_approved',
            'qualification_snapshot' => 'Bachelors',
            'rate_snapshot' => 8000,
            'bank_name_snapshot' => 'National Bank of Malawi',
            'bank_branch_snapshot' => 'Chichiri',
            'account_number_snapshot' => '1234567890',
            'account_holder_name_snapshot' => $lecturer->name,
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
            'comment' => null,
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

        return [$finance, $hod, $dean, $claim];
    }

    public function test_marking_as_paid_sets_status_and_paid_at(): void
    {
        Mail::fake();
        [$finance, , , $claim] = $this->makeDeanApprovedClaim();

        $this->assertNull($claim->paid_at);

        $response = $this->actingAs($finance)->post(route('finance.approvals.approve', $claim), ['comment' => 'Paid via payroll batch 08/2026.', 'payment_reference' => 'PV-2026-0142']);

        $response->assertRedirect(route('finance.approvals'));

        $claim->refresh();
        $this->assertSame('paid', $claim->status->value);
        $this->assertNotNull($claim->paid_at);

        $financeApproval = ClaimApproval::where('claim_id', $claim->id)->where('stage', 'finance')->first();
        $this->assertSame('approved', $financeApproval->decision->value);
        $this->assertSame($finance->id, $financeApproval->approver_id);
        $this->assertSame('Paid via payroll batch 08/2026.', $financeApproval->comment);

        // Terminal stage — no further pending row is created.
        $this->assertSame(3, ClaimApproval::where('claim_id', $claim->id)->count());
    }

    public function test_marking_as_paid_notifies_the_lecturer(): void
    {
        Mail::fake();
        [$finance, , , $claim] = $this->makeDeanApprovedClaim();

        $this->actingAs($finance)->post(route('finance.approvals.approve', $claim), ['payment_reference' => 'PV-2026-0142']);

        Mail::assertSent(ClaimPaidMail::class, function (ClaimPaidMail $mail) use ($claim) {
            $mail->assertSeeInHtml('PV-2026-0142');

            return $mail->hasTo($claim->lecturer->email)
                && $mail->hasSubject("Claim {$claim->reference} has been paid");
        });
        Mail::assertSent(ClaimPaidMail::class, 1);
    }

    public function test_marking_as_paid_still_succeeds_when_the_mailer_throws(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP down'));
        [$finance, , , $claim] = $this->makeDeanApprovedClaim();

        $response = $this->actingAs($finance)->post(route('finance.approvals.approve', $claim), ['payment_reference' => 'PV-2026-0142']);

        $response->assertRedirect(route('finance.approvals'));
        $this->assertSame('paid', $claim->fresh()->status->value);
    }

    public function test_rejecting_without_a_comment_is_blocked(): void
    {
        [$finance, , , $claim] = $this->makeDeanApprovedClaim();

        $response = $this->actingAs($finance)->post(route('finance.approvals.reject', $claim), ['comment' => '']);

        $response->assertSessionHasErrors(['comment'], null, 'reject');
        $this->assertSame('dean_approved', $claim->fresh()->status->value);
    }

    public function test_rejecting_notifies_the_lecturer_the_hod_and_the_dean(): void
    {
        Mail::fake();
        [$finance, $hod, $dean, $claim] = $this->makeDeanApprovedClaim();

        $response = $this->actingAs($finance)->post(route('finance.approvals.reject', $claim), [
            'comment' => 'The account number on file does not match the lecturer\'s ID.',
        ]);

        $response->assertRedirect(route('finance.approvals'));

        $claim->refresh();
        $this->assertSame('rejected', $claim->status->value);
        $this->assertNull($claim->paid_at);

        Mail::assertSent(ClaimRejectedMail::class, fn ($mail) => $mail->hasTo($claim->lecturer->email));
        Mail::assertSent(ClaimApprovalOverriddenMail::class, fn ($mail) => $mail->hasTo($hod->email));
        Mail::assertSent(ClaimApprovalOverriddenMail::class, fn ($mail) => $mail->hasTo($dean->email));
    }

    public function test_a_lecturer_hod_or_dean_cannot_act_at_the_finance_stage(): void
    {
        [, $hod, $dean, $claim] = $this->makeDeanApprovedClaim();
        $lecturer = User::factory()->create(['role' => UserRole::Lecturer]);

        $this->actingAs($lecturer)->post(route('finance.approvals.approve', $claim), ['comment' => 'ok'])->assertForbidden();
        $this->actingAs($hod)->post(route('finance.approvals.approve', $claim), ['comment' => 'ok'])->assertForbidden();
        $this->actingAs($dean)->post(route('finance.approvals.approve', $claim), ['comment' => 'ok'])->assertForbidden();

        $this->assertSame('dean_approved', $claim->fresh()->status->value);
    }
}
