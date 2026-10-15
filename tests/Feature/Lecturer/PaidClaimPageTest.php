<?php

namespace Tests\Feature\Lecturer;

use App\Enums\ApprovalDecision;
use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * What a lecturer sees once a claim is paid, and the paid date and payment
 * reference the HOD and Dean see where they already show the claim as paid.
 */
class PaidClaimPageTest extends TestCase
{
    use RefreshDatabase;

    protected User $lecturer;

    protected User $hod;

    protected User $dean;

    protected function setUp(): void
    {
        parent::setUp();

        Department::create(['id' => 1, 'code' => 'CS', 'name' => 'Computer Science', 'school_code' => 'SCI']);

        $this->lecturer = User::factory()->create(['role' => UserRole::Lecturer, 'department_code' => 'CS', 'qualification' => 'Bachelors']);
        $this->hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CS']);
        $this->dean = User::factory()->create(['role' => UserRole::Dean, 'school_code' => 'SCI']);
    }

    protected function paidClaim(?string $paymentReference = 'PV-2026-0142'): Claim
    {
        $claim = Claim::create([
            'lecturer_id' => $this->lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
            'period_label' => 'November 2026',
            'status' => 'draft',
        ]);

        Claim::whereKey($claim->id)->update([
            'status' => 'paid',
            'qualification_snapshot' => 'Bachelors',
            'rate_snapshot' => 8000,
            'total_hours' => 5,
            'total_amount' => 40000,
            'reference' => 'CLM-2026-11-0001',
            'submitted_at' => '2026-11-15 08:00:00',
            // 22:30 UTC on the 14th is 00:30 on the 15th in Blantyre.
            'paid_at' => '2026-11-14 22:30:00',
        ]);

        foreach ([[ApprovalStage::Hod, $this->hod, null], [ApprovalStage::Dean, $this->dean, null], [ApprovalStage::Finance, User::factory()->finance()->create(), $paymentReference]] as [$stage, $by, $ref]) {
            ClaimApproval::create([
                'claim_id' => $claim->id, 'approver_id' => $by->id, 'stage' => $stage,
                'decision' => ApprovalDecision::Approved, 'comment' => null,
                'decided_at' => '2026-11-14 22:30:00', 'payment_reference' => $ref,
            ]);
        }

        return $claim->fresh();
    }

    public function test_the_paid_page_shows_period_amount_references_and_the_paid_date(): void
    {
        $claim = $this->paidClaim();

        $this->actingAs($this->lecturer)->get(route('lecturer.claims.show', $claim))
            ->assertOk()
            ->assertSee('November 2026')
            ->assertSee('MWK 40,000.00')
            ->assertSee('CLM-2026-11-0001')
            ->assertSee('Payment reference')
            ->assertSee('PV-2026-0142')
            // Shown in Africa/Blantyre time, which is the next day.
            ->assertSee('15 Nov 2026')
            ->assertSee('Download PDF');
    }

    public function test_the_title_is_the_claim_reference(): void
    {
        $claim = $this->paidClaim();

        $this->actingAs($this->lecturer)->get(route('lecturer.claims.show', $claim))
            ->assertSee('<title>CLM-2026-11-0001 - ', false);
    }

    public function test_a_legacy_paid_claim_without_a_reference_hides_the_row(): void
    {
        $claim = $this->paidClaim(null);

        $this->actingAs($this->lecturer)->get(route('lecturer.claims.show', $claim))
            ->assertOk()
            ->assertSee('Paid on')
            ->assertDontSee('Payment reference')
            ->assertDontSee('PV-2026');
    }

    public function test_there_is_no_timeline_on_a_paid_claim(): void
    {
        $claim = $this->paidClaim();

        $this->actingAs($this->lecturer)->get(route('lecturer.claims.show', $claim))
            ->assertDontSee('Where your claim is')
            ->assertDontSee('Approved by');
    }

    public function test_another_lecturer_cannot_open_it(): void
    {
        $claim = $this->paidClaim();
        $other = User::factory()->create(['role' => UserRole::Lecturer, 'department_code' => 'CS']);

        $this->actingAs($other)->get(route('lecturer.claims.show', $claim))->assertForbidden();
    }

    public function test_the_hod_and_dean_history_show_the_paid_date_and_reference(): void
    {
        $this->paidClaim();

        $this->actingAs($this->hod)->get(route('hod.approvals.history'))
            ->assertOk()
            ->assertSee('Paid on 15 Nov 2026')
            ->assertSee('Payment ref PV-2026-0142');

        $this->actingAs($this->dean)->get(route('dean.approvals.history'))
            ->assertOk()
            ->assertSee('Paid on 15 Nov 2026')
            ->assertSee('Payment ref PV-2026-0142');
    }

    public function test_history_shows_no_paid_note_for_a_claim_that_is_not_paid(): void
    {
        $claim = $this->paidClaim();
        Claim::whereKey($claim->id)->update(['status' => 'dean_approved', 'paid_at' => null]);

        $this->actingAs($this->hod)->get(route('hod.approvals.history'))
            ->assertOk()
            ->assertDontSee('Paid on')
            ->assertDontSee('Payment ref');
    }

    public function test_the_payment_reference_is_found_even_when_another_stage_decided_later(): void
    {
        $claim = $this->paidClaim();
        // The HOD's row is the most recent decision on the claim.
        ClaimApproval::where('claim_id', $claim->id)->where('stage', ApprovalStage::Hod)->update(['decided_at' => '2026-11-20 08:00:00']);

        $this->assertSame('PV-2026-0142', $claim->fresh()->paymentReference());

        $this->actingAs($this->lecturer)->get(route('lecturer.claims.show', $claim))->assertSee('PV-2026-0142');
        $this->actingAs($this->hod)->get(route('hod.approvals.history'))->assertSee('Payment ref PV-2026-0142');
    }
}
