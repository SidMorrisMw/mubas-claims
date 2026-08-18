<?php

namespace App\Console\Commands;

use App\Models\Department;
use App\Models\School;
use App\Models\Semester;
use App\Services\TimetableApiClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

#[Signature('timetable:sync')]
#[Description('Sync schools, departments, and semesters from the timetable API')]
class SyncTimetableData extends Command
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
        $this->syncTable('Schools', $this->client->schools(), fn ($record) => $this->upsertSchool($record));
        $this->syncTable('Departments', $this->client->departments(), fn ($record) => $this->upsertDepartment($record));
        $this->syncTable('Semesters', $this->client->semesters(), fn ($record) => $this->upsertSemester($record));

        return self::SUCCESS;
    }

    /**
     * Run $upsert over every record, tally the outcome, and print a summary line.
     */
    protected function syncTable(string $label, Collection $records, callable $upsert): void
    {
        $created = 0;
        $updated = 0;
        $skipped = 0;

        foreach ($records as $record) {
            try {
                $model = $upsert($record);

                if ($model === null) {
                    $skipped++;

                    continue;
                }

                $model->wasRecentlyCreated ? $created++ : $updated++;
            } catch (Throwable $e) {
                $skipped++;

                Log::error("Timetable sync: failed to save {$label} record", [
                    'record' => $record,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        $this->line("{$label}: {$created} created, {$updated} updated, {$skipped} skipped.");
    }

    protected function upsertSchool(array $record): ?School
    {
        if (! isset($record['id'], $record['code'])) {
            Log::warning('Timetable sync: school record missing id/code', ['record' => $record]);

            return null;
        }

        return School::updateOrCreate(
            ['id' => $record['id']],
            [
                'code' => $record['code'],
                'name' => $record['name'] ?? '',
                'synced_at' => now(),
            ]
        );
    }

    protected function upsertDepartment(array $record): ?Department
    {
        if (! isset($record['id'], $record['code'])) {
            Log::warning('Timetable sync: department record missing id/code', ['record' => $record]);

            return null;
        }

        return Department::updateOrCreate(
            ['id' => $record['id']],
            [
                'code' => $record['code'],
                'code_2' => $record['code_2'] ?? null,
                'code_3' => $record['code_3'] ?? null,
                'name' => $record['name'] ?? '',
                'email' => $record['email'] ?? null,
                'school_code' => $record['school_code'] ?? null,
                'synced_at' => now(),
            ]
        );
    }

    protected function upsertSemester(array $record): ?Semester
    {
        if (! isset($record['id'])) {
            Log::warning('Timetable sync: semester record missing id', ['record' => $record]);

            return null;
        }

        // 'status' is intentionally omitted: the API has no such field, so it stays
        // a locally-managed value that defaults to 'active' on first creation only.
        return Semester::updateOrCreate(
            ['external_id' => $record['id']],
            [
                'name' => $record['name'] ?? '',
                'start_date' => $record['start_date'] ?? null,
                'end_date' => $record['end_date'] ?? null,
                'academic_year_id' => $record['academic_year_id'] ?? null,
                'synced_at' => now(),
            ]
        );
    }
}
