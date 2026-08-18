<?php

namespace Tests\Feature;

use App\Enums\ClaimStatus;
use App\Enums\Qualification;
use App\Models\Claim;
use App\Models\HourlyRate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClaimSnapshotImmutabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_rate_does_not_affect_an_existing_claims_snapshot(): void
    {
        $admin = User::factory()->admin()->create();
        $lecturer = User::factory()->create(['qualification' => Qualification::Masters]);

        HourlyRate::create(['qualification' => Qualification::Masters, 'rate_per_hour' => 15000, 'effective_from' => '2025-01-01', 'created_by' => $admin->id]);

        $claim = Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2025-09-01',
            'period_end' => '2025-09-30',
            'status' => ClaimStatus::Submitted,
            'qualification_snapshot' => Qualification::Masters,
            'rate_snapshot' => 15000,
            'total_hours' => 10,
            'total_amount' => 150000,
            'reference' => 'CLM-2025-09-0001',
            'submitted_at' => now(),
        ]);

        // A rate change after the claim was already submitted...
        HourlyRate::create(['qualification' => Qualification::Masters, 'rate_per_hour' => 17000, 'effective_from' => '2025-10-01', 'created_by' => $admin->id]);

        $claim->refresh();

        // ...must never alter what this claim already had snapshotted.
        $this->assertSame('15000.00', $claim->rate_snapshot);
        $this->assertSame('150000.00', $claim->total_amount);

        // The live rate for today has moved on, proving the snapshot really is frozen, not recomputed.
        $this->assertSame('17000.00', HourlyRate::resolveFor(Qualification::Masters, now())->rate_per_hour);
    }
}
