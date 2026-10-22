<?php

namespace App\Services;

use App\Exceptions\TimetableRefreshFailedException;
use App\Models\Semester;
use App\Models\TimetableLecturer;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Turns recurring weekly timetable slots into actual dated occurrences for
 * a claim period — "Monday 07:30-09:20" becomes Sept 1, 8, 15, 22, 29.
 */
class ClaimSessionExpander
{
    protected const WEEKDAYS = [
        'monday' => 1, 'tuesday' => 2, 'wednesday' => 3, 'thursday' => 4,
        'friday' => 5, 'saturday' => 6, 'sunday' => 7,
    ];

    public function __construct(protected TimetableApiClient $client) {}

    /**
     * Clip a requested period end to today — teaching that hasn't happened
     * yet can't be claimed. Public so callers that need to reason about the
     * period independently of expand() (e.g. resolving a rate against the
     * actual last worked date) use the same rule, not a re-derived one.
     */
    public function effectivePeriodEnd(CarbonInterface $periodEnd): CarbonInterface
    {
        $todayEnd = ClaimDay::today()->endOfDay();

        return $periodEnd->gt($todayEnd) ? $todayEnd->copy() : $periodEnd->copy();
    }

    /**
     * Every weekly session expanded into dated occurrences within
     * [$periodStart, $periodEnd], each clipped to its OWN semester's
     * start/end window — a lecturer in two concurrent semesters has each
     * session bounded by its own semester, not one global range.
     *
     * Always fetches live timetable data — claims must never be costed
     * from a stale cache.
     *
     * Never returns a date after today, regardless of what $periodEnd asks
     * for — teaching that hasn't happened yet can't be claimed. This is
     * enforced here, not just in the period picker, since the picker can
     * be bypassed.
     *
     * @return Collection<int, array{
     *     session_date: Carbon, day: ?string, time: ?string, hours: float,
     *     module_code: ?string, module_name: ?string, class_code: ?string,
     *     room: ?string, semester_id: mixed, semester_name: ?string, semester_short: ?string, window_known: bool,
     * }>
     */
    public function expand(string $username, CarbonInterface $periodStart, CarbonInterface $periodEnd, ?Collection $knownSessions = null): Collection
    {
        $periodEnd = $this->effectivePeriodEnd($periodEnd);

        if ($periodStart->gt($periodEnd)) {
            return collect();
        }

        // Nothing can be scheduled once every semester the lecturer teaches
        // in has ended, so there is no reason to call the timetable API.
        if ($this->startsAfterEverySemester($username, $periodStart)) {
            return collect();
        }

        $sessions = $knownSessions ?? $this->client->getLecturerSessions($username, fresh: true);

        if ($sessions->isEmpty()) {
            return collect();
        }

        $semesterIds = $sessions->pluck('semester_id')->unique()->values();
        $semesters = Semester::whereIn('external_id', $semesterIds)->get()->keyBy(fn ($s) => (string) $s->external_id);

        $occurrences = collect();

        foreach ($sessions as $session) {
            $semester = $semesters->get((string) $session['semester_id']);
            $semesterStart = $semester ? $this->parseDate($semester->start_date) : null;
            $semesterEnd = $semester ? $this->parseDate($semester->end_date) : null;

            // A semester with no row (or no dates) must not make its sessions
            // vanish: they stay on the timetable, so they are expanded over the
            // claim period itself, and flagged as having no known window so
            // they are not ticked by default.
            $windowKnown = $semesterStart !== null && $semesterEnd !== null;

            if (! $windowKnown) {
                Log::warning('Claim builder: session has no resolvable semester window, using the claim period', [
                    'username' => $username,
                    'semester_id' => $session['semester_id'],
                ]);
            }

            $windowStart = $windowKnown && $semesterStart->gt($periodStart) ? $semesterStart->copy() : $periodStart->copy();
            $windowEnd = $windowKnown && $semesterEnd->lt($periodEnd) ? $semesterEnd->copy() : $periodEnd->copy();

            if ($windowStart->gt($windowEnd)) {
                continue;
            }

            $weekday = self::WEEKDAYS[strtolower(trim((string) $session['day']))] ?? null;

            if ($weekday === null) {
                Log::warning('Claim builder: unrecognized weekday name on session', [
                    'username' => $username,
                    'day' => $session['day'],
                ]);

                continue;
            }

            $cursor = $windowStart->copy();
            $cursor->addDays((($weekday - $cursor->dayOfWeekIso) + 7) % 7);

            while ($cursor->lte($windowEnd)) {
                $occurrences->push([
                    'session_date' => $cursor->copy(),
                    'day' => $session['day'],
                    'time' => $session['time'],
                    'hours' => $session['hours'],
                    'module_code' => $session['module_code'],
                    'module_name' => $session['module_name'],
                    'class_code' => $session['class_code'],
                    'room' => $session['room'],
                    'semester_id' => $session['semester_id'],
                    'semester_name' => $session['semester_name'],
                    'semester_short' => $session['semester_short'],
                    'window_known' => $windowKnown,
                ]);

                $cursor->addDays(7);
            }
        }

        return $occurrences->sortBy('session_date')->values();
    }

    /**
     * expand(), but when the timetable service is down it falls back to the
     * lecturer's last known sessions. With no stored copy the original
     * TimetableRefreshFailedException propagates unchanged.
     *
     * @return array{sessions: Collection, fallback_used: bool, fallback_synced_at: ?Carbon} fallback_synced_at is null when the copy used carries no sync time.
     *
     * @throws TimetableRefreshFailedException
     */
    public function expandWithFallback(string $username, CarbonInterface $periodStart, CarbonInterface $periodEnd): array
    {
        try {
            return ['sessions' => $this->expand($username, $periodStart, $periodEnd), 'fallback_used' => false, 'fallback_synced_at' => null];
        } catch (TimetableRefreshFailedException $e) {
            $lastKnown = $this->client->lastKnownSessions($username);

            if ($lastKnown === null) {
                throw $e;
            }

            Log::warning('Claim builder: timetable unavailable, using last known sessions', [
                'username' => $username,
                'synced_at' => $lastKnown['synced_at']?->toIso8601String(),
            ]);

            return [
                'sessions' => $this->expand($username, $periodStart, $periodEnd, $lastKnown['sessions']),
                'fallback_used' => true,
                'fallback_synced_at' => $lastKnown['synced_at'],
            ];
        }
    }

    /**
     * Selectable claim periods for a lecturer: one "specific month" option
     * per calendar month overlapping any semester they teach in, plus one
     * "full semester" option per distinct semester. Sourced entirely from
     * local reference data (Tier 1/2) — no API call, this only populates a picker.
     *
     * @return Collection<int, array{type: string, label: string, key: string}>
     */
    public function availablePeriods(string $username): Collection
    {
        $lecturer = TimetableLecturer::where('username', trim($username))->first();

        if (! $lecturer) {
            return collect();
        }

        $semesterIds = collect($lecturer->modules ?? [])
            ->pluck('semester_id')
            ->filter()
            ->unique()
            ->values();

        $semesters = Semester::whereIn('external_id', $semesterIds)->orderBy('start_date')->get();
        $today = ClaimDay::today();

        $monthOptions = collect();
        $semesterOptions = collect();

        foreach ($semesters as $semester) {
            $start = $this->parseDate($semester->start_date);
            $end = $this->parseDate($semester->end_date);

            if (! $start || ! $end || $start->gt($end)) {
                continue;
            }

            // Full semester is only ever offered once it has actually ended —
            // that's how MUBAS works (a semester claim is made after the
            // semester finishes), and a partial "to date" claim risks a
            // lecturer claiming half a semester and then being blocked by the
            // overlap guard from ever claiming the rest. An ongoing or
            // not-yet-started semester gets no semester option at all; only
            // the month picker covers it.
            if ($end->lt($today)) {
                // Dedup key uses the raw cleaned name, deliberately not
                // pickerLabel(): "is this the same semester" is about its
                // underlying identity (name + dates), not whatever number an
                // admin has since assigned it. The API carries the odd stale
                // semester record with the same name and dates as a real one,
                // and that must not surface as two identical-looking options.
                // Two records with the same year and number are one option.
                $dedupeKey = $semester->number() !== null
                    ? 'n|'.$semester->fullLabel()
                    : $semester->cleanName().'|'.$start->toDateString().'|'.$end->toDateString();

                $sameYear = $start->year === $end->year;
                $dateRange = $sameYear
                    ? "{$start->format('d M')} – {$end->format('d M Y')}"
                    : "{$start->format('d M Y')} – {$end->format('d M Y')}";

                $semesterOptions->put($dedupeKey, [
                    'type' => 'semester',
                    'label' => "{$semester->pickerLabel()} ({$dateRange})",
                    'key' => "semester|{$start->toDateString()}|{$end->toDateString()}|{$semester->fullLabel()}",
                ]);
            }

            $cursor = $start->copy()->startOfMonth();
            $lastMonth = $end->copy()->startOfMonth();

            while ($cursor->lte($lastMonth)) {
                $monthEnd = $cursor->copy()->endOfMonth();

                // Only offer a month once it's actually over, or if it's the
                // current month (teaching that hasn't happened can't be claimed).
                if ($monthEnd->lt($today) || $cursor->isSameMonth($today)) {
                    $monthKey = $cursor->format('Y-m');

                    if (! $monthOptions->has($monthKey)) {
                        $monthStart = $cursor->copy()->startOfMonth();

                        $monthOptions->put($monthKey, [
                            'type' => 'monthly',
                            'label' => $cursor->format('F Y'),
                            'key' => "monthly|{$monthStart->toDateString()}|{$monthEnd->toDateString()}|{$cursor->format('F Y')}",
                        ]);
                    }
                }

                $cursor->addMonthNoOverflow();
            }
        }

        // Duties (marking, invigilation) are claimed after teaching has
        // ended, so every month from the first synced semester up to the
        // current one is offered, whether or not the lecturer taught in it.
        $firstSemester = Semester::query()->orderBy('start_date')->first();
        $firstStart = $firstSemester ? $this->parseDate($firstSemester->start_date) : null;

        if ($firstStart) {
            $cursor = $firstStart->copy()->startOfMonth();

            while ($cursor->lte($today)) {
                $monthKey = $cursor->format('Y-m');

                if (! $monthOptions->has($monthKey)) {
                    $monthEnd = $cursor->copy()->endOfMonth();

                    $monthOptions->put($monthKey, [
                        'type' => 'monthly',
                        'label' => $cursor->format('F Y'),
                        'key' => "monthly|{$cursor->toDateString()}|{$monthEnd->toDateString()}|{$cursor->format('F Y')}",
                    ]);
                }

                $cursor->addMonthNoOverflow();
            }
        }

        return collect()
            ->concat($monthOptions->sortKeys()->values())
            ->concat($semesterOptions->values());
    }

    /**
     * The semesters the lecturer teaches in that cannot be claimed whole yet
     * (the end date has not passed in Blantyre). Shown disabled in the picker
     * with the first day they open; never offered, so isOffered() is unchanged.
     *
     * @return Collection<int, array{label: string, opens: string}>
     */
    public function pendingSemesters(string $username): Collection
    {
        $lecturer = TimetableLecturer::where('username', trim($username))->first();

        if (! $lecturer) {
            return collect();
        }

        $semesterIds = collect($lecturer->modules ?? [])->pluck('semester_id')->filter()->unique()->values();
        $today = ClaimDay::today();

        return Semester::whereIn('external_id', $semesterIds)->orderBy('start_date')->get()
            ->map(function (Semester $semester) use ($today) {
                $start = $this->parseDate($semester->start_date);
                $end = $this->parseDate($semester->end_date);

                return $start && $end && $start->lte($end) && $end->gte($today)
                    ? ['label' => $semester->pickerLabel(), 'opens' => $end->copy()->addDay()->format('d M Y')]
                    : null;
            })
            ->filter()
            ->unique('label')
            ->values();
    }

    /**
     * Whether a period is in the offered list, matched on type and dates
     * (the label is display only). Used to hold a NEW draft to the picker.
     */
    public function isOffered(?string $username, string $type, CarbonInterface $start, CarbonInterface $end): bool
    {
        if (blank($username)) {
            return false;
        }

        return $this->availablePeriods($username)->contains(function (array $period) use ($type, $start, $end) {
            [$periodType, $periodStart, $periodEnd] = array_pad(explode('|', $period['key'], 4), 3, null);

            return $periodType === $type
                && $periodStart === $start->toDateString()
                && $periodEnd === $end->toDateString();
        });
    }

    /**
     * True when the lecturer's semesters are known and every one of them
     * ended before the period starts. Unknown semesters never count as
     * "ended": with nothing to compare, the fetch is left to run.
     */
    protected function startsAfterEverySemester(string $username, CarbonInterface $periodStart): bool
    {
        $lecturer = TimetableLecturer::where('username', trim($username))->first();

        $semesterIds = collect($lecturer?->modules ?? [])->pluck('semester_id')->filter()->unique()->values();

        if ($semesterIds->isEmpty()) {
            return false;
        }

        $ends = Semester::whereIn('external_id', $semesterIds)->get()
            ->map(fn ($semester) => $this->parseDate($semester->end_date))
            ->filter();

        if ($ends->isEmpty()) {
            return false;
        }

        return $ends->every(fn (Carbon $end) => $end->lt($periodStart->copy()->startOfDay()));
    }

    /**
     * Dated occurrences grouped by calendar week (Monday–Sunday), earliest
     * first — mirroring Form R.2704's weekly grid.
     *
     * @param  Collection<int, array<string, mixed>>  $sessions
     * @return Collection<string, array{start: Carbon, end: Carbon, sessions: Collection}>
     */
    public function groupByWeek(Collection $sessions): Collection
    {
        return $sessions
            ->groupBy(fn ($session) => $session['session_date']->copy()->startOfWeek(Carbon::MONDAY)->toDateString())
            ->sortKeys()
            ->map(function (Collection $weekSessions, string $weekStartKey) {
                $weekStart = Carbon::parse($weekStartKey);

                return [
                    'start' => $weekStart,
                    'end' => $weekStart->copy()->addDays(6),
                    'sessions' => $weekSessions->values(),
                ];
            });
    }

    /**
     * The distinct classes taught across a set of (confirmed) sessions,
     * keyed on class_code + module_code — the same combined class taught
     * under two different modules is two rows, matching Form R.2704's
     * per-course student count line.
     *
     * @param  Collection<int, array<string, mixed>>  $sessions
     * @return Collection<int, array{class_code: string, module_code: string, module_name: ?string}>
     */
    public function distinctClasses(Collection $sessions): Collection
    {
        return $sessions
            ->filter(fn ($session) => filled($session['class_code'] ?? null) && filled($session['module_code'] ?? null))
            ->unique(fn ($session) => $session['class_code'].'|'.$session['module_code'])
            ->map(fn ($session) => [
                'class_code' => $session['class_code'],
                'module_code' => $session['module_code'],
                'module_name' => $session['module_name'] ?? null,
            ])
            ->sortBy(['module_code', 'class_code'])
            ->values();
    }

    /**
     * Fans an entered student count out to every session belonging to that
     * class_code + module_code — one count per "Your classes" row, applied
     * to every dated occurrence of that class+module.
     *
     * @param  Collection<int, array<string, mixed>>  $sessions
     * @param  array<string, int|null>  $countsByClassAndModule  keyed "{class_code}|{module_code}"
     * @return Collection<int, array<string, mixed>>
     */
    public function applyStudentCounts(Collection $sessions, array $countsByClassAndModule): Collection
    {
        return $sessions->map(function (array $session) use ($countsByClassAndModule) {
            $key = ($session['class_code'] ?? '').'|'.($session['module_code'] ?? '');
            $session['student_count'] = $countsByClassAndModule[$key] ?? null;

            return $session;
        });
    }

    /**
     * Whether a duty on the given date coincides with any confirmed
     * session's date. Informational only — the caller decides how (or
     * whether) to warn; this never blocks anything.
     *
     * @param  Collection<int, array<string, mixed>>  $sessions
     */
    public function dutyOverlapsSession(?string $dutyDate, Collection $sessions): bool
    {
        if (! $dutyDate) {
            return false;
        }

        return $sessions->contains(fn ($session) => $session['session_date']?->toDateString() === $dutyDate);
    }

    /**
     * The timetable system's own timezone. Its semester timestamps are UTC
     * instants of local midnight, e.g. 2026-10-29T22:00:00Z is the start of
     * Friday 30 Oct in Blantyre. Deliberately not config('app.timezone').
     */
    protected const TIMETABLE_TIMEZONE = 'Africa/Blantyre';

    /**
     * A calendar date at midnight in the app's timezone, so it compares
     * cleanly with claim period dates. A full timestamp is first read in
     * the timetable's timezone to get the date the university means; a
     * plain date string is used as it is.
     */
    public function parseDate(?string $value): ?Carbon
    {
        if (! $value) {
            return null;
        }

        try {
            $date = preg_match('/\d[T ]\d{2}:\d{2}/', $value)
                ? Carbon::parse($value)->setTimezone(self::TIMETABLE_TIMEZONE)->toDateString()
                : $value;

            return Carbon::parse($date)->startOfDay();
        } catch (Throwable) {
            return null;
        }
    }
}
