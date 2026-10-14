<?php

namespace Tests\Feature;

use App\Enums\ActivityType;
use App\Enums\ClaimStatus;
use App\Enums\Qualification;
use App\Enums\SessionSource;
use App\Exceptions\ClaimNotEditableException;
use App\Models\AppSetting;
use App\Models\Claim;
use App\Models\HourlyRate;
use App\Models\User;
use App\Services\ClaimReviewBuilder;
use App\Services\ClaimSubmissionService;
use App\Services\ClaimSummaryBuilder;
use App\Services\ClaimTotalCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClaimMarkingTotalsTest extends TestCase
{
    use RefreshDatabase;

    protected function lecturer(): User
    {
        $admin = User::factory()->admin()->create();
        HourlyRate::create(['qualification' => Qualification::Bachelors, 'rate_per_hour' => 8000, 'effective_from' => '2025-01-01', 'created_by' => $admin->id]);

        return User::factory()->create([
            'qualification' => Qualification::Bachelors,
            'bank_name' => 'National Bank of Malawi',
            'bank_branch' => 'Chichiri',
            'account_number' => '1234567890',
            'account_holder_name' => 'Test Lecturer',
        ]);
    }

    protected function draft(User $lecturer): Claim
    {
        return Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
            'period_label' => 'November 2026',
            'status' => ClaimStatus::Draft,
        ]);
    }

    protected function marking(Claim $claim, ?int $scripts, float $hours = 0, string $module = 'CIS121'): void
    {
        $claim->sessions()->create([
            'source' => SessionSource::Manual,
            'activity_type' => ActivityType::Marking,
            'module_code' => $module,
            'script_count' => $scripts,
            'hours' => $hours,
            'confirmed' => true,
        ]);
    }

    public function test_three_entries_of_ten_scripts_give_five_hours_and_forty_thousand(): void
    {
        $claim = $this->draft($this->lecturer());

        $this->marking($claim, 10);
        $this->marking($claim, 10);
        $this->marking($claim, 10);

        $claim->recalculateTotals();
        $claim->refresh();

        // Rounded once on 30 scripts: per-entry rounding would have given 6 hours.
        $this->assertSame('5.00', $claim->total_hours);
        $this->assertSame('40000.00', $claim->total_amount);
    }

    public function test_eight_scripts_give_one_hour(): void
    {
        $claim = $this->draft($this->lecturer());

        $this->marking($claim, 8);

        $claim->recalculateTotals();
        $claim->refresh();

        $this->assertSame('1.00', $claim->total_hours);
        $this->assertSame('8000.00', $claim->total_amount);
    }

    public function test_marking_uses_the_admin_setting_and_other_duties_are_not_rounded(): void
    {
        $claim = $this->draft($this->lecturer());
        AppSetting::set(AppSetting::SCRIPTS_PER_HOUR, '10');

        $this->marking($claim, 25);
        $claim->sessions()->create([
            'source' => SessionSource::Manual,
            'activity_type' => ActivityType::Invigilation,
            'session_date' => '2026-11-05',
            'hours' => 2.5,
            'confirmed' => true,
        ]);

        $claim->recalculateTotals();
        $claim->refresh();

        // 25 / 10 = 2.5, half up gives 3, plus 2.5 invigilation hours untouched.
        $this->assertSame('5.50', $claim->total_hours);
        $this->assertSame('44000.00', $claim->total_amount);
    }

    public function test_a_legacy_claim_with_typed_marking_hours_computes_exactly_as_before(): void
    {
        $lecturer = $this->lecturer();
        $claim = $this->draft($lecturer);

        // Typed hours, with a script count that would give 17 hours if it were used.
        $this->marking($claim, 100, 4.0);
        $this->marking($claim, 2, 2.0);

        // Submitted before scripts-based marking existed: no snapshot. A
        // builder update skips the model events, as a historical row would.
        Claim::whereKey($claim->id)->update([
            'status' => ClaimStatus::Submitted->value,
            'qualification_snapshot' => 'Bachelors',
            'rate_snapshot' => 8000,
            'scripts_per_hour_snapshot' => null,
            'total_hours' => 6,
            'total_amount' => 48000,
        ]);
        $claim = $claim->fresh();

        $calculator = new ClaimTotalCalculator;
        $totals = $calculator->forClaim($claim, 8000, $calculator->scriptsPerHourFor($claim));

        $this->assertNull($totals['scripts_per_hour']);
        $this->assertSame(0.0, $totals['marking_hours']);
        $this->assertSame(6.0, $totals['duty_hours']);
        $this->assertSame(6.0, $totals['total_hours']);
        $this->assertSame(48000.0, $totals['total_amount']);

        $review = app(ClaimReviewBuilder::class)->build($claim);
        $this->assertSame(6.0, $review->dutyHours);
        $this->assertSame(0.0, $review->markingHours);
        $this->assertSame(6.0, $review->totalHours);

        $summary = app(ClaimSummaryBuilder::class)->build($claim);
        $this->assertSame(6.0, $summary->totalHours);
        $this->assertSame(48000.0, $summary->totalAmount);
        $this->assertSame(0.0, $summary->markingHours);

        // And it stays that way whatever the setting is changed to.
        AppSetting::set(AppSetting::SCRIPTS_PER_HOUR, '1');
        $this->assertSame(6.0, app(ClaimSummaryBuilder::class)->build($claim->fresh())->totalHours);
    }

    public function test_submission_freezes_scripts_per_hour_and_a_later_change_does_not_alter_the_claim(): void
    {
        $lecturer = $this->lecturer();
        $claim = $this->draft($lecturer);

        $this->marking($claim, 10);
        $this->marking($claim, 10);
        $this->marking($claim, 10);

        $submitted = app(ClaimSubmissionService::class)->submit($claim, $lecturer);

        $this->assertSame(6, $submitted->scripts_per_hour_snapshot);
        $this->assertSame('5.00', $submitted->total_hours);
        $this->assertSame('40000.00', $submitted->total_amount);

        AppSetting::set(AppSetting::SCRIPTS_PER_HOUR, '2');

        $summary = app(ClaimSummaryBuilder::class)->build($submitted->fresh());
        $this->assertSame(5.0, $summary->markingHours);
        $this->assertSame(6, $summary->scriptsPerHour);
        $this->assertSame(40000.0, $summary->totalAmount);

        $review = app(ClaimReviewBuilder::class)->build($submitted->fresh());
        $this->assertSame(5.0, $review->markingHours);
        $this->assertSame(30, $review->markingScripts);
    }

    public function test_the_snapshot_cannot_be_changed_once_submitted(): void
    {
        $lecturer = $this->lecturer();
        $claim = $this->draft($lecturer);
        $this->marking($claim, 10);

        $submitted = app(ClaimSubmissionService::class)->submit($claim, $lecturer);

        $this->expectException(ClaimNotEditableException::class);

        $submitted->update(['scripts_per_hour_snapshot' => 99]);
    }

    public function test_the_setting_falls_back_to_six_when_absent_or_unusable(): void
    {
        $this->assertSame(6, AppSetting::scriptsPerHour());

        AppSetting::set(AppSetting::SCRIPTS_PER_HOUR, '0');
        $this->assertSame(6, AppSetting::scriptsPerHour());

        AppSetting::set(AppSetting::SCRIPTS_PER_HOUR, '8');
        $this->assertSame(8, AppSetting::scriptsPerHour());
    }
}
