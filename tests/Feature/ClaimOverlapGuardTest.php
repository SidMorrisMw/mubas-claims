<?php

namespace Tests\Feature;

use App\Enums\ClaimStatus;
use App\Models\Claim;
use App\Models\User;
use App\Services\ClaimOverlapGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ClaimOverlapGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_overlapping_date_ranges_are_caught_even_when_not_the_same_calendar_month(): void
    {
        $lecturer = User::factory()->create();

        Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2025-09-01',
            'period_end' => '2025-09-30',
            'status' => ClaimStatus::Draft,
        ]);

        $guard = new ClaimOverlapGuard;

        // Sept 15 – Oct 15 overlaps Sept 1–30, despite spanning into a different month.
        $this->assertTrue($guard->overlaps($lecturer, Carbon::parse('2025-09-15'), Carbon::parse('2025-10-15')));

        // A genuinely non-overlapping range must not be flagged.
        $this->assertFalse($guard->overlaps($lecturer, Carbon::parse('2025-11-01'), Carbon::parse('2025-11-30')));
    }

    public function test_rejected_claims_are_excluded_from_the_overlap_check(): void
    {
        $lecturer = User::factory()->create();

        Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2025-09-01',
            'period_end' => '2025-09-30',
            'status' => ClaimStatus::Rejected,
        ]);

        $guard = new ClaimOverlapGuard;

        $this->assertFalse($guard->overlaps($lecturer, Carbon::parse('2025-09-10'), Carbon::parse('2025-09-20')));
    }

    public function test_a_claim_excludes_itself_from_the_overlap_check(): void
    {
        $lecturer = User::factory()->create();

        $claim = Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2025-09-01',
            'period_end' => '2025-09-30',
            'status' => ClaimStatus::Draft,
        ]);

        $guard = new ClaimOverlapGuard;

        $this->assertFalse($guard->overlaps($lecturer, Carbon::parse('2025-09-01'), Carbon::parse('2025-09-30'), excluding: $claim));
    }
}
