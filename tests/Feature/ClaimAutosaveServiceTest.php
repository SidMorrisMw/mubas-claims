<?php

namespace Tests\Feature;

use App\Enums\ActivityType;
use App\Enums\SessionSource;
use App\Exceptions\ClaimNotEditableException;
use App\Models\Claim;
use App\Models\HourlyRate;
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
}
