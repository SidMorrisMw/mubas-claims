<?php

namespace Tests\Feature\Lecturer;

use App\Enums\SessionSource;
use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\ClaimSession;
use App\Models\HourlyRate;
use App\Models\Semester;
use App\Models\TimetableLecturer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ClaimDraftTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.timetable.base_url' => 'https://timetable.test/api/v1']);
    }

    protected function makeLecturer(): User
    {
        $user = User::factory()->create([
            'role' => UserRole::Lecturer,
            'timetable_username' => 'enkhoma',
            'qualification' => 'Bachelors',
        ]);

        $admin = User::factory()->admin()->create();
        HourlyRate::create([
            'qualification' => 'Bachelors',
            'rate_per_hour' => 8000,
            'effective_from' => '2025-01-01',
            'created_by' => $admin->id,
        ]);

        return $user;
    }

    protected function fakeMondaySession(string $moduleCode = 'CS101', string $className = 'Intro to SE'): void
    {
        TimetableLecturer::create([
            'username' => 'enkhoma',
            'modules' => [
                ['module_code' => $moduleCode, 'class_code' => 'BSE1', 'semester_id' => 3],
            ],
        ]);

        Semester::create(['external_id' => 3, 'name' => 'Semester 1', 'start_date' => '2025-08-01', 'end_date' => '2025-12-15', 'status' => 'active']);

        Http::fake([
            'https://timetable.test/api/v1/class-timetable/BSE1/3' => Http::response([
                'data' => [
                    ['lecturer' => 'enkhoma', 'day' => 'Monday', 'time' => '07:30 - 09:20', 'module_code' => $moduleCode, 'name' => $className, 'room' => 'NT-4'],
                ],
            ]),
        ]);
    }

    public function test_visiting_the_confirmation_page_creates_a_draft_and_seeds_its_sessions(): void
    {
        $user = $this->makeLecturer();
        $this->fakeMondaySession();

        $period = 'monthly|2025-09-01|2025-09-30|September 2025';

        $this->actingAs($user)->get(route('lecturer.claims.sessions', ['period' => $period]))->assertOk();

        $this->assertSame(1, Claim::count());

        $claim = Claim::first();
        $this->assertSame('draft', $claim->status->value);
        $this->assertSame('2025-09-01', $claim->period_start->toDateString());
        $this->assertSame('September 2025', $claim->period_label);
        $this->assertGreaterThan(0, $claim->sessions()->where('source', SessionSource::Timetable)->count());
    }

    public function test_revisiting_the_same_period_resumes_the_existing_draft_instead_of_creating_a_second(): void
    {
        $user = $this->makeLecturer();
        $this->fakeMondaySession();

        $period = 'monthly|2025-09-01|2025-09-30|September 2025';

        $this->actingAs($user)->get(route('lecturer.claims.sessions', ['period' => $period]))->assertOk();
        $this->actingAs($user)->get(route('lecturer.claims.sessions', ['period' => $period]))->assertOk();

        $this->assertSame(1, Claim::count());
    }

    public function test_starting_a_period_that_overlaps_an_existing_draft_is_blocked_and_carries_the_draft_along(): void
    {
        Carbon::setTestNow('2026-10-14 09:00:00');
        $user = $this->makeLecturer();
        $this->fakeMondaySession();

        // An existing draft on a custom range inside August.
        Claim::create([
            'lecturer_id' => $user->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-10',
            'period_end' => '2026-08-20',
            'period_label' => 'Custom August range',
            'status' => 'draft',
        ]);

        // An offered period that includes it, so it is the overlap guard
        // that stops it and not the offered-period check. A period that includes August — must be blocked exactly
        // like the overlap guard blocks it for any other non-rejected claim.
        $period = 'monthly|2026-08-01|2026-08-31|August 2026';

        $response = $this->actingAs($user)->get(route('lecturer.claims.sessions', ['period' => $period]));

        $response->assertOk();
        $response->assertSee('already have a claim that overlaps this period', false);
        $this->assertSame(1, Claim::count());

        Carbon::setTestNow();
    }

    public function test_autosave_persists_session_confirmation_student_counts_and_duties(): void
    {
        $user = $this->makeLecturer();
        $this->fakeMondaySession();

        $period = 'monthly|2025-09-01|2025-09-30|September 2025';
        $this->actingAs($user)->get(route('lecturer.claims.sessions', ['period' => $period]))->assertOk();

        $claim = Claim::first();
        $sessions = $claim->sessions()->where('source', SessionSource::Timetable)->orderBy('session_date')->get();
        $firstSession = $sessions->first();

        $payload = [
            'sessions' => $sessions->map(fn (ClaimSession $s) => [
                'id' => $s->id,
                'confirmed' => $s->id === $firstSession->id ? false : true,
                'note' => $s->id === $firstSession->id ? 'Public holiday' : '',
            ])->all(),
            'student_counts' => [
                'BSE1|CS101' => 42,
            ],
            'duties' => [
                [
                    'client_id' => 'c1',
                    'id' => null,
                    'type' => 'marking',
                    'hours' => 3,
                    'description' => 'End of semester marking',
                    'date' => null,
                    'script_count' => 20,
                    'evidence_path' => null,
                    'evidence_filename' => null,
                ],
            ],
            'lecturer_note' => 'Two sessions moved rooms mid-month.',
        ];

        $response = $this->actingAs($user)->postJson(route('lecturer.claims.autosave', $claim), $payload);

        $response->assertOk();
        $response->assertJsonStructure(['saved_at', 'total_hours', 'total_amount', 'duties']);
        $this->assertCount(1, $response->json('duties'));
        $this->assertSame('c1', $response->json('duties.0.client_id'));

        $firstSession->refresh();
        $this->assertFalse($firstSession->confirmed);
        $this->assertSame('Public holiday', $firstSession->lecturer_note);

        $this->assertSame(42, $claim->sessions()->where('class_code', 'BSE1')->where('module_code', 'CS101')->first()->student_count);

        $duty = $claim->sessions()->where('source', SessionSource::Manual)->first();
        $this->assertNotNull($duty);
        $this->assertSame('marking', $duty->activity_type->value);
        // Marking carries no hours of its own: its scripts are paid per claim.
        $this->assertSame('0.00', $duty->hours);
        $this->assertSame('End of semester marking', $duty->description);
        $this->assertSame(20, $duty->script_count);

        $claim->refresh();
        $this->assertSame('Two sessions moved rooms mid-month.', $claim->lecturer_note);
        // Confirmed teaching hours (all but the unconfirmed one) + 3 duty hours, at 8000/hr.
        $expectedHours = (float) $sessions->where('id', '!=', $firstSession->id)->sum('hours') + 3;
        $this->assertEquals($expectedHours, (float) $claim->total_hours);
    }

    public function test_autosave_persists_odel_sessions_over_http_for_a_teaches_odel_lecturer(): void
    {
        $user = $this->makeLecturer();
        $user->update(['teaches_odel' => true]);
        $this->fakeMondaySession();

        $period = 'monthly|2025-09-01|2025-09-30|September 2025';
        $this->actingAs($user)->get(route('lecturer.claims.sessions', ['period' => $period]))->assertOk();

        $claim = Claim::first();

        $response = $this->actingAs($user)->postJson(route('lecturer.claims.autosave', $claim), [
            'odel_sessions' => [
                [
                    'client_id' => 'oc1', 'id' => null, 'date' => '2025-09-20', 'hours' => 4,
                    'module_code' => 'CIS-DMS-321', 'module_name' => 'Database Management Systems',
                    'class_code' => 'BIS2', 'description' => 'Weekend block session',
                ],
            ],
        ]);

        $response->assertOk();
        $response->assertJsonStructure(['saved_at', 'total_hours', 'total_amount', 'duties', 'odel_sessions']);
        $this->assertCount(1, $response->json('odel_sessions'));
        $this->assertSame('oc1', $response->json('odel_sessions.0.client_id'));

        $odelSession = $claim->sessions()->where('is_odel', true)->sole();
        $this->assertSame('CIS-DMS-321', $odelSession->module_code);
        $this->assertSame('BIS2', $odelSession->class_code);
        $this->assertNull($odelSession->semester_id);

        $claim->refresh();
        $expectedHours = (float) $claim->sessions()->where('source', SessionSource::Timetable)->where('confirmed', true)->sum('hours') + 4;
        $this->assertEquals($expectedHours, (float) $claim->total_hours);
    }

    /**
     * Defense in depth at the HTTP layer too, not only the service: a
     * payload posted straight to the autosave endpoint must still be
     * refused for a lecturer the HOD hasn't flagged teaches_odel.
     */
    public function test_autosave_over_http_ignores_odel_sessions_for_a_lecturer_not_flagged_teaches_odel(): void
    {
        $user = $this->makeLecturer();
        $this->fakeMondaySession();

        $period = 'monthly|2025-09-01|2025-09-30|September 2025';
        $this->actingAs($user)->get(route('lecturer.claims.sessions', ['period' => $period]))->assertOk();

        $claim = Claim::first();

        $response = $this->actingAs($user)->postJson(route('lecturer.claims.autosave', $claim), [
            'odel_sessions' => [
                [
                    'client_id' => 'oc1', 'id' => null, 'date' => '2025-09-20', 'hours' => 4,
                    'module_code' => 'CIS-DMS-321', 'module_name' => 'Database Management Systems',
                    'class_code' => 'BIS2', 'semester_id' => 3, 'description' => 'Weekend block session',
                ],
            ],
        ]);

        $response->assertOk();
        $this->assertSame([], $response->json('odel_sessions'));
        $this->assertSame(0, $claim->sessions()->where('is_odel', true)->count());
    }

    public function test_resuming_a_draft_whose_timetable_changed_flags_drift_and_refresh_preserves_confirmed_state(): void
    {
        $user = $this->makeLecturer();
        $this->fakeMondaySession('CS101', 'Intro to SE');

        $period = 'monthly|2025-09-01|2025-09-30|September 2025';
        $this->actingAs($user)->get(route('lecturer.claims.sessions', ['period' => $period]))->assertOk();

        $claim = Claim::first();
        $originalSession = $claim->sessions()->where('source', SessionSource::Timetable)->orderBy('session_date')->first();
        $originalTimetableCount = $claim->sessions()->where('source', SessionSource::Timetable)->count();

        // The lecturer unticks one session with a note before the timetable changes.
        $this->actingAs($user)->postJson(route('lecturer.claims.autosave', $claim), [
            'sessions' => [
                ['id' => $originalSession->id, 'confirmed' => false, 'note' => 'Cancelled — public holiday'],
            ],
        ])->assertOk();

        // Now the timetable changes: the old module is gone, a new one appears.
        TimetableLecturer::where('username', 'enkhoma')->update([
            'modules' => [
                ['module_code' => 'CS202', 'class_code' => 'BSE2', 'semester_id' => 3],
            ],
        ]);

        Http::fake([
            'https://timetable.test/api/v1/class-timetable/BSE2/3' => Http::response([
                'data' => [
                    ['lecturer' => 'enkhoma', 'day' => 'Tuesday', 'time' => '10:30 - 12:20', 'module_code' => 'CS202', 'name' => 'Databases', 'room' => 'NT-5'],
                ],
            ]),
        ]);

        // Revisiting the confirm page must NOT silently overwrite anything —
        // it only flags the drift and leaves the persisted rows untouched.
        $response = $this->actingAs($user)->get(route('lecturer.claims.sessions', ['period' => $period]));
        $response->assertOk();
        $response->assertSee('Your timetable has changed', false);

        $originalSession->refresh();
        $this->assertFalse($originalSession->confirmed);
        $this->assertSame('Cancelled — public holiday', $originalSession->lecturer_note);
        $this->assertFalse($originalSession->stale);
        // Nothing was inserted or removed by the read-only drift check.
        $this->assertSame($originalTimetableCount, $claim->sessions()->where('source', SessionSource::Timetable)->count());

        // Explicit refresh: old session is kept (never deleted) but flagged
        // stale, with its confirmed state and note untouched; the new
        // session is added, confirmed by default.
        $this->actingAs($user)->post(route('lecturer.claims.refreshSessions', $claim))->assertRedirect();

        $originalSession->refresh();
        $this->assertTrue($originalSession->stale);
        $this->assertFalse($originalSession->confirmed);
        $this->assertSame('Cancelled — public holiday', $originalSession->lecturer_note);

        $newSession = $claim->sessions()->where('module_code', 'CS202')->first();
        $this->assertNotNull($newSession);
        $this->assertTrue($newSession->confirmed);
        $this->assertFalse($newSession->stale);
    }

    public function test_deleting_a_draft_removes_its_sessions(): void
    {
        $user = $this->makeLecturer();
        $this->fakeMondaySession();

        $period = 'monthly|2025-09-01|2025-09-30|September 2025';
        $this->actingAs($user)->get(route('lecturer.claims.sessions', ['period' => $period]))->assertOk();

        $claim = Claim::first();
        $claimId = $claim->id;
        $this->assertGreaterThan(0, ClaimSession::where('claim_id', $claimId)->count());

        $this->actingAs($user)->delete(route('lecturer.claims.destroy', $claim))->assertRedirect(route('lecturer.dashboard'));

        $this->assertNull(Claim::find($claimId));
        $this->assertSame(0, ClaimSession::where('claim_id', $claimId)->count());
    }

    public function test_a_lecturer_cannot_delete_another_lecturers_draft(): void
    {
        $owner = $this->makeLecturer();

        $claim = Claim::create([
            'lecturer_id' => $owner->id,
            'period_type' => 'monthly',
            'period_start' => '2025-09-01',
            'period_end' => '2025-09-30',
            'status' => 'draft',
        ]);

        $other = User::factory()->create(['role' => UserRole::Lecturer]);

        $this->actingAs($other)->delete(route('lecturer.claims.destroy', $claim))->assertForbidden();
        $this->assertNotNull(Claim::find($claim->id));
    }
}
