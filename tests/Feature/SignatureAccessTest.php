<?php

namespace Tests\Feature;

use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SignatureAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function uploadSignatureFor(User $user): void
    {
        $this->actingAs($user)->patch(route('profile.signature.update'), [
            'signature' => UploadedFile::fake()->image('sig.png', 200, 80),
        ]);
    }

    protected function makeClaimDecidedBy(User $hod, string $decision = 'rejected'): Claim
    {
        $lecturer = User::factory()->create(['role' => UserRole::Lecturer, 'department_code' => $hod->department_code]);

        $claim = Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'period_label' => 'August 2026',
            'status' => $decision === 'rejected' ? 'rejected' : 'hod_approved',
            'reference' => 'CLM-2026-08-0001',
            'submitted_at' => now(),
        ]);

        ClaimApproval::create([
            'claim_id' => $claim->id,
            'approver_id' => $hod->id,
            'stage' => ApprovalStage::Hod,
            'decision' => $decision,
            'comment' => $decision === 'rejected' ? 'Fix it.' : null,
            'decided_at' => now(),
        ]);

        return $claim;
    }

    public function test_a_user_can_fetch_their_own_signature(): void
    {
        Storage::fake('local');
        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CS']);
        $this->uploadSignatureFor($hod);

        $response = $this->actingAs($hod)->get(route('signatures.show', $hod));

        $response->assertOk();
    }

    public function test_an_unrelated_user_cannot_fetch_another_users_signature(): void
    {
        Storage::fake('local');
        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CS']);
        $this->uploadSignatureFor($hod);

        $stranger = User::factory()->create(['role' => UserRole::Lecturer, 'department_code' => 'IS']);

        $response = $this->actingAs($stranger)->get(route('signatures.show', $hod));

        $response->assertForbidden();
    }

    /**
     * A lecturer used to be able to fetch the signature of whoever decided
     * their own claim. That grant was removed deliberately, signatures are
     * not shown on the lecturer's own claim view, see Task 1 discussion.
     */
    public function test_a_lecturer_cannot_fetch_the_signature_of_a_hod_who_decided_their_claim(): void
    {
        Storage::fake('local');
        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CS']);
        $this->uploadSignatureFor($hod);

        $claim = $this->makeClaimDecidedBy($hod);

        $response = $this->actingAs($claim->lecturer)->get(route('signatures.show', $hod));

        $response->assertForbidden();
    }

    public function test_a_hod_sees_their_own_signature_on_a_claim_they_decided(): void
    {
        Storage::fake('local');
        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CS']);
        $this->uploadSignatureFor($hod);

        $claim = $this->makeClaimDecidedBy($hod, 'approved');

        $response = $this->actingAs($hod)->get(route('hod.approvals.show', $claim));

        $response->assertOk();
        $response->assertSee(route('signatures.show', $hod), false);
    }

    public function test_a_dean_sees_their_own_signature_on_a_claim_they_decided(): void
    {
        Storage::fake('local');
        $dean = User::factory()->create(['role' => UserRole::Dean, 'school_code' => 'SOST']);
        $this->uploadSignatureFor($dean);

        $claim = $this->makeDeanDecidedClaim($dean);

        $response = $this->actingAs($dean)->get(route('dean.approvals.show', $claim));

        $response->assertOk();
        $response->assertSee(route('signatures.show', $dean), false);
    }

    public function test_a_finance_user_sees_their_own_signature_on_a_claim_they_decided(): void
    {
        Storage::fake('local');
        $finance = User::factory()->create(['role' => UserRole::Finance]);
        $this->uploadSignatureFor($finance);

        $claim = $this->makeFinanceDecidedClaim($finance);

        $response = $this->actingAs($finance)->get(route('finance.approvals.show', $claim));

        $response->assertOk();
        $response->assertSee(route('signatures.show', $finance), false);
    }

    /**
     * The Dean's review page shows the HOD's earlier decision as part of
     * the claim's approval history, but never that HOD's signature image,
     * only the Dean's own pending or already-made decision gets one.
     */
    public function test_a_dean_does_not_see_the_hods_signature_on_the_same_claim(): void
    {
        Storage::fake('local');
        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CSIS']);
        $this->uploadSignatureFor($hod);
        $dean = User::factory()->create(['role' => UserRole::Dean, 'school_code' => 'SOST']);

        $claim = $this->makeHodApprovedClaimAwaitingDean($hod, 'CSIS', 'SOST');

        $response = $this->actingAs($dean)->get(route('dean.approvals.show', $claim));

        $response->assertOk();
        $response->assertSee('Approved by '.$hod->name);
        $response->assertDontSee(route('signatures.show', $hod), false);
    }

    protected function makeDeanDecidedClaim(User $dean): Claim
    {
        $department = \App\Models\Department::firstOrCreate(
            ['code' => 'CSIS'],
            ['id' => 101, 'name' => 'CSIS', 'school_code' => $dean->school_code]
        );

        $lecturer = User::factory()->create(['role' => UserRole::Lecturer, 'department_code' => $department->code]);

        $claim = Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'period_label' => 'August 2026',
            'status' => 'dean_approved',
            'reference' => 'CLM-2026-08-0002',
            'submitted_at' => now(),
        ]);

        ClaimApproval::create([
            'claim_id' => $claim->id,
            'approver_id' => $dean->id,
            'stage' => ApprovalStage::Dean,
            'decision' => 'approved',
            'decided_at' => now(),
        ]);

        return $claim;
    }

    protected function makeFinanceDecidedClaim(User $finance): Claim
    {
        $lecturer = User::factory()->create(['role' => UserRole::Lecturer]);

        $claim = Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'period_label' => 'August 2026',
            'status' => 'paid',
            'reference' => 'CLM-2026-08-0003',
            'submitted_at' => now(),
            'paid_at' => now(),
        ]);

        ClaimApproval::create([
            'claim_id' => $claim->id,
            'approver_id' => $finance->id,
            'stage' => ApprovalStage::Finance,
            'decision' => 'approved',
            'decided_at' => now(),
        ]);

        return $claim;
    }

    protected function makeHodApprovedClaimAwaitingDean(User $hod, string $departmentCode, string $schoolCode): Claim
    {
        \App\Models\Department::firstOrCreate(
            ['code' => $departmentCode],
            ['id' => 102, 'name' => $departmentCode, 'school_code' => $schoolCode]
        );

        $lecturer = User::factory()->create(['role' => UserRole::Lecturer, 'department_code' => $departmentCode]);

        $claim = Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'period_label' => 'August 2026',
            'status' => 'hod_approved',
            'reference' => 'CLM-2026-08-0004',
            'submitted_at' => now(),
        ]);

        ClaimApproval::create([
            'claim_id' => $claim->id,
            'approver_id' => $hod->id,
            'stage' => ApprovalStage::Hod,
            'decision' => 'approved',
            'decided_at' => now(),
        ]);

        ClaimApproval::create([
            'claim_id' => $claim->id,
            'stage' => ApprovalStage::Dean,
        ]);

        return $claim;
    }

    public function test_a_missing_file_returns_404_even_for_the_owner(): void
    {
        $hod = User::factory()->create([
            'role' => UserRole::Hod,
            'department_code' => 'CS',
            'signature_path' => 'signatures/does-not-exist.png',
        ]);

        $response = $this->actingAs($hod)->get(route('signatures.show', $hod));

        $response->assertNotFound();
    }

    public function test_the_approval_signature_component_falls_back_to_text_only_when_the_file_is_missing(): void
    {
        $hod = User::factory()->create([
            'role' => UserRole::Hod,
            'department_code' => 'CS',
            'signature_path' => 'signatures/does-not-exist.png',
        ]);

        $claim = $this->makeClaimDecidedBy($hod);

        $response = $this->actingAs($claim->lecturer)->get(route('lecturer.claims.show', $claim));

        $response->assertOk();
        // Not escape=false: the HOD's factory-generated name can contain
        // an apostrophe, which Blade HTML-escapes on render.
        $response->assertSee('Rejected by '.$hod->name);
        $response->assertDontSee(route('signatures.show', $hod), false);
    }
}
