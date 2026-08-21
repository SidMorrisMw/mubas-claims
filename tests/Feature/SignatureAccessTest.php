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

    public function test_a_lecturer_can_fetch_the_signature_of_a_hod_who_decided_their_claim(): void
    {
        Storage::fake('local');
        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CS']);
        $this->uploadSignatureFor($hod);

        $claim = $this->makeClaimDecidedBy($hod);

        $response = $this->actingAs($claim->lecturer)->get(route('signatures.show', $hod));

        $response->assertOk();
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
