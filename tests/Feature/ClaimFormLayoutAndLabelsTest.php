<?php

namespace Tests\Feature;

use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\Department;
use App\Models\School;
use App\Models\Semester;
use App\Models\TimetableLecturer;
use App\Models\User;
use App\Services\ClaimDocumentBuilder;
use App\Services\LecturerClaimsOverviewBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * The draft link, the semester label shapes and selects, department codes,
 * and the claim form's one-page fit and continuation pages.
 */
class ClaimFormLayoutAndLabelsTest extends TestCase
{
    use RefreshDatabase;

    protected int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-15 10:00:00');
        School::create(['id' => 1, 'code' => 'SCI', 'name' => 'School of Science']);
        Department::create(['id' => 1, 'code' => 'CIS', 'name' => 'Computer and Information Systems', 'school_code' => 'SCI']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function lecturer(array $attributes = []): User
    {
        $username = $attributes['timetable_username'] ?? 'tt'.(++$this->seq);
        TimetableLecturer::create(['username' => $username, 'modules' => []]);

        return User::factory()->create($attributes + [
            'role' => UserRole::Lecturer, 'department_code' => 'CIS', 'name' => 'Grace Phiri', 'qualification' => 'Bachelors',
            'timetable_username' => $username,
            'bank_name' => 'NBM', 'bank_branch' => 'Chichiri', 'account_number' => '1234567890', 'account_holder_name' => 'Grace Phiri',
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows  sessions, added while it is still a draft
     */
    protected function claim(User $lecturer, string $status, string $start = '2026-08-01', string $end = '2026-08-31', array $rows = []): Claim
    {
        $this->seq++;
        $claim = Claim::create(['lecturer_id' => $lecturer->id, 'period_type' => 'monthly', 'period_start' => $start, 'period_end' => $end, 'period_label' => Carbon::parse($start)->format('F Y'), 'status' => 'draft']);

        foreach ($rows as $row) {
            $claim->sessions()->create($row);
        }

        if ($status !== 'draft') {
            Claim::whereKey($claim->id)->update([
                'status' => $status, 'reference' => sprintf('CLM-2026-08-%04d', $this->seq), 'submitted_at' => '2026-11-05 08:00:00',
                'qualification_snapshot' => 'Bachelors', 'rate_snapshot' => 8000, 'scripts_per_hour_snapshot' => 6,
                'total_hours' => 4, 'total_amount' => 32000,
                'bank_name_snapshot' => 'NBM', 'bank_branch_snapshot' => 'Chichiri', 'account_number_snapshot' => '1234567890', 'account_holder_name_snapshot' => 'Grace Phiri',
            ]);
        }

        return $claim->fresh();
    }

    // A. The draft link

    public function test_one_draft_links_straight_to_its_own_page(): void
    {
        $lecturer = $this->lecturer();
        $draft = $this->claim($lecturer, 'draft', '2026-09-01', '2026-09-30');
        $someoneElses = $this->claim($this->lecturer(['name' => 'Other Person']), 'draft', '2026-10-01', '2026-10-31');

        $data = app(LecturerClaimsOverviewBuilder::class)->build($lecturer);

        $this->assertSame(route('lecturer.claims.sessions', ['period' => $draft->periodKey()]), $data->draftUrl);
        $this->assertStringNotContainsString(rawurlencode($someoneElses->periodKey()), (string) $data->draftUrl);

        $html = $this->actingAs($lecturer)->get(route('lecturer.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('Continue your draft', $html);
        $this->assertStringContainsString('href="'.e($data->draftUrl).'"', $html);

        // And the page it opens is that lecturer's own draft.
        $this->actingAs($lecturer)->get($data->draftUrl)->assertOk();
    }

    public function test_several_drafts_link_to_the_list_with_an_anchor_that_scrolls_to_it(): void
    {
        $lecturer = $this->lecturer();
        $this->claim($lecturer, 'draft', '2026-09-01', '2026-09-30');
        $this->claim($lecturer, 'draft', '2026-10-01', '2026-10-31');

        $this->assertNull(app(LecturerClaimsOverviewBuilder::class)->build($lecturer)->draftUrl);

        $html = $this->actingAs($lecturer)->get(route('lecturer.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('#claims-list', $html);
        $this->assertStringContainsString('id="claims-list"', $html);
        $this->assertStringContainsString(':target', $html);
        $this->assertStringContainsString('2 drafts', $html);
    }

    // B. Labels

    public function test_label_shapes_never_repeat_the_number_in_the_year(): void
    {
        $label = fn (array $attributes) => (new Semester($attributes))->fullLabel();

        $this->assertSame('Semester 1 (2026/2027)', $label(['name' => 'Semester 1, 2026/2027']));
        $this->assertSame('Semester 1 (2026/2027)', $label(['name' => 'Semester 1 2026/2027']));
        $this->assertSame('Semester 2 (2025/2026)', $label(['name' => 'Semester 2, 2025/2026', 'semester_number' => 2]));
        // An admin-set number wins over the one in the name.
        $this->assertSame('Semester 2 (2026/2027)', $label(['name' => 'Semester 1, 2026/2027', 'semester_number' => 2]));
        $this->assertSame('Semester 1 (2025/2026)', $label(['name' => 'Semester , 2025/2026', 'semester_number' => 1]));
        $this->assertSame('Semester 2', $label(['name' => 'Semester', 'semester_number' => 2]));
        $this->assertSame('Semester 2025/2026', $label(['name' => 'Semester , 2025/2026']));

        foreach (['Semester 1, 2026/2027', 'Semester 2 , 2025/2026', 'Semester , 2026/2027'] as $name) {
            $this->assertDoesNotMatchRegularExpression('/\(\d+ /', $label(['name' => $name, 'semester_number' => 1]));
        }

        $picker = (new Semester(['name' => 'Semester 2, 2025/2026', 'semester_number' => 2]))->pickerLabel();
        $this->assertSame('Semester 2, 2025/2026', $picker);
    }

    public function test_the_lecturer_tile_shows_the_label_as_its_own_line_not_in_brackets(): void
    {
        Semester::create(['external_id' => 3, 'name' => 'Semester 1, 2026/2027', 'start_date' => '2026-08-02T22:00:00Z', 'end_date' => '2026-10-29T22:00:00Z', 'status' => 'active', 'semester_number' => 1]);
        $lecturer = $this->lecturer(['timetable_username' => 'u1']);
        $claim = $this->claim($lecturer, 'paid', '2026-08-01', '2026-08-31', [
            ['source' => 'timetable', 'activity_type' => 'teaching', 'session_date' => '2026-08-03', 'module_code' => 'CS1', 'class_code' => 'B1', 'time' => '07:30 - 09:20', 'semester_id' => 3, 'hours' => 2, 'confirmed' => true],
        ]);
        Claim::whereKey($claim->id)->update(['paid_at' => '2026-11-10 09:00:00']);

        $html = $this->actingAs($lecturer)->get(route('lecturer.dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('Semester 1 (2026/2027)', $html);
        $this->assertStringNotContainsString('Paid this semester (', $html);
        $this->assertStringNotContainsString('(Semester', $html);
        $this->assertStringNotContainsString('(1 2026', $html);
        $this->assertMatchesRegularExpression('~Paid this semester</dt>\s*<dd class="text-xs text-gray-500">Semester 1 \(2026/2027\)</dd>~', $html);
    }

    public function test_every_semester_select_has_room_for_its_label_and_the_chevron(): void
    {
        Semester::create(['external_id' => 3, 'name' => 'Semester 1, 2026/2027', 'start_date' => '2026-08-02T22:00:00Z', 'end_date' => '2026-10-29T22:00:00Z', 'status' => 'active']);
        Semester::create(['external_id' => 2, 'name' => 'Semester 2, 2025/2026', 'start_date' => '2026-08-02T22:00:00Z', 'end_date' => '2026-10-29T22:00:00Z', 'status' => 'active']);
        $lecturer = $this->lecturer();

        foreach ([3, 2] as $id) {
            $this->claim($lecturer, 'submitted', '2026-0'.(4 + $id).'-01', '2026-0'.(4 + $id).'-28', [
                ['source' => 'timetable', 'activity_type' => 'teaching', 'session_date' => '2026-0'.(4 + $id).'-03', 'module_code' => 'M'.$id, 'class_code' => 'B1', 'time' => '07:30 - 09:20', 'semester_id' => $id, 'hours' => 2, 'confirmed' => true],
            ]);
        }

        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CIS']);
        $dean = User::factory()->create(['role' => UserRole::Dean, 'school_code' => 'SCI']);

        foreach ([[$hod, route('hod.approvals')], [$dean, route('dean.approvals')]] as [$user, $url]) {
            $html = $this->actingAs($user)->get($url)->assertOk()->getContent();

            $this->assertStringContainsString('class="semester-select', $html);
            $this->assertStringContainsString('pr-10', $html);
            $this->assertStringContainsString('sm:min-w-[18rem]', $html);
            $this->assertStringContainsString('Semester 1 (2026/2027)', $html);
            $this->assertStringContainsString('Semester 2 (2025/2026)', $html);
            $this->assertDoesNotMatchRegularExpression('/Semester \d \(\d [0-9]{4}/', $html);
        }
    }

    public function test_the_admin_semesters_help_no_longer_mentions_the_short_label(): void
    {
        $html = $this->actingAs(User::factory()->admin()->create())->get(route('admin.semesters.index'))->assertOk()->getContent();

        $this->assertStringNotContainsString('"Sem 1"', $html);
        $this->assertStringContainsString('Set the semester number for each synced academic year.', $html);
    }

    // C. Department code

    public function test_department_lists_show_the_code_with_the_name_on_hover(): void
    {
        $lecturer = $this->lecturer();
        $claim = $this->claim($lecturer, 'hod_approved');
        ClaimApproval::create(['claim_id' => $claim->id, 'approver_id' => null, 'stage' => ApprovalStage::Dean, 'decision' => null]);
        $this->claim($lecturer, 'dean_approved', '2026-09-01', '2026-09-30');

        $dean = User::factory()->create(['role' => UserRole::Dean, 'school_code' => 'SCI']);
        $finance = User::factory()->create(['role' => UserRole::Finance]);
        $second = Claim::where('status', 'dean_approved')->first();
        ClaimApproval::create(['claim_id' => $second->id, 'approver_id' => null, 'stage' => ApprovalStage::Finance, 'decision' => null]);

        $span = '<span title="Computer and Information Systems">CIS</span>';

        $this->actingAs($dean)->get(route('dean.approvals'))->assertOk()->assertSee($span, false);
        $this->actingAs($finance)->get(route('finance.approvals'))->assertOk()->assertSee($span, false);

        // With no code the full name stands alone.
        $this->assertSame('No department', trim(view('partials.department-label', ['code' => '', 'name' => 'No department'])->render()));
        $this->assertSame('Computer Science', trim(view('partials.department-label', ['code' => null, 'name' => 'Computer Science'])->render()));
    }

    // D. The claim form

    protected function monthlyClaim(string $kind): Claim
    {
        $lecturer = $this->lecturer();
        $rows = [];

        $weeks = $kind === 'fifteen' ? 15 : 3;
        $courses = [['BSE1', 'CS101', 'Intro to Computing'], ['BSE2', 'CS102', 'Programming'], ['BIS1', 'IS201', 'Information Systems']];
        $start = Carbon::parse('2026-08-03');

        for ($w = 0; $w < $weeks; $w++) {
            foreach ([0, 2, 3, 4] as $k => $offset) {
                if ($kind === 'light' && ($w > 0 || $k > 2)) {
                    continue;
                }

                [$class, $module, $name] = $courses[$k % ($kind === 'light' ? 1 : 3)];
                $d = $start->copy()->addWeeks($w)->addDays($offset);

                $rows[] = ['source' => 'timetable', 'activity_type' => 'teaching', 'session_date' => $d->toDateString(), 'day' => $d->format('l'), 'time' => '07:30 - 09:20', 'module_code' => $module, 'module_name' => $name, 'class_code' => $class, 'hours' => 2, 'confirmed' => true];
            }
        }

        $manual = ['source' => 'manual', 'confirmed' => true, 'module_code' => null, 'class_code' => null];

        if ($kind !== 'light') {
            foreach ([['exam', '2026-08-24', 2], ['deferred', '2026-08-26', 3], ['supplementary', '2026-08-28', 1]] as [$type, $date, $hours]) {
                $rows[] = $manual + ['activity_type' => 'invigilation', 'invigilation_type' => $type, 'session_date' => $date, 'hours' => $hours];
            }
            $rows[] = $manual + ['activity_type' => 'marking', 'script_count' => 30, 'hours' => 0];
            $rows[] = $manual + ['activity_type' => 'consultation', 'hours' => 2, 'description' => 'Advice'];

            foreach ([['2026-08-08', 'CIS-DMS-321', 'Database Management Systems', 'BIS2O'], ['2026-08-15', 'CIS-NET-221', 'Computer Networks', 'BIT2O'], ['2026-08-22', 'CIS-SEC-411', 'Information Security', 'BIS4O']] as [$date, $code, $name, $class]) {
                $rows[] = ['source' => 'manual', 'confirmed' => true, 'activity_type' => 'other', 'is_odel' => true, 'session_date' => $date, 'module_code' => $code, 'module_name' => $name, 'class_code' => $class, 'hours' => 3, 'description' => 'Block session'];
            }
        }

        $claim = $this->claim($lecturer, 'paid', '2026-08-01', '2026-08-31', $rows);
        Claim::whereKey($claim->id)->update(['paid_at' => '2026-11-10 09:00:00']);

        return $claim->fresh();
    }

    /** @return array{pdf: string, pages: int, texts: array<int, string>} */
    protected function pdf(Claim $claim): array
    {
        $builder = app(ClaimDocumentBuilder::class);
        $bytes = $builder->pdf($builder->build($claim))->output();

        // The page content streams, inflated, so the text drawn on each can be read.
        preg_match_all('/stream\r?\n(.*?)endstream/s', $bytes, $m);
        $texts = [];
        foreach ($m[1] as $stream) {
            $plain = @gzuncompress($stream);
            if ($plain !== false && str_contains($plain, 'BT') && str_contains($plain, 'TJ')) {
                $texts[] = $plain;
            }
        }

        return ['pdf' => $bytes, 'pages' => preg_match_all('/\/Type\s*\/Page(?![s])/', $bytes), 'texts' => $texts];
    }

    public function test_a_light_monthly_claim_is_one_page_with_the_qr_and_note_in_the_header(): void
    {
        $claim = $this->monthlyClaim('light');
        $result = $this->pdf($claim);

        $this->assertSame(1, $result['pages']);

        $html = view('documents.claim-form', ['data' => app(ClaimDocumentBuilder::class)->build($claim)])->render();
        $this->assertStringContainsString('class="header-qr"', $html);
        $this->assertStringContainsString('System-generated document, no physical signature required', $html);
        $this->assertStringNotContainsString('<footer', $html);
        // The note and the QR come before the form's own content.
        $this->assertLessThan(strpos($html, '(a)'), strpos($html, 'System-generated document'));
        $this->assertLessThan(strpos($html, '(a)'), strpos($html, 'Scan to verify this claim'));
    }

    public function test_a_heavy_monthly_claim_with_three_courses_odel_marking_and_invigilation_is_one_page(): void
    {
        $claim = $this->monthlyClaim('heavy');

        $this->assertSame(1, $this->pdf($claim)['pages']);
    }

    public function test_a_fifteen_week_claim_paginates_with_a_running_header_and_unsplit_weeks(): void
    {
        $claim = $this->monthlyClaim('fifteen');
        $result = $this->pdf($claim);

        $this->assertGreaterThanOrEqual(2, $result['pages']);
        // No page holds only a closing remark: each page has its own stream of week
        // tables or totals, so the page count equals the count of such streams.
        $withContent = collect($result['texts'])->filter(fn ($t) => str_contains($t, 'WEEK') || str_contains($t, 'Rate per hour'));
        $this->assertCount($result['pages'], $withContent);

        // Every week table keeps its heading and all its dates on one page.
        $data = app(ClaimDocumentBuilder::class)->build($claim);
        foreach ($data->weeks as $week) {
            $heading = 'WEEK '.$week['start']->format('d/m');
            $holders = collect($result['texts'])->filter(fn ($t) => str_contains($t, $heading));
            $this->assertCount(1, $holders, "{$heading} appears on exactly one page");

            foreach ($week['days'] as $day) {
                $this->assertStringContainsString($day['date']->format('d/m/Y'), $holders->first(), "{$heading} is split");
            }
        }

        // The totals and the approvals sit together on one page.
        $closing = collect($result['texts'])->filter(fn ($t) => str_contains($t, 'Total contact hours'));
        $this->assertCount(1, $closing);
        foreach (['Rate per hour', 'Signature of Claimant', 'The Director of Finance'] as $part) {
            $this->assertStringContainsString($part, $closing->first());
        }

        // The running header: "Page x of y" on every page, and the reference and
        // claimant on each page after the first.
        $last = $result['pages'];
        $all = implode("\n", $result['texts']);
        $first = collect($result['texts'])->first(fn ($t) => str_contains($t, 'BANK ACCOUNT DETAILS'));

        $this->assertStringContainsString("Page 1 of {$last}", $first);
        $this->assertStringNotContainsString(' | Grace Phiri', $first);

        foreach (range(2, $last) as $page) {
            $this->assertStringContainsString("Page {$page} of {$last}", $all);
        }

        $this->assertSame($last - 1, substr_count($all, 'Claim '.$claim->reference.' | Grace Phiri'));
    }

    public function test_a_one_page_form_has_no_running_header(): void
    {
        $data = app(ClaimDocumentBuilder::class)->build($this->monthlyClaim('light'));

        $this->assertSame(['left' => '', 'right' => ''], ClaimDocumentBuilder::runningHeader($data, 1, 1));
        $this->assertSame(['left' => '', 'right' => 'Page 1 of 3'], ClaimDocumentBuilder::runningHeader($data, 1, 3));
        $this->assertSame('Page 2 of 3', ClaimDocumentBuilder::runningHeader($data, 2, 3)['right']);
        $this->assertStringContainsString('Grace Phiri', ClaimDocumentBuilder::runningHeader($data, 2, 3)['left']);
    }

    public function test_the_crest_is_between_75_and_80_points_on_a_normal_form(): void
    {
        $html = view('documents.claim-form', ['data' => app(ClaimDocumentBuilder::class)->build($this->monthlyClaim('light'))])->render();

        preg_match('/img\.crest \{[^}]*width: (\d+)px;\s*height: (\d+)px;/s', $html, $m);

        // dompdf px are 0.75 pt.
        $this->assertEqualsWithDelta(77.0, (int) $m[2] * 0.75, 3.0);
        $this->assertSame($m[1], $m[2]);
    }
}
