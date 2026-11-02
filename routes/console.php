<?php

use App\Console\Commands\RefreshTimetableSessions;
use App\Console\Commands\RemindClaimDeadline;
use App\Console\Commands\RemindStalledClaims;
use App\Console\Commands\SyncTimetableData;
use App\Services\TimetableFreshnessPolicy;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Tier 1 + Tier 2 reference data (schools, departments, semesters, modules, programs, classes, lecturers).
Schedule::command(SyncTimetableData::class)->daily();

// Remind approvers (one digest each) and lecturers about claims stalled at a stage.
Schedule::command(RemindStalledClaims::class)->dailyAt('08:00')->timezone('Africa/Blantyre');

// Nudge lecturers who have not submitted last month's claim, 7 and 2 days before the deadline day.
Schedule::command(RemindClaimDeadline::class)->dailyAt('08:00')->timezone('Africa/Blantyre');

// Tier 3: keep cached class-timetable sessions warm. Cadence tracks how
// settled the current semester is — evaluated fresh on every scheduler
// tick, so it adapts automatically as a semester moves past its 21-day
// settling window.
Schedule::command(RefreshTimetableSessions::class)
    ->cron(app(TimetableFreshnessPolicy::class)->recommendedCronExpression());
