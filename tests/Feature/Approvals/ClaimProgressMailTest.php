<?php

namespace Tests\Feature\Approvals;

use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Mail\ClaimProgressMail;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\Department;
use App\Models\User;
use App\Services\ClaimDecisionService;
use App\Services\ClaimSubmissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

class ClaimProgressMailTest extends TestCase
{
    use RefreshDatabase;

    protected function makeClaim(string $status, ApprovalStage $pendingStage): array
    {
        $lecturer = User::factory()->create([
            'role' => UserRole::Lecturer,
            'department_code' => 'CSIS',
            'qualification' => 'Bachelors',
        ]);

        $claim = Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'period_label' => 'August 2026',
            'status' => $status,
            'qualification_snapshot' => 'Bachelors',
            'rate_snapshot' => 8000,
            'bank_name_snapshot' => 'National Bank of Malawi',
            'bank_branch_snapshot' => 'Chichiri',
            'account_number_snapshot' => '1234567890',
            'account_holder_name_snapshot' => $lecturer->name,
            'total_hours' => 10,
            'total_amount' => 80000,
            'reference' => 'CLM-2026-08-4321',
            'submitted_at' => now(),
        ]);

        ClaimApproval::create([
            'claim_id' => $claim->id,
            'approver_id' => null,
            'stage' => $pendingStage,
            'decision' => null,
            'comment' => null,
            'decided_at' => null,
        ]);

        return [$lecturer, $claim];
    }

    protected function approvalFor(ApprovalStage $stage, UserRole $role): array
    {
        $status = $stage === ApprovalStage::Hod ? 'submitted' : 'hod_approved';
        [$lecturer, $claim] = $this->makeClaim($status, $stage);
        Department::firstOrCreate(
            ['code' => 'CSIS'],
            ['id' => 1, 'name' => 'CSIS', 'school_code' => 'SOST']
        );
        $approver = User::factory()->create(['role' => $role, 'department_code' => 'CSIS', 'school_code' => 'SOST']);

        return [$lecturer, $claim, $approver];
    }

    public function test_hod_approval_sends_one_progress_mail_to_the_lecturer(): void
    {
        Mail::fake();
        [$lecturer, $claim, $hod] = $this->approvalFor(ApprovalStage::Hod, UserRole::Hod);

        $service = app(ClaimDecisionService::class);
        $decided = $service->approve($claim, $hod, ApprovalStage::Hod, null);
        $service->notifyOnApproval($decided, ApprovalStage::Hod);

        Mail::assertSent(ClaimProgressMail::class, 1);
        Mail::assertSent(ClaimProgressMail::class, function (ClaimProgressMail $mail) use ($lecturer, $claim) {
            $mail->assertSeeInHtml('Approved by the Head of Department, now with the Dean');
            $mail->assertSeeInHtml($claim->reference);
            $mail->assertSeeInHtml('August 2026');
            $mail->assertSeeInHtml($claim->approvals()->where('stage', ApprovalStage::Hod)->value('reference'));

            return $mail->hasTo($lecturer->email);
        });
    }

    public function test_dean_approval_sends_one_progress_mail_to_the_lecturer(): void
    {
        Mail::fake();
        [$lecturer, $claim, $dean] = $this->approvalFor(ApprovalStage::Dean, UserRole::Dean);

        $service = app(ClaimDecisionService::class);
        $decided = $service->approve($claim, $dean, ApprovalStage::Dean, null);
        $service->notifyOnApproval($decided, ApprovalStage::Dean);

        Mail::assertSent(ClaimProgressMail::class, 1);
        Mail::assertSent(ClaimProgressMail::class, function (ClaimProgressMail $mail) use ($lecturer) {
            $mail->assertSeeInHtml('Approved by the Dean, now with Finance');

            return $mail->hasTo($lecturer->email);
        });
    }

    public function test_submission_sends_one_progress_mail_to_the_lecturer(): void
    {
        Mail::fake();
        [$lecturer, $claim] = $this->makeClaim('submitted', ApprovalStage::Hod);

        app(ClaimSubmissionService::class)->notifyHod($claim);

        Mail::assertSent(ClaimProgressMail::class, 1);
        Mail::assertSent(ClaimProgressMail::class, function (ClaimProgressMail $mail) use ($lecturer) {
            $mail->assertSeeInHtml('has been submitted and is with your Head of Department');

            return $mail->hasTo($lecturer->email);
        });
    }

    public function test_a_mail_failure_does_not_block_the_transition(): void
    {
        [, $claim, $hod] = $this->approvalFor(ApprovalStage::Hod, UserRole::Hod);

        $service = app(ClaimDecisionService::class);
        $decided = $service->approve($claim, $hod, ApprovalStage::Hod, null);

        Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP down'));

        $service->notifyOnApproval($decided, ApprovalStage::Hod);
        app(ClaimSubmissionService::class)->notifyHod($claim);

        $this->assertSame('hod_approved', $claim->fresh()->status->value);
    }

    public function test_progress_mail_body_has_no_amount_or_bank_details(): void
    {
        [, $claim, $hod] = $this->approvalFor(ApprovalStage::Hod, UserRole::Hod);
        $decided = app(ClaimDecisionService::class)->approve($claim, $hod, ApprovalStage::Hod, null);

        foreach ([ClaimProgressMail::STAGE_SUBMITTED, 'hod', 'dean'] as $stage) {
            $html = (new ClaimProgressMail($decided, $stage))->render();

            $this->assertStringNotContainsString('80,000', $html);
            $this->assertStringNotContainsString('80000', $html);
            $this->assertStringNotContainsString('MWK', $html);
            $this->assertStringNotContainsString('1234567890', $html);
            $this->assertStringNotContainsString('National Bank', $html);
        }
    }
}
