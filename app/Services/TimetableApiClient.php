<?php

namespace App\Services;

use Illuminate\Http\Client\Pool;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class TimetableApiClient
{
    protected string $baseUrl;

    protected const CACHE_TTL_HOURS = 6;

    protected const REQUEST_TIMEOUT = 10;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) config('services.timetable.base_url'), '/');
    }

    public function lecturers(): Collection
    {
        return $this->cachedGet('lecturers', 'timetable:lecturers');
    }

    public function departments(): Collection
    {
        return $this->cachedGet('departments', 'timetable:departments');
    }

    public function schools(): Collection
    {
        return $this->cachedGet('schools', 'timetable:schools');
    }

    public function semesters(): Collection
    {
        return $this->cachedGet('semesters', 'timetable:semesters');
    }

    public function modules(): Collection
    {
        return $this->cachedGet('modules', 'timetable:modules');
    }

    public function programs(): Collection
    {
        return $this->cachedGet('programs', 'timetable:programs');
    }

    public function classes(): Collection
    {
        return $this->cachedGet('classes', 'timetable:classes');
    }

    /**
     * Not cached — timetable slots change too often to trust for 6 hours.
     */
    public function classTimetable(string $classCode, int|string $semesterId): Collection
    {
        return $this->get("class-timetable/{$classCode}/{$semesterId}");
    }

    /**
     * Parse a "07:30 - 09:20" style range into hours, rounded to the nearest whole hour.
     * Malformed or missing input logs a warning and defaults to 1.0.
     */
    public function parseDuration(?string $range): float
    {
        if (! $range || ! str_contains($range, '-')) {
            Log::warning('Timetable: could not parse session duration', ['input' => $range]);

            return 1.0;
        }

        [$start, $end] = array_pad(array_map('trim', explode('-', $range, 2)), 2, null);

        $startMinutes = $this->timeToMinutes($start);
        $endMinutes = $this->timeToMinutes($end);

        if ($startMinutes === null || $endMinutes === null || $endMinutes <= $startMinutes) {
            Log::warning('Timetable: could not parse session duration', ['input' => $range]);

            return 1.0;
        }

        return round(($endMinutes - $startMinutes) / 60);
    }

    /**
     * All sessions a lecturer teaches, deduplicated per semester, with computed hours.
     *
     * @return Collection<int, array{
     *     day: ?string, time: ?string, hours: float, module_code: ?string, module_name: ?string,
     *     class_code: ?string, room: ?string, semester_id: mixed, semester_name: ?string,
     * }>
     */
    public function getLecturerSessions(string $username): Collection
    {
        $username = trim($username);

        $lecturer = $this->lecturers()->first(
            fn ($record) => isset($record['username']) && trim((string) $record['username']) === $username
        );

        if (! $lecturer) {
            Log::warning('Timetable: lecturer not found', ['username' => $username]);

            return collect();
        }

        $pairs = collect($lecturer['modules'] ?? [])
            ->filter(fn ($module) => isset($module['class_code'], $module['semester_id']))
            ->map(fn ($module) => [
                'class_code' => (string) $module['class_code'],
                'semester_id' => $module['semester_id'],
            ])
            ->unique(fn ($pair) => $pair['class_code'].'|'.$pair['semester_id'])
            ->values();

        if ($pairs->isEmpty()) {
            return collect();
        }

        $slots = $this->fetchSlotsForPairs($pairs, $username);

        $semesterNames = $this->semesters()->keyBy(fn ($semester) => (string) ($semester['id'] ?? ''));

        return $slots
            ->unique(fn ($slot) => implode('|', [
                $slot['semester_id'],
                $slot['day'] ?? '',
                $slot['time'] ?? '',
                $slot['room'] ?? '',
            ]))
            ->map(function ($slot) use ($semesterNames) {
                $semester = $semesterNames->get((string) $slot['semester_id']);

                return [
                    'day' => $slot['day'] ?? null,
                    'time' => $slot['time'] ?? null,
                    'hours' => $this->parseDuration($slot['time'] ?? null),
                    'module_code' => $slot['module_code'] ?? null,
                    'module_name' => $slot['name'] ?? null,
                    'class_code' => $slot['class_code'],
                    'room' => $slot['room'] ?? null,
                    'semester_id' => $slot['semester_id'],
                    'semester_name' => $semester['name'] ?? null,
                ];
            })
            ->values();
    }

    /**
     * Fetch class-timetable for every {class_code, semester_id} pair in parallel,
     * tag each slot with its pair, and filter down to the given lecturer's slots.
     *
     * @param  Collection<int, array{class_code: string, semester_id: mixed}>  $pairs
     */
    protected function fetchSlotsForPairs(Collection $pairs, string $username): Collection
    {
        $responses = Http::pool(fn (Pool $pool) => $pairs
            ->map(fn ($pair) => $pool->as($this->pairKey($pair))
                ->timeout(self::REQUEST_TIMEOUT)
                ->get("{$this->baseUrl}/class-timetable/{$pair['class_code']}/{$pair['semester_id']}"))
            ->all());

        $slots = collect();

        foreach ($pairs as $pair) {
            $response = $responses[$this->pairKey($pair)] ?? null;

            if ($response instanceof Throwable) {
                Log::error('Timetable: class-timetable request failed', [
                    'pair' => $pair,
                    'message' => $response->getMessage(),
                ]);

                continue;
            }

            if (! $response || ! $response->successful()) {
                Log::error('Timetable: class-timetable request returned an error status', [
                    'pair' => $pair,
                    'status' => $response?->status(),
                ]);

                continue;
            }

            foreach ($this->extractData($response->json()) as $slot) {
                if (! isset($slot['lecturer']) || trim((string) $slot['lecturer']) !== $username) {
                    continue;
                }

                $slot['class_code'] = $pair['class_code'];
                $slot['semester_id'] = $pair['semester_id'];
                $slots->push($slot);
            }
        }

        return $slots;
    }

    protected function pairKey(array $pair): string
    {
        return $pair['class_code'].'|'.$pair['semester_id'];
    }

    protected function timeToMinutes(?string $time): ?int
    {
        if ($time === null || ! preg_match('/^(\d{1,2}):(\d{2})$/', $time, $matches)) {
            return null;
        }

        return ((int) $matches[1]) * 60 + (int) $matches[2];
    }

    /**
     * GET an endpoint, cached for 6 hours. Failures are never cached, so a
     * recovered API is retried on the very next call instead of staying dark.
     */
    protected function cachedGet(string $path, string $cacheKey): Collection
    {
        if (Cache::has($cacheKey)) {
            return collect(Cache::get($cacheKey));
        }

        $json = $this->fetchJson($path);

        if ($json === null) {
            return collect();
        }

        $data = $this->extractData($json);

        Cache::put($cacheKey, $data->all(), now()->addHours(self::CACHE_TTL_HOURS));

        return $data;
    }

    protected function get(string $path): Collection
    {
        return $this->extractData($this->fetchJson($path));
    }

    /**
     * @return array<mixed>|null Null on any failure — connection, timeout, non-2xx, bad JSON.
     */
    protected function fetchJson(string $path): ?array
    {
        try {
            $response = Http::timeout(self::REQUEST_TIMEOUT)->get("{$this->baseUrl}/{$path}");
            $response->throw();

            $json = $response->json();

            if (! is_array($json)) {
                Log::error('Timetable API: unexpected response shape', [
                    'endpoint' => $path,
                    'body' => $response->body(),
                ]);

                return null;
            }

            return $json;
        } catch (Throwable $e) {
            Log::error('Timetable API request failed', [
                'endpoint' => $path,
                'message' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * The API sometimes wraps results as {"data": [...]} and sometimes returns a bare array.
     */
    protected function extractData(?array $json): Collection
    {
        if ($json === null) {
            return collect();
        }

        if (array_is_list($json)) {
            return collect($json);
        }

        return collect($json['data'] ?? []);
    }
}
