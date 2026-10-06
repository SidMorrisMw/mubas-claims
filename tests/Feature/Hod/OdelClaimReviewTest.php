<?php

namespace Tests\Feature\Hod;

use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase N: ODeL sessions must be visible on the HOD review page, clearly
 * labelled ODeL and distinct from both timetable sessions and ordinary
 * duties, and the verification banner must call out ODeL hours rather
 * than silently fold them into "duty hours". A claim with no ODeL
 * sessions must render identically to before Phase N existed.
 */
class OdelClaimReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function makeHod(string $departmentCode = 'CS'): User
    {
        return User::factory()->create(['role' => UserRole::Hod, 'department_code' => $departmentCode]);
    }

    /**
     * Built as a draft first (sessions can only be created while a claim
     * is editable), then flipped to submitted — the same sequence the
     * real builder-to-submission flow follows.
     */
    protected function makeSubmittedClaim(string $departmentCode, bool $withOdelSession): Claim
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
            'status' => 'draft',
            'reference' => 'CLM-2026-08-'.random_int(1000, 9999),
        ]);

        $claim->sessions()->create([
            'source' => 'timetable',
            'activity_type' => 'teaching',
            'session_date' => '2026-08-03',
            'day' => 'Monday',
            'module_code' => 'CS101',
            'class_code' => 'BSE1',
            'hours' => 10,
            'confirmed' => true,
        ]);

        $claim->sessions()->create([
            'source' => 'manual',
            'activity_type' => 'marking',
            'is_odel' => false,
            'hours' => 2,
            'description' => 'End of semester marking',
            'confirmed' => true,
        ]);

        if ($withOdelSession) {
            Semester::create([
                'external_id' => 3, 'name' => 'Semester , 2026/2027', 'start_date' => '2026-08-01',
                'end_date' => '2026-12-15', 'status' => 'active', 'semester_number' => 1,
            ]);

            $claim->sessions()->create([
                'source' => 'manual',
                'activity_type' => 'other',
                'is_odel' => true,
                'session_date' => '2026-08-15',
                'module_code' => 'CIS-DMS-321',
                'module_name' => 'Database Management Systems',
                'class_code' => 'BIS2',
                'semester_id' => 3,
                'semester_name' => 'Semester 1 (2026/2027)',
                'description' => 'Weekend block session',
                'hours' => 3,
                'confirmed' => true,
            ]);
        }

        $claim->status = 'submitted';
        $claim->submitted_at = now();
        $claim->qualification_snapshot = 'Bachelors';
        $claim->rate_snapshot = 8000;
        $claim->total_hours = $withOdelSession ? 15 : 12;
        $claim->total_amount = $claim->total_hours * 8000;
        $claim->save();

        ClaimApproval::create(['claim_id' => $claim->id, 'stage' => ApprovalStage::Hod]);

        return $claim;
    }

    public function test_the_verification_banner_calls_out_odel_hours_when_present(): void
    {
        $hod = $this->makeHod();
        $claim = $this->makeSubmittedClaim('CS', withOdelSession: true);

        $response = $this->actingAs($hod)->get(route('hod.approvals.show', $claim));

        $response->assertOk();
        $response->assertSee('This claim has <strong class="text-gray-900">10 teaching hours</strong>,', false);
        $response->assertSee('<strong class="text-gray-900">2 duty hours</strong>', false);
        $response->assertSee('<strong class="text-gray-900">3 ODeL hours</strong>', false);
    }

    /**
     * The exact pre-Phase-N sentence, unchanged — a claim with no ODeL
     * sessions must never show ODeL wording in the banner.
     */
    public function test_the_verification_banner_is_unchanged_without_odel_sessions(): void
    {
        $hod = $this->makeHod();
        $claim = $this->makeSubmittedClaim('CS', withOdelSession: false);

        $response = $this->actingAs($hod)->get(route('hod.approvals.show', $claim));

        $response->assertOk();
        $response->assertDontSee('ODeL hours', false);
        $response->assertSee('<strong class="text-gray-900">10 teaching hours</strong>', false);
        $response->assertSee('<strong class="text-gray-900">2 duty hours</strong>.', false);
    }

    public function test_the_review_page_shows_the_odel_block_labelled_odel_with_its_details(): void
    {
        $hod = $this->makeHod();
        $claim = $this->makeSubmittedClaim('CS', withOdelSession: true);

        $response = $this->actingAs($hod)->get(route('hod.approvals.show', $claim));

        $response->assertOk();
        $response->assertSee('ODeL sessions');
        $response->assertSeeInOrder(['ODeL', 'Database Management Systems', 'CIS-DMS-321', 'BIS2']);
        $response->assertDontSee('Semester 1 (2026/2027)');
        $response->assertSee('Weekend block session');
        $response->assertSee('3.00 hrs', false);
    }

    /**
     * No ODeL session on this claim means no ODeL block at all, not an
     * empty one — the HOD review page for a non-ODeL lecturer must read
     * exactly as it did before Phase N.
     */
    public function test_the_review_page_shows_no_odel_block_without_odel_sessions(): void
    {
        $hod = $this->makeHod();
        $claim = $this->makeSubmittedClaim('CS', withOdelSession: false);

        $response = $this->actingAs($hod)->get(route('hod.approvals.show', $claim));

        $response->assertOk();
        $response->assertDontSee('ODeL sessions');
        $response->assertDontSee('ODeL', false);
    }
}
