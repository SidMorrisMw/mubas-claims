<?php

namespace Tests\Feature;

use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Exceptions\ApprovalReferenceGenerationException;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\Department;
use App\Models\User;
use App\Services\ApprovalReferenceGenerator;
use App\Services\ClaimDocumentBuilder;
use App\Services\ClaimDecisionService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Approval references (APR-YYYY-MM-NNNN) for HOD and Dean decisions: how
 * they are generated, where they are shown, who sees them, and how the
 * migration backfills them for decisions made before they existed.
 * HOD-specific generation and the HOD collision retry already live in
 * Hod\ClaimDecisionTest, signature self-view rules in SignatureAccessTest.
 */
class ApprovalReferenceTest extends TestCase
{
    use RefreshDatabase;

    private const REFERENCE_FORMAT = '/^APR-\d{4}-\d{2}-\d{4}$/';

    /** Decided approvals per claim status, in chain order: HOD, Dean, Finance. */
    private const DECIDED_STAGES_BY_STATUS = [
        'submitted' => 0,
        'hod_approved' => 1,
        'dean_approved' => 2,
        'paid' => 3,
    ];

    protected User $lecturer;

    protected User $hod;

    protected User $dean;

    protected User $finance;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        Department::create(['id' => 1, 'code' => 'CSIS', 'name' => 'CSIS', 'school_code' => 'SOST']);

        $this->lecturer = User::factory()->create(['role' => UserRole::Lecturer, 'department_code' => 'CSIS']);
        $this->hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CSIS']);
        $this->dean = User::factory()->create(['role' => UserRole::Dean, 'school_code' => 'SOST']);
        $this->finance = User::factory()->create(['role' => UserRole::Finance]);
    }

    /**
     * A claim sitting at the given status, with the approval rows that
     * status implies: decided rows for every stage already passed and a
     * pending row for the stage it is waiting on. Decided HOD and Dean
     * rows carry no reference unless $withReferences is set, which is
     * exactly what a row created before references existed looks like.
     */
    protected function makeClaim(string $status, bool $withReferences = false, ?CarbonInterface $decidedAt = null): Claim
    {
        $decidedAt ??= now();

        $claim = Claim::create([
            'lecturer_id' => $this->lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'period_label' => 'August 2026',
            'status' => $status,
            'reference' => 'CLM-2026-08-'.random_int(1000, 9999),
            'submitted_at' => $decidedAt,
            'paid_at' => $status === 'paid' ? $decidedAt : null,
        ]);

        $approvers = [
            [ApprovalStage::Hod, $this->hod, 'APR-2026-10-0001'],
            [ApprovalStage::Dean, $this->dean, 'APR-2026-10-0002'],
            [ApprovalStage::Finance, $this->finance, null],
        ];
        $decidedCount = self::DECIDED_STAGES_BY_STATUS[$status];

        foreach ($approvers as $index => [$stage, $approver, $reference]) {
            if ($index > $decidedCount) {
                break;
            }

            $isDecided = $index < $decidedCount;

            ClaimApproval::create([
                'claim_id' => $claim->id,
                'approver_id' => $isDecided ? $approver->id : null,
                'stage' => $stage,
                'decision' => $isDecided ? 'approved' : null,
                'decided_at' => $isDecided ? $decidedAt->copy()->addHours($index) : null,
                'reference' => $isDecided && $withReferences ? $reference : null,
            ]);
        }

        return $claim;
    }

    protected function referenceFor(Claim $claim, ApprovalStage $stage): ?string
    {
        return ClaimApproval::where('claim_id', $claim->id)->where('stage', $stage)->first()->reference;
    }

    protected function uploadSignatureFor(User $user): void
    {
        Storage::fake('local');

        $this->actingAs($user)->patch(route('profile.signature.update'), [
            'signature' => UploadedFile::fake()->image('sig.png', 200, 80),
        ]);
    }

    protected function viewerRoute(string $viewer, Claim $claim): string
    {
        return route("{$viewer}.approvals.show", $claim);
    }

    // 1. Reference generation

    public function test_a_dean_approval_generates_and_persists_a_reference(): void
    {
        $claim = $this->makeClaim('hod_approved');

        $this->actingAs($this->dean)->post(route('dean.approvals.approve', $claim), ['comment' => 'Fine']);

        $this->assertMatchesRegularExpression(self::REFERENCE_FORMAT, $this->referenceFor($claim, ApprovalStage::Dean));
    }

    public function test_a_dean_rejection_generates_and_persists_a_reference(): void
    {
        $claim = $this->makeClaim('hod_approved');

        $this->actingAs($this->dean)->post(route('dean.approvals.reject', $claim), ['comment' => 'Fix the dates.']);

        $this->assertMatchesRegularExpression(self::REFERENCE_FORMAT, $this->referenceFor($claim, ApprovalStage::Dean));
    }

    public function test_a_finance_approval_does_not_generate_a_reference(): void
    {
        $claim = $this->makeClaim('dean_approved');

        $this->actingAs($this->finance)->post(route('finance.approvals.approve', $claim), ['payment_reference' => 'PV-2026-0142']);

        $this->assertNull($this->referenceFor($claim, ApprovalStage::Finance));
    }

    public function test_a_finance_rejection_does_not_generate_a_reference(): void
    {
        $claim = $this->makeClaim('dean_approved');

        $this->actingAs($this->finance)->post(route('finance.approvals.reject', $claim), ['comment' => 'Bank details mismatch.']);

        $this->assertNull($this->referenceFor($claim, ApprovalStage::Finance));
    }

    public function test_a_finance_decision_leaves_the_earlier_references_untouched(): void
    {
        $claim = $this->makeClaim('dean_approved', withReferences: true);

        $this->actingAs($this->finance)->post(route('finance.approvals.approve', $claim), ['payment_reference' => 'PV-2026-0142']);

        $this->assertSame('APR-2026-10-0001', $this->referenceFor($claim, ApprovalStage::Hod));
        $this->assertSame('APR-2026-10-0002', $this->referenceFor($claim, ApprovalStage::Dean));
    }

    public function test_hod_and_dean_decisions_on_one_claim_get_different_references(): void
    {
        $claim = $this->makeClaim('submitted');

        $this->actingAs($this->hod)->post(route('hod.approvals.approve', $claim), ['comment' => 'Fine']);
        $this->actingAs($this->dean)->post(route('dean.approvals.approve', $claim), ['comment' => 'Fine']);

        $this->assertNotSame(
            $this->referenceFor($claim, ApprovalStage::Hod),
            $this->referenceFor($claim, ApprovalStage::Dean),
        );
    }

    public function test_decisions_on_different_claims_get_different_references(): void
    {
        $firstClaim = $this->makeClaim('submitted');
        $secondClaim = $this->makeClaim('submitted');

        $this->actingAs($this->hod)->post(route('hod.approvals.approve', $firstClaim), ['comment' => 'Fine']);
        $this->actingAs($this->hod)->post(route('hod.approvals.approve', $secondClaim), ['comment' => 'Fine']);

        $this->assertNotSame(
            $this->referenceFor($firstClaim, ApprovalStage::Hod),
            $this->referenceFor($secondClaim, ApprovalStage::Hod),
        );
    }

    public function test_a_dean_approval_retries_on_a_collision_instead_of_failing(): void
    {
        $takenClaim = $this->makeClaim('dean_approved', withReferences: true);
        $takenReference = $this->referenceFor($takenClaim, ApprovalStage::Dean);

        $this->mock(ApprovalReferenceGenerator::class, function ($mock) use ($takenReference) {
            $mock->shouldReceive('generate')->andReturn($takenReference, $takenReference, 'APR-2026-10-9999');
        });

        $claim = $this->makeClaim('hod_approved');
        $this->actingAs($this->dean)->post(route('dean.approvals.approve', $claim), ['comment' => 'Fine']);

        $this->assertSame('APR-2026-10-9999', $this->referenceFor($claim, ApprovalStage::Dean));
    }

    public function test_running_out_of_retries_throws_and_leaves_the_claim_undecided(): void
    {
        $takenClaim = $this->makeClaim('dean_approved', withReferences: true);
        $takenReference = $this->referenceFor($takenClaim, ApprovalStage::Dean);

        $this->mock(ApprovalReferenceGenerator::class, function ($mock) use ($takenReference) {
            $mock->shouldReceive('generate')->andReturn($takenReference);
        });

        $claim = $this->makeClaim('hod_approved');

        $this->expectException(ApprovalReferenceGenerationException::class);

        try {
            app(ClaimDecisionService::class)->approve($claim, $this->dean, ApprovalStage::Dean, 'Fine');
        } finally {
            $this->assertSame('hod_approved', $claim->fresh()->status->value);
            $this->assertNull(ClaimApproval::where('claim_id', $claim->id)->where('stage', 'dean')->first()->decision);
        }
    }

    public function test_the_generator_starts_each_month_at_sequence_one(): void
    {
        $reference = app(ApprovalReferenceGenerator::class)->generate(Carbon::create(2026, 11, 5));

        $this->assertSame('APR-2026-11-0001', $reference);
    }

    public function test_the_generator_continues_after_the_existing_references_of_that_month(): void
    {
        $this->makeClaim('dean_approved', withReferences: true);

        $reference = app(ApprovalReferenceGenerator::class)->generate(Carbon::create(2026, 10, 5));

        $this->assertSame('APR-2026-10-0003', $reference);
    }

    public function test_the_generator_ignores_references_from_other_months(): void
    {
        $this->makeClaim('dean_approved', withReferences: true);

        $reference = app(ApprovalReferenceGenerator::class)->generate(Carbon::create(2026, 12, 5));

        $this->assertSame('APR-2026-12-0001', $reference);
    }

    public function test_the_generator_skips_ahead_by_the_retry_offset(): void
    {
        $reference = app(ApprovalReferenceGenerator::class)->generate(Carbon::create(2026, 11, 5), offset: 4);

        $this->assertSame('APR-2026-11-0005', $reference);
    }

    // 2. Signature visibility on the lecturer's own claim

    public function test_a_lecturer_sees_the_text_block_but_no_signature_image_on_their_own_claim(): void
    {
        $this->uploadSignatureFor($this->hod);
        $claim = $this->makeClaim('dean_approved', withReferences: true);

        $response = $this->actingAs($this->lecturer)->get(route('lecturer.claims.show', $claim));

        $response->assertOk();
        $response->assertSee('Approved by '.$this->hod->name);
        $response->assertDontSee(route('signatures.show', $this->hod), false);
    }

    // 3. Approval ref display

    /**
     * Each reviewer paired with a reference their review page shows: the
     * HOD page only carries the HOD's own decision, the others carry more.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function approverViewers(): array
    {
        return [
            'hod' => ['hod', 'APR-2026-10-0001'],
            'dean' => ['dean', 'APR-2026-10-0002'],
            'finance' => ['finance', 'APR-2026-10-0002'],
        ];
    }

    #[DataProvider('approverViewers')]
    public function test_approval_refs_render_for_hod_dean_and_finance_viewers(string $viewer, string $expectedReference): void
    {
        $claim = $this->makeClaim('dean_approved', withReferences: true);

        $response = $this->actingAs($this->{$viewer})->get($this->viewerRoute($viewer, $claim));

        $response->assertOk();
        $response->assertSee('Approval ref '.$expectedReference);
    }

    public function test_approval_refs_do_not_render_for_a_lecturer_viewer(): void
    {
        $claim = $this->makeClaim('dean_approved', withReferences: true);

        $response = $this->actingAs($this->lecturer)->get(route('lecturer.claims.show', $claim));

        $response->assertOk();
        $response->assertDontSee('Approval ref');
        $response->assertDontSee('APR-2026-10-0001');
    }

    public function test_the_hod_history_shows_an_approval_ref_column_with_the_hods_reference(): void
    {
        $this->makeClaim('dean_approved', withReferences: true);

        $response = $this->actingAs($this->hod)->get(route('hod.approvals.history'));

        $response->assertOk();
        $response->assertSee('Approval ref');
        $response->assertSee('APR-2026-10-0001');
    }

    public function test_the_hod_history_does_not_show_the_deans_reference(): void
    {
        $this->makeClaim('dean_approved', withReferences: true);

        $response = $this->actingAs($this->hod)->get(route('hod.approvals.history'));

        $response->assertDontSee('APR-2026-10-0002');
    }

    public function test_the_dean_history_shows_an_approval_ref_column_with_the_deans_reference(): void
    {
        $this->makeClaim('dean_approved', withReferences: true);

        $response = $this->actingAs($this->dean)->get(route('dean.approvals.history'));

        $response->assertOk();
        $response->assertSee('Approval ref');
        $response->assertSee('APR-2026-10-0002');
    }

    public function test_the_dean_history_does_not_show_the_hods_reference(): void
    {
        $this->makeClaim('dean_approved', withReferences: true);

        $response = $this->actingAs($this->dean)->get(route('dean.approvals.history'));

        $response->assertDontSee('APR-2026-10-0001');
    }

    public function test_the_finance_history_has_no_approval_ref_column(): void
    {
        $claim = $this->makeClaim('paid', withReferences: true);

        $response = $this->actingAs($this->finance)->get(route('finance.approvals.history'));

        $response->assertOk();
        $response->assertSee($claim->reference);
        $response->assertDontSee('Approval ref');
    }

    // PDF claim form

    protected function renderPdfHtml(Claim $claim): string
    {
        return view('documents.claim-form', ['data' => app(ClaimDocumentBuilder::class)->build($claim)])->render();
    }

    public function test_the_pdf_prints_the_hod_and_dean_approval_refs(): void
    {
        $claim = $this->makeClaim('dean_approved', withReferences: true);

        $html = $this->renderPdfHtml($claim);

        $this->assertStringContainsString('Approval ref APR-2026-10-0001', $html);
        $this->assertStringContainsString('Approval ref APR-2026-10-0002', $html);
    }

    public function test_the_pdf_prints_no_approval_ref_line_for_a_pre_reference_decision(): void
    {
        $claim = $this->makeClaim('dean_approved');

        $html = $this->renderPdfHtml($claim);

        $this->assertStringNotContainsString('Approval ref', $html);
    }

    public function test_the_pdf_prints_no_approval_ref_for_the_finance_block(): void
    {
        $claim = $this->makeClaim('paid', withReferences: true);

        $html = $this->renderPdfHtml($claim);

        $this->assertSame(2, substr_count($html, 'Approval ref'));
    }

    // 4. Migration backfill

    /**
     * Rolls the migration back and forward again over rows that were
     * decided without a reference, which is the state every existing
     * deployment is in when the migration first runs.
     */
    protected function rerunReferenceMigration(): void
    {
        $migration = require database_path('migrations/2026_10_03_090000_add_reference_to_claim_approvals_table.php');

        $migration->down();
        $migration->up();
    }

    public function test_the_backfill_gives_existing_hod_and_dean_decisions_a_formatted_reference(): void
    {
        $claim = $this->makeClaim('paid');

        $this->rerunReferenceMigration();

        $this->assertMatchesRegularExpression(self::REFERENCE_FORMAT, $this->referenceFor($claim, ApprovalStage::Hod));
        $this->assertMatchesRegularExpression(self::REFERENCE_FORMAT, $this->referenceFor($claim, ApprovalStage::Dean));
    }

    public function test_the_backfill_leaves_an_existing_finance_decision_without_a_reference(): void
    {
        $claim = $this->makeClaim('paid');

        $this->rerunReferenceMigration();

        $this->assertNull($this->referenceFor($claim, ApprovalStage::Finance));
    }

    public function test_the_backfill_leaves_a_pending_approval_without_a_reference(): void
    {
        $claim = $this->makeClaim('hod_approved');

        $this->rerunReferenceMigration();

        $this->assertNull($this->referenceFor($claim, ApprovalStage::Dean));
    }

    public function test_the_backfill_gives_every_decision_a_distinct_reference(): void
    {
        $this->makeClaim('paid', decidedAt: Carbon::create(2026, 9, 10, 9));
        $this->makeClaim('paid', decidedAt: Carbon::create(2026, 9, 20, 9));

        $this->rerunReferenceMigration();

        $references = ClaimApproval::whereNotNull('reference')->pluck('reference');
        $this->assertCount(4, $references);
        $this->assertSame($references->count(), $references->unique()->count());
    }

    public function test_the_backfill_numbers_decisions_in_the_order_they_were_made(): void
    {
        $later = $this->makeClaim('hod_approved', decidedAt: Carbon::create(2026, 9, 20, 9));
        $earlier = $this->makeClaim('hod_approved', decidedAt: Carbon::create(2026, 9, 10, 9));

        $this->rerunReferenceMigration();

        $this->assertSame('APR-2026-09-0001', $this->referenceFor($earlier, ApprovalStage::Hod));
        $this->assertSame('APR-2026-09-0002', $this->referenceFor($later, ApprovalStage::Hod));
    }

    public function test_the_backfill_restarts_the_sequence_for_each_month(): void
    {
        $september = $this->makeClaim('hod_approved', decidedAt: Carbon::create(2026, 9, 10, 9));
        $october = $this->makeClaim('hod_approved', decidedAt: Carbon::create(2026, 10, 2, 9));

        $this->rerunReferenceMigration();

        $this->assertSame('APR-2026-09-0001', $this->referenceFor($september, ApprovalStage::Hod));
        $this->assertSame('APR-2026-10-0001', $this->referenceFor($october, ApprovalStage::Hod));
    }
}
