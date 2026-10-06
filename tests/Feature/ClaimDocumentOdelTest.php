<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\Semester;
use App\Models\User;
use App\Services\ClaimDocumentBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase N: ODeL sessions must appear in the claim form PDF as their own
 * clearly-labelled group, distinct from extra duties, and must not appear
 * at all (no empty heading, no stray label) for a claim with none.
 *
 * Tested by rendering the same Blade view the PDF is built from directly
 * to a string, rather than generating and parsing an actual PDF binary —
 * what matters is the markup fed to dompdf, not dompdf's own rendering,
 * which is a vendor concern already covered by that package's own tests.
 */
class ClaimDocumentOdelTest extends TestCase
{
    use RefreshDatabase;

    protected function makeClaim(bool $withOdelSession): Claim
    {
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

        $claim->sessions()->create([
            'source' => 'manual', 'activity_type' => 'marking', 'is_odel' => false,
            'hours' => 2, 'description' => 'End of semester marking', 'confirmed' => true,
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

        $claim->status = 'submitted';
        $claim->submitted_at = now();
        $claim->qualification_snapshot = 'Bachelors';
        $claim->rate_snapshot = 8000;
        $claim->total_hours = $withOdelSession ? 15 : 12;
        $claim->total_amount = $claim->total_hours * 8000;
        $claim->save();

        return $claim;
    }

    protected function renderDocument(Claim $claim): string
    {
        $data = app(ClaimDocumentBuilder::class)->build($claim);

        return view('documents.claim-form', ['data' => $data])->render();
    }

    public function test_the_pdf_shows_odel_sessions_as_their_own_labelled_group(): void
    {
        $claim = $this->makeClaim(withOdelSession: true);

        $html = $this->renderDocument($claim);

        $this->assertStringContainsString('Marking, End of semester marking', $html);
        $this->assertStringContainsString('ODeL sessions', $html);
        $this->assertStringContainsString('Database Management Systems (CIS-DMS-321)', $html);
    }

    public function test_the_pdf_shows_the_date_of_each_odel_session(): void
    {
        $claim = $this->makeClaim(withOdelSession: true);

        $html = $this->renderDocument($claim);

        $this->assertMatchesRegularExpression('/15\/08\/2026<\/td>\s*<td>Database Management Systems/', $html);
    }

    /**
     * A non-ODeL lecturer's PDF must render exactly as it did before
     * Phase N — no empty ODeL heading, no stray "ODeL" label anywhere.
     */
    public function test_the_pdf_has_no_odel_mention_without_odel_sessions(): void
    {
        $claim = $this->makeClaim(withOdelSession: false);

        $html = $this->renderDocument($claim);

        $this->assertStringContainsString('Marking, End of semester marking', $html);
        $this->assertStringNotContainsString('ODeL', $html);
    }

    public function test_the_lecturer_can_download_their_own_claim_pdf(): void
    {
        $claim = $this->makeClaim(withOdelSession: true);

        $response = $this->actingAs($claim->lecturer)->get(route('claims.document', $claim));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
    }
}
