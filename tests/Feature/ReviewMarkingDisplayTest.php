<?php

namespace Tests\Feature;

use App\Enums\ApprovalDecision;
use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Models\AppSetting;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\Department;
use App\Models\Semester;
use App\Models\TimetableLecturer;
use App\Models\User;
use App\Services\ClaimDocumentBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * How marking (paid from scripts) and invigilation read on the lecturer's
 * summary and detail pages, the HOD, Dean and Finance review pages, and the
 * claim form PDF, and that an older claim reads exactly as it did.
 */
class ReviewMarkingDisplayTest extends TestCase
{
    use RefreshDatabase;

    protected User $lecturer;

    protected function setUp(): void
    {
        parent::setUp();

        // Any timetable call fails: review pages must cope, never error.
        Http::fake(['*' => Http::response('', 500)]);
        Carbon::setTestNow('2026-11-15 10:00:00');
        config(['services.timetable.base_url' => 'https://timetable.test/api/v1']);

        Department::create(['id' => 1, 'code' => 'CS', 'name' => 'Computer Science', 'school_code' => 'SCI']);

        $this->lecturer = User::factory()->create([
            'role' => UserRole::Lecturer,
            'department_code' => 'CS',
            'qualification' => 'Bachelors',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * A claim at the given status with its sessions, built while still a
     * draft (sessions of a submitted claim are locked) and then moved on.
     *
     * @param  array<int, array<string, mixed>>  $sessions
     */
    protected function claim(string $status, array $sessions, ?int $snapshot, float $hours = 8, string $reference = 'CLM-2026-11-0001'): Claim
    {
        $claim = Claim::create([
            'lecturer_id' => $this->lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
            'period_label' => 'November 2026',
            'status' => 'draft',
        ]);

        foreach ($sessions as $session) {
            $claim->sessions()->create($session + ['source' => 'manual', 'confirmed' => true, 'hours' => 0]);
        }

        Claim::whereKey($claim->id)->update([
            'status' => $status,
            'qualification_snapshot' => 'Bachelors',
            'rate_snapshot' => 8000,
            'scripts_per_hour_snapshot' => $snapshot,
            'bank_name_snapshot' => 'National Bank of Malawi',
            'bank_branch_snapshot' => 'Chichiri',
            'account_number_snapshot' => '1234567890',
            'account_holder_name_snapshot' => $this->lecturer->name,
            'total_hours' => $hours,
            'total_amount' => $hours * 8000,
            'reference' => $reference,
            'submitted_at' => now(),
        ]);

        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CS']);
        $dean = User::factory()->create(['role' => UserRole::Dean, 'school_code' => 'SCI']);

        $decided = fn (ApprovalStage $stage, User $by) => ClaimApproval::create([
            'claim_id' => $claim->id, 'approver_id' => $by->id, 'stage' => $stage,
            'decision' => ApprovalDecision::Approved, 'comment' => 'Fine.', 'decided_at' => now()->subDay(),
        ]);
        $pending = fn (ApprovalStage $stage) => ClaimApproval::create([
            'claim_id' => $claim->id, 'approver_id' => null, 'stage' => $stage,
            'decision' => null, 'comment' => null, 'decided_at' => null,
        ]);

        match ($status) {
            'submitted' => $pending(ApprovalStage::Hod),
            'hod_approved' => [$decided(ApprovalStage::Hod, $hod), $pending(ApprovalStage::Dean)],
            'dean_approved' => [$decided(ApprovalStage::Hod, $hod), $decided(ApprovalStage::Dean, $dean), $pending(ApprovalStage::Finance)],
            default => null,
        };

        return $claim->fresh();
    }

    /**
     * Three marking rows (30 scripts), two with notes, and a dated
     * deferred invigilation of 3 hours: 5 + 3 = 8 hours.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function markingAndInvigilation(): array
    {
        return [
            ['activity_type' => 'marking', 'script_count' => 10, 'description' => 'CIS121 midterm'],
            ['activity_type' => 'marking', 'script_count' => 10, 'description' => 'CIS121 final'],
            ['activity_type' => 'marking', 'script_count' => 10],
            ['activity_type' => 'invigilation', 'invigilation_type' => 'deferred', 'session_date' => '2026-11-10', 'hours' => 3],
        ];
    }

    protected function assertReads($response): void
    {
        $response->assertOk()
            ->assertSee('Marking: 30 scripts at 6 per hour = 5 hours')
            ->assertSee('CIS121 midterm')
            ->assertSee('CIS121 final')
            // Marking is its own block, never a duty row showing its stored 0 hours.
            ->assertDontSee('>Marking</p>', false);
    }

    // Lecturer pages

    public function test_the_lecturer_summary_shows_marking_from_the_live_setting_for_a_draft(): void
    {
        $claim = $this->claim('draft', $this->markingAndInvigilation(), null);

        $this->assertReads($this->actingAs($this->lecturer)->get(route('lecturer.claims.summary', $claim)));

        AppSetting::set(AppSetting::SCRIPTS_PER_HOUR, '10');

        $this->actingAs($this->lecturer)->get(route('lecturer.claims.summary', $claim))
            ->assertSee('Marking: 30 scripts at 10 per hour = 3 hours');
    }

    public function test_the_lecturer_detail_uses_the_frozen_value_after_submission(): void
    {
        $claim = $this->claim('submitted', $this->markingAndInvigilation(), 6);
        AppSetting::set(AppSetting::SCRIPTS_PER_HOUR, '2');

        $this->assertReads($this->actingAs($this->lecturer)->get(route('lecturer.claims.show', $claim)));
    }

    // Reviewer pages

    public function test_the_hod_page_shows_marking_the_verification_line_and_the_invigilation_tag(): void
    {
        $claim = $this->claim('submitted', $this->markingAndInvigilation(), 6);
        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CS']);

        $response = $this->actingAs($hod)->get(route('hod.approvals.show', $claim));

        $this->assertReads($response);
        $response->assertSee('5 marking hours', false)
            ->assertSee('(30 scripts at 6 per hour)', false)
            ->assertSee('3 invigilation hours', false)
            ->assertSee('Deferred')
            ->assertDontSee('scheduled in this period');
    }

    public function test_the_dean_page_shows_marking_and_the_invigilation_tag(): void
    {
        $claim = $this->claim('hod_approved', $this->markingAndInvigilation(), 6);
        $dean = User::factory()->create(['role' => UserRole::Dean, 'school_code' => 'SCI']);

        $response = $this->actingAs($dean)->get(route('dean.approvals.show', $claim));

        $this->assertReads($response);
        $response->assertSee('5 marking hours', false)->assertSee('Deferred');
    }

    public function test_the_finance_page_shows_marking_and_the_invigilation_tag(): void
    {
        $claim = $this->claim('dean_approved', $this->markingAndInvigilation(), 6);
        $finance = User::factory()->create(['role' => UserRole::Finance]);

        $response = $this->actingAs($finance)->get(route('finance.approvals.show', $claim));

        $this->assertReads($response);
        $response->assertSee('5 marking hours', false)->assertSee('Deferred');
    }

    public function test_a_failed_live_timetable_call_shows_nothing_for_the_scheduled_line(): void
    {
        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3]],
        ]);
        Semester::create(['external_id' => 3, 'name' => 'Semester 1', 'start_date' => '2026-08-03', 'end_date' => '2026-12-18', 'status' => 'active']);
        $this->lecturer->update(['timetable_username' => 'enkhoma']);

        $claim = $this->claim('submitted', [
            ['source' => 'timetable', 'activity_type' => 'teaching', 'session_date' => '2026-11-02', 'day' => 'Monday',
                'module_code' => 'CS101', 'class_code' => 'BSE1', 'hours' => 2],
        ], 6, 2);
        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CS']);

        $this->actingAs($hod)->get(route('hod.approvals.show', $claim))
            ->assertOk()
            ->assertSee('teaching hours', false)
            ->assertDontSee('scheduled in this period');
    }

    // Older claims

    public function test_a_legacy_submitted_claim_shows_its_stored_hours_exactly_as_before(): void
    {
        $claim = $this->claim('submitted', [
            ['activity_type' => 'marking', 'hours' => 4, 'script_count' => 100, 'description' => 'End of semester marking'],
        ], null, 4);
        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CS']);

        $response = $this->actingAs($hod)->get(route('hod.approvals.show', $claim));

        $response->assertOk()
            ->assertSee('Extra duties')
            ->assertSee('4.00 hrs')
            ->assertSee('4 duty hours', false)
            ->assertDontSee('per hour =')
            ->assertDontSee('marking hours');

        $this->actingAs($this->lecturer)->get(route('lecturer.claims.show', $claim))
            ->assertOk()
            ->assertSee('4.00 hrs')
            ->assertDontSee('per hour =');
    }

    // PDF

    protected function pdfHtml(Claim $claim): string
    {
        return view('documents.claim-form', ['data' => app(ClaimDocumentBuilder::class)->build($claim)])->render();
    }

    public function test_the_pdf_combines_marking_into_one_line_and_adds_the_breakdown(): void
    {
        $claim = $this->claim('submitted', $this->markingAndInvigilation(), 6);

        $html = $this->pdfHtml($claim);

        // One combined line: the hours first, the total scripts once beneath.
        $this->assertSame(1, preg_match_all('/<td class="date-cell">Marking<\/td>\s*<td>5 hours<br><span class="cell-note">\(30 scripts marked\)<\/span><\/td>/', $html));
        $this->assertSame(1, substr_count($html, '30 scripts marked'));
        $this->assertMatchesRegularExpression('/Invigilation \(Deferred exam\), 10\/11\/2026<\/td>\s*<td>3<\/td>/', $html);
        $this->assertStringContainsString('Total contact hours of demonstrating/tutorials/lecturing', $html);
        // Zero components are left out of the breakdown.
        $this->assertStringContainsString('Made up of: Marking 5 hours, Invigilation (Deferred exam) 3 hours', $html);
        $this->assertStringNotContainsString('Teaching 0', $html);
        $this->assertStringNotContainsString('ODeL 0', $html);
    }

    public function test_the_pdf_uses_the_singular_for_one_hour_and_one_script(): void
    {
        // 6 scripts at 6 per hour is one hour of six scripts.
        $sixScripts = $this->claim('submitted', [
            ['activity_type' => 'marking', 'script_count' => 6],
        ], 6, 1);

        $this->assertMatchesRegularExpression(
            '/<td>1 hour<br><span class="cell-note">\(6 scripts marked\)<\/span><\/td>/',
            $this->pdfHtml($sixScripts)
        );

        // One script at one per hour is one hour of one script.
        $oneScript = $this->claim('submitted', [
            ['activity_type' => 'marking', 'script_count' => 1],
        ], 1, 1, 'CLM-2026-11-0002');

        $this->assertMatchesRegularExpression(
            '/<td>1 hour<br><span class="cell-note">\(1 script marked\)<\/span><\/td>/',
            $this->pdfHtml($oneScript)
        );
    }

    public function test_the_pdf_marking_hours_cell_keeps_the_hours_apart_from_the_smaller_note(): void
    {
        $html = $this->pdfHtml($this->claim('submitted', $this->markingAndInvigilation(), 6));

        $this->assertStringContainsString('.cell-note', $html);
        $this->assertMatchesRegularExpression('/\.cell-note\s*\{\s*font-size: 8pt;/', $html);
        // The hours are plain cell text, the note is the smaller span after a line break.
        $this->assertStringContainsString('<td>5 hours<br><span class="cell-note">', $html);
    }

    public function test_the_pdf_prints_no_empty_week_grid_without_timetable_sessions(): void
    {
        $claim = $this->claim('submitted', $this->markingAndInvigilation(), 6);

        $html = $this->pdfHtml($claim);

        $this->assertStringNotContainsString('WEEK ', $html);
        $this->assertStringContainsString('<th>No. of Hours</th>', $html);
    }

    public function test_a_plain_claim_pdf_prints_as_before(): void
    {
        $claim = $this->claim('submitted', [
            ['source' => 'timetable', 'activity_type' => 'teaching', 'session_date' => '2026-11-02', 'day' => 'Monday',
                'module_code' => 'CS101', 'class_code' => 'BSE1', 'hours' => 2],
            ['activity_type' => 'consultation', 'hours' => 2, 'description' => 'Student consultation'],
        ], 6, 4);

        $html = $this->pdfHtml($claim);

        $this->assertStringContainsString('WEEK ', $html);
        $this->assertStringContainsString('Consultation, Student consultation', $html);
        $this->assertStringNotContainsString('Made up of', $html);
        $this->assertStringNotContainsString('Marking', $html);
    }

    public function test_a_legacy_claim_pdf_keeps_its_marking_line_as_a_duty_with_stored_hours(): void
    {
        $claim = $this->claim('submitted', [
            ['activity_type' => 'marking', 'hours' => 4, 'description' => 'End of semester marking'],
        ], null, 4);

        $html = $this->pdfHtml($claim);

        $this->assertStringContainsString('Marking, End of semester marking', $html);
        $this->assertStringNotContainsString('scripts marked', $html);
        $this->assertStringNotContainsString('Made up of', $html);
    }

    // Cosmetic rules: the teaching card, the marking rows, PDF section (b)

    /**
     * @return array<string, array{string, string}>
     */
    public static function reviewPages(): array
    {
        return [
            'hod' => ['submitted', 'hod'],
            'dean' => ['hod_approved', 'dean'],
            'finance' => ['dean_approved', 'finance'],
        ];
    }

    protected function reviewUrl(string $role, Claim $claim): string
    {
        return route($role.'.approvals.show', $claim);
    }

    protected function reviewer(string $role): User
    {
        return match ($role) {
            'hod' => User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CS']),
            'dean' => User::factory()->create(['role' => UserRole::Dean, 'school_code' => 'SCI']),
            'finance' => User::factory()->create(['role' => UserRole::Finance]),
        };
    }

    /**
     * @return array<string, mixed>
     */
    protected function timetableRow(bool $confirmed): array
    {
        return ['source' => 'timetable', 'activity_type' => 'teaching', 'session_date' => '2026-11-02', 'day' => 'Monday',
            'module_code' => 'CS101', 'class_code' => 'BSE1', 'hours' => 2, 'confirmed' => $confirmed];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('reviewPages')]
    public function test_the_teaching_card_is_hidden_when_nothing_is_scheduled_or_claimed(string $status, string $role): void
    {
        $claim = $this->claim($status, $this->markingAndInvigilation(), 6);

        $this->actingAs($this->reviewer($role))->get($this->reviewUrl($role, $claim))
            ->assertOk()
            ->assertDontSee('Teaching sessions')
            ->assertDontSee('scheduled sessions');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('reviewPages')]
    public function test_the_teaching_card_stays_when_sessions_were_claimed(string $status, string $role): void
    {
        $claim = $this->claim($status, [$this->timetableRow(true)], 6, 2);

        $this->actingAs($this->reviewer($role))->get($this->reviewUrl($role, $claim))
            ->assertOk()
            ->assertSee('Teaching sessions')
            ->assertSee('1 claimed');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('reviewPages')]
    public function test_the_teaching_card_stays_when_sessions_were_scheduled_but_none_claimed(string $status, string $role): void
    {
        $claim = $this->claim($status, [$this->timetableRow(false), ['activity_type' => 'consultation', 'hours' => 1, 'description' => 'Consulting']], 6, 1);

        $this->actingAs($this->reviewer($role))->get($this->reviewUrl($role, $claim))
            ->assertOk()
            ->assertSee('Teaching sessions')
            ->assertSee('0 claimed');
    }

    public function test_a_single_marking_row_with_no_note_shows_only_the_summary_line(): void
    {
        $claim = $this->claim('submitted', [['activity_type' => 'marking', 'script_count' => 30]], 6, 5);

        $response = $this->actingAs($this->reviewer('hod'))->get($this->reviewUrl('hod', $claim))->assertOk();

        $response->assertSee('Marking: 30 scripts at 6 per hour = 5 hours');
        $response->assertDontSee('<ul class="mt-2 space-y-1">', false);
    }

    public function test_multiple_marking_rows_are_still_listed(): void
    {
        $claim = $this->claim('submitted', $this->markingAndInvigilation(), 6);

        $this->actingAs($this->reviewer('hod'))->get($this->reviewUrl('hod', $claim))
            ->assertOk()
            ->assertSee('<ul class="mt-2 space-y-1">', false)
            ->assertSee('10 scripts: CIS121 midterm');
    }

    public function test_a_single_marking_row_with_a_note_is_listed(): void
    {
        $claim = $this->claim('submitted', [['activity_type' => 'marking', 'script_count' => 30, 'description' => 'CIS121 final']], 6, 5);

        $this->actingAs($this->reviewer('hod'))->get($this->reviewUrl('hod', $claim))
            ->assertOk()
            ->assertSee('30 scripts: CIS121 final');
    }

    public function test_a_single_marking_row_with_an_evidence_file_is_listed_with_an_authorised_link(): void
    {
        $claim = $this->claim('submitted', [[
            'activity_type' => 'marking', 'script_count' => 30,
            'evidence_path' => 'claim-evidence/scripts.pdf', 'evidence_filename' => 'scripts.pdf',
        ]], 6, 5);
        $session = $claim->sessions()->sole();
        $link = route('claims.evidence', [$claim, $session]);

        $this->actingAs($this->reviewer('hod'))->get($this->reviewUrl('hod', $claim))
            ->assertOk()
            ->assertSee('<ul class="mt-2 space-y-1">', false)
            ->assertSee('scripts.pdf')
            ->assertSee($link, false)
            ->assertDontSee('/storage/claim-evidence', false);

        // The lecturer's own page links the same route, which authorises them as the owner.
        $this->actingAs($this->lecturer)->get(route('lecturer.claims.show', $claim))
            ->assertOk()
            ->assertSee($link, false)
            ->assertDontSee('/storage/claim-evidence', false);
    }

    public function test_the_pdf_leaves_out_the_course_table_without_timetable_sessions(): void
    {
        $html = $this->pdfHtml($this->claim('submitted', $this->markingAndInvigilation(), 6));

        $this->assertStringNotContainsString('(b) Details of demonstrating', $html);
        $this->assertStringNotContainsString('Number of students', $html);
        $this->assertStringContainsString('(c) Actual daily contact hours', $html);
    }

    public function test_the_pdf_keeps_the_course_table_with_timetable_sessions(): void
    {
        $html = $this->pdfHtml($this->claim('submitted', [$this->timetableRow(true)], 6, 2));

        $this->assertStringContainsString('(b) Details of demonstrating', $html);
        $this->assertStringContainsString('Number of students', $html);
    }

    public function test_the_pdf_keeps_the_course_table_when_sessions_exist_but_none_were_claimed(): void
    {
        $html = $this->pdfHtml($this->claim('submitted', [$this->timetableRow(false), ['activity_type' => 'consultation', 'hours' => 1, 'description' => 'Consulting']], 6, 1));

        $this->assertStringContainsString('(b) Details of demonstrating', $html);
    }
}
