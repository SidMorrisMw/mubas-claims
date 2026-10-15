<?php

namespace Tests\Feature\Security;

use App\Enums\ApprovalDecision;
use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\ClaimSession;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Uploaded duty evidence lives on the private disk and is reached only
 * through claims/{claim}/evidence/{session}, after a policy check.
 */
class EvidenceDownloadTest extends TestCase
{
    use RefreshDatabase;

    protected User $lecturer;

    protected Claim $claim;

    protected ClaimSession $session;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::disk('local')->put('claim-evidence/abc123.pdf', '%PDF-1.4 evidence bytes');

        Department::create(['id' => 1, 'code' => 'CS', 'name' => 'Computer Science', 'school_code' => 'SCI']);
        Department::create(['id' => 2, 'code' => 'IS', 'name' => 'Information Systems', 'school_code' => 'SCI']);
        Department::create(['id' => 3, 'code' => 'EN', 'name' => 'Engineering', 'school_code' => 'ENG']);

        $this->lecturer = $this->user(UserRole::Lecturer, ['department_code' => 'CS']);

        $this->claim = Claim::create([
            'lecturer_id' => $this->lecturer->id, 'period_type' => 'monthly',
            'period_start' => '2026-10-01', 'period_end' => '2026-10-31', 'period_label' => 'October 2026', 'status' => 'draft',
        ]);

        $this->session = $this->claim->sessions()->create([
            'source' => 'manual', 'activity_type' => 'consultation', 'hours' => 2, 'description' => 'Consulting', 'confirmed' => true,
            'evidence_path' => 'claim-evidence/abc123.pdf', 'evidence_filename' => 'attendance register.pdf',
        ]);

        Claim::whereKey($this->claim->id)->update([
            'status' => 'hod_approved', 'reference' => 'CLM-2026-10-0001', 'submitted_at' => now(),
            'qualification_snapshot' => 'Bachelors', 'rate_snapshot' => 8000, 'total_hours' => 2, 'total_amount' => 16000,
        ]);
        $this->claim->refresh();
    }

    protected function user(UserRole $role, array $attributes = []): User
    {
        return User::factory()->create(['role' => $role] + $attributes);
    }

    protected function url(?Claim $claim = null, ?ClaimSession $session = null): string
    {
        return route('claims.evidence', [$claim ?? $this->claim, $session ?? $this->session]);
    }

    protected function reachFinance(): void
    {
        ClaimApproval::create(['claim_id' => $this->claim->id, 'approver_id' => null, 'stage' => ApprovalStage::Finance, 'decision' => null]);
    }

    // Allowed

    public function test_the_owner_streams_the_file_with_its_original_name_and_type(): void
    {
        $response = $this->actingAs($this->lecturer)->get($this->url())->assertOk();

        $this->assertSame('%PDF-1.4 evidence bytes', $response->streamedContent());
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attendance register.pdf', $response->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    public function test_the_hod_of_the_lecturers_department_can_open_it(): void
    {
        $hod = $this->user(UserRole::Hod, ['department_code' => 'CS']);

        $this->actingAs($hod)->get($this->url())->assertOk();
    }

    public function test_the_dean_of_the_lecturers_school_can_open_it(): void
    {
        $dean = $this->user(UserRole::Dean, ['school_code' => 'SCI']);

        $this->actingAs($dean)->get($this->url())->assertOk();
    }

    public function test_finance_can_open_it_once_the_claim_has_reached_finance(): void
    {
        $finance = $this->user(UserRole::Finance);
        $this->reachFinance();

        $this->actingAs($finance)->get($this->url())->assertOk();
    }

    // Refused

    public function test_finance_cannot_open_it_before_the_claim_reaches_finance(): void
    {
        $this->actingAs($this->user(UserRole::Finance))->get($this->url())->assertForbidden();
    }

    public function test_another_lecturer_gets_403(): void
    {
        $other = $this->user(UserRole::Lecturer, ['department_code' => 'CS']);

        $this->actingAs($other)->get($this->url())->assertForbidden();
    }

    public function test_an_hod_of_another_department_gets_403(): void
    {
        $this->actingAs($this->user(UserRole::Hod, ['department_code' => 'IS']))->get($this->url())->assertForbidden();
    }

    public function test_a_dean_of_another_school_gets_403(): void
    {
        $this->actingAs($this->user(UserRole::Dean, ['school_code' => 'ENG']))->get($this->url())->assertForbidden();
    }

    public function test_an_admin_gets_403_and_a_guest_is_sent_to_login(): void
    {
        $this->actingAs($this->user(UserRole::Admin))->get($this->url())->assertForbidden();

        auth()->logout();
        $this->get($this->url())->assertRedirect(route('login'));
    }

    // Missing

    public function test_a_missing_file_is_a_friendly_404(): void
    {
        Storage::disk('local')->delete('claim-evidence/abc123.pdf');

        $this->actingAs($this->lecturer)->get($this->url())
            ->assertNotFound()
            ->assertSee('This file is not available')
            ->assertDontSee('claim-evidence', false)
            ->assertDontSee('abc123', false);
    }

    public function test_a_session_with_no_evidence_is_a_404(): void
    {
        ClaimSession::whereKey($this->session->id)->update(['evidence_path' => null, 'evidence_filename' => null]);

        $this->actingAs($this->lecturer)->get($this->url())->assertNotFound();
    }

    public function test_a_session_belonging_to_another_claim_is_a_404_not_a_file(): void
    {
        $otherClaim = Claim::create([
            'lecturer_id' => $this->lecturer->id, 'period_type' => 'monthly',
            'period_start' => '2026-09-01', 'period_end' => '2026-09-30', 'period_label' => 'September 2026', 'status' => 'draft',
        ]);

        $this->actingAs($this->lecturer)->get($this->url($otherClaim, $this->session))->assertNotFound();
    }

    public function test_a_path_outside_the_evidence_folder_is_never_streamed(): void
    {
        Storage::disk('local')->put('signatures/secret.png', 'not evidence');
        ClaimSession::whereKey($this->session->id)->update(['evidence_path' => 'signatures/secret.png']);

        $this->actingAs($this->lecturer)->get($this->url())->assertNotFound();
    }

    // No raw storage URL

    public function test_the_old_storage_url_no_longer_works_and_no_page_prints_it(): void
    {
        $this->actingAs($this->lecturer)->get('/storage/claim-evidence/abc123.pdf')->assertNotFound();

        $pages = [
            [$this->lecturer, route('lecturer.claims.show', $this->claim)],
            [$this->user(UserRole::Hod, ['department_code' => 'CS']), route('hod.approvals.show', $this->claim)],
            [$this->user(UserRole::Dean, ['school_code' => 'SCI']), route('dean.approvals.show', $this->claim)],
        ];

        foreach ($pages as [$user, $page]) {
            $html = $this->actingAs($user)->get($page)->assertOk()->getContent();

            $this->assertStringNotContainsString('/storage/', $html);
            $this->assertStringNotContainsString('claim-evidence', $html);
            $this->assertStringContainsString($this->url(), $html);
        }
    }

    public function test_the_finance_page_links_the_route_too(): void
    {
        $finance = $this->user(UserRole::Finance);
        Claim::whereKey($this->claim->id)->update(['status' => 'dean_approved']);
        ClaimApproval::create(['claim_id' => $this->claim->id, 'approver_id' => $this->user(UserRole::Dean)->id, 'stage' => ApprovalStage::Dean, 'decision' => ApprovalDecision::Approved, 'decided_at' => now()]);
        $this->reachFinance();

        $html = $this->actingAs($finance)->get(route('finance.approvals.show', $this->claim))->assertOk()->getContent();

        $this->assertStringContainsString($this->url(), $html);
        $this->assertStringNotContainsString('/storage/', $html);
    }

    public function test_reviewers_cannot_open_a_draft_or_its_evidence(): void
    {
        Claim::whereKey($this->claim->id)->update(['status' => 'draft']);

        $hod = $this->user(UserRole::Hod, ['department_code' => 'CS']);
        $dean = $this->user(UserRole::Dean, ['school_code' => 'SCI']);

        $this->actingAs($hod)->get($this->url())->assertForbidden();
        $this->actingAs($hod)->get(route('hod.approvals.show', $this->claim))->assertForbidden();
        $this->actingAs($dean)->get(route('dean.approvals.show', $this->claim))->assertForbidden();
        $this->actingAs($hod)->get(route('claims.document', $this->claim))->assertForbidden();

        // The lecturer still owns it.
        $this->actingAs($this->lecturer)->get($this->url())->assertOk();
    }

    public function test_finance_cannot_open_a_claim_that_is_still_with_the_hod_or_dean(): void
    {
        $finance = $this->user(UserRole::Finance);

        // hod_approved here: waiting at the Dean, not yet at Finance.
        $this->actingAs($finance)->get(route('finance.approvals.show', $this->claim))->assertForbidden();
        $this->actingAs($finance)->get(route('claims.document', $this->claim))->assertForbidden();

        Claim::whereKey($this->claim->id)->update(['status' => 'dean_approved']);
        $this->actingAs($finance)->get(route('finance.approvals.show', $this->claim))->assertOk();
    }
}
