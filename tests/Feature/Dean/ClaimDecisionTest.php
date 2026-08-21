<?php

namespace Tests\Feature\Dean;

use App\Enums\ApprovalDecision;
use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Mail\ClaimApprovalOverriddenMail;
use App\Mail\ClaimApprovedByDeanMail;
use App\Mail\ClaimRejectedMail;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ClaimDecisionTest extends TestCase
{
    use RefreshDatabase;

    protected int $nextDepartmentId = 1;

    protected function ensureDepartment(string $departmentCode, string $schoolCode): void
    {
        Department::firstOrCreate(
            ['code' => $departmentCode],
            ['id' => $this->nextDepartmentId++, 'name' => $departmentCode, 'school_code' => $schoolCode]
        );
    }

    /**
     * @return array{0: User, 1: User, 2: Claim} [dean, hod, claim]
     */
    protected function makeHodApprovedClaimWithDean(string $departmentCode, string $schoolCode): array
    {
        $this->ensureDepartment($departmentCode, $schoolCode);

        $lecturer = User::factory()->create([
            'role' => UserRole::Lecturer,
            'department_code' => $departmentCode,
            'qualification' => 'Bachelors',
        ]);

        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => $departmentCode]);
        $dean = User::factory()->create(['role' => UserRole::Dean, 'school_code' => $schoolCode]);

        $claim = Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'period_label' => 'August 2026',
            'status' => 'hod_approved',
            'qualification_snapshot' => 'Bachelors',
            'rate_snapshot' => 8000,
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

        return [$dean, $hod, $claim];
    }

    public function test_approving_moves_status_fills_the_dean_row_and_creates_the_finance_pending_row(): void
    {
        Mail::fake();
        [$dean, , $claim] = $this->makeHodApprovedClaimWithDean('CSIS', 'SOST');

        $response = $this->actingAs($dean)->post(route('dean.approvals.approve', $claim), ['comment' => 'Approved.']);

        $response->assertRedirect(route('dean.approvals'));

        $claim->refresh();
        $this->assertSame('dean_approved', $claim->status->value);

        $deanApproval = ClaimApproval::where('claim_id', $claim->id)->where('stage', 'dean')->first();
        $this->assertSame('approved', $deanApproval->decision->value);
        $this->assertSame($dean->id, $deanApproval->approver_id);
        $this->assertSame('Approved.', $deanApproval->comment);

        $financeApproval = ClaimApproval::where('claim_id', $claim->id)->where('stage', 'finance')->first();
        $this->assertNotNull($financeApproval);
        $this->assertNull($financeApproval->decision);
        $this->assertNull($financeApproval->approver_id);
    }

    public function test_approving_notifies_finance(): void
    {
        Mail::fake();
        [$dean, , $claim] = $this->makeHodApprovedClaimWithDean('CSIS', 'SOST');
        $finance = User::factory()->create(['role' => UserRole::Finance]);

        $this->actingAs($dean)->post(route('dean.approvals.approve', $claim));

        Mail::assertSent(ClaimApprovedByDeanMail::class, fn ($mail) => $mail->hasTo($finance->email));
    }

    public function test_rejecting_without_a_comment_is_blocked(): void
    {
        [$dean, , $claim] = $this->makeHodApprovedClaimWithDean('CSIS', 'SOST');

        $response = $this->actingAs($dean)->post(route('dean.approvals.reject', $claim), ['comment' => '']);

        $response->assertSessionHasErrors(['comment'], null, 'reject');
        $this->assertSame('hod_approved', $claim->fresh()->status->value);
    }

    public function test_rejecting_notifies_the_lecturer_and_the_hod_who_approved_it(): void
    {
        Mail::fake();
        [$dean, $hod, $claim] = $this->makeHodApprovedClaimWithDean('CSIS', 'SOST');

        $response = $this->actingAs($dean)->post(route('dean.approvals.reject', $claim), [
            'comment' => 'The dates for week 3 look wrong.',
        ]);

        $response->assertRedirect(route('dean.approvals'));

        $claim->refresh();
        $this->assertSame('rejected', $claim->status->value);

        $deanApproval = ClaimApproval::where('claim_id', $claim->id)->where('stage', 'dean')->first();
        $this->assertSame('rejected', $deanApproval->decision->value);
        $this->assertSame($dean->id, $deanApproval->approver_id);

        Mail::assertSent(ClaimRejectedMail::class, fn ($mail) => $mail->hasTo($claim->lecturer->email));
        Mail::assertSent(ClaimApprovalOverriddenMail::class, fn ($mail) => $mail->hasTo($hod->email));
    }

    public function test_a_lecturer_or_hod_cannot_act_at_the_dean_stage(): void
    {
        [, $hod, $claim] = $this->makeHodApprovedClaimWithDean('CSIS', 'SOST');
        $lecturer = User::factory()->create(['role' => UserRole::Lecturer]);

        $this->actingAs($lecturer)->post(route('dean.approvals.approve', $claim), ['comment' => 'ok'])
            ->assertForbidden();

        $this->actingAs($hod)->post(route('dean.approvals.approve', $claim), ['comment' => 'ok'])
            ->assertForbidden();

        $this->assertSame('hod_approved', $claim->fresh()->status->value);
    }
}
