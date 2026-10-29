<?php

namespace Tests\Feature\Lecturer;

use App\Enums\ApprovalDecision;
use App\Enums\ApprovalStage;
use App\Enums\SessionSource;
use App\Enums\UserRole;
use App\Mail\ClaimSubmittedMail;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\Department;
use App\Models\HourlyRate;
use App\Models\TimetableLecturer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ClaimRevisionTest extends TestCase
{
    use RefreshDatabase;

    protected function makeLecturer(array $overrides = []): User
    {
        $user = User::factory()->create(array_merge([
            'role' => UserRole::Lecturer,
            'department_code' => 'CS',
            'qualification' => 'Bachelors',
            'bank_name' => 'National Bank of Malawi',
            'bank_branch' => 'Chichiri',
            'account_number' => '1234567890',
            'account_holder_name' => 'Enock Nkhoma',
        ], $overrides));

        if (! HourlyRate::where('qualification', 'Bachelors')->exists()) {
            $admin = User::factory()->admin()->create();
            HourlyRate::create([
                'qualification' => 'Bachelors',
                'rate_per_hour' => 8000,
                'effective_from' => '2020-01-01',
                'created_by' => $admin->id,
            ]);
        }

        return $user;
    }

    /**
     * A rejected claim with one confirmed teaching session, no approval
     * rows yet — callers attach whatever approval history the scenario
     * needs (a plain HOD rejection, or a longer chain rejected further
     * downstream).
     */
    protected function makeRejectedClaimWithSessions(User $lecturer, array $overrides = []): Claim
    {
        $claim = Claim::create(array_merge([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'period_label' => 'August 2026',
            'status' => 'rejected',
            'qualification_snapshot' => 'Bachelors',
            'rate_snapshot' => 5000,
            'bank_name_snapshot' => 'Old Bank',
            'bank_branch_snapshot' => 'Old Branch',
            'account_number_snapshot' => '0000000000',
            'account_holder_name_snapshot' => 'Old Name',
            'total_hours' => 10,
            'total_amount' => 50000,
            'reference' => 'CLM-2026-08-0001',
            'submitted_at' => now()->subDays(3),
        ], $overrides));

        $claim->sessions()->create([
            'source' => SessionSource::Timetable,
            'activity_type' => 'teaching',
            'session_date' => '2026-08-03',
            'module_code' => 'CS101',
            'class_code' => 'BSE1',
            'hours' => 10,
            'confirmed' => true,
        ]);

        return $claim;
    }

    /**
     * A rejected claim with one confirmed teaching session and its
     * historical (decided) HOD approval row already in place.
     */
    protected function makeRejectedClaim(User $lecturer, array $overrides = [], ?User $hod = null): Claim
    {
        $hod ??= User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CS']);

        $claim = $this->makeRejectedClaimWithSessions($lecturer, $overrides);

        ClaimApproval::create([
            'claim_id' => $claim->id,
            'approver_id' => $hod->id,
            'stage' => ApprovalStage::Hod,
            'decision' => ApprovalDecision::Rejected,
            'comment' => 'Please double-check the dates in week 2.',
            'decided_at' => now()->subDays(2),
        ]);

        return $claim;
    }

    public function test_a_rejected_claim_is_editable_and_the_observer_permits_session_edits(): void
    {
        $lecturer = $this->makeLecturer();
        $claim = $this->makeRejectedClaim($lecturer);

        $this->assertTrue($claim->fresh()->isEditable());

        $session = $claim->sessions()->first();
        $session->update(['confirmed' => false, 'lecturer_note' => 'Correcting after rejection']);

        $this->assertFalse($session->fresh()->confirmed);
        $this->assertSame('Correcting after rejection', $session->fresh()->lecturer_note);
    }

    public function test_revisiting_the_builder_for_a_rejected_claims_period_resumes_it(): void
    {
        $lecturer = $this->makeLecturer(['timetable_username' => 'enkhoma']);
        $claim = $this->makeRejectedClaim($lecturer);

        $period = $claim->periodKey();

        $this->actingAs($lecturer)->get(route('lecturer.claims.sessions', ['period' => $period]))->assertOk();

        $this->assertSame(1, Claim::count());
        $claim->refresh();
        $this->assertSame('rejected', $claim->status->value);
        $this->assertSame('CLM-2026-08-0001', $claim->reference);
    }

    public function test_autosave_is_allowed_on_a_rejected_claim(): void
    {
        $lecturer = $this->makeLecturer();
        $claim = $this->makeRejectedClaim($lecturer);
        $session = $claim->sessions()->first();

        $response = $this->actingAs($lecturer)->postJson(route('lecturer.claims.autosave', $claim), [
            'sessions' => [
                ['id' => $session->id, 'confirmed' => true, 'note' => ''],
            ],
        ]);

        $response->assertOk();
    }

    public function test_resubmitting_a_rejected_claim_keeps_its_original_reference(): void
    {
        $lecturer = $this->makeLecturer();
        $claim = $this->makeRejectedClaim($lecturer);

        $this->actingAs($lecturer)->post(route('lecturer.claims.submit', $claim))
            ->assertRedirect(route('lecturer.dashboard'));

        $claim->refresh();
        $this->assertSame('submitted', $claim->status->value);
        $this->assertSame('CLM-2026-08-0001', $claim->reference);
    }

    public function test_resubmission_re_snapshots_rate_and_bank_details(): void
    {
        $lecturer = $this->makeLecturer();
        $claim = $this->makeRejectedClaim($lecturer);

        // The claim's stale snapshot says "Old Bank" / rate 5000 — the
        // lecturer's live details (set by makeLecturer) are different.
        $this->actingAs($lecturer)->post(route('lecturer.claims.submit', $claim));

        $claim->refresh();
        $this->assertSame('National Bank of Malawi', $claim->bank_name_snapshot);
        $this->assertSame('Chichiri', $claim->bank_branch_snapshot);
        $this->assertSame('1234567890', $claim->account_number_snapshot);
        $this->assertSame('Enock Nkhoma', $claim->account_holder_name_snapshot);
        $this->assertSame('8000.00', $claim->rate_snapshot);
    }

    public function test_resubmission_creates_a_fresh_pending_hod_row_and_keeps_the_rejected_one_as_history(): void
    {
        $lecturer = $this->makeLecturer();
        $claim = $this->makeRejectedClaim($lecturer);

        $originalRejection = $claim->approvals()->where('stage', 'hod')->whereNotNull('decision')->first();

        $this->actingAs($lecturer)->post(route('lecturer.claims.submit', $claim));

        $hodApprovals = $claim->approvals()->where('stage', 'hod')->get();
        $this->assertCount(2, $hodApprovals);

        $stillRejected = $hodApprovals->firstWhere('id', $originalRejection->id);
        $this->assertSame('rejected', $stillRejected->decision->value);
        $this->assertSame('Please double-check the dates in week 2.', $stillRejected->comment);

        $pending = $hodApprovals->firstWhere('decision', null);
        $this->assertNotNull($pending);
        $this->assertNull($pending->approver_id);
        $this->assertNull($pending->decided_at);
    }

    public function test_resubmitting_a_claim_rejected_at_the_dean_stage_restarts_from_the_hod_with_prior_approvals_intact(): void
    {
        $lecturer = $this->makeLecturer();
        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CS']);
        $dean = User::factory()->create(['role' => UserRole::Dean]);

        $claim = $this->makeRejectedClaimWithSessions($lecturer);

        $hodApproval = ClaimApproval::create([
            'claim_id' => $claim->id,
            'approver_id' => $hod->id,
            'stage' => ApprovalStage::Hod,
            'decision' => ApprovalDecision::Approved,
            'comment' => 'Looks fine.',
            'decided_at' => now()->subDays(3),
        ]);

        $deanRejection = ClaimApproval::create([
            'claim_id' => $claim->id,
            'approver_id' => $dean->id,
            'stage' => ApprovalStage::Dean,
            'decision' => ApprovalDecision::Rejected,
            'comment' => 'The hours look inflated for this module.',
            'decided_at' => now()->subDays(2),
        ]);

        $this->actingAs($lecturer)->post(route('lecturer.claims.submit', $claim))
            ->assertRedirect(route('lecturer.dashboard'));

        $claim->refresh();
        $this->assertSame('submitted', $claim->status->value);

        // Neither prior row was touched by the resubmission.
        $this->assertSame('approved', $hodApproval->fresh()->decision->value);
        $this->assertSame('Looks fine.', $hodApproval->fresh()->comment);
        $this->assertSame('rejected', $deanRejection->fresh()->decision->value);
        $this->assertSame('The hours look inflated for this module.', $deanRejection->fresh()->comment);

        // The chain restarts at the HOD, not at Dean where it was rejected.
        $hodRows = $claim->approvals()->where('stage', 'hod')->get();
        $this->assertCount(2, $hodRows);
        $freshPending = $hodRows->firstWhere('decision', null);
        $this->assertNotNull($freshPending);
        $this->assertNull($freshPending->approver_id);

        $this->assertSame(0, $claim->approvals()->where('stage', 'dean')->whereNull('decision')->count());
    }

    public function test_resubmitting_a_claim_rejected_at_the_finance_stage_restarts_from_the_hod_with_prior_approvals_intact(): void
    {
        $lecturer = $this->makeLecturer();
        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CS']);
        $dean = User::factory()->create(['role' => UserRole::Dean]);
        $finance = User::factory()->create(['role' => UserRole::Finance]);

        $claim = $this->makeRejectedClaimWithSessions($lecturer);

        $hodApproval = ClaimApproval::create([
            'claim_id' => $claim->id,
            'approver_id' => $hod->id,
            'stage' => ApprovalStage::Hod,
            'decision' => ApprovalDecision::Approved,
            'comment' => 'Looks fine.',
            'decided_at' => now()->subDays(4),
        ]);

        $deanApproval = ClaimApproval::create([
            'claim_id' => $claim->id,
            'approver_id' => $dean->id,
            'stage' => ApprovalStage::Dean,
            'decision' => ApprovalDecision::Approved,
            'comment' => null,
            'decided_at' => now()->subDays(3),
        ]);

        $financeRejection = ClaimApproval::create([
            'claim_id' => $claim->id,
            'approver_id' => $finance->id,
            'stage' => ApprovalStage::Finance,
            'decision' => ApprovalDecision::Rejected,
            'comment' => 'The account number on file does not match the lecturer\'s ID.',
            'decided_at' => now()->subDays(2),
        ]);

        $this->actingAs($lecturer)->post(route('lecturer.claims.submit', $claim))
            ->assertRedirect(route('lecturer.dashboard'));

        $claim->refresh();
        $this->assertSame('submitted', $claim->status->value);

        // All three prior rows survive untouched as history.
        $this->assertSame('approved', $hodApproval->fresh()->decision->value);
        $this->assertSame('approved', $deanApproval->fresh()->decision->value);
        $this->assertSame('rejected', $financeRejection->fresh()->decision->value);
        $this->assertSame('The account number on file does not match the lecturer\'s ID.', $financeRejection->fresh()->comment);

        // The chain restarts at the HOD — NOT resumed at Finance, where it was rejected.
        $hodRows = $claim->approvals()->where('stage', 'hod')->get();
        $this->assertCount(2, $hodRows);
        $freshPending = $hodRows->firstWhere('decision', null);
        $this->assertNotNull($freshPending);
        $this->assertNull($freshPending->approver_id);

        $this->assertSame(0, $claim->approvals()->where('stage', 'dean')->whereNull('decision')->count());
        $this->assertSame(0, $claim->approvals()->where('stage', 'finance')->whereNull('decision')->count());
    }

    public function test_resubmission_notifies_the_hod(): void
    {
        Mail::fake();
        $lecturer = $this->makeLecturer();
        Department::create(['id' => 1, 'code' => 'CS', 'name' => 'Computer Science', 'email' => 'hod-cs@mubas.ac.mw']);
        $claim = $this->makeRejectedClaim($lecturer);

        $this->actingAs($lecturer)->post(route('lecturer.claims.submit', $claim));

        Mail::assertSent(ClaimSubmittedMail::class, fn ($mail) => $mail->hasTo('hod-cs@mubas.ac.mw'));
    }

    /**
     * The exact scenario reported: a rejected claim and a separately
     * submitted (now hod_approved) claim both cover August — legal while
     * the first sat rejected, since rejected claims are excluded from the
     * guard. Resubmitting the rejected one must be blocked now that doing
     * so would leave two active claims covering the same period.
     */
    public function test_resubmitting_a_rejected_claim_is_blocked_when_another_active_claim_now_covers_the_period(): void
    {
        $lecturer = $this->makeLecturer();
        $claim = $this->makeRejectedClaim($lecturer, [
            'reference' => 'CLM-2026-08-0001',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
        ]);

        $conflicting = Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'period_label' => 'August 2026',
            'status' => 'hod_approved',
            'reference' => 'CLM-2026-08-0002',
            'submitted_at' => now()->subDay(),
        ]);

        $response = $this->actingAs($lecturer)->post(route('lecturer.claims.submit', $claim));

        $response->assertRedirect(route('lecturer.claims.summary', $claim));
        $response->assertSessionHas('submission_error', function ($message) {
            return str_contains($message, 'CLM-2026-08-0002');
        });
        $response->assertSessionHas('conflicting_claim_id', $conflicting->id);

        $claim->refresh();
        $this->assertSame('rejected', $claim->status->value);
        $this->assertSame('CLM-2026-08-0001', $claim->reference);

        // No new pending row was created — the resubmission never happened.
        $this->assertSame(1, $claim->approvals()->count());

        // The summary page names the conflicting claim.
        $summaryResponse = $this->actingAs($lecturer)->get(route('lecturer.claims.summary', $claim));
        $summaryResponse->assertOk();
        $summaryResponse->assertSee('CLM-2026-08-0002');
    }

    public function test_the_conflicting_claim_can_be_deleted_from_the_summary_page_when_it_is_a_redundant_draft(): void
    {
        $lecturer = $this->makeLecturer();
        $claim = $this->makeRejectedClaim($lecturer, [
            'reference' => 'CLM-2026-08-0001',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
        ]);

        // A stray duplicate draft for the same period — e.g. the lecturer
        // started a new claim without realising the rejected one already
        // covers it.
        $redundantDraft = Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'period_label' => 'August 2026 (duplicate)',
            'status' => 'draft',
        ]);

        $this->actingAs($lecturer)->post(route('lecturer.claims.submit', $claim))
            ->assertRedirect(route('lecturer.claims.summary', $claim));

        $claim->refresh();
        $this->assertSame('rejected', $claim->status->value);

        $summaryResponse = $this->actingAs($lecturer)->get(route('lecturer.claims.summary', $claim));
        $summaryResponse->assertOk();
        $summaryResponse->assertSee('Delete that draft instead', false);

        $this->actingAs($lecturer)->delete(route('lecturer.claims.destroy', $redundantDraft))
            ->assertRedirect(route('lecturer.dashboard'));

        $this->assertNull(Claim::find($redundantDraft->id));

        // The path is now clear.
        $this->actingAs($lecturer)->post(route('lecturer.claims.submit', $claim))
            ->assertRedirect(route('lecturer.dashboard'));

        $this->assertSame('submitted', $claim->fresh()->status->value);
    }

    public function test_the_dashboard_shows_a_revise_action_and_the_rejection_reason_in_the_summary(): void
    {
        $lecturer = $this->makeLecturer(['timetable_username' => 'enkhoma']);
        TimetableLecturer::create(['username' => 'enkhoma', 'modules' => []]);
        $claim = $this->makeRejectedClaim($lecturer);

        $response = $this->actingAs($lecturer)->get(route('lecturer.dashboard'));

        $response->assertOk();
        $response->assertSee('Revise and resubmit', false);
        $response->assertSee($claim->reference);

        // The reason is shown once, in the summary's "Returned to you" area
        // with a Fix and resubmit link, and not repeated in the claims list.
        $response->assertSee('Please double-check the dates in week 2.', false);
        $response->assertSee('Fix and resubmit', false);
        $this->assertSame(1, substr_count($response->getContent(), 'Please double-check the dates in week 2.'));
    }

    public function test_the_builder_shows_who_returned_the_claim_and_why_only_for_a_rejected_claim(): void
    {
        $lecturer = $this->makeLecturer(['timetable_username' => 'enkhoma']);
        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CS', 'name' => 'Dr Banda']);
        $claim = $this->makeRejectedClaim($lecturer, [], $hod);

        $this->actingAs($lecturer)->get(route('lecturer.claims.sessions', ['period' => $claim->periodKey()]))
            ->assertOk()
            ->assertSee('data-returned-banner', false)
            ->assertSee('Returned by Dr Banda', false)
            ->assertSee('Please double-check the dates in week 2.', false)
            ->assertSee(now()->subDays(2)->format('d M Y'), false);

        $draft = Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'period_label' => 'September 2026',
            'status' => 'draft',
        ]);

        $this->actingAs($lecturer)->get(route('lecturer.claims.sessions', ['period' => $draft->periodKey()]))
            ->assertOk()
            ->assertDontSee('data-returned-banner', false);
    }

    public function test_resuming_an_archived_rejected_claim_unarchives_it_and_it_stays_on_the_dashboard_after_resubmit(): void
    {
        $lecturer = $this->makeLecturer(['timetable_username' => 'enkhoma']);
        TimetableLecturer::create(['username' => 'enkhoma', 'modules' => []]);
        $claim = $this->makeRejectedClaim($lecturer, ['archived_at' => now()->subDay()]);

        $this->actingAs($lecturer)->get(route('lecturer.claims.sessions', ['period' => $claim->periodKey()]))->assertOk();

        $this->assertNull($claim->fresh()->archived_at);
        $this->assertSame(1, Claim::count());

        $this->actingAs($lecturer)->post(route('lecturer.claims.submit', $claim))
            ->assertRedirect(route('lecturer.dashboard'));

        $this->assertSame('submitted', $claim->fresh()->status->value);
        $this->actingAs($lecturer)->get(route('lecturer.dashboard'))
            ->assertOk()
            ->assertSee('CLM-2026-08-0001', false);
    }

    public function test_duties_odel_and_marking_survive_reopening_a_rejected_claim(): void
    {
        $lecturer = $this->makeLecturer(['timetable_username' => 'enkhoma', 'teaches_odel' => true]);
        $claim = $this->makeRejectedClaim($lecturer);

        $duty = $claim->sessions()->create([
            'source' => SessionSource::Manual, 'activity_type' => 'consultation', 'is_odel' => false,
            'session_date' => '2026-08-10', 'hours' => 2, 'description' => 'Student consultation', 'confirmed' => true,
        ]);
        $marking = $claim->sessions()->create([
            'source' => SessionSource::Manual, 'activity_type' => 'marking', 'is_odel' => false,
            'hours' => 0, 'script_count' => 40, 'description' => 'CS101 exam', 'confirmed' => true,
        ]);
        $odel = $claim->sessions()->create([
            'source' => SessionSource::Manual, 'activity_type' => 'other', 'is_odel' => true,
            'session_date' => '2026-08-12', 'module_code' => 'CIS-DMS-321', 'class_code' => 'BIS2',
            'hours' => 3, 'confirmed' => true,
        ]);
        $teaching = $claim->sessions()->where('source', SessionSource::Timetable)->first();
        $teaching->update(['lecturer_note' => 'Covered for a colleague', 'student_count' => 55]);

        $before = $claim->sessions()->count();

        $this->actingAs($lecturer)->get(route('lecturer.claims.sessions', ['period' => $claim->periodKey()]))->assertOk();

        $this->assertSame($before, $claim->sessions()->count());
        $this->assertSame(2.0, (float) $duty->fresh()->hours);
        $this->assertSame('Student consultation', $duty->fresh()->description);
        $this->assertSame(40, (int) $marking->fresh()->script_count);
        $this->assertTrue($odel->fresh()->is_odel);
        $this->assertSame('CIS-DMS-321', $odel->fresh()->module_code);
        $this->assertTrue($odel->fresh()->confirmed);
        $this->assertTrue($teaching->fresh()->confirmed);
        $this->assertSame('Covered for a colleague', $teaching->fresh()->lecturer_note);
        $this->assertSame(55, (int) $teaching->fresh()->student_count);
    }

    public function test_the_detail_page_shows_the_rejection_reason_and_a_revise_action(): void
    {
        $lecturer = $this->makeLecturer();
        $claim = $this->makeRejectedClaim($lecturer);

        $response = $this->actingAs($lecturer)->get(route('lecturer.claims.show', $claim));

        $response->assertOk();
        $response->assertSee('This claim was returned to you for changes', false);
        $response->assertSee('Please double-check the dates in week 2.', false);
        $response->assertSee('Revise and resubmit', false);
    }
}
