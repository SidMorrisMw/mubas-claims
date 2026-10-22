<?php

namespace Tests\Feature\Lecturer;

use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Models\AuditEntry;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\ClaimSession;
use App\Models\Department;
use App\Models\HourlyRate;
use App\Models\School;
use App\Models\Semester;
use App\Models\TimetableLecturer;
use App\Models\User;
use App\Services\ClaimDraftService;
use App\Services\ClaimOverlapGuard;
use App\Services\ClaimSessionExpander;
use App\Services\LecturerClaimsOverviewBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The period picker, deleting drafts, removing returned claims, the
 * add/remove feedback markup and the failed refresh. "Today" is 15 Nov 2026.
 */
class ClaimCleanupTest extends TestCase
{
    use RefreshDatabase;

    protected User $lecturer;

    protected int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.timetable.base_url' => 'https://timetable.test/api/v1']);
        Carbon::setTestNow('2026-11-15 10:00:00');

        School::create(['id' => 1, 'code' => 'SCI', 'name' => 'School of Science']);
        Department::create(['id' => 1, 'code' => 'CS', 'name' => 'Computer Science', 'school_code' => 'SCI']);
        Semester::create(['external_id' => 3, 'name' => 'Semester , 2026/2027', 'start_date' => '2026-08-03', 'end_date' => '2026-10-30', 'status' => 'active', 'semester_number' => 1]);
        HourlyRate::create(['qualification' => 'Bachelors', 'rate_per_hour' => 8000, 'effective_from' => '2025-01-01', 'created_by' => User::factory()->admin()->create()->id]);
        TimetableLecturer::create(['username' => 'enkhoma', 'modules' => [['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3]]]);

        $this->lecturer = User::factory()->create([
            'role' => UserRole::Lecturer, 'timetable_username' => 'enkhoma', 'qualification' => 'Bachelors', 'department_code' => 'CS',
            'bank_name' => 'NBM', 'bank_branch' => 'Chichiri', 'account_number' => '1234567890', 'account_holder_name' => 'Enock Nkhoma',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function claim(string $status, string $start, string $end, array $attributes = [], ?User $for = null): Claim
    {
        $this->seq++;

        $claim = Claim::create([
            'lecturer_id' => ($for ?? $this->lecturer)->id, 'period_type' => 'monthly', 'period_start' => $start, 'period_end' => $end,
            'period_label' => Carbon::parse($start)->format('F Y'), 'status' => 'draft',
        ]);

        if ($status !== 'draft') {
            Claim::whereKey($claim->id)->update([
                'status' => $status, 'reference' => sprintf('CLM-2026-%02d-%04d', $this->seq, $this->seq), 'submitted_at' => '2026-11-05 08:00:00',
                'qualification_snapshot' => 'Bachelors', 'rate_snapshot' => 8000, 'total_hours' => 4, 'total_amount' => 32000,
            ]);
        }

        if ($attributes !== []) {
            Claim::whereKey($claim->id)->update($attributes);
        }

        return $claim->fresh();
    }

    protected function sept(string $status = 'submitted', array $attributes = []): Claim
    {
        return $this->claim($status, '2026-09-01', '2026-09-30', $attributes);
    }

    protected function picker()
    {
        return $this->actingAs($this->lecturer)->get(route('lecturer.claims.create'))->assertOk();
    }

    // 1. The picker

    public function test_a_period_with_a_blocking_claim_is_not_offered_and_a_note_says_so(): void
    {
        $this->sept('submitted');

        $page = $this->picker();

        $page->assertSee('August 2026')->assertSee('October 2026');
        $page->assertDontSee('<option value="monthly|2026-09-01|2026-09-30|September 2026">', false);
        // A whole semester may sit beside a monthly claim (its sessions are left out one by one).
        $page->assertSee('value="semester|2026-08-03|2026-10-30|Semester 1 (2026/2027)"', false);
        $page->assertSee('Periods you already have a claim for are not listed');
    }

    public function test_a_returned_or_archived_claim_does_not_hide_its_period(): void
    {
        $this->sept('rejected');
        $this->claim('rejected', '2026-10-01', '2026-10-31', ['archived_at' => now()]);

        $this->picker()
            ->assertSee('<option value="monthly|2026-09-01|2026-09-30|September 2026">', false)
            ->assertSee('<option value="monthly|2026-10-01|2026-10-31|October 2026">', false)
            ->assertDontSee('Periods you already have a claim for are not listed');
    }

    public function test_the_picker_and_the_refusal_use_the_same_rule(): void
    {
        $this->sept('submitted');
        $this->claim('draft', '2026-10-15', '2026-11-14');
        $this->claim('rejected', '2026-08-01', '2026-08-31');

        $guard = app(ClaimOverlapGuard::class);
        $all = app(ClaimSessionExpander::class)->availablePeriods('enkhoma');
        $free = $guard->free($this->lecturer, $all)->pluck('key')->all();

        foreach ($all as $period) {
            [$type, $start, $end, $label] = explode('|', $period['key']);

            $refused = $guard->overlaps($this->lecturer, Carbon::parse($start), Carbon::parse($end), null, $type, $label);
            $this->assertSame(! $refused, in_array($period['key'], $free, true), "picker and refusal disagree on {$period['key']}");
        }
    }

    public function test_when_every_period_is_taken_there_is_a_clear_message(): void
    {
        $this->claim('submitted', '2026-01-01', '2026-12-31');
        $this->claim('submitted', '2026-08-03', '2026-10-30', ['period_type' => 'semester', 'period_label' => 'Semester 1 (2026/2027)']);

        $this->picker()
            ->assertSee('You already have a claim for every period')
            ->assertDontSee('<select id="period"', false);
    }

    public function test_the_server_still_refuses_a_period_that_was_taken_after_the_picker_loaded(): void
    {
        $this->sept('submitted');

        $this->actingAs($this->lecturer)
            ->get(route('lecturer.claims.sessions', ['period' => 'monthly|2026-09-01|2026-09-30|September 2026']))
            ->assertOk()
            ->assertSee('already have a claim that overlaps');
    }

    // 2. Deleting drafts

    public function test_the_owner_can_delete_a_draft_with_its_sessions_and_evidence(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('claim-evidence/proof.pdf', 'x');

        $draft = $this->sept('draft');
        $draft->sessions()->create(['source' => 'manual', 'activity_type' => 'consultation', 'hours' => 2, 'description' => 'Advice', 'confirmed' => true, 'evidence_path' => 'claim-evidence/proof.pdf', 'evidence_filename' => 'proof.pdf']);
        $draft->sessions()->create(['source' => 'timetable', 'activity_type' => 'teaching', 'session_date' => '2026-09-07', 'module_code' => 'CS101', 'hours' => 2, 'confirmed' => true]);

        $this->actingAs($this->lecturer)->delete(route('lecturer.claims.destroy', $draft))
            ->assertRedirect(route('lecturer.dashboard'))
            ->assertSessionHas('timetable_success', 'Draft claim deleted.');

        $this->assertNull(Claim::find($draft->id));
        $this->assertSame(0, ClaimSession::where('claim_id', $draft->id)->count());
        Storage::disk('local')->assertMissing('claim-evidence/proof.pdf');

        $entry = AuditEntry::where('action', 'claim.deleted')->sole();
        $this->assertSame(['claim_id' => $draft->id, 'reference' => null], $entry->meta);
        $this->assertStringNotContainsString('proof', json_encode($entry->toArray()));
    }

    public function test_a_claim_past_draft_or_with_an_approval_cannot_be_deleted(): void
    {
        foreach (['submitted', 'hod_approved', 'dean_approved', 'paid', 'rejected'] as $i => $status) {
            $claim = $this->claim($status, '2026-0'.(1 + $i).'-01', '2026-0'.(1 + $i).'-28');

            $this->actingAs($this->lecturer)->delete(route('lecturer.claims.destroy', $claim))
                ->assertRedirect(route('lecturer.dashboard'))
                ->assertSessionHas('timetable_notice');

            $this->assertNotNull(Claim::find($claim->id), "{$status} claim must survive");
        }

        $withApproval = $this->claim('draft', '2026-09-01', '2026-09-30');
        ClaimApproval::create(['claim_id' => $withApproval->id, 'approver_id' => null, 'stage' => ApprovalStage::Hod, 'decision' => null]);

        $this->actingAs($this->lecturer)->delete(route('lecturer.claims.destroy', $withApproval))->assertSessionHas('timetable_notice');
        $this->assertNotNull(Claim::find($withApproval->id));
        $this->assertSame(0, AuditEntry::where('action', 'claim.deleted')->count());
    }

    public function test_only_the_owner_can_delete_or_remove_and_other_roles_get_403(): void
    {
        $draft = $this->sept('draft');
        $returned = $this->claim('rejected', '2026-08-01', '2026-08-31');
        $other = User::factory()->create(['role' => UserRole::Lecturer]);

        $this->actingAs($other)->delete(route('lecturer.claims.destroy', $draft))->assertForbidden();
        $this->actingAs($other)->post(route('lecturer.claims.archive', $returned))->assertForbidden();

        foreach ([UserRole::Hod, UserRole::Dean, UserRole::Finance, UserRole::Admin] as $role) {
            $user = User::factory()->create(['role' => $role, 'department_code' => 'CS', 'school_code' => 'SCI']);
            $this->actingAs($user)->delete(route('lecturer.claims.destroy', $draft))->assertForbidden();
            $this->actingAs($user)->post(route('lecturer.claims.archive', $returned))->assertForbidden();
        }

        $this->assertNotNull(Claim::find($draft->id));
        $this->assertNull($returned->fresh()->archived_at);
    }

    // 2. Removing returned claims

    public function test_removing_a_returned_claim_hides_it_from_the_lecturer_only(): void
    {
        $returned = $this->claim('rejected', '2026-08-01', '2026-08-31');
        $this->claim('submitted', '2026-10-01', '2026-10-31');

        $this->actingAs($this->lecturer)->get(route('lecturer.dashboard'))->assertSee($returned->reference);
        $before = app(LecturerClaimsOverviewBuilder::class)->build($this->lecturer);
        $this->assertSame(1, $before->rejectedCount);

        $this->actingAs($this->lecturer)->post(route('lecturer.claims.archive', $returned))
            ->assertRedirect(route('lecturer.dashboard'))->assertSessionHas('timetable_success');

        $this->assertNotNull($returned->fresh()->archived_at);
        $this->actingAs($this->lecturer)->get(route('lecturer.dashboard'))->assertDontSee($returned->reference);
        $this->assertSame(0, app(LecturerClaimsOverviewBuilder::class)->build($this->lecturer)->rejectedCount);

        // Reviewers and the record itself are untouched.
        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CS']);
        $this->actingAs($hod)->get(route('hod.approvals.show', $returned))->assertOk()->assertSee($returned->reference);
        $this->assertSame('rejected', $returned->fresh()->status->value);

        $entry = AuditEntry::where('action', 'claim.archived')->sole();
        $this->assertSame(['claim_id' => $returned->id, 'reference' => $returned->reference], $entry->meta);
    }

    public function test_only_a_returned_claim_can_be_removed_from_the_list(): void
    {
        $paid = $this->claim('paid', '2026-08-01', '2026-08-31');

        $this->actingAs($this->lecturer)->post(route('lecturer.claims.archive', $paid))->assertSessionHas('timetable_notice');

        $this->assertNull($paid->fresh()->archived_at);
    }

    public function test_a_returned_claim_replaced_by_a_newer_blocking_claim_is_hidden_and_not_revisable(): void
    {
        $returned = $this->claim('rejected', '2026-08-01', '2026-08-31');
        $this->travel(1)->minute();
        $paid = $this->claim('paid', '2026-08-01', '2026-08-31', ['paid_at' => '2026-11-10 09:00:00']);

        $list = $this->actingAs($this->lecturer)->get(route('lecturer.dashboard'))->assertOk();
        $list->assertSee($paid->reference)->assertDontSee($returned->reference);

        $this->assertSame(0, app(LecturerClaimsOverviewBuilder::class)->build($this->lecturer)->rejectedCount);
        $this->assertTrue($returned->isHiddenFromLecturer());
        $this->assertNull($returned->fresh()->archived_at, 'worked out at read time, not stored');

        $this->actingAs($this->lecturer)->get(route('lecturer.claims.show', $returned))
            ->assertOk()
            ->assertSee('A newer claim already covers this period')
            ->assertDontSee('Revise and resubmit');
    }

    public function test_an_older_or_non_blocking_claim_does_not_hide_a_returned_one(): void
    {
        $returnedNew = $this->claim('rejected', '2026-08-01', '2026-08-31');
        $this->travel(-1)->day();
        $olderPaid = $this->claim('paid', '2026-08-01', '2026-08-31');
        $this->travel(1)->day();
        $this->claim('rejected', '2026-08-01', '2026-08-31');

        $this->assertFalse($returnedNew->isHiddenFromLecturer());
        $this->actingAs($this->lecturer)->get(route('lecturer.claims.show', $returnedNew))->assertSee('Revise and resubmit');
        $this->assertNotNull($olderPaid);
    }

    public function test_starting_a_new_claim_archives_an_older_returned_one_over_the_same_period(): void
    {
        Http::fake(['*' => Http::response(['data' => []])]);
        $returned = $this->claim('rejected', '2026-08-20', '2026-09-10');
        $this->travel(1)->minute();

        // September has no claim of its own yet, so this creates a new draft.
        $this->actingAs($this->lecturer)
            ->get(route('lecturer.claims.sessions', ['period' => 'monthly|2026-09-01|2026-09-30|September 2026']))
            ->assertOk();

        $new = Claim::where('lecturer_id', $this->lecturer->id)->where('status', 'draft')->sole();
        $this->assertNotNull($returned->fresh()->archived_at);
        $this->assertNull($new->archived_at);
        $this->assertSame(1, AuditEntry::where('action', 'claim.archived')->count());
    }

    public function test_revising_a_returned_claim_resumes_it_and_never_archives_it(): void
    {
        Http::fake(['*' => Http::response(['data' => []])]);
        $returned = $this->claim('rejected', '2026-09-01', '2026-09-30');

        $this->actingAs($this->lecturer)
            ->get(route('lecturer.claims.sessions', ['period' => 'monthly|2026-09-01|2026-09-30|September 2026']))
            ->assertOk();

        $this->assertNull($returned->fresh()->archived_at);
        $this->assertSame(1, Claim::where('lecturer_id', $this->lecturer->id)->count());
        $this->assertSame(0, AuditEntry::where('action', 'claim.archived')->count());
    }

    public function test_archiving_on_submit_never_touches_the_claim_being_resubmitted(): void
    {
        $revised = $this->claim('rejected', '2026-09-01', '2026-09-30');
        $this->travel(-1)->day();
        $older = $this->claim('rejected', '2026-09-01', '2026-09-15');
        $this->travel(1)->day();

        app(ClaimDraftService::class)->archiveSuperseded($revised);

        $this->assertNull($revised->fresh()->archived_at);
        $this->assertNotNull($older->fresh()->archived_at);
    }

    // 3. Feedback markup

    public function test_the_builder_page_has_the_add_and_remove_feedback(): void
    {
        Http::fake(['*' => Http::response(['data' => []])]);

        $page = $this->actingAs($this->lecturer)
            ->get(route('lecturer.claims.sessions', ['period' => 'monthly|2026-09-01|2026-09-30|September 2026']))
            ->assertOk();

        $page->assertSee('id="duty-feedback"', false)
            ->assertSee('role="status"', false)
            ->assertSee('scrollIntoView', false)
            ->assertSee("button.textContent = 'Adding...'", false)
            ->assertSee('button.disabled = true', false)
            ->assertSee("'Duty removed'", false)
            ->assertSee('Delete draft');
    }

    // 4. A failed refresh

    public function test_a_failed_timetable_fetch_leaves_the_draft_unchanged_with_a_friendly_message(): void
    {
        $draft = $this->claim('draft', '2026-09-01', '2026-09-30');
        $session = $draft->sessions()->create(['source' => 'timetable', 'activity_type' => 'teaching', 'session_date' => '2026-09-07', 'day' => 'Monday', 'time' => '07:30 - 09:20', 'module_code' => 'CS101', 'class_code' => 'BSE1', 'hours' => 2, 'confirmed' => true]);

        Http::fake(['*' => Http::response([], 500)]);

        $this->actingAs($this->lecturer)->post(route('lecturer.claims.refreshSessions', $draft))
            ->assertRedirect(route('lecturer.claims.sessions', ['period' => $draft->periodKey()]))
            ->assertSessionHas('timetable_notice', 'The timetable could not be reached. Your claim is unchanged. Try again shortly.');

        $this->assertSame(1, $draft->sessions()->count());
        $this->assertFalse($session->fresh()->stale);
        $this->assertTrue($session->fresh()->confirmed);
    }
}
