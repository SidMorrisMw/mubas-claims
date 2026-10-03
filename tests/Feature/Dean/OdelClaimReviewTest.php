<?php

namespace Tests\Feature\Dean;

use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\Department;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase N: the Dean's review page duplicates the same ODeL block and
 * verification banner as the HOD's (by design, see ClaimReviewBuilder) —
 * a smoke test here, not the full assertion set already covered in
 * Tests\Feature\Hod\OdelClaimReviewTest, to catch the two templates
 * drifting apart rather than re-prove the underlying logic.
 */
class OdelClaimReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function makeSubmittedClaim(bool $withOdelSession): array
    {
        Department::create(['code' => 'CS', 'name' => 'Computer Science', 'school_code' => 'SOST']);
        $dean = User::factory()->create(['role' => UserRole::Dean, 'school_code' => 'SOST']);

        $lecturer = User::factory()->create([
            'role' => UserRole::Lecturer,
            'department_code' => 'CS',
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
            'source' => 'timetable', 'activity_type' => 'teaching', 'session_date' => '2026-08-03',
            'day' => 'Monday', 'module_code' => 'CS101', 'class_code' => 'BSE1', 'hours' => 10, 'confirmed' => true,
        ]);

        if ($withOdelSession) {
            Semester::create([
                'external_id' => 3, 'name' => 'Semester , 2026/2027', 'start_date' => '2026-08-01',
                'end_date' => '2026-12-15', 'status' => 'active', 'semester_number' => 1,
            ]);

            $claim->sessions()->create([
                'source' => 'manual', 'activity_type' => 'other', 'is_odel' => true,
                'session_date' => '2026-08-15', 'module_code' => 'CIS-DMS-321',
                'module_name' => 'Database Management Systems', 'class_code' => 'BIS2',
                'semester_id' => 3, 'semester_name' => 'Semester 1 (2026/2027)',
                'description' => 'Weekend block session', 'hours' => 3, 'confirmed' => true,
            ]);
        }

        $claim->status = 'hod_approved';
        $claim->qualification_snapshot = 'Bachelors';
        $claim->rate_snapshot = 8000;
        $claim->total_hours = $withOdelSession ? 13 : 10;
        $claim->total_amount = $claim->total_hours * 8000;
        $claim->save();

        ClaimApproval::create([
            'claim_id' => $claim->id, 'stage' => ApprovalStage::Hod, 'approver_id' => User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CS'])->id,
            'decision' => 'approved', 'decided_at' => now(),
        ]);
        ClaimApproval::create(['claim_id' => $claim->id, 'stage' => ApprovalStage::Dean]);

        return [$dean, $claim];
    }

    public function test_the_dean_review_page_shows_the_odel_block_and_banner_wording(): void
    {
        [$dean, $claim] = $this->makeSubmittedClaim(withOdelSession: true);

        $response = $this->actingAs($dean)->get(route('dean.approvals.show', $claim));

        $response->assertOk();
        $response->assertSee('ODeL sessions');
        $response->assertSee('Database Management Systems');
        $response->assertSee('<strong class="text-gray-900">3 ODeL hours</strong>', false);
    }

    public function test_the_dean_review_page_shows_no_odel_ui_without_odel_sessions(): void
    {
        [$dean, $claim] = $this->makeSubmittedClaim(withOdelSession: false);

        $response = $this->actingAs($dean)->get(route('dean.approvals.show', $claim));

        $response->assertOk();
        $response->assertDontSee('ODeL sessions');
        $response->assertDontSee('ODeL', false);
    }
}
