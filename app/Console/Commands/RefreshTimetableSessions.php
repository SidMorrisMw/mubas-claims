<?php

namespace App\Console\Commands;

use App\Exceptions\TimetableRefreshFailedException;
use App\Models\TimetableLecturer;
use App\Services\TimetableApiClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('timetable:refresh {username? : Only refresh this lecturer\'s sessions}')]
#[Description('Force-refresh class-timetable sessions, bypassing the cache — for all known lecturers, or just one')]
class RefreshTimetableSessions extends Command
{
    public function __construct(protected TimetableApiClient $client)
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $username = $this->argument('username');

        $usernames = $username
            ? collect([trim($username)])
            : TimetableLecturer::pluck('username');

        if ($usernames->isEmpty()) {
            $this->warn('No lecturers to refresh.');

            return self::SUCCESS;
        }

        $refreshed = 0;
        $failed = 0;

        foreach ($usernames as $u) {
            try {
                $sessions = $this->client->getLecturerSessions($u, fresh: true);
                $refreshed++;
                $this->line("{$u}: refreshed ({$sessions->count()} sessions).");
            } catch (TimetableRefreshFailedException $e) {
                $failed++;
                $this->error("{$u}: refresh failed — {$e->getMessage()}");
            }
        }

        $this->line("Refreshed {$refreshed}, failed {$failed}.");

        return ($failed > 0 && $refreshed === 0) ? self::FAILURE : self::SUCCESS;
    }
}
