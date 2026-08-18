<?php

namespace Tests\Feature;

use App\Enums\ActivityType;
use App\Enums\SessionSource;
use App\Exceptions\ClaimNotEditableException;
use App\Models\Claim;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClaimImmutabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_submitted_claims_existing_session_refuses_modification(): void
    {
        $lecturer = User::factory()->create();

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
            'hours' => 2,
            'confirmed' => true,
        ]);

        // Move the claim past draft.
        $claim->update(['status' => 'submitted', 'reference' => 'CLM-2025-09-0001', 'submitted_at' => now()]);

        $this->expectException(ClaimNotEditableException::class);
        $session->update(['hours' => 5]);
    }

    public function test_a_submitted_claim_refuses_new_sessions(): void
    {
        $lecturer = User::factory()->create();

        $claim = Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2025-09-01',
            'period_end' => '2025-09-30',
            'status' => 'submitted',
        ]);

        $this->expectException(ClaimNotEditableException::class);

        $claim->sessions()->create([
            'source' => SessionSource::Manual,
            'activity_type' => ActivityType::Marking,
            'hours' => 3,
        ]);
    }

    public function test_a_submitted_claims_session_refuses_deletion(): void
    {
        $lecturer = User::factory()->create();

        $claim = Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2025-09-01',
            'period_end' => '2025-09-30',
            'status' => 'draft',
        ]);

        $session = $claim->sessions()->create([
            'source' => SessionSource::Manual,
            'activity_type' => ActivityType::Consultation,
            'hours' => 1,
        ]);

        $claim->update(['status' => 'submitted']);

        $this->expectException(ClaimNotEditableException::class);
        $session->delete();
    }

    public function test_a_rejected_claims_sessions_can_still_be_edited(): void
    {
        $lecturer = User::factory()->create();

        $claim = Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2025-09-01',
            'period_end' => '2025-09-30',
            'status' => 'rejected',
        ]);

        $session = $claim->sessions()->create([
            'source' => SessionSource::Manual,
            'activity_type' => ActivityType::Marking,
            'hours' => 3,
        ]);

        $session->update(['hours' => 4]);

        $this->assertSame('4.00', $session->fresh()->hours);
    }

    public function test_claim_snapshot_fields_refuse_modification_once_past_draft(): void
    {
        $lecturer = User::factory()->create();

        $claim = Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2025-09-01',
            'period_end' => '2025-09-30',
            'status' => 'submitted',
            'rate_snapshot' => 15000,
        ]);

        $this->expectException(ClaimNotEditableException::class);

        $claim->update(['rate_snapshot' => 99999]);
    }

    public function test_claim_status_can_still_transition_once_past_draft(): void
    {
        $lecturer = User::factory()->create();

        $claim = Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2025-09-01',
            'period_end' => '2025-09-30',
            'status' => 'submitted',
        ]);

        // Status itself must remain changeable — that's how the approval workflow progresses.
        $claim->update(['status' => 'hod_approved']);

        $this->assertSame('hod_approved', $claim->fresh()->status->value);
    }
}
