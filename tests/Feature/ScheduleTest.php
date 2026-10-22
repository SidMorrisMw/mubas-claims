<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

class ScheduleTest extends TestCase
{
    public function test_the_timetable_sync_and_the_session_refresh_are_scheduled(): void
    {
        $commands = collect(app(Schedule::class)->events())->map(fn ($event) => (string) $event->command);

        $this->assertTrue($commands->contains(fn ($c) => str_contains($c, 'timetable:sync')), 'timetable:sync is not scheduled');
        $this->assertTrue($commands->contains(fn ($c) => str_contains($c, 'timetable:refresh')), 'the session refresh is not scheduled');
    }
}
