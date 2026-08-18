<?php

namespace Tests\Feature;

use App\Enums\Qualification;
use App\Exceptions\NoApplicableRateException;
use App\Models\HourlyRate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HourlyRateTest extends TestCase
{
    use RefreshDatabase;

    public function test_resolves_the_latest_rate_on_or_before_the_given_date(): void
    {
        $admin = User::factory()->admin()->create();

        HourlyRate::create(['qualification' => Qualification::Masters, 'rate_per_hour' => 15000, 'effective_from' => '2025-01-01', 'created_by' => $admin->id]);
        HourlyRate::create(['qualification' => Qualification::Masters, 'rate_per_hour' => 17000, 'effective_from' => '2025-09-01', 'created_by' => $admin->id]);

        // Before either rate takes effect.
        $this->assertNull(HourlyRate::resolveFor(Qualification::Masters, '2024-12-31'));

        // Exactly on the first rate's effective date, and any date after it but before the next change.
        $this->assertSame('15000.00', HourlyRate::resolveFor(Qualification::Masters, '2025-01-01')->rate_per_hour);
        $this->assertSame('15000.00', HourlyRate::resolveFor(Qualification::Masters, '2025-06-01')->rate_per_hour);

        // On/after the second rate's effective date, the new one applies.
        $this->assertSame('17000.00', HourlyRate::resolveFor(Qualification::Masters, '2025-09-01')->rate_per_hour);
        $this->assertSame('17000.00', HourlyRate::resolveFor(Qualification::Masters, '2026-01-01')->rate_per_hour);
    }

    public function test_resolution_throws_rather_than_defaulting_to_zero_when_nothing_applies(): void
    {
        $this->expectException(NoApplicableRateException::class);

        HourlyRate::resolveRatePerHourOrFail(Qualification::PhD, now());
    }

    public function test_resolve_for_returns_null_explicitly_when_nothing_applies(): void
    {
        $this->assertNull(HourlyRate::resolveFor(Qualification::PhD, now()));
    }

    public function test_resolve_for_is_deterministic_when_two_rows_share_the_same_effective_from(): void
    {
        $admin = User::factory()->admin()->create();

        HourlyRate::create(['qualification' => Qualification::Bachelors, 'rate_per_hour' => 8000, 'effective_from' => '2026-01-01', 'created_by' => $admin->id]);
        $latest = HourlyRate::create(['qualification' => Qualification::Bachelors, 'rate_per_hour' => 8500, 'effective_from' => '2026-01-01', 'created_by' => $admin->id]);

        // Same effective_from, different rate — the higher id (the one inserted
        // later) must win, deterministically, not whichever the DB happens to return first.
        $resolved = HourlyRate::resolveFor(Qualification::Bachelors, '2026-01-01');

        $this->assertSame($latest->id, $resolved->id);
        $this->assertSame('8500.00', $resolved->rate_per_hour);
    }
}
