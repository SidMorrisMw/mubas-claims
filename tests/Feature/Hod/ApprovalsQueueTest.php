<?php

namespace Tests\Feature\Hod;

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

    protected function makeHod(string $departmentCode): User
    {
        return User::factory()->create([
            'role' => UserRole::Hod,
            'department_code' => $departmentCode,
        ]);
    }

    protected function makeSubmittedClaim(string $departmentCode, array $overrides = []): Claim
    {
        $lecturer = User::factory()->create([
            'role' => UserRole::Lecturer,
            'department_code' => $departmentCode,
            'qualification' => 'Bachelors',
        ]);

        $claim = Claim::create(array_merge([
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

    public function test_the_queue_is_empty_when_nothing_is_pending(): void
    {
        $hod = $this->makeHod('CS');

        $response = $this->actingAs($hod)->get(route('hod.approvals'));

        $response->assertOk();
        $response->assertSee('Nothing is waiting on you right now', false);
    }

    public function test_a_hod_sees_only_their_own_departments_claims(): void
    {
        $hod = $this->makeHod('CS');

        $ownDeptClaim = $this->makeSubmittedClaim('CS');
        $otherDeptClaim = $this->makeSubmittedClaim('IS');

        $response = $this->actingAs($hod)->get(route('hod.approvals'));

        $response->assertOk();
        $response->assertSee($ownDeptClaim->reference);
        $response->assertDontSee($otherDeptClaim->reference);
    }

    public function test_a_hod_cannot_open_another_departments_claim_by_url(): void
    {
        $hod = $this->makeHod('CS');
        $otherDeptClaim = $this->makeSubmittedClaim('IS');

        $response = $this->actingAs($hod)->get(route('hod.approvals.show', $otherDeptClaim));

        $response->assertForbidden();
    }

    public function test_the_detail_view_shows_the_verification_comparison_and_no_bank_details(): void
    {
        $hod = $this->makeHod('CS');
        $claim = $this->makeSubmittedClaim('CS');

        $response = $this->actingAs($hod)->get(route('hod.approvals.show', $claim));

        $response->assertOk();
        // The verification line is there; the "timetable scheduled" sentence is
        // not, because this claim has no timetable sessions to compare with.
        $response->assertSee('teaching hours', false);
        $response->assertDontSee('scheduled in this period', false);
        $response->assertDontSee('1234567890');
        $response->assertDontSee('National Bank of Malawi');
    }

    public function test_the_history_tab_is_empty_before_any_decision_is_made(): void
    {
        $hod = $this->makeHod('CS');
        $this->makeSubmittedClaim('CS');

        $response = $this->actingAs($hod)->get(route('hod.approvals.history'));

        $response->assertOk();
        $response->assertSee("haven't approved or rejected a claim yet", false);
    }
}
