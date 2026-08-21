<?php

namespace Tests\Feature\Dean;

use App\Enums\ApprovalDecision;
use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApprovalsQueueTest extends TestCase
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
     * A hod_approved claim, with the HOD's decided approval row and a
     * pending Dean row already in place — exactly what a Dean's queue
     * (and detail page) should find.
     */
    protected function makeHodApprovedClaim(string $departmentCode, string $schoolCode): Claim
    {
        $this->ensureDepartment($departmentCode, $schoolCode);

        $lecturer = User::factory()->create([
            'role' => UserRole::Lecturer,
            'department_code' => $departmentCode,
            'qualification' => 'Bachelors',
        ]);

        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => $departmentCode]);

        $claim = Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'period_label' => 'August 2026',
            'status' => 'hod_approved',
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

        return $claim;
    }

    public function test_the_queue_is_empty_when_nothing_is_pending(): void
    {
        $dean = $this->makeDean('SOST');

        $response = $this->actingAs($dean)->get(route('dean.approvals'));

        $response->assertOk();
        $response->assertSee('Nothing is waiting on you right now', false);
    }

    public function test_a_dean_sees_only_their_own_schools_claims(): void
    {
        $dean = $this->makeDean('SOST');

        $ownSchoolClaim = $this->makeHodApprovedClaim('CSIS', 'SOST');
        $otherSchoolClaim = $this->makeHodApprovedClaim('EDU', 'SOE');

        $response = $this->actingAs($dean)->get(route('dean.approvals'));

        $response->assertOk();
        $response->assertSee($ownSchoolClaim->reference);
        $response->assertDontSee($otherSchoolClaim->reference);
    }

    public function test_a_dean_cannot_open_another_schools_claim_by_url(): void
    {
        $dean = $this->makeDean('SOST');
        $otherSchoolClaim = $this->makeHodApprovedClaim('EDU', 'SOE');

        $response = $this->actingAs($dean)->get(route('dean.approvals.show', $otherSchoolClaim));

        $response->assertForbidden();
    }

    public function test_the_detail_view_shows_the_hods_decision_and_no_bank_details(): void
    {
        $dean = $this->makeDean('SOST');
        $claim = $this->makeHodApprovedClaim('CSIS', 'SOST');

        $response = $this->actingAs($dean)->get(route('dean.approvals.show', $claim));

        $response->assertOk();
        $response->assertSee("Head of Department's decision", false);
        $response->assertSee('Hours check out.');
        $response->assertDontSee('1234567890');
        $response->assertDontSee('National Bank of Malawi');
    }

    public function test_the_history_tab_is_empty_before_any_decision_is_made(): void
    {
        $dean = $this->makeDean('SOST');
        $this->makeHodApprovedClaim('CSIS', 'SOST');

        $response = $this->actingAs($dean)->get(route('dean.approvals.history'));

        $response->assertOk();
        $response->assertSee("haven't approved or rejected a claim yet", false);
    }
}
