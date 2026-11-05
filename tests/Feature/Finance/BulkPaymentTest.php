<?php

namespace Tests\Feature\Finance;

use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Mail\ClaimPaidMail;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\ClaimView;
use App\Models\Department;
use App\Models\User;
use App\Services\ClaimBulkApprovalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Finance bulk "mark as paid": role gate, status gate, reference rule,
 * per-claim isolation, double-pay protection, audit rows, counts.
 */
class BulkPaymentTest extends TestCase
{
    use RefreshDatabase;

    private const VOUCHER = 'PV-2026-0200';

    protected User $finance;

    protected User $lecturer;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Department::create(['id' => 1, 'code' => 'CSIS', 'name' => 'CSIS', 'school_code' => 'SOST']);
        $this->lecturer = User::factory()->create(['role' => UserRole::Lecturer, 'department_code' => 'CSIS']);
        $this->finance = User::factory()->create(['role' => UserRole::Finance]);
    }

    /** A claim in $status with the approval rows that status implies. Viewed by Finance. */
    protected function makeClaim(string $status = 'dean_approved'): Claim
    {
        $claim = Claim::create([
            'lecturer_id' => $this->lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'period_label' => 'August 2026',
            'status' => $status,
            'total_hours' => 10,
            'total_amount' => 80000,
            'reference' => 'CLM-2026-08-'.random_int(100000, 999999),
            'submitted_at' => $status === 'draft' ? null : now(),
        ]);

        $row = fn (ApprovalStage $stage, bool $decided) => ClaimApproval::create([
            'claim_id' => $claim->id,
            'approver_id' => $decided ? User::factory()->create(['role' => UserRole::Hod])->id : null,
            'stage' => $stage,
            'decision' => $decided ? 'approved' : null,
            'decided_at' => $decided ? now()->subDay() : null,
        ]);

        match ($status) {
            'submitted' => $row(ApprovalStage::Hod, false),
            'hod_approved' => [$row(ApprovalStage::Hod, true), $row(ApprovalStage::Dean, false)],
            'dean_approved' => [$row(ApprovalStage::Hod, true), $row(ApprovalStage::Dean, true), $row(ApprovalStage::Finance, false)],
            'paid' => [$row(ApprovalStage::Hod, true), $row(ApprovalStage::Dean, true), ClaimApproval::create([
                'claim_id' => $claim->id, 'approver_id' => $this->finance->id, 'stage' => ApprovalStage::Finance,
                'decision' => 'approved', 'decided_at' => now(), 'payment_reference' => 'OLD-REF',
            ])],
            default => null,
        };

        if ($status === 'paid') {
            $claim->update(['paid_at' => now()]);
        }

        ClaimView::create(['claim_id' => $claim->id, 'user_id' => $this->finance->id, 'viewed_at' => now()]);

        return $claim;
    }

    protected function pay(array $ids, ?string $reference = self::VOUCHER)
    {
        return $this->actingAs($this->finance)->post(route('finance.approvals.bulkApprove'), array_filter([
            'claim_ids' => $ids,
            'payment_reference' => $reference,
        ], fn ($v) => $v !== null));
    }

    protected function financeRow(Claim $claim): ?ClaimApproval
    {
        return ClaimApproval::where('claim_id', $claim->id)->where('stage', ApprovalStage::Finance)->first();
    }

    // 1. Only Finance

    public function test_lecturer_hod_and_dean_get_403_on_finance_bulk_pay(): void
    {
        $claim = $this->makeClaim();

        foreach ([
            $this->lecturer,
            User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CSIS']),
            User::factory()->create(['role' => UserRole::Dean, 'school_code' => 'SOST']),
        ] as $user) {
            $this->actingAs($user)
                ->post(route('finance.approvals.bulkApprove'), ['claim_ids' => [$claim->id], 'payment_reference' => self::VOUCHER])
                ->assertForbidden();
        }

        $this->assertSame('dean_approved', $claim->fresh()->status->value);
    }

    // 2. Only Dean-approved claims are paid

    public function test_only_dean_approved_claims_are_paid_and_the_rest_are_reported_skipped(): void
    {
        $good = $this->makeClaim('dean_approved');
        $statuses = ['draft', 'submitted', 'hod_approved', 'rejected', 'paid'];
        $others = collect($statuses)->map(fn ($s) => $this->makeClaim($s));

        $this->pay(collect([$good])->merge($others)->pluck('id')->all());

        $result = session('bulk_approval_result');
        $this->assertSame(1, $result['succeeded']);
        $this->assertCount(5, $result['failed']);
        $this->assertSame('paid', $good->fresh()->status->value);

        foreach ($statuses as $i => $status) {
            $this->assertSame($status, $others[$i]->fresh()->status->value);
            $this->assertNotSame(self::VOUCHER, $this->financeRow($others[$i])?->payment_reference);
        }

        foreach ($result['failed'] as $failure) {
            $this->assertNotSame('', trim($failure['reason']));
        }
    }

    // 3. Reference rules

    public function test_a_blank_or_whitespace_reference_pays_nothing(): void
    {
        $claim = $this->makeClaim();

        $this->pay([$claim->id], '   ')->assertSessionHasErrors('payment_reference');
        $this->pay([$claim->id], null)->assertSessionHasErrors('payment_reference');

        $this->assertSame('dean_approved', $claim->fresh()->status->value);
        $this->assertNull($this->financeRow($claim)->payment_reference);
    }

    public function test_the_service_itself_refuses_an_empty_reference_per_claim(): void
    {
        $claim = $this->makeClaim();

        $result = app(ClaimBulkApprovalService::class)->approve($this->finance, ApprovalStage::Finance, [$claim->id], '  ');

        $this->assertSame(0, $result->succeeded->count());
        $this->assertSame(1, $result->failed->count());
        $this->assertSame('dean_approved', $claim->fresh()->status->value);
    }

    // 4. Per-claim isolation

    public function test_one_bad_claim_does_not_block_or_roll_back_the_others(): void
    {
        $a = $this->makeClaim();
        $broken = $this->makeClaim();
        $broken->approvals()->where('stage', ApprovalStage::Finance)->delete(); // no pending row to decide
        $c = $this->makeClaim();

        $this->pay([$a->id, $broken->id, $c->id]);

        $result = session('bulk_approval_result');
        $this->assertSame(2, $result['succeeded']);
        $this->assertSame([$broken->id], collect($result['failed'])->pluck('claim_id')->all());
        $this->assertSame('paid', $a->fresh()->status->value);
        $this->assertSame('paid', $c->fresh()->status->value);
        $this->assertSame('dean_approved', $broken->fresh()->status->value);
    }

    // 5. No double payment

    public function test_submitting_twice_pays_each_claim_once(): void
    {
        $claim = $this->makeClaim();

        $this->pay([$claim->id]);
        $this->assertSame(1, session('bulk_approval_result')['succeeded']);

        $this->pay([$claim->id], 'SECOND-REF');
        $second = session('bulk_approval_result');
        $this->assertSame(0, $second['succeeded']);
        $this->assertCount(1, $second['failed']);

        $this->assertSame(self::VOUCHER, $this->financeRow($claim)->payment_reference);
        $this->assertSame(1, ClaimApproval::where('claim_id', $claim->id)->where('stage', ApprovalStage::Finance)->count());
        Mail::assertSent(ClaimPaidMail::class, 1);
    }

    public function test_a_second_finance_user_cannot_pay_a_claim_the_first_already_paid(): void
    {
        $claim = $this->makeClaim();
        $other = User::factory()->create(['role' => UserRole::Finance]);
        ClaimView::create(['claim_id' => $claim->id, 'user_id' => $other->id, 'viewed_at' => now()]);

        $service = app(ClaimBulkApprovalService::class);
        $first = $service->approve($this->finance, ApprovalStage::Finance, [$claim->id], 'REF-A');
        $second = $service->approve($other, ApprovalStage::Finance, [$claim->id], 'REF-B');

        $this->assertSame(1, $first->succeeded->count());
        $this->assertSame(0, $second->succeeded->count());
        $this->assertSame('REF-A', $this->financeRow($claim)->payment_reference);
        $this->assertSame($this->finance->id, $this->financeRow($claim)->approver_id);
    }

    // 6. Approval row and email

    public function test_each_paid_claim_gets_its_approval_row_and_a_paid_email(): void
    {
        $a = $this->makeClaim();
        $b = $this->makeClaim();

        $this->pay([$a->id, $b->id]);

        foreach ([$a, $b] as $claim) {
            $row = $this->financeRow($claim);
            $this->assertSame('approved', $row->decision->value);
            $this->assertSame($this->finance->id, $row->approver_id);
            $this->assertNotNull($row->decided_at);
            $this->assertSame(self::VOUCHER, $row->payment_reference);
            $this->assertNotNull($claim->fresh()->paid_at);
        }

        Mail::assertSent(ClaimPaidMail::class, 2);
        Mail::assertSent(ClaimPaidMail::class, fn ($m) => $m->hasTo($this->lecturer->email));
    }

    public function test_a_mail_failure_does_not_undo_the_payment(): void
    {
        $claim = $this->makeClaim();
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp down'));

        $this->pay([$claim->id]);

        $this->assertSame(1, session('bulk_approval_result')['succeeded']);
        $this->assertSame('paid', $claim->fresh()->status->value);
        $this->assertSame(self::VOUCHER, $this->financeRow($claim)->payment_reference);
    }

    // 7. Zero and many

    public function test_selecting_no_claims_is_rejected_with_a_validation_error(): void
    {
        $this->pay([])->assertSessionHasErrors('claim_ids');
        $this->actingAs($this->finance)
            ->post(route('finance.approvals.bulkApprove'), ['payment_reference' => self::VOUCHER])
            ->assertSessionHasErrors('claim_ids');
    }

    public function test_more_than_one_page_of_claims_and_duplicate_ids_are_all_handled_once(): void
    {
        $claims = collect(range(1, 20))->map(fn () => $this->makeClaim());
        $ids = $claims->pluck('id')->all();

        $this->pay(array_merge($ids, [$ids[0], $ids[0]]));

        $this->assertSame(20, session('bulk_approval_result')['succeeded']);
        $this->assertSame(20, Claim::where('status', 'paid')->count());
        Mail::assertSent(ClaimPaidMail::class, 20);
    }

    // 8. Real counts in the message

    public function test_the_page_shows_the_real_paid_and_skipped_counts(): void
    {
        $ids = [$this->makeClaim()->id, $this->makeClaim()->id, $this->makeClaim('submitted')->id];

        $this->pay($ids);

        $page = $this->actingAs($this->finance)->get(route('finance.approvals'));
        $page->assertSee('2 claims marked as paid.');
        $page->assertSee('1 claim could not be marked as paid:');
    }
}
