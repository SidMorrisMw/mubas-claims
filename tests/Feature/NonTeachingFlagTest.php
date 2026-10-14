<?php

namespace Tests\Feature;

use App\Enums\ApprovalDecision;
use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\Department;
use App\Models\NonTeachingPeriod;
use App\Models\User;
use App\Services\ClaimDocumentBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sessions claimed on a non-teaching day are flagged for reviewers, on
 * the lecturer's own views and on the PDF, using only the period name and
 * reason stored with each session. A claim with none renders as before.
 */
class NonTeachingFlagTest extends TestCase
{
    use RefreshDatabase;

    private const PERIOD = 'Midsemester Break';

    private const REASON = 'Make-up class agreed with the HOD.';

    protected function setUp(): void
    {
        parent::setUp();

        Department::firstOrCreate(
            ['code' => 'CSIS'],
            ['id' => 1, 'name' => 'Computer Science', 'school_code' => 'SCI']
        );
    }

    /**
     * A claim at the given status with two claimed timetable sessions
     * (3 hours each, 2 and 9 Sept) and one unclaimed one. When
     * $withOverride is true the 9 Sept session carries a stored override.
     */
    protected function makeClaim(bool $withOverride, string $status = 'submitted'): Claim
    {
        $lecturer = User::factory()->create([
            'role' => UserRole::Lecturer,
            'department_code' => 'CSIS',
            'qualification' => 'Bachelors',
        ]);

        $claim = Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'period_label' => 'September 2026',
            'status' => 'draft',
            'qualification_snapshot' => 'Bachelors',
            'rate_snapshot' => 8000,
            'bank_name_snapshot' => 'National Bank of Malawi',
            'bank_branch_snapshot' => 'Chichiri',
            'account_number_snapshot' => '1234567890',
            'account_holder_name_snapshot' => $lecturer->name,
            'total_hours' => 6,
            'total_amount' => 48000,
            'reference' => 'CLM-2026-09-'.random_int(1000, 9999),
            'submitted_at' => now(),
        ]);

        $session = fn (string $date, bool $confirmed, array $extra = []) => $claim->sessions()->create(array_merge([
            'source' => 'timetable', 'activity_type' => 'teaching', 'session_date' => $date,
            'day' => 'Wednesday', 'time' => '07:30 - 10:30', 'module_code' => 'CS101', 'module_name' => 'Intro to SE',
            'class_code' => 'BSE1', 'hours' => 3, 'confirmed' => $confirmed, 'student_count' => 40,
        ], $extra));

        $session('2026-09-02', true);
        $session('2026-09-09', true, $withOverride
            ? ['override_reason' => self::REASON, 'override_period_name' => self::PERIOD]
            : []);
        $session('2026-09-16', false);

        // Sessions can only be written while the claim is still a draft.
        if ($status !== 'draft') {
            $claim->status = $status;
            $claim->save();
        }

        $approval = fn (ApprovalStage $stage, bool $decided) => ClaimApproval::create([
            'claim_id' => $claim->id,
            'approver_id' => $decided ? User::factory()->create(['role' => UserRole::from($stage->value)])->id : null,
            'stage' => $stage,
            'decision' => $decided ? ApprovalDecision::Approved : null,
            'comment' => null,
            'decided_at' => $decided ? now()->subDay() : null,
        ]);

        match ($status) {
            'submitted' => $approval(ApprovalStage::Hod, false),
            'hod_approved' => [$approval(ApprovalStage::Hod, true), $approval(ApprovalStage::Dean, false)],
            'dean_approved' => [$approval(ApprovalStage::Hod, true), $approval(ApprovalStage::Dean, true), $approval(ApprovalStage::Finance, false)],
            default => null,
        };

        return $claim;
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    protected function reviewers(): array
    {
        return [
            'hod' => [UserRole::Hod->value, 'submitted', 'hod.approvals.show'],
            'dean' => [UserRole::Dean->value, 'hod_approved', 'dean.approvals.show'],
            'finance' => [UserRole::Finance->value, 'dean_approved', 'finance.approvals.show'],
        ];
    }

    protected function reviewer(string $role): User
    {
        return User::factory()->create([
            'role' => $role,
            'department_code' => $role === 'hod' ? 'CSIS' : null,
            'school_code' => $role === 'dean' ? 'SCI' : null,
        ]);
    }

    public function test_reviewers_see_the_flag_only_when_overrides_exist(): void
    {
        foreach ($this->reviewers() as [$role, $status, $routeName]) {
            $flagged = $this->makeClaim(withOverride: true, status: $status);
            $plain = $this->makeClaim(withOverride: false, status: $status);
            $user = $this->reviewer($role);

            $response = $this->actingAs($user)->get(route($routeName, $flagged));

            $response->assertOk();
            $response->assertSee('1 session claimed on non-teaching days');
            $response->assertSee(self::PERIOD);
            $response->assertSee(self::REASON);
            $response->assertSee('Non-teaching day');
            $response->assertSee('Wed, 09 Sep 2026');

            $this->actingAs($user)->get(route($routeName, $plain))
                ->assertOk()
                ->assertDontSee('claimed on non-teaching days')
                ->assertDontSee('Non-teaching day')
                ->assertDontSee(self::PERIOD);
        }
    }

    public function test_the_callout_hours_are_part_of_the_total_not_added_to_it(): void
    {
        $claim = $this->makeClaim(withOverride: true);

        $response = $this->actingAs($this->reviewer('hod'))->get(route('hod.approvals.show', $claim));

        $response->assertOk();
        // 2 claimed sessions of 3 hours: the 3 override hours sit inside 6.
        $response->assertSee('These hours are already included in the total.');
        $this->assertEquals(6.0, (float) $claim->fresh()->total_hours);
    }

    public function test_stored_values_are_used_so_a_changed_or_removed_period_changes_nothing(): void
    {
        $claim = $this->makeClaim(withOverride: true);
        $period = NonTeachingPeriod::create(['name' => self::PERIOD, 'start_date' => '2026-09-09', 'end_date' => '2026-09-09']);
        $hod = $this->reviewer('hod');

        $period->update(['name' => 'Renamed later']);
        $this->actingAs($hod)->get(route('hod.approvals.show', $claim))
            ->assertOk()
            ->assertSee(self::PERIOD)
            ->assertDontSee('Renamed later')
            ->assertSee(self::REASON);

        $period->delete();
        $this->actingAs($hod)->get(route('hod.approvals.show', $claim))
            ->assertOk()
            ->assertSee('1 session claimed on non-teaching days')
            ->assertSee(self::PERIOD)
            ->assertSee(self::REASON);

        $html = view('documents.claim-form', ['data' => app(ClaimDocumentBuilder::class)->build($claim)])->render();
        $this->assertStringContainsString(self::PERIOD, $html);
        $this->assertStringContainsString(self::REASON, $html);
    }

    public function test_a_period_added_later_does_not_flag_a_submitted_claim(): void
    {
        $claim = $this->makeClaim(withOverride: false);
        NonTeachingPeriod::create(['name' => 'Added after submission', 'start_date' => '2026-09-01', 'end_date' => '2026-09-30']);

        $this->actingAs($this->reviewer('hod'))->get(route('hod.approvals.show', $claim))
            ->assertOk()
            ->assertDontSee('Added after submission')
            ->assertDontSee('claimed on non-teaching days');

        $html = view('documents.claim-form', ['data' => app(ClaimDocumentBuilder::class)->build($claim)])->render();
        $this->assertStringNotContainsString('Added after submission', $html);
        $this->assertStringNotContainsString('non-teaching', strtolower($html));
    }

    public function test_the_lecturer_sees_the_flag_on_their_submitted_claim(): void
    {
        $flagged = $this->makeClaim(withOverride: true);
        $plain = $this->makeClaim(withOverride: false);

        $this->actingAs($flagged->lecturer)->get(route('lecturer.claims.show', $flagged))
            ->assertOk()
            ->assertSee('1 session claimed on non-teaching days')
            ->assertSee(self::PERIOD)
            ->assertSee(self::REASON);

        $this->actingAs($plain->lecturer)->get(route('lecturer.claims.show', $plain))
            ->assertOk()
            ->assertDontSee('claimed on non-teaching days')
            ->assertDontSee('Non-teaching day');
    }

    public function test_the_lecturer_sees_the_flag_on_the_draft_summary(): void
    {
        $claim = $this->makeClaim(withOverride: true, status: 'draft');
        $claim->lecturer->forceFill([
            'bank_name' => 'National Bank of Malawi', 'bank_branch' => 'Chichiri',
            'account_number' => '1234567890', 'account_holder_name' => 'Holder',
        ])->save();

        $this->actingAs($claim->lecturer)->get(route('lecturer.claims.summary', $claim))
            ->assertOk()
            ->assertSee('1 session claimed on non-teaching days')
            ->assertSee(self::REASON);
    }

    public function test_the_pdf_lists_the_sessions_only_when_overrides_exist(): void
    {
        $flagged = $this->makeClaim(withOverride: true);
        $plain = $this->makeClaim(withOverride: false);

        $html = view('documents.claim-form', ['data' => app(ClaimDocumentBuilder::class)->build($flagged)])->render();

        $this->assertStringContainsString('Sessions on non-teaching days', $html);
        $this->assertMatchesRegularExpression('/09\/09\/2026<\/td>\s*<td>BSE1<\/td>\s*<td>3<\/td>\s*<td>'.preg_quote(self::PERIOD, '/').'<\/td>\s*<td>'.preg_quote(self::REASON, '/').'<\/td>/', $html);

        $plainHtml = view('documents.claim-form', ['data' => app(ClaimDocumentBuilder::class)->build($plain)])->render();

        $this->assertStringNotContainsString('Sessions on non-teaching days', $plainHtml);
        $this->assertStringNotContainsString('override-block', str_replace('.override-block', '', $plainHtml));
    }

    public function test_the_new_markup_carries_no_bank_or_signature_data(): void
    {
        $claim = $this->makeClaim(withOverride: true);

        $callout = view('components.non-teaching-callout', ['sessions' => $claim->sessions()->whereNotNull('override_reason')->get()])->render();

        $this->assertStringNotContainsString('1234567890', $callout);
        $this->assertStringNotContainsString('National Bank', $callout);
        $this->assertStringNotContainsString('signature', strtolower($callout));
    }
}
