<?php

namespace Tests\Feature\Lecturer;

use App\Enums\InvigilationType;
use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\HourlyRate;
use App\Models\Semester;
use App\Models\TimetableLecturer;
use App\Models\User;
use App\Services\ClaimDocumentBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Invigilation carries a sitting type (exam, deferred or supplementary)
 * chosen from a list, in place of a free-text note.
 */
class InvigilationTypeTest extends TestCase
{
    use RefreshDatabase;

    protected User $lecturer;

    protected Claim $claim;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        Carbon::setTestNow('2026-11-15 10:00:00');

        HourlyRate::create([
            'qualification' => 'Bachelors',
            'rate_per_hour' => 8000,
            'effective_from' => '2025-01-01',
            'created_by' => User::factory()->admin()->create()->id,
        ]);

        config(['services.timetable.base_url' => 'https://timetable.test/api/v1']);
        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3]],
        ]);
        Semester::create(['external_id' => 3, 'name' => 'Semester 1', 'start_date' => '2026-08-03', 'end_date' => '2026-10-30', 'status' => 'active']);

        $this->lecturer = User::factory()->create([
            'role' => UserRole::Lecturer,
            'timetable_username' => 'enkhoma',
            'department_code' => 'CS',
            'qualification' => 'Bachelors',
            'bank_name' => 'National Bank of Malawi',
            'bank_branch' => 'Chichiri',
            'account_number' => '1234567890',
            'account_holder_name' => 'Enock Nkhoma',
        ]);

        $this->claim = Claim::create([
            'lecturer_id' => $this->lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
            'period_label' => 'November 2026',
            'status' => 'draft',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function duty(array $overrides = []): array
    {
        return $overrides + [
            'client_id' => 'c1', 'id' => null, 'type' => 'invigilation', 'invigilation_type' => 'exam',
            'hours' => 3, 'description' => null, 'date' => '2026-11-10', 'script_count' => null,
            'evidence_path' => null, 'evidence_filename' => null,
        ];
    }

    protected function autosave(array $duties)
    {
        return $this->actingAs($this->lecturer)->postJson(route('lecturer.claims.autosave', $this->claim), [
            'sessions' => [],
            'duties' => $duties,
        ]);
    }

    protected function submit()
    {
        return $this->actingAs($this->lecturer)->post(route('lecturer.claims.submit', $this->claim));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function types(): array
    {
        return [
            'exam' => ['exam', 'Exam'],
            'deferred' => ['deferred', 'Deferred'],
            'supplementary' => ['supplementary', 'Supplementary'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('types')]
    public function test_each_type_saves_submits_and_displays(string $value, string $label): void
    {
        $this->autosave([$this->duty(['invigilation_type' => $value])])->assertOk();

        $row = $this->claim->sessions()->sole();
        $this->assertSame(InvigilationType::from($value), $row->invigilation_type);

        // Builder (server-rendered row), summary, then submit.
        $this->actingAs($this->lecturer)->get(route('lecturer.claims.sessions', ['period' => $this->claim->periodKey()]))
            ->assertOk()
            ->assertSee('<option value="'.$value.'" selected>', false);

        $this->actingAs($this->lecturer)->get(route('lecturer.claims.summary', $this->claim))
            ->assertOk()
            ->assertSee($label);

        $this->submit()->assertRedirect(route('lecturer.dashboard'));
        $this->assertSame('submitted', $this->claim->fresh()->status->value);
    }

    public function test_the_builder_offers_the_three_labels_and_no_note_for_invigilation(): void
    {
        $this->autosave([$this->duty()])->assertOk();

        $html = $this->actingAs($this->lecturer)
            ->get(route('lecturer.claims.sessions', ['period' => $this->claim->periodKey()]))
            ->assertOk()
            ->getContent();

        foreach (['Exam', 'Deferred', 'Supplementary'] as $label) {
            $this->assertStringContainsString('>'.$label.'</option>', $html);
        }

        $this->assertStringContainsString('Choose the type of invigilation', $html);
    }

    public function test_a_missing_type_is_refused_at_submit_with_the_message_and_a_link_back(): void
    {
        $this->autosave([$this->duty(['invigilation_type' => null])])->assertOk();

        $this->submit()
            ->assertRedirect(route('lecturer.claims.summary', $this->claim))
            ->assertSessionHas('submission_error', fn ($m) => str_contains($m, 'Choose the type of invigilation'))
            ->assertSessionHas('submission_error_action', fn (array $a) => $a['url'] === route('lecturer.claims.sessions', ['period' => $this->claim->periodKey()]));

        $this->assertSame('draft', $this->claim->fresh()->status->value);
    }

    public function test_an_existing_invigilation_row_without_a_type_is_refused(): void
    {
        // As a draft saved before types existed would be.
        $this->claim->sessions()->create([
            'source' => 'manual', 'activity_type' => 'invigilation', 'session_date' => '2026-11-10',
            'hours' => 3, 'description' => 'Exam hall duty', 'confirmed' => true,
        ]);

        $this->submit()
            ->assertSessionHas('submission_error', fn ($m) => str_contains($m, 'Choose the type of invigilation'));

        $this->assertSame('draft', $this->claim->fresh()->status->value);
    }

    public function test_an_invalid_type_is_refused_in_autosave(): void
    {
        $this->autosave([$this->duty(['invigilation_type' => 'resit'])])
            ->assertStatus(422)
            ->assertJsonValidationErrors('duties.0.invigilation_type');

        $this->assertSame(0, $this->claim->sessions()->count());
    }

    public function test_an_invalid_type_written_to_a_row_is_refused_at_submit(): void
    {
        $this->claim->sessions()->create([
            'source' => 'manual', 'activity_type' => 'invigilation', 'session_date' => '2026-11-10',
            'hours' => 3, 'confirmed' => true,
        ]);
        $this->claim->sessions()->update(['invigilation_type' => 'resit']);

        $this->submit()->assertSessionHas('submission_error');
        $this->assertSame('draft', $this->claim->fresh()->status->value);
    }

    public function test_invigilation_still_needs_a_date_and_hours(): void
    {
        $this->autosave([$this->duty(['date' => null])])->assertOk();
        $this->submit()->assertSessionHas('submission_error', fn ($m) => str_contains($m, 'add the date'));

        $this->autosave([$this->duty(['hours' => null])])->assertOk();
        $this->submit()->assertSessionHas('submission_error', fn ($m) => str_contains($m, 'enter the hours'));
    }

    public function test_the_note_is_not_saved_for_invigilation_and_the_type_is_ignored_for_other_duties(): void
    {
        $this->autosave([
            $this->duty(['description' => 'A note that should not be kept']),
            $this->duty([
                'client_id' => 'c2', 'type' => 'consultation', 'invigilation_type' => 'deferred',
                'description' => 'Student consultation', 'date' => null,
            ]),
        ])->assertOk();

        $invigilation = $this->claim->sessions()->where('activity_type', 'invigilation')->sole();
        $this->assertNull($invigilation->description);
        $this->assertSame(InvigilationType::Exam, $invigilation->invigilation_type);

        $consultation = $this->claim->sessions()->where('activity_type', 'consultation')->sole();
        $this->assertNull($consultation->invigilation_type);
        $this->assertSame('Student consultation', $consultation->description);
    }

    public function test_other_duty_types_are_unaffected(): void
    {
        $this->autosave([
            $this->duty(['type' => 'consultation', 'invigilation_type' => null, 'description' => 'Consulting', 'date' => null, 'hours' => 2]),
            $this->duty(['client_id' => 'c2', 'type' => 'other', 'invigilation_type' => null, 'description' => 'Committee', 'date' => null, 'hours' => 1]),
        ])->assertOk();

        $this->submit()->assertRedirect(route('lecturer.dashboard'));
        $this->assertSame('3.00', $this->claim->fresh()->total_hours);
    }

    public function test_switching_a_row_away_from_invigilation_clears_the_type(): void
    {
        $this->autosave([$this->duty()])->assertOk();
        $id = $this->claim->sessions()->sole()->id;

        $this->autosave([$this->duty(['id' => $id, 'type' => 'other', 'description' => 'Committee', 'date' => null])])->assertOk();

        $row = $this->claim->sessions()->sole();
        $this->assertSame('other', $row->activity_type->value);
        $this->assertNull($row->invigilation_type);
    }

    // Review pages and the PDF

    public function test_the_type_shows_on_the_hod_review_page_and_the_lecturer_detail_page(): void
    {
        $this->autosave([$this->duty(['invigilation_type' => 'deferred', 'date' => '2026-11-10'])])->assertOk();
        $this->submit()->assertRedirect(route('lecturer.dashboard'));

        $hod = User::factory()->hod()->create(['department_code' => 'CS']);

        $this->actingAs($hod)->get(route('hod.approvals.show', $this->claim))
            ->assertOk()
            ->assertSee('Deferred')
            ->assertSee('10 Nov 2026');

        $this->actingAs($this->lecturer)->get(route('lecturer.claims.show', $this->claim))
            ->assertOk()
            ->assertSee('Deferred');
    }

    public function test_the_pdf_prints_a_dated_line_with_the_type_as_the_tag(): void
    {
        $this->autosave([$this->duty(['invigilation_type' => 'deferred', 'date' => '2026-11-10', 'hours' => 3])])->assertOk();
        $this->submit()->assertRedirect(route('lecturer.dashboard'));

        $html = view('documents.claim-form', ['data' => app(ClaimDocumentBuilder::class)->build($this->claim->fresh())])->render();

        $this->assertMatchesRegularExpression('/Invigilation \(Deferred exam\), 10\/11\/2026<\/td>\s*<td>3<\/td>/', $html);
        $this->assertStringNotContainsString("\u{2014}", $html);
    }

    public function test_a_submitted_invigilation_claim_without_a_type_still_renders(): void
    {
        $this->claim->sessions()->create([
            'source' => 'manual', 'activity_type' => 'invigilation', 'session_date' => '2026-11-10',
            'hours' => 3, 'description' => 'Exam hall', 'confirmed' => true,
        ]);
        Claim::whereKey($this->claim->id)->update([
            'status' => 'submitted', 'qualification_snapshot' => 'Bachelors', 'rate_snapshot' => 8000,
            'total_hours' => 3, 'total_amount' => 24000, 'reference' => 'CLM-2026-11-0001', 'submitted_at' => now(),
        ]);

        $html = view('documents.claim-form', ['data' => app(ClaimDocumentBuilder::class)->build($this->claim->fresh())])->render();

        $this->assertStringContainsString('Invigilation, Exam hall', $html);
    }
}
