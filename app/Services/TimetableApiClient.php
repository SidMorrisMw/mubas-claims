<?php

namespace App\Services;

use App\Exceptions\TimetableRefreshFailedException;
use App\Models\Semester;
use App\Models\TimetableLecturer;
use Carbon\Carbon;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class TimetableApiClient
{
    public const CACHE_KEY_LECTURERS = 'timetable:lecturers';

    public const CACHE_KEY_DEPARTMENTS = 'timetable:departments';

    public const CACHE_KEY_SCHOOLS = 'timetable:schools';

    public const CACHE_KEY_SEMESTERS = 'timetable:semesters';

    public const CACHE_KEY_MODULES = 'timetable:modules';

    public const CACHE_KEY_PROGRAMS = 'timetable:programs';

    public const CACHE_KEY_CLASSES = 'timetable:classes';

    protected string $baseUrl;

    protected const CACHE_TTL_HOURS = 6;

    protected const REQUEST_TIMEOUT = 10;

    /** How long a lecturer's "last fetched at" marker survives, independent of the data TTL. */
    protected const FETCHED_AT_TTL_DAYS = 30;

    public function __construct(protected TimetableFreshnessPolicy $freshnessPolicy = new TimetableFreshnessPolicy)
    {
        $this->baseUrl = rtrim((string) config('services.timetable.base_url'), '/');
    }

    /**
     * The full lecturer directory from the live API. Used only by the sync
     * command to populate the local timetable_lecturers table — nothing on
     * the request path should call this, that's the whole point of Tier 2.
     */
    public function lecturers(): Collection
    {
        return $this->cachedGet('lecturers', self::CACHE_KEY_LECTURERS);
    }

    public function departments(): Collection
    {
        return $this->cachedGet('departments', self::CACHE_KEY_DEPARTMENTS);
    }

    public function schools(): Collection
    {
        return $this->cachedGet('schools', self::CACHE_KEY_SCHOOLS);
    }

    public function semesters(): Collection
    {
        return $this->cachedGet('semesters', self::CACHE_KEY_SEMESTERS);
    }

    public function modules(): Collection
    {
        return $this->cachedGet('modules', self::CACHE_KEY_MODULES);
    }

    public function programs(): Collection
    {
        return $this->cachedGet('programs', self::CACHE_KEY_PROGRAMS);
    }

    public function classes(): Collection
    {
        return $this->cachedGet('classes', self::CACHE_KEY_CLASSES);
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
     * Reads the lecturer from the local timetable_lecturers table (Tier 2) —
     * never hits /lecturers on the request path. When $fresh is false (the
     * default) a cached result is served if one exists, with a semester-aware
     * TTL (see TimetableFreshnessPolicy). $fresh = true always re-fetches
     * class-timetable data over the wire.
     *
     * CRITICAL: claim creation must always call this with $fresh = true.
     * Dashboards should use the default (false). Browsing tolerates a
     * timetable that's up to a day stale; a claim being created must not.
     *
     * @throws TimetableRefreshFailedException if every class-timetable
     *         request for this lecturer failed (API outage) — never thrown
     *         for a lecturer who genuinely has zero scheduled sessions.
     *
     * @return Collection<int, array{
     *     day: ?string, time: ?string, hours: float, module_code: ?string, module_name: ?string,
     *     class_code: ?string, room: ?string, semester_id: mixed, semester_name: ?string,
     * }>
     */
    public function getLecturerSessions(string $username, bool $fresh = false): Collection
    {
        $username = trim($username);
        $dataKey = $this->sessionsCacheKey($username);

        if (! $fresh && Cache::has($dataKey)) {
            return collect(Cache::get($dataKey));
        }

        $lecturerRecord = TimetableLecturer::where('username', $username)->first();

        if (! $lecturerRecord) {
            Log::warning('Timetable: no local lecturer record — has timetable:sync run?', ['username' => $username]);

            return collect();
        }

        $pairs = $this->buildPairs($lecturerRecord->modules ?? []);

        if ($pairs->isEmpty()) {
            Cache::put($dataKey, [], now()->addMinutes($this->freshnessPolicy->cacheTtlMinutesFor(collect())));
            $this->markFetched($username);

            return collect();
        }

        Log::debug('Timetable: resolved class/semester pairs for lecturer', [
            'username' => $username,
            'pairs' => $pairs->all(),
        ]);

        $fetch = $this->fetchSlotsForPairs($pairs, $username);

        if ($fetch['attempted'] > 0 && $fetch['failed'] === $fetch['attempted']) {
            Log::error('Timetable: refresh failed for lecturer — every class-timetable request errored', [
                'username' => $username,
                'attempted' => $fetch['attempted'],
            ]);

            throw new TimetableRefreshFailedException("Could not fetch timetable sessions for '{$username}'.");
        }

        Log::debug('Timetable: slots collected across all pairs before dedup', [
            'username' => $username,
            'slot_count' => $fetch['slots']->count(),
        ]);

        $sessions = $this->dedupeAndEnrich($fetch['slots']);
        $semesters = $this->relevantSemesters($pairs);
        $ttlMinutes = $this->freshnessPolicy->cacheTtlMinutesFor($semesters);

        Cache::put($dataKey, $sessions->all(), now()->addMinutes($ttlMinutes));
        $this->markFetched($username);

        // A partly failed fetch is incomplete, so it must not replace a
        // complete last known copy.
        if ($fetch['failed'] === 0) {
            $this->storeLastKnown($username, $sessions);
        }

        Log::debug('Timetable: final deduped sessions for lecturer', [
            'username' => $username,
            'session_count' => $sessions->count(),
            'total_hours' => $sessions->sum('hours'),
            'semesters' => $sessions->pluck('semester_id')->unique()->values()->all(),
            'cache_ttl_minutes' => $ttlMinutes,
        ]);

        return $sessions;
    }

    /**
     * Peek at whatever is currently cached for a lecturer without ever
     * fetching. Used to keep showing the last known data when a refresh
     * attempt fails.
     */
    public function cachedSessionsOnly(string $username): Collection
    {
        return collect(Cache::get($this->sessionsCacheKey(trim($username)), []));
    }

    /**
     * When this lecturer's sessions were last successfully fetched (from
     * cache or over the wire) — for "last updated" display. Not updated by
     * a failed fetch.
     */
    public function lastFetchedAt(string $username): ?Carbon
    {
        $meta = Cache::get($this->fetchedAtCacheKey(trim($username)));

        return isset($meta['fetched_at']) ? Carbon::parse($meta['fetched_at']) : null;
    }

    /**
     * The last complete set of sessions successfully fetched for a lecturer,
     * kept with no expiry (unlike the 24 hour working cache) so a timetable
     * outage can still be answered. Only a successful fetch writes it; a
     * failed refresh never touches it.
     *
     * When no stored copy exists, the lecturer's regular (24 hour) sessions
     * cache entry is used instead, if still present. It is read only, never
     * written back as a stored copy, and its sync time may be unknown.
     *
     * @return array{sessions: Collection, synced_at: ?Carbon}|null Null when neither exists.
     */
    public function lastKnownSessions(string $username): ?array
    {
        $username = trim($username);
        $stored = Cache::get($this->lastKnownCacheKey($username));

        if (is_array($stored) && isset($stored['sessions'], $stored['synced_at']) && is_array($stored['sessions'])) {
            return [
                'sessions' => collect($stored['sessions']),
                'synced_at' => Carbon::parse($stored['synced_at']),
            ];
        }

        $cached = Cache::get($this->sessionsCacheKey($username));

        if (! is_array($cached)) {
            return null;
        }

        return [
            'sessions' => collect($cached),
            'synced_at' => $this->lastFetchedAt($username),
        ];
    }

    protected function storeLastKnown(string $username, Collection $sessions): void
    {
        Cache::forever($this->lastKnownCacheKey($username), [
            'sessions' => $sessions->all(),
            'synced_at' => now()->toIso8601String(),
        ]);
    }

    protected function lastKnownCacheKey(string $username): string
    {
        return "timetable:sessions:{$username}:last_known";
    }

    protected function sessionsCacheKey(string $username): string
    {
        return "timetable:sessions:{$username}";
    }

    protected function fetchedAtCacheKey(string $username): string
    {
        return "timetable:sessions:{$username}:meta";
    }

    protected function markFetched(string $username): void
    {
        Cache::put(
            $this->fetchedAtCacheKey($username),
            ['fetched_at' => now()->toIso8601String()],
            now()->addDays(self::FETCHED_AT_TTL_DAYS)
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $modules
     * @return Collection<int, array{class_code: string, semester_id: mixed}>
     */
    protected function buildPairs(array $modules): Collection
    {
        return collect($modules)
            ->filter(fn ($module) => isset($module['class_code'], $module['semester_id']))
            ->map(fn ($module) => [
                // Trimmed: an untrimmed class_code from the API would build a
                // different URL than the clean value used elsewhere, and the
                // pooled request would silently 404/empty out.
                'class_code' => trim((string) $module['class_code']),
                'semester_id' => is_string($module['semester_id']) ? trim($module['semester_id']) : $module['semester_id'],
            ])
            ->unique(fn ($pair) => $pair['class_code'].'|'.$pair['semester_id'])
            ->values();
    }

    /**
     * @param  Collection<int, array{class_code: string, semester_id: mixed}>  $pairs
     */
    protected function relevantSemesters(Collection $pairs): Collection
    {
        $externalIds = $pairs->pluck('semester_id')->unique()->values();

        return Semester::whereIn('external_id', $externalIds)->get();
    }

    /**
     * Dedup key is day + time + room + class_code + module_code —
     * deliberately WITHOUT semester_id. MUBAS runs double intake: two
     * semesters run concurrently with identical date ranges, and the API
     * also carries the odd stale semester record, so the same physical
     * class gets tagged under two or three semester_ids. Keying on
     * semester_id (the old behaviour) let those survive as separate rows
     * and inflated hours. Whichever semester_id is encountered first wins
     * for display — the physical session is the same either way.
     *
     * class_code stays in the key: two classes combined into one physical
     * session (e.g. BIT1 + BIS1 sharing a room/hour) are still claimable
     * separately, per Form R.2704 — do not collapse those.
     *
     * Semester labels are resolved from the local semesters table (Tier 1) —
     * not the API — keeping this fully off the request-time wire.
     * semester_name carries the fuller label ("Semester 2 (2025/2026)", or
     * the cleaned academic-year name until an admin sets the number) for
     * hover/detail use; semester_short carries the space-constrained badge
     * text ("Sem 2").
     */
    protected function dedupeAndEnrich(Collection $slots): Collection
    {
        $semesterIds = $slots->pluck('semester_id')->unique()->values();
        $semesters = Semester::whereIn('external_id', $semesterIds)->get()->keyBy(fn ($s) => (string) $s->external_id);

        return $slots
            ->unique(fn ($slot) => implode('|', [
                $slot['day'] ?? '',
                $slot['time'] ?? '',
                $slot['room'] ?? '',
                $slot['class_code'] ?? '',
                $slot['module_code'] ?? '',
            ]))
            ->map(function ($slot) use ($semesters) {
                $semester = $semesters->get((string) $slot['semester_id']);

                return [
                    'day' => $slot['day'] ?? null,
                    'time' => $slot['time'] ?? null,
                    'hours' => $this->parseDuration($slot['time'] ?? null),
                    'module_code' => $slot['module_code'] ?? null,
                    'module_name' => $slot['name'] ?? null,
                    'class_code' => $slot['class_code'],
                    'room' => $slot['room'] ?? null,
                    'semester_id' => $slot['semester_id'],
                    'semester_name' => $semester?->fullLabel(),
                    'semester_short' => $semester?->shortLabel(),
                ];
            })
            ->values();
    }

    /**
     * Fetch class-timetable for every {class_code, semester_id} pair in parallel,
     * tag each slot with its pair, and filter down to the given lecturer's slots.
     *
     * @param  Collection<int, array{class_code: string, semester_id: mixed}>  $pairs
     * @return array{slots: Collection, attempted: int, failed: int}
     */
    protected function fetchSlotsForPairs(Collection $pairs, string $username): array
    {
        $responses = Http::pool(fn (Pool $pool) => $pairs
            ->map(fn ($pair) => $pool->as($this->pairKey($pair))
                ->timeout(self::REQUEST_TIMEOUT)
                ->get("{$this->baseUrl}/class-timetable/{$pair['class_code']}/{$pair['semester_id']}"))
            ->all());

        $slots = collect();
        $failed = 0;

        foreach ($pairs as $pair) {
            $key = $this->pairKey($pair);
            $response = $responses[$key] ?? null;

            if ($response instanceof Throwable) {
                $failed++;
                Log::error('Timetable: class-timetable request failed', [
                    'pair' => $pair,
                    'pool_key' => $key,
                    'message' => $response->getMessage(),
                ]);

                continue;
            }

            if (! $response || ! $response->successful()) {
                $failed++;
                Log::error('Timetable: class-timetable request returned an error status', [
                    'pair' => $pair,
                    'pool_key' => $key,
                    'status' => $response?->status(),
                    'found_in_pool' => array_key_exists($key, $responses),
                ]);

                continue;
            }

            $rawSlots = $this->extractData($response->json());
            $matched = collect();

            foreach ($rawSlots as $slot) {
                if (! isset($slot['lecturer']) || trim((string) $slot['lecturer']) !== $username) {
                    continue;
                }

                // The API never echoes class_code/semester_id back on a slot —
                // tag it from the request pair that produced this response.
                $slot['class_code'] = $pair['class_code'];
                $slot['semester_id'] = $pair['semester_id'];
                $matched->push($slot);
            }

            Log::debug('Timetable: class-timetable pool response', [
                'pair' => $pair,
                'pool_key' => $key,
                'status' => $response->status(),
                'raw_slot_count' => $rawSlots->count(),
                'matched_slot_count' => $matched->count(),
                'matched_slots' => $matched->map(fn ($slot) => [
                    'day' => $slot['day'] ?? null,
                    'time' => $slot['time'] ?? null,
                    'room' => $slot['room'] ?? null,
                    'module_code' => $slot['module_code'] ?? null,
                ])->all(),
            ]);

            $slots->push(...$matched);
        }

        return ['slots' => $slots, 'attempted' => $pairs->count(), 'failed' => $failed];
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
