<?php

namespace Tests\Feature\Finance;

use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Exceptions\ClaimDecisionNotAllowedException;
use App\Mail\ClaimPaidMail;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\ClaimView;
use App\Models\Department;
use App\Models\User;
use App\Services\ClaimDecisionService;
use App\Services\ClaimDocumentBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * The payment transaction ID or voucher number Finance attaches when
 * marking a claim as paid: required, stored on the Finance approval row,
 * shown on Finance's views, the PDF and the paid email.
 */
class PaymentReferenceTest extends TestCase
{
    use RefreshDatabase;

    private const VOUCHER = 'PV-2026-0142';

    protected User $lecturer;

    protected User $finance;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        Department::create(['id' => 1, 'code' => 'CSIS', 'name' => 'CSIS', 'school_code' => 'SOST']);

        $this->lecturer = User::factory()->create(['role' => UserRole::Lecturer, 'department_code' => 'CSIS']);
        $this->finance = User::factory()->create(['role' => UserRole::Finance]);
    }

    /**
     * A Dean-approved claim waiting on Finance. When $paidWith is given,
     * Finance has already marked it paid under that reference.
     */
    protected function makeClaim(?string $paidWith = null): Claim
    {
        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CSIS']);
        $dean = User::factory()->create(['role' => UserRole::Dean, 'school_code' => 'SOST']);

        $claim = Claim::create([
            'lecturer_id' => $this->lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'period_label' => 'August 2026',
            'status' => $paidWith ? 'paid' : 'dean_approved',
            'reference' => 'CLM-2026-08-'.random_int(1000, 9999),
            'submitted_at' => now(),
            'paid_at' => $paidWith ? now() : null,
        ]);

        foreach ([[ApprovalStage::Hod, $hod], [ApprovalStage::Dean, $dean]] as [$stage, $approver]) {
            ClaimApproval::create([
                'claim_id' => $claim->id,
                'approver_id' => $approver->id,
                'stage' => $stage,
                'decision' => 'approved',
                'decided_at' => now()->subDay(),
            ]);
        }

        ClaimApproval::create([
            'claim_id' => $claim->id,
            'approver_id' => $paidWith ? $this->finance->id : null,
            'stage' => ApprovalStage::Finance,
            'decision' => $paidWith ? 'approved' : null,
            'decided_at' => $paidWith ? now() : null,
            'payment_reference' => $paidWith,
        ]);

        return $claim;
    }

    protected function financeRow(Claim $claim): ClaimApproval
    {
        return ClaimApproval::where('claim_id', $claim->id)->where('stage', ApprovalStage::Finance)->first();
    }

    protected function markViewed(Claim $claim): void
    {
        ClaimView::create(['claim_id' => $claim->id, 'user_id' => $this->finance->id, 'viewed_at' => now()]);
    }

    // Marking as paid

    public function test_marking_as_paid_stores_the_payment_reference_on_the_finance_row(): void
    {
        $claim = $this->makeClaim();

        $this->actingAs($this->finance)->post(route('finance.approvals.approve', $claim), ['payment_reference' => self::VOUCHER]);

        $this->assertSame(self::VOUCHER, $this->financeRow($claim)->payment_reference);
    }

    public function test_surrounding_whitespace_is_trimmed_from_the_payment_reference(): void
    {
        $claim = $this->makeClaim();

        $this->actingAs($this->finance)->post(route('finance.approvals.approve', $claim), ['payment_reference' => '  '.self::VOUCHER.'  ']);

        $this->assertSame(self::VOUCHER, $this->financeRow($claim)->payment_reference);
    }

    public function test_marking_as_paid_without_a_payment_reference_is_refused(): void
    {
        $claim = $this->makeClaim();

        $response = $this->actingAs($this->finance)->post(route('finance.approvals.approve', $claim), ['comment' => 'Paid']);

        $response->assertSessionHasErrors(['payment_reference'], null, 'approve');
        $this->assertSame('dean_approved', $claim->fresh()->status->value);
    }

    public function test_a_blank_payment_reference_is_refused(): void
    {
        $claim = $this->makeClaim();

        $response = $this->actingAs($this->finance)->post(route('finance.approvals.approve', $claim), ['payment_reference' => '   ']);

        $response->assertSessionHasErrors(['payment_reference'], null, 'approve');
        $this->assertNull($this->financeRow($claim)->decision);
    }

    public function test_a_payment_reference_longer_than_100_characters_is_refused(): void
    {
        $claim = $this->makeClaim();

        $response = $this->actingAs($this->finance)->post(route('finance.approvals.approve', $claim), ['payment_reference' => str_repeat('A', 101)]);

        $response->assertSessionHasErrors(['payment_reference'], null, 'approve');
    }

    public function test_the_service_itself_refuses_to_mark_paid_without_a_payment_reference(): void
    {
        $claim = $this->makeClaim();

        try {
            app(ClaimDecisionService::class)->approve($claim, $this->finance, ApprovalStage::Finance, null);
            $this->fail('Expected the decision to be refused.');
        } catch (ClaimDecisionNotAllowedException) {
            $this->assertSame('dean_approved', $claim->fresh()->status->value);
            $this->assertNull($this->financeRow($claim)->decision);
        }
    }

    public function test_two_claims_can_share_one_voucher_number(): void
    {
        $first = $this->makeClaim();
        $second = $this->makeClaim();

        $this->actingAs($this->finance)->post(route('finance.approvals.approve', $first), ['payment_reference' => self::VOUCHER]);
        $this->actingAs($this->finance)->post(route('finance.approvals.approve', $second), ['payment_reference' => self::VOUCHER]);

        $this->assertSame(2, ClaimApproval::where('payment_reference', self::VOUCHER)->count());
    }

    public function test_a_finance_rejection_needs_and_stores_no_payment_reference(): void
    {
        $claim = $this->makeClaim();

        $this->actingAs($this->finance)->post(route('finance.approvals.reject', $claim), ['comment' => 'Bank details mismatch.']);

        $this->assertSame('rejected', $claim->fresh()->status->value);
        $this->assertNull($this->financeRow($claim)->payment_reference);
    }

    public function test_a_hod_decision_never_stores_a_payment_reference(): void
    {
        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CSIS']);
        $claim = Claim::create([
            'lecturer_id' => $this->lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'period_label' => 'August 2026',
            'status' => 'submitted',
            'reference' => 'CLM-2026-08-1234',
            'submitted_at' => now(),
        ]);
        ClaimApproval::create(['claim_id' => $claim->id, 'stage' => ApprovalStage::Hod]);

        $this->actingAs($hod)->post(route('hod.approvals.approve', $claim), ['payment_reference' => self::VOUCHER]);

        $this->assertNull(ClaimApproval::where('claim_id', $claim->id)->where('stage', ApprovalStage::Hod)->first()->payment_reference);
    }

    // Bulk marking as paid

    public function test_bulk_marking_as_paid_applies_one_reference_to_every_claim(): void
    {
        $first = $this->makeClaim();
        $second = $this->makeClaim();
        $this->markViewed($first);
        $this->markViewed($second);

        $this->actingAs($this->finance)->post(route('finance.approvals.bulkApprove'), [
            'claim_ids' => [$first->id, $second->id],
            'payment_reference' => self::VOUCHER,
        ]);

        $this->assertSame(self::VOUCHER, $this->financeRow($first)->payment_reference);
        $this->assertSame(self::VOUCHER, $this->financeRow($second)->payment_reference);
    }

    public function test_bulk_marking_as_paid_without_a_reference_pays_nothing(): void
    {
        $claim = $this->makeClaim();
        $this->markViewed($claim);

        $response = $this->actingAs($this->finance)->post(route('finance.approvals.bulkApprove'), ['claim_ids' => [$claim->id]]);

        $response->assertSessionHasErrors(['payment_reference']);
        $this->assertSame('dean_approved', $claim->fresh()->status->value);
    }

    public function test_the_finance_queue_asks_for_the_reference_in_the_bulk_dialog(): void
    {
        $claim = $this->makeClaim();
        $this->markViewed($claim);

        $response = $this->actingAs($this->finance)->get(route('finance.approvals'));

        $response->assertOk();
        $response->assertSee('Mark selected as paid');
        $response->assertSee('Payment transaction ID or voucher number');
    }

    // Where it is shown

    public function test_the_mark_as_paid_dialog_asks_for_the_reference(): void
    {
        $claim = $this->makeClaim();

        $response = $this->actingAs($this->finance)->get(route('finance.approvals.show', $claim));

        $response->assertOk();
        $response->assertSee('Payment transaction ID or voucher number');
    }

    public function test_the_finance_review_page_shows_the_reference_once_paid(): void
    {
        $claim = $this->makeClaim(paidWith: self::VOUCHER);

        $response = $this->actingAs($this->finance)->get(route('finance.approvals.show', $claim));

        $response->assertOk();
        $response->assertSee('Payment ref '.self::VOUCHER);
    }

    public function test_the_finance_history_shows_a_payment_ref_column_with_the_reference(): void
    {
        $this->makeClaim(paidWith: self::VOUCHER);

        $response = $this->actingAs($this->finance)->get(route('finance.approvals.history'));

        $response->assertOk();
        $response->assertSee('Payment ref');
        $response->assertSee(self::VOUCHER);
    }

    public function test_the_pdf_prints_the_payment_reference_in_the_finance_block(): void
    {
        $claim = $this->makeClaim(paidWith: self::VOUCHER);

        $html = view('documents.claim-form', ['data' => app(ClaimDocumentBuilder::class)->build($claim)])->render();

        $this->assertStringContainsString('Payment ref '.self::VOUCHER, $html);
    }

    public function test_the_pdf_prints_no_payment_ref_line_for_a_claim_paid_before_references_existed(): void
    {
        $claim = $this->makeClaim(paidWith: self::VOUCHER);
        $this->financeRow($claim)->update(['payment_reference' => null]);

        $html = view('documents.claim-form', ['data' => app(ClaimDocumentBuilder::class)->build($claim->fresh())])->render();

        $this->assertStringNotContainsString('Payment ref', $html);
    }

    public function test_the_paid_email_includes_the_payment_reference(): void
    {
        $claim = $this->makeClaim(paidWith: self::VOUCHER);

        $html = (new ClaimPaidMail($claim))->render();

        $this->assertStringContainsString(self::VOUCHER, $html);
    }

    public function test_the_lecturers_paid_page_shows_the_payment_reference_and_the_pdf_download(): void
    {
        $claim = $this->makeClaim(paidWith: self::VOUCHER);

        $response = $this->actingAs($this->lecturer)->get(route('lecturer.claims.show', $claim));

        $response->assertOk();
        $response->assertSee('Download PDF', false);
        $response->assertSee('Payment reference');
        $response->assertSee(self::VOUCHER);
        $response->assertDontSee('Back to dashboard');
    }
}
