<?php

namespace Tests\Feature\Hod;

use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Mail\ClaimApprovedByHodMail;
use App\Mail\ClaimRejectedMail;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\Department;
use App\Models\School;
use App\Models\User;
use App\Services\ApprovalReferenceGenerator;
use App\Services\ClaimDecisionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use Throwable;

class ClaimDecisionTest extends TestCase
{
    use RefreshDatabase;

    protected function makeHod(string $departmentCode): User
    {
        return User::factory()->create([
            'role' => UserRole::Hod,
            'department_code' => $departmentCode,
        ]);
    }

    protected function makeSubmittedClaim(string $departmentCode): Claim
    {
        $lecturer = User::factory()->create([
            'role' => UserRole::Lecturer,
            'department_code' => $departmentCode,
            'qualification' => 'Bachelors',
        ]);

        $claim = Claim::create([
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
        ]);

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

    public function test_approving_moves_status_fills_the_hod_row_and_creates_the_dean_pending_row(): void
    {
        Mail::fake();
        $hod = $this->makeHod('CS');
        $claim = $this->makeSubmittedClaim('CS');

        $response = $this->actingAs($hod)->post(route('hod.approvals.approve', $claim), ['comment' => 'Looks good']);

        $response->assertRedirect(route('hod.approvals'));

        $claim->refresh();
        $this->assertSame('hod_approved', $claim->status->value);

        $hodApproval = ClaimApproval::where('claim_id', $claim->id)->where('stage', 'hod')->first();
        $this->assertSame('approved', $hodApproval->decision->value);
        $this->assertSame($hod->id, $hodApproval->approver_id);
        $this->assertNotNull($hodApproval->decided_at);
        $this->assertSame('Looks good', $hodApproval->comment);

        $deanApproval = ClaimApproval::where('claim_id', $claim->id)->where('stage', 'dean')->first();
        $this->assertNotNull($deanApproval);
        $this->assertNull($deanApproval->decision);
        $this->assertNull($deanApproval->approver_id);
    }

    public function test_approving_emails_a_mapped_dean_user_account_first(): void
    {
        Mail::fake();
        $hod = $this->makeHod('CS');
        $claim = $this->makeSubmittedClaim('CS');

        Department::create(['id' => 1, 'code' => 'CS', 'name' => 'Computer Science', 'school_code' => 'SOST']);
        School::create(['id' => 1, 'code' => 'SOST', 'name' => 'School of Science and Technology', 'email' => 'sost-office@mubas.ac.mw']);
        $dean = User::factory()->create(['role' => UserRole::Dean, 'school_code' => 'SOST']);

        $this->actingAs($hod)->post(route('hod.approvals.approve', $claim));

        Mail::assertSent(ClaimApprovedByHodMail::class, fn ($mail) => $mail->hasTo($dean->email));
    }

    public function test_approving_falls_back_to_the_schools_contact_email_when_no_dean_account_is_mapped(): void
    {
        Mail::fake();
        $hod = $this->makeHod('CS');
        $claim = $this->makeSubmittedClaim('CS');

        Department::create(['id' => 1, 'code' => 'CS', 'name' => 'Computer Science', 'school_code' => 'SOST']);
        School::create(['id' => 1, 'code' => 'SOST', 'name' => 'School of Science and Technology', 'email' => 'sost-office@mubas.ac.mw']);

        $this->actingAs($hod)->post(route('hod.approvals.approve', $claim));

        Mail::assertSent(ClaimApprovedByHodMail::class, fn ($mail) => $mail->hasTo('sost-office@mubas.ac.mw'));
    }

    public function test_approving_with_no_mapped_dean_still_succeeds_and_logs_a_warning(): void
    {
        Mail::fake();
        Log::spy();

        $hod = $this->makeHod('CS');
        $claim = $this->makeSubmittedClaim('CS');
        // No Department row for 'CS' at all — school_code can't resolve.

        $response = $this->actingAs($hod)->post(route('hod.approvals.approve', $claim));

        $response->assertRedirect(route('hod.approvals'));
        $claim->refresh();
        $this->assertSame('hod_approved', $claim->status->value);

        Mail::assertNotSent(ClaimApprovedByHodMail::class);
        Log::shouldHaveReceived('warning')->atLeast()->once();
    }

    public function test_rejecting_without_a_comment_is_blocked(): void
    {
        $hod = $this->makeHod('CS');
        $claim = $this->makeSubmittedClaim('CS');

        $response = $this->actingAs($hod)->post(route('hod.approvals.reject', $claim), ['comment' => '']);

        $response->assertSessionHasErrors(['comment'], null, 'reject');

        $claim->refresh();
        $this->assertSame('submitted', $claim->status->value);
    }

    public function test_rejecting_moves_status_fills_the_row_and_emails_the_lecturer(): void
    {
        Mail::fake();
        $hod = $this->makeHod('CS');
        $claim = $this->makeSubmittedClaim('CS');

        $response = $this->actingAs($hod)->post(route('hod.approvals.reject', $claim), [
            'comment' => 'Please double-check the dates in week 2.',
        ]);

        $response->assertRedirect(route('hod.approvals'));

        $claim->refresh();
        $this->assertSame('rejected', $claim->status->value);

        $approval = ClaimApproval::where('claim_id', $claim->id)->where('stage', 'hod')->first();
        $this->assertSame('rejected', $approval->decision->value);
        $this->assertSame($hod->id, $approval->approver_id);
        $this->assertSame('Please double-check the dates in week 2.', $approval->comment);

        Mail::assertSent(ClaimRejectedMail::class, fn ($mail) => $mail->hasTo($claim->lecturer->email));
    }

    public function test_approving_generates_and_persists_a_unique_approval_reference(): void
    {
        $hod = $this->makeHod('CS');
        $claim = $this->makeSubmittedClaim('CS');

        $this->actingAs($hod)->post(route('hod.approvals.approve', $claim), ['comment' => 'Looks good']);

        $hodApproval = ClaimApproval::where('claim_id', $claim->id)->where('stage', 'hod')->first();
        $this->assertMatchesRegularExpression('/^APR-\d{4}-\d{2}-\d{4}$/', $hodApproval->reference);
    }

    public function test_rejecting_generates_and_persists_a_unique_approval_reference(): void
    {
        $hod = $this->makeHod('CS');
        $claim = $this->makeSubmittedClaim('CS');

        $this->actingAs($hod)->post(route('hod.approvals.reject', $claim), ['comment' => 'Please fix the dates.']);

        $hodApproval = ClaimApproval::where('claim_id', $claim->id)->where('stage', 'hod')->first();
        $this->assertMatchesRegularExpression('/^APR-\d{4}-\d{2}-\d{4}$/', $hodApproval->reference);
    }

    /**
     * Mirrors ClaimSubmissionTest's concurrent-submission test for
     * ClaimReferenceGenerator: forces the generator to hand back a
     * reference that is already taken, twice, simulating a genuine race,
     * then a fresh one, and confirms the retry succeeds instead of the
     * approval failing.
     */
    public function test_approval_reference_retries_on_a_collision_instead_of_failing(): void
    {
        $hod = $this->makeHod('CS');
        $firstClaim = $this->makeSubmittedClaim('CS');

        // Through the service, not HTTP: the router caches the controller (and
        // its injected generator) per route, so a mock bound after a first
        // request would be ignored by the second one.
        app(ClaimDecisionService::class)->approve($firstClaim, $hod, ApprovalStage::Hod, 'First');
        $takenReference = ClaimApproval::where('claim_id', $firstClaim->id)->where('stage', 'hod')->first()->reference;

        $this->mock(ApprovalReferenceGenerator::class, function ($mock) use ($takenReference) {
            $mock->shouldReceive('generate')->andReturn($takenReference, $takenReference, 'APR-2026-99-9999');
        });

        $secondClaim = $this->makeSubmittedClaim('CS');
        $this->actingAs($hod)->post(route('hod.approvals.approve', $secondClaim), ['comment' => 'Second']);

        $secondReference = ClaimApproval::where('claim_id', $secondClaim->id)->where('stage', 'hod')->first()->reference;
        $this->assertSame('APR-2026-99-9999', $secondReference);
        $this->assertSame(1, ClaimApproval::where('reference', $takenReference)->count());
    }

    public function test_uploading_a_signature_stores_it_and_replacing_it_removes_the_old_file(): void
    {
        Storage::fake('local');
        $hod = $this->makeHod('CS');

        $first = UploadedFile::fake()->image('sig1.png', 200, 80);
        $this->actingAs($hod)->patch(route('profile.signature.update'), ['signature' => $first])
            ->assertRedirect(route('profile.edit'));

        $hod->refresh();
        $firstPath = $hod->signature_path;
        Storage::disk('local')->assertExists($firstPath);

        $second = UploadedFile::fake()->image('sig2.jpg', 200, 80);
        $this->actingAs($hod)->patch(route('profile.signature.update'), ['signature' => $second])
            ->assertRedirect(route('profile.edit'));

        $hod->refresh();
        Storage::disk('local')->assertExists($hod->signature_path);
        Storage::disk('local')->assertMissing($firstPath);
        $this->assertNotSame($firstPath, $hod->signature_path);
    }

    public function test_the_approve_confirmation_previews_the_signature_block(): void
    {
        $hod = $this->makeHod('CS');
        $claim = $this->makeSubmittedClaim('CS');

        $response = $this->actingAs($hod)->get(route('hod.approvals.show', $claim));

        $response->assertOk();
        $response->assertSee('Approve this claim?', false);
        // Not escape=false: the HOD's factory-generated name can contain
        // an apostrophe, which Blade HTML-escapes on render — matching
        // raw would flake depending on what Faker happened to generate.
        $response->assertSee('Approved by '.$hod->name);
    }

    public function test_the_hod_sees_the_approval_reference_on_a_decided_claim(): void
    {
        $hod = $this->makeHod('CS');
        $claim = $this->makeSubmittedClaim('CS');

        $this->actingAs($hod)->post(route('hod.approvals.approve', $claim), ['comment' => 'Looks good']);

        $response = $this->actingAs($hod)->get(route('hod.approvals.show', $claim));

        $reference = ClaimApproval::where('claim_id', $claim->id)->where('stage', 'hod')->first()->reference;
        $response->assertOk();
        $response->assertSee('Approval ref '.$reference);
    }

    public function test_a_lecturer_cannot_approve_a_claim(): void
    {
        $lecturer = User::factory()->create(['role' => UserRole::Lecturer]);
        $claim = $this->makeSubmittedClaim('CS');

        $response = $this->actingAs($lecturer)->post(route('hod.approvals.approve', $claim), ['comment' => 'ok']);

        $response->assertForbidden();
        $this->assertSame('submitted', $claim->fresh()->status->value);
    }

    public function test_a_lecturer_cannot_reject_a_claim(): void
    {
        $lecturer = User::factory()->create(['role' => UserRole::Lecturer]);
        $claim = $this->makeSubmittedClaim('CS');

        $response = $this->actingAs($lecturer)->post(route('hod.approvals.reject', $claim), ['comment' => 'No.']);

        $response->assertForbidden();
        $this->assertSame('submitted', $claim->fresh()->status->value);
    }

    /**
     * Defense in depth: ClaimDecisionService re-checks authorization
     * itself, independent of the controller's Gate::authorize() call —
     * this proves that re-check actually does something on its own,
     * calling the service directly rather than through the (already
     * guarded) HTTP route.
     */
    public function test_a_hod_cannot_decide_a_claim_outside_their_department_even_via_the_service_directly(): void
    {
        $hodElsewhere = $this->makeHod('IS');
        $claim = $this->makeSubmittedClaim('CS');

        $service = app(ClaimDecisionService::class);

        $this->expectException(AuthorizationException::class);

        $service->approve($claim, $hodElsewhere, ApprovalStage::Hod, null);
    }

    public function test_a_failure_mid_transaction_leaves_the_claim_untouched(): void
    {
        $hod = $this->makeHod('CS');
        $claim = $this->makeSubmittedClaim('CS');

        // Simulates a write-time failure after authorization has already
        // passed: the approver's own row is gone, so the pending row's
        // approver_id foreign key can never be satisfied.
        $hod->delete();

        $service = app(ClaimDecisionService::class);

        $thrown = null;

        try {
            $service->approve($claim, $hod, ApprovalStage::Hod, 'Looks good');
        } catch (Throwable $e) {
            $thrown = $e;
        }

        $this->assertNotNull($thrown, 'Expected the approval write to fail.');

        $claim->refresh();
        $this->assertSame('submitted', $claim->status->value);

        $pending = ClaimApproval::where('claim_id', $claim->id)->where('stage', 'hod')->first();
        $this->assertNull($pending->decision);
        $this->assertNull($pending->approver_id);
        $this->assertNull($pending->decided_at);

        $this->assertSame(0, ClaimApproval::where('claim_id', $claim->id)->where('stage', 'dean')->count());
    }
}
