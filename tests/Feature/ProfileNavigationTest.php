<?php

namespace Tests\Feature;

use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_sidebar_shows_a_profile_link_for_a_lecturer(): void
    {
        $user = User::factory()->create(['role' => UserRole::Lecturer]);

        $response = $this->actingAs($user)->get(route('lecturer.dashboard'));

        $response->assertOk();
        $response->assertSee(route('profile.edit'), false);
    }

    public function test_the_sidebar_shows_a_profile_link_for_a_hod(): void
    {
        $user = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CS']);

        $response = $this->actingAs($user)->get(route('hod.approvals'));

        $response->assertOk();
        $response->assertSee(route('profile.edit'), false);
    }

    public function test_the_signature_section_renders_on_the_profile_page_for_a_hod(): void
    {
        $user = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CS']);

        $response = $this->actingAs($user)->get(route('profile.edit'));

        $response->assertOk();
        $response->assertSee('Signature');
        $response->assertSee(route('profile.signature.update'), false);
    }

    public function test_the_signature_section_renders_for_a_lecturer(): void
    {
        $user = User::factory()->create(['role' => UserRole::Lecturer]);

        $response = $this->actingAs($user)->get(route('profile.edit'));

        $response->assertOk();
        $response->assertSee('Signature');
        $response->assertSee(route('profile.signature.update'), false);
    }

    public function test_the_bank_details_missing_submission_error_links_to_the_profile_page(): void
    {
        $lecturer = User::factory()->create([
            'role' => UserRole::Lecturer,
            'qualification' => 'Bachelors',
            'bank_name' => null,
            'bank_branch' => null,
            'account_number' => null,
            'account_holder_name' => null,
        ]);

        $claim = Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'status' => 'draft',
        ]);

        $this->actingAs($lecturer)->post(route('lecturer.claims.submit', $claim))
            ->assertRedirect(route('lecturer.claims.summary', $claim));

        $response = $this->actingAs($lecturer)->get(route('lecturer.claims.summary', $claim));

        $response->assertOk();
        $response->assertSee('Add bank details', false);
        $response->assertSee(route('profile.edit'), false);
    }

    public function test_the_hod_review_page_prompts_for_a_missing_signature_with_a_profile_link(): void
    {
        [$hod, $claim] = $this->hodAndSubmittedClaim(signaturePath: null);

        $response = $this->actingAs($hod)->get(route('hod.approvals.show', $claim));

        $response->assertOk();
        $response->assertSee("haven't uploaded a signature yet", false);
        $response->assertSee(route('profile.edit'), false);
    }

    public function test_the_hod_review_page_does_not_prompt_when_a_signature_is_already_uploaded(): void
    {
        [$hod, $claim] = $this->hodAndSubmittedClaim(signaturePath: 'signatures/existing.png');

        $response = $this->actingAs($hod)->get(route('hod.approvals.show', $claim));

        $response->assertOk();
        $response->assertDontSee("haven't uploaded a signature yet", false);
    }

    /**
     * @return array{0: User, 1: Claim}
     */
    protected function hodAndSubmittedClaim(?string $signaturePath): array
    {
        $hod = User::factory()->create([
            'role' => UserRole::Hod,
            'department_code' => 'CS',
            'signature_path' => $signaturePath,
        ]);

        $lecturer = User::factory()->create(['role' => UserRole::Lecturer, 'department_code' => 'CS']);

        $claim = Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'period_label' => 'August 2026',
            'status' => 'submitted',
            'qualification_snapshot' => 'Bachelors',
            'rate_snapshot' => 8000,
            'total_hours' => 10,
            'total_amount' => 80000,
            'reference' => 'CLM-2026-08-0001',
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

        return [$hod, $claim];
    }
}
