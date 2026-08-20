<?php

namespace Tests\Feature;

use App\Services\ClaimTotalCalculator;
use Tests\TestCase;

class ClaimTotalCalculatorTest extends TestCase
{
    public function test_duty_hours_are_included_in_the_total_at_the_same_rate_as_teaching(): void
    {
        $calculator = new ClaimTotalCalculator;

        $sessions = collect([
            ['hours' => 12.0],
            ['hours' => 12.0],
        ]);

        $duties = collect([
            ['hours' => 4.0, 'description' => 'Marking'],
        ]);

        $totals = $calculator->calculate($sessions, $duties, 8000);

        $this->assertSame(24.0, $totals['teaching_hours']);
        $this->assertSame(4.0, $totals['duty_hours']);
        $this->assertSame(28.0, $totals['total_hours']);
        $this->assertSame(224000.0, $totals['total_amount']);
    }

    public function test_script_count_does_not_affect_the_total(): void
    {
        $calculator = new ClaimTotalCalculator;

        $withScripts = $calculator->calculate(collect(), collect([
            ['hours' => 5.0, 'description' => 'Exam marking', 'script_count' => 65],
        ]), 8000);

        $withMoreScripts = $calculator->calculate(collect(), collect([
            ['hours' => 5.0, 'description' => 'Exam marking', 'script_count' => 500],
        ]), 8000);

        $this->assertSame($withScripts['total_amount'], $withMoreScripts['total_amount']);
        $this->assertSame(40000.0, $withScripts['total_amount']);
    }

    public function test_totals_are_zero_when_there_are_no_sessions_or_duties(): void
    {
        $calculator = new ClaimTotalCalculator;

        $totals = $calculator->calculate(collect(), collect(), 8000);

        $this->assertSame(0.0, $totals['total_hours']);
        $this->assertSame(0.0, $totals['total_amount']);
    }
}
