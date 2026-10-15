<?php

namespace App\Services;

use App\Enums\ActivityType;
use App\Enums\ClaimStatus;
use App\Enums\SessionSource;
use App\Exceptions\ClaimOverlapException;
use App\Models\Claim;
use App\Models\ClaimSession;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Owns the lifecycle of a claim draft: finding or starting one for a
 * period, and reconciling its persisted timetable sessions against the
 * lecturer's live timetable without ever deleting/recreating rows — a
 * semester draft can carry 60+ session rows, and this runs on every visit
 * to the confirm page, not just on an explicit refresh.
 */
class ClaimDraftService
{
    public function __construct(
        protected ClaimOverlapGuard $overlapGuard,
        protected NonTeachingPeriods $periods,
    ) {}

    /**
     * The draft or rejected claim for exactly this period, if there is one.
     */
    public function findResumable(User $lecturer, string $periodType, CarbonInterface $periodStart, CarbonInterface $periodEnd): ?Claim
    {
        return Claim::query()
            ->whereIn('status', [ClaimStatus::Draft, ClaimStatus::Rejected])
            ->where('lecturer_id', $lecturer->id)
            ->where('period_type', $periodType)
            ->whereDate('period_start', $periodStart)
            ->whereDate('period_end', $periodEnd)
            ->first();
    }

    /**
     * A lecturer can hold only one draft per period. Returns the existing
     * draft OR rejected claim for this exact period if one exists —
     * resuming it rather than creating a second one. A rejected claim is
     * included deliberately: revising and resubmitting it must reopen the
     * same claim (same id, same reference), not spawn an unrelated draft
     * alongside it. Otherwise creates a new draft, after checking it
     * wouldn't overlap another non-rejected claim (a draft counts:
     * ClaimOverlapGuard excludes only Rejected claims).
     *
     * @throws ClaimOverlapException
     */
    public function startOrResume(User $lecturer, string $periodType, CarbonInterface $periodStart, CarbonInterface $periodEnd, string $periodLabel): Claim
    {
        $existing = $this->findResumable($lecturer, $periodType, $periodStart, $periodEnd);

        if ($existing) {
            return $existing;
        }

        if ($this->overlapGuard->overlaps($lecturer, $periodStart, $periodEnd)) {
            throw new ClaimOverlapException(
                "Lecturer #{$lecturer->id} already has a claim overlapping {$periodStart->toDateString()} - {$periodEnd->toDateString()}."
            );
        }

        return Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => $periodType,
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'period_label' => $periodLabel,
            'status' => ClaimStatus::Draft,
        ]);
    }

    /**
     * Timetable sessions dated after today are never valid on a claim; the
     * expander cannot produce them, so one found on a stored draft (an old
     * draft, or a changed clock) is dropped when the draft is opened.
     */
    public function pruneFutureSessions(Claim $claim): void
    {
        $claim->sessions()
            ->where('source', SessionSource::Timetable)
            ->whereDate('session_date', '>', ClaimDay::today()->toDateString())
            ->delete();
    }

    /**
     * Upserts $freshSessions (from ClaimSessionExpander::expand()) against
     * the claim's already-persisted timetable sessions:
     *  - occurrences not yet persisted are inserted, confirmed by default —
     *    except one falling in a non-teaching period, which seeds unticked
     *    (teaching that didn't happen is never claimed by default)
     *  - occurrences still present are updated (display fields only) and
     *    un-staled, but confirmed/lecturer_note/student_count are left
     *    exactly as the lecturer set them
     *  - occurrences no longer present are marked stale, never deleted —
     *    the lecturer's tick and note survive until they explicitly drop it
     *
     * Never touches manual (duty) sessions.
     *
     * @param  Collection<int, array<string, mixed>>  $freshSessions
     */
    public function reconcileSessions(Claim $claim, Collection $freshSessions): void
    {
        $existing = $claim->sessions()->where('source', SessionSource::Timetable)->get()
            ->keyBy(fn (ClaimSession $session) => $this->occurrenceKey([
                'session_date' => $session->session_date,
                'module_code' => $session->module_code,
                'class_code' => $session->class_code,
                'time' => $session->time,
            ]));

        $freshByKey = $freshSessions->keyBy(fn (array $session) => $this->occurrenceKey($session));

        foreach ($freshByKey as $key => $session) {
            $row = $existing->get($key);

            if ($row) {
                $row->fill([
                    'day' => $session['day'],
                    'room' => $session['room'],
                    'module_name' => $session['module_name'],
                    'semester_id' => $session['semester_id'],
                    'semester_name' => $session['semester_name'],
                    'hours' => $session['hours'],
                    'stale' => false,
                ])->save();

                continue;
            }

            $claim->sessions()->create([
                'source' => SessionSource::Timetable,
                'activity_type' => ActivityType::Teaching,
                'session_date' => $session['session_date'],
                'day' => $session['day'],
                'time' => $session['time'],
                'module_code' => $session['module_code'],
                'module_name' => $session['module_name'],
                'class_code' => $session['class_code'],
                'room' => $session['room'],
                'semester_id' => $session['semester_id'],
                'semester_name' => $session['semester_name'],
                'hours' => $session['hours'],
                'confirmed' => $this->periods->forDate($session['session_date']) === null,
                'stale' => false,
            ]);
        }

        foreach ($existing as $key => $row) {
            if (! $freshByKey->has($key) && ! $row->stale) {
                $row->update(['stale' => true]);
            }
        }
    }

    /**
     * Read-only check for whether the claim's persisted timetable sessions
     * disagree with the lecturer's current timetable — drives the "your
     * timetable has changed" banner without mutating anything.
     * reconcileSessions() only ever runs when the lecturer explicitly asks
     * for it, via the "Refresh sessions" action.
     *
     * @param  Collection<int, array<string, mixed>>  $freshSessions
     */
    public function hasDrift(Claim $claim, Collection $freshSessions): bool
    {
        $timetableSessions = $claim->sessions()->where('source', SessionSource::Timetable)->get();

        if ($timetableSessions->contains(fn (ClaimSession $session) => $session->stale)) {
            return true;
        }

        $existingKeys = $timetableSessions
            ->map(fn (ClaimSession $session) => $this->occurrenceKey([
                'session_date' => $session->session_date,
                'module_code' => $session->module_code,
                'class_code' => $session->class_code,
                'time' => $session->time,
            ]))
            ->sort()->values()->all();

        $freshKeys = $freshSessions
            ->map(fn (array $session) => $this->occurrenceKey($session))
            ->sort()->values()->all();

        return $existingKeys !== $freshKeys;
    }

    /**
     * Natural identity for a timetable-sourced occurrence — stable across
     * reloads, since ClaimSession rows have no other durable link back to
     * a specific timetable slot.
     */
    protected function occurrenceKey(array $session): string
    {
        $date = $session['session_date'];

        return implode('|', [
            $date instanceof CarbonInterface ? $date->toDateString() : (string) $date,
            $session['module_code'] ?? '',
            $session['class_code'] ?? '',
            $session['time'] ?? '',
        ]);
    }
}
