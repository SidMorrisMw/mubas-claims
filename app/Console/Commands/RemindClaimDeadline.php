<?php

namespace App\Console\Commands;

use App\Services\ClaimDeadlineNudge;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('claims:remind-deadline {--dry-run : List what would be sent, send nothing}')]
#[Description("Email lecturers who have not submitted last month's claim, 7 and 2 days before the deadline day")]
class RemindClaimDeadline extends Command
{
    public function handle(ClaimDeadlineNudge $nudge): int
    {
        $dryRun = (bool) $this->option('dry-run');

        if ($nudge->reminderDue() === null) {
            $this->line('No deadline reminder is due today.');

            return self::SUCCESS;
        }

        $plan = $nudge->plan();

        if ($plan->isEmpty()) {
            $this->line('No lecturers to remind.');

            return self::SUCCESS;
        }

        foreach ($plan as $item) {
            $this->line(($dryRun ? 'Would remind' : 'Reminding')." {$item['lecturer']->email} about {$item['month']['label']} ({$item['which']} reminder)");
        }

        if ($dryRun) {
            return self::SUCCESS;
        }

        $this->line("Reminded {$nudge->send($plan)} lecturer(s).");

        return self::SUCCESS;
    }
}
