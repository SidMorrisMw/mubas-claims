<?php

namespace App\Console\Commands;

use App\Models\Department;
use App\Models\Module;
use App\Models\Program;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Semester;
use App\Models\TimetableLecturer;
use App\Services\TimetableApiClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

#[Signature('timetable:sync')]
#[Description('Sync reference data (schools, departments, semesters, modules, programs, classes, lecturers) from the timetable API')]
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
        $allSucceeded = true;

        $allSucceeded = $this->syncEndpoint('Schools', TimetableApiClient::CACHE_KEY_SCHOOLS, $this->client->schools(), fn ($record) => $this->upsertSchool($record)) && $allSucceeded;
        $allSucceeded = $this->syncEndpoint('Departments', TimetableApiClient::CACHE_KEY_DEPARTMENTS, $this->client->departments(), fn ($record) => $this->upsertDepartment($record)) && $allSucceeded;
        $allSucceeded = $this->syncEndpoint('Semesters', TimetableApiClient::CACHE_KEY_SEMESTERS, $this->client->semesters(), fn ($record) => $this->upsertSemester($record)) && $allSucceeded;
        $allSucceeded = $this->syncEndpoint('Modules', TimetableApiClient::CACHE_KEY_MODULES, $this->client->modules(), fn ($record) => $this->upsertModule($record)) && $allSucceeded;
        $allSucceeded = $this->syncEndpoint('Programs', TimetableApiClient::CACHE_KEY_PROGRAMS, $this->client->programs(), fn ($record) => $this->upsertProgram($record)) && $allSucceeded;
        $allSucceeded = $this->syncEndpoint('Classes', TimetableApiClient::CACHE_KEY_CLASSES, $this->client->classes(), fn ($record) => $this->upsertClass($record)) && $allSucceeded;
        $allSucceeded = $this->syncEndpoint('Lecturers', TimetableApiClient::CACHE_KEY_LECTURERS, $this->client->lecturers(), fn ($record) => $this->upsertLecturer($record)) && $allSucceeded;

        if (! $allSucceeded) {
            $this->error('One or more timetable endpoints were unreachable. Local data for those tables was left untouched.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * Sync one endpoint's records, but only if the fetch actually succeeded.
     * TimetableApiClient never caches a failed response, so an empty cache
     * entry after the call means this endpoint is down right now — in that
     * case we skip it entirely rather than treat "nothing to sync" as
     * "sync everything to empty."
     */
    protected function syncEndpoint(string $label, string $cacheKey, Collection $records, callable $upsert): bool
    {
        if (! Cache::has($cacheKey)) {
            Log::error("Timetable sync: {$label} endpoint unreachable — skipping, local data untouched", ['cache_key' => $cacheKey]);
            $this->error("{$label}: endpoint unreachable, local data left untouched.");

            return false;
        }

        $this->syncTable($label, $records, $upsert);

        return true;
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

        $attributes = [
            'code' => $record['code'],
            'code_2' => $record['code_2'] ?? null,
            'code_3' => $record['code_3'] ?? null,
            'name' => $record['name'] ?? '',
            'email' => $record['email'] ?? null,
            'school_code' => $record['school_code'] ?? null,
            'synced_at' => now(),
        ];

        // The email is where the HOD's notifications go. A value already held
        // locally (set by hand) is never replaced by the API's; an empty one is filled.
        if (filled(Department::whereKey($record['id'])->value('email'))) {
            unset($attributes['email']);
        }

        return Department::updateOrCreate(['id' => $record['id']], $attributes);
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

    protected function upsertModule(array $record): ?Module
    {
        if (! isset($record['id'], $record['code'])) {
            Log::warning('Timetable sync: module record missing id/code', ['record' => $record]);

            return null;
        }

        return Module::updateOrCreate(
            ['id' => $record['id']],
            [
                'code' => $record['code'],
                'name' => $record['name'] ?? '',
                'department_code' => $record['department_code'] ?? null,
                'department_name' => $record['department_name'] ?? null,
                'department_id' => $record['department_id'] ?? null,
                'synced_at' => now(),
            ]
        );
    }

    protected function upsertProgram(array $record): ?Program
    {
        if (! isset($record['id'], $record['code'])) {
            Log::warning('Timetable sync: program record missing id/code', ['record' => $record]);

            return null;
        }

        return Program::updateOrCreate(
            ['id' => $record['id']],
            [
                'code' => $record['code'],
                'name' => $record['name'] ?? '',
                'synced_at' => now(),
            ]
        );
    }

    protected function upsertClass(array $record): ?SchoolClass
    {
        if (! isset($record['id'], $record['code'])) {
            Log::warning('Timetable sync: class record missing id/code', ['record' => $record]);

            return null;
        }

        return SchoolClass::updateOrCreate(
            ['id' => $record['id']],
            [
                'code' => $record['code'],
                'name' => $record['name'] ?? '',
                'synced_at' => now(),
            ]
        );
    }

    protected function upsertLecturer(array $record): ?TimetableLecturer
    {
        $username = trim((string) ($record['username'] ?? ''));

        if ($username === '') {
            Log::warning('Timetable sync: lecturer record missing username', ['record' => $record]);

            return null;
        }

        return TimetableLecturer::updateOrCreate(
            ['username' => $username],
            [
                'teacher_name' => $record['teacher_name'] ?? '',
                'email' => $record['email'] ?? null,
                'department_code' => $record['department_code'] ?? null,
                'department_code_2' => $record['department_code_2'] ?? null,
                'modules' => $record['modules'] ?? [],
                'synced_at' => now(),
            ]
        );
    }
}
