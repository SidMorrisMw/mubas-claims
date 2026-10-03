<?php

namespace Tests\Feature;

use App\Enums\ActivityType;
use App\Enums\SessionSource;
use App\Exceptions\ClaimNotEditableException;
use App\Models\Claim;
use App\Models\HourlyRate;
use App\Models\Semester;
use App\Models\User;
use App\Services\ClaimAutosaveService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClaimAutosaveServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_autosave_freely_updates_a_drafts_sessions_despite_the_part_c_immutability_guard(): void
    {
        $lecturer = User::factory()->create(['qualification' => 'Bachelors']);
        $admin = User::factory()->admin()->create();

        HourlyRate::create([
            'qualification' => 'Bachelors',
            'rate_per_hour' => 8000,
            'effective_from' => '2025-01-01',
            'created_by' => $admin->id,
        ]);

        $claim = Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2025-09-01',
            'period_end' => '2025-09-30',
            'status' => 'draft',
        ]);

        $session = $claim->sessions()->create([
            'source' => SessionSource::Timetable,
            'activity_type' => ActivityType::Teaching,
            'session_date' => '2025-09-01',
            'module_code' => 'CS101',
            'class_code' => 'BSE1',
            'hours' => 2,
            'confirmed' => true,
        ]);

        $service = new ClaimAutosaveService;

        // The immutability observer only blocks past-draft claims — this
        // must go through without exception, and it does update the row.
        $service->save($claim, [
            'sessions' => [
                ['id' => $session->id, 'confirmed' => false, 'note' => 'Did not run'],
            ],
        ]);

        $session->refresh();
        $this->assertFalse($session->confirmed);
        $this->assertSame('Did not run', $session->lecturer_note);

        // Once the claim moves past draft, the exact same operation must
        // now be refused — proving the guard wasn't accidentally bypassed.
        $claim->update(['status' => 'submitted', 'reference' => 'CLM-2025-09-0001', 'submitted_at' => now()]);

        $this->expectException(ClaimNotEditableException::class);

        $service->save($claim, [
            'sessions' => [
                ['id' => $session->id, 'confirmed' => true, 'note' => null],
            ],
        ]);
    }

    public function test_autosave_persists_odel_sessions_for_a_teaches_odel_lecturer(): void
    {
        $lecturer = User::factory()->create(['qualification' => 'Bachelors', 'teaches_odel' => true]);
        $admin = User::factory()->admin()->create();

        HourlyRate::create([
            'qualification' => 'Bachelors', 'rate_per_hour' => 8000,
            'effective_from' => '2025-01-01', 'created_by' => $admin->id,
        ]);

        Semester::create([
            'external_id' => 3, 'name' => 'Semester , 2025/2026', 'start_date' => '2025-08-01',
            'end_date' => '2025-12-15', 'status' => 'active', 'semester_number' => 1,
        ]);

        $claim = Claim::create([
            'lecturer_id' => $lecturer->id, 'period_type' => 'monthly',
            'period_start' => '2025-09-01', 'period_end' => '2025-09-30', 'status' => 'draft',
        ]);

        $service = new ClaimAutosaveService;

        $assignments = $service->save($claim, [
            'odel_sessions' => [
                [
                    'client_id' => 'oc1', 'id' => null, 'date' => '2025-09-15', 'hours' => 3,
                    'module_code' => 'CIS-DMS-321', 'module_name' => 'Database Management Systems',
                    'class_code' => 'BIS2', 'semester_id' => 3, 'description' => 'Weekend block session',
                ],
            ],
        ]);

        $odelSession = $claim->sessions()->where('is_odel', true)->sole();
        $this->assertSame('manual', $odelSession->source->value);
        $this->assertSame('CIS-DMS-321', $odelSession->module_code);
        $this->assertSame('Database Management Systems', $odelSession->module_name);
        $this->assertSame('BIS2', $odelSession->class_code);
        $this->assertSame(3, $odelSession->semester_id);
        $this->assertSame('Semester 1 (2025/2026)', $odelSession->semester_name);
        $this->assertSame('Weekend block session', $odelSession->description);
        $this->assertEquals(3.0, (float) $odelSession->hours);
        $this->assertTrue($odelSession->confirmed);

        $this->assertSame([['client_id' => 'oc1', 'id' => $odelSession->id]], $assignments['odel_sessions']);
    }

    /**
     * Defense in depth: the ODeL fields are gated server-side, not just
     * hidden in the UI, since a payload can be posted directly regardless
     * of what the lecturer's own page shows them.
     */
    public function test_autosave_ignores_odel_sessions_for_a_lecturer_not_flagged_teaches_odel(): void
    {
        $lecturer = User::factory()->create(['qualification' => 'Bachelors', 'teaches_odel' => false]);
        $admin = User::factory()->admin()->create();

        HourlyRate::create([
            'qualification' => 'Bachelors', 'rate_per_hour' => 8000,
            'effective_from' => '2025-01-01', 'created_by' => $admin->id,
        ]);

        $claim = Claim::create([
            'lecturer_id' => $lecturer->id, 'period_type' => 'monthly',
            'period_start' => '2025-09-01', 'period_end' => '2025-09-30', 'status' => 'draft',
        ]);

        $service = new ClaimAutosaveService;

        $assignments = $service->save($claim, [
            'odel_sessions' => [
                [
                    'client_id' => 'oc1', 'id' => null, 'date' => '2025-09-15', 'hours' => 3,
                    'module_code' => 'CIS-DMS-321', 'module_name' => 'Database Management Systems',
                    'class_code' => 'BIS2', 'semester_id' => 3, 'description' => 'Weekend block session',
                ],
            ],
        ]);

        $this->assertSame(0, $claim->sessions()->where('is_odel', true)->count());
        $this->assertSame([], $assignments['odel_sessions']);
    }
}
