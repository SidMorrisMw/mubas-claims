<?php

namespace Tests\Feature\Lecturer;

use App\Enums\UserRole;
use App\Exceptions\ClaimNotEditableException;
use App\Exceptions\ClaimReferenceGenerationException;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\HourlyRate;
use App\Models\Semester;
use App\Models\TimetableLecturer;
use App\Models\User;
use App\Services\ClaimOverlapGuard;
use App\Services\ClaimReferenceGenerator;
use App\Services\ClaimSubmissionService;
use App\Services\NonTeachingSessionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class ClaimSubmissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.timetable.base_url' => 'https://timetable.test/api/v1']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * Bank details and a resolvable rate are the defaults — most tests
     * here are about what happens once submission is otherwise possible,
     * not about re-deriving those preconditions each time.
     */
    protected function makeLecturer(array $overrides = []): User
    {
        $user = User::factory()->create(array_merge([
            'role' => UserRole::Lecturer,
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
                'effective_from' => '2025-01-01',
                'created_by' => $admin->id,
            ]);
        }

        return $user;
    }

    protected function makeDraftClaim(User $lecturer, array $overrides = []): Claim
    {
        return Claim::create(array_merge([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'period_label' => 'August 2026',
            'status' => 'draft',
        ], $overrides));
    }

    protected function fakeMondaySession(): void
    {
        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [
                ['module_code' => 'CS101', 'class_code' => 'BSE1', 'semester_id' => 3],
            ],
        ]);

        Semester::create(['external_id' => 3, 'name' => 'Semester 1', 'start_date' => '2025-08-01', 'end_date' => '2025-12-15', 'status' => 'active']);

        Http::fake([
            'https://timetable.test/api/v1/class-timetable/BSE1/3' => Http::response([
                'data' => [
                    ['lecturer' => 'enkhoma', 'day' => 'Monday', 'time' => '07:30 - 09:20', 'module_code' => 'CS101', 'name' => 'Intro to SE', 'room' => 'NT-4'],
                ],
            ]),
        ]);
    }

    /**
     * Seeds a real draft (with real, persisted timetable sessions) via the
     * same GET the builder uses — needed for the two tests that care about
     * an actual confirmed-hours total, not just submission's own logic.
     */
    protected function createSeededDraftClaim(User $lecturer, string $period = 'monthly|2025-09-01|2025-09-30|September 2025'): Claim
    {
        $this->actingAs($lecturer)->get(route('lecturer.claims.sessions', ['period' => $period]))->assertOk();

        return Claim::where('lecturer_id', $lecturer->id)->latest('id')->firstOrFail();
    }

    public function test_submission_snapshots_all_six_fields_correctly(): void
    {
        $lecturer = $this->makeLecturer(['timetable_username' => 'enkhoma']);
        $this->fakeMondaySession();
        $claim = $this->createSeededDraftClaim($lecturer);

        $this->actingAs($lecturer)->post(route('lecturer.claims.submit', $claim))
            ->assertRedirect(route('lecturer.dashboard'));

        $claim->refresh();

        $this->assertSame('submitted', $claim->status->value);
        $this->assertNotNull($claim->submitted_at);
        $this->assertMatchesRegularExpression('/^CLM-\d{4}-\d{2}-\d{4}$/', $claim->reference);

        $this->assertSame('Bachelors', $claim->qualification_snapshot->value);
        $this->assertSame('8000.00', $claim->rate_snapshot);
        $this->assertSame('National Bank of Malawi', $claim->bank_name_snapshot);
        $this->assertSame('Chichiri', $claim->bank_branch_snapshot);
        $this->assertSame('1234567890', $claim->account_number_snapshot);
        $this->assertSame('Enock Nkhoma', $claim->account_holder_name_snapshot);

        $approval = ClaimApproval::where('claim_id', $claim->id)->first();
        $this->assertNotNull($approval);
        $this->assertSame('hod', $approval->stage->value);
        $this->assertNull($approval->decision);
        $this->assertNull($approval->approver_id);
    }

    public function test_the_total_is_recalculated_server_side_and_a_tampered_posted_total_is_ignored(): void
    {
        $lecturer = $this->makeLecturer(['timetable_username' => 'enkhoma']);
        $this->fakeMondaySession();
        $claim = $this->createSeededDraftClaim($lecturer);

        $confirmedHours = (float) $claim->sessions()->where('confirmed', true)->sum('hours');
        $expectedAmount = round($confirmedHours * 8000, 2);

        $this->actingAs($lecturer)->post(route('lecturer.claims.submit', $claim), [
            'total_amount' => 999999,
            'total_hours' => 999,
            'rate_snapshot' => 1,
        ])->assertRedirect(route('lecturer.dashboard'));

        $claim->refresh();

        $this->assertEquals($confirmedHours, (float) $claim->total_hours);
        $this->assertEquals($expectedAmount, (float) $claim->total_amount);
        $this->assertNotEquals(999999.0, (float) $claim->total_amount);
    }

    public function test_the_reference_is_unique_under_concurrent_submission(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-15 10:00:00'));

        $lecturerA = $this->makeLecturer();
        $claimA = $this->makeDraftClaim($lecturerA, ['period_start' => '2026-08-01', 'period_end' => '2026-08-31']);
        $claimA->sessions()->create(['source' => 'manual', 'activity_type' => 'other', 'hours' => 1, 'description' => 'Committee work', 'confirmed' => true]);

        $this->actingAs($lecturerA)->post(route('lecturer.claims.submit', $claimA))
            ->assertRedirect(route('lecturer.dashboard'));

        $claimA->refresh();
        $this->assertSame('CLM-2026-08-0001', $claimA->reference);

        // Simulate a genuine race: both submissions compute the same "next"
        // candidate because both read the count before either committed.
        $this->mock(ClaimReferenceGenerator::class, function ($mock) {
            $mock->shouldReceive('generate')->andReturn('CLM-2026-08-0001', 'CLM-2026-08-0001', 'CLM-2026-08-0002');
        });

        $lecturerB = $this->makeLecturer();
        $claimB = $this->makeDraftClaim($lecturerB, ['period_start' => '2026-09-01', 'period_end' => '2026-09-30']);
        $claimB->sessions()->create(['source' => 'manual', 'activity_type' => 'other', 'hours' => 1, 'description' => 'Committee work', 'confirmed' => true]);

        $this->actingAs($lecturerB)->post(route('lecturer.claims.submit', $claimB))
            ->assertRedirect(route('lecturer.dashboard'));

        $claimB->refresh();
        $this->assertSame('CLM-2026-08-0002', $claimB->reference);
        $this->assertNotSame($claimA->reference, $claimB->reference);
        $this->assertSame(1, Claim::where('reference', 'CLM-2026-08-0001')->count());
    }

    public function test_submitting_without_bank_details_is_blocked(): void
    {
        $lecturer = $this->makeLecturer([
            'bank_name' => null,
            'bank_branch' => null,
            'account_number' => null,
            'account_holder_name' => null,
        ]);
        $claim = $this->makeDraftClaim($lecturer);

        $response = $this->actingAs($lecturer)->post(route('lecturer.claims.submit', $claim));

        $response->assertRedirect(route('lecturer.claims.summary', $claim));
        $response->assertSessionHas('submission_error');

        $claim->refresh();
        $this->assertSame('draft', $claim->status->value);
        $this->assertNull($claim->reference);
        $this->assertSame(0, ClaimApproval::where('claim_id', $claim->id)->count());
    }

    public function test_submitting_without_a_resolvable_rate_is_blocked(): void
    {
        // Bank details present, but no HourlyRate row exists for PhD.
        $lecturer = User::factory()->create([
            'role' => UserRole::Lecturer,
            'qualification' => 'PhD',
            'bank_name' => 'National Bank of Malawi',
            'bank_branch' => 'Chichiri',
            'account_number' => '1234567890',
            'account_holder_name' => 'Someone Else',
        ]);
        $claim = $this->makeDraftClaim($lecturer);

        $response = $this->actingAs($lecturer)->post(route('lecturer.claims.submit', $claim));

        $response->assertRedirect(route('lecturer.claims.summary', $claim));
        $response->assertSessionHas('submission_error');

        $claim->refresh();
        $this->assertSame('draft', $claim->status->value);
    }

    public function test_a_submitted_claim_rejects_edits_to_its_new_bank_snapshot_fields(): void
    {
        $lecturer = $this->makeLecturer();

        $claim = $this->makeDraftClaim($lecturer, [
            'status' => 'submitted',
            'qualification_snapshot' => 'Bachelors',
            'rate_snapshot' => 8000,
            'bank_name_snapshot' => 'National Bank of Malawi',
            'bank_branch_snapshot' => 'Chichiri',
            'account_number_snapshot' => '1234567890',
            'account_holder_name_snapshot' => 'Enock Nkhoma',
            'reference' => 'CLM-2026-08-0001',
            'submitted_at' => now(),
        ]);

        foreach (['bank_branch_snapshot' => 'Somewhere else', 'account_holder_name_snapshot' => 'Someone else'] as $field => $value) {
            try {
                $claim->update([$field => $value]);
                $this->fail("Expected ClaimNotEditableException when changing {$field}.");
            } catch (ClaimNotEditableException) {
                // expected
            }
        }

        $claim->refresh();
        $this->assertSame('Chichiri', $claim->bank_branch_snapshot);
        $this->assertSame('Enock Nkhoma', $claim->account_holder_name_snapshot);
    }

    public function test_the_overlap_guard_is_re_checked_at_submission(): void
    {
        $lecturer = $this->makeLecturer();

        $draft = $this->makeDraftClaim($lecturer, ['period_start' => '2026-08-01', 'period_end' => '2026-08-31']);

        // Submitted (by some other path — e.g. a second tab) after this
        // draft was started, and now overlaps it.
        $this->makeDraftClaim($lecturer, [
            'period_type' => 'semester',
            'period_start' => '2026-08-15',
            'period_end' => '2026-12-15',
            'status' => 'submitted',
            'reference' => 'CLM-2026-08-0001',
            'submitted_at' => now(),
        ]);

        $response = $this->actingAs($lecturer)->post(route('lecturer.claims.submit', $draft));

        $response->assertRedirect(route('lecturer.claims.summary', $draft));
        $response->assertSessionHas('submission_error');

        $draft->refresh();
        $this->assertSame('draft', $draft->status->value);
        $this->assertNull($draft->reference);
    }

    public function test_a_failure_mid_transaction_leaves_the_draft_untouched(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-15 10:00:00'));

        $lecturer = $this->makeLecturer();
        $claim = $this->makeDraftClaim($lecturer);
        $claim->sessions()->create(['source' => 'manual', 'activity_type' => 'other', 'hours' => 1, 'description' => 'Committee work', 'confirmed' => true]);

        // Occupy the only reference this generator will ever produce, so
        // every one of its attempts collides and the retry budget is
        // exhausted inside the transaction.
        $blocker = $this->makeLecturer();
        $this->makeDraftClaim($blocker, [
            'period_start' => '2026-01-01',
            'period_end' => '2026-01-31',
            'status' => 'submitted',
            'reference' => 'CLM-2026-08-0001',
            'submitted_at' => now(),
        ]);

        $generator = Mockery::mock(ClaimReferenceGenerator::class);
        $generator->shouldReceive('generate')->andReturn('CLM-2026-08-0001');

        $service = new ClaimSubmissionService(new ClaimOverlapGuard, $generator, app(NonTeachingSessionGuard::class), new \App\Services\ClaimTotalCalculator, new \App\Services\ClaimReadinessChecker);

        $thrown = null;

        try {
            $service->submit($claim, $lecturer);
        } catch (ClaimReferenceGenerationException $e) {
            $thrown = $e;
        }

        $this->assertNotNull($thrown, 'Expected reference generation to exhaust its retry budget and throw.');

        $claim->refresh();
        $this->assertSame('draft', $claim->status->value);
        $this->assertNull($claim->reference);
        $this->assertNull($claim->submitted_at);
        $this->assertNull($claim->qualification_snapshot);
        $this->assertNull($claim->rate_snapshot);
        $this->assertNull($claim->bank_name_snapshot);
        $this->assertEquals(0.0, (float) $claim->total_hours);
        $this->assertSame(0, ClaimApproval::where('claim_id', $claim->id)->count());
    }

    public function test_a_lecturer_cannot_submit_another_lecturers_draft(): void
    {
        $owner = $this->makeLecturer();
        $claim = $this->makeDraftClaim($owner);

        $other = $this->makeLecturer();

        $response = $this->actingAs($other)->post(route('lecturer.claims.submit', $claim));

        $response->assertForbidden();

        $claim->refresh();
        $this->assertSame('draft', $claim->status->value);
        $this->assertNull($claim->reference);
    }
}
