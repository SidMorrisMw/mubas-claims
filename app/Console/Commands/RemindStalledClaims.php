<?php

namespace App\Console\Commands;

use App\Services\ClaimReminders;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('claims:remind {--dry-run : List what would be sent, send nothing}')]
#[Description('Remind approvers (one digest each) and lecturers about claims stalled at a stage')]
class RemindStalledClaims extends Command
{
    public function handle(ClaimReminders $reminders): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $plan = $reminders->plan();

        if ($plan['digests']->isEmpty() && $plan['lecturers']->isEmpty()) {
            $this->line('No stalled claims to remind about.');

            return self::SUCCESS;
        }

        foreach ($plan['digests'] as $digest) {
            $list = $digest['items']->map(fn ($i) => "{$i['claim']->reference} ({$i['days']}d)")->implode(', ');
            $this->line(($dryRun ? 'Would send' : 'Sending')." digest to {$digest['email']} ({$digest['stage']->label()}): {$list}");
        }

        foreach ($plan['lecturers'] as $item) {
            $this->line(($dryRun ? 'Would remind' : 'Reminding')." {$item['claim']->lecturer->email} about {$item['claim']->reference} ({$item['stage']->label()}, {$item['days']}d)");
        }

        if ($dryRun) {
            return self::SUCCESS;
        }

        $sent = $reminders->send($plan);
        $this->line("Reminded about {$sent} claim(s).");

        return self::SUCCESS;
    }
}
