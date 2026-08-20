<?php

namespace Tests\Feature;

use App\Services\ClaimReadinessChecker;
use Tests\TestCase;

class ClaimReadinessCheckerTest extends TestCase
{
    public function test_a_missing_student_count_blocks_continuation(): void
    {
        $checker = new ClaimReadinessChecker;

        $sessions = collect([['hours' => 4]]);
        $classes = collect([
            ['class_code' => 'BSE1', 'module_code' => 'CIS-ISE-111'],
        ]);

        $missing = $checker->missingRequirements($sessions, $classes, [], collect());

        $this->assertFalse($checker->isReady($sessions, $classes, [], collect()));
        $this->assertContains('Enter a student count for BSE1 (CIS-ISE-111).', $missing);
    }

    public function test_ready_once_every_class_has_a_count_and_no_duty_is_incomplete(): void
    {
        $checker = new ClaimReadinessChecker;

        $sessions = collect([['hours' => 4]]);
        $classes = collect([
            ['class_code' => 'BSE1', 'module_code' => 'CIS-ISE-111'],
        ]);
        $counts = ['BSE1|CIS-ISE-111' => 45];

        $this->assertTrue($checker->isReady($sessions, $classes, $counts, collect()));
    }

    public function test_at_least_one_session_or_duty_is_required(): void
    {
        $checker = new ClaimReadinessChecker;

        $missing = $checker->missingRequirements(collect(), collect(), [], collect());

        $this->assertContains('Confirm at least one session, or add a duty.', $missing);
    }

    public function test_a_duty_missing_hours_or_description_blocks_continuation(): void
    {
        $checker = new ClaimReadinessChecker;

        $duties = collect([
            ['hours' => null, 'description' => ''],
        ]);

        $missing = $checker->missingRequirements(collect([['hours' => 1]]), collect(), [], $duties);

        $this->assertContains('Duty 1: enter the hours worked.', $missing);
        $this->assertContains('Duty 1: add a description.', $missing);
    }

    public function test_a_class_with_no_confirmed_sessions_left_is_not_required(): void
    {
        $checker = new ClaimReadinessChecker;

        // Only sessions still confirmed feed distinctClasses() in the
        // controller, so an empty $classes collection here represents a
        // class the lecturer has unticked entirely — it must not block.
        $this->assertTrue($checker->isReady(collect([['hours' => 1]]), collect(), [], collect()));
    }
}
