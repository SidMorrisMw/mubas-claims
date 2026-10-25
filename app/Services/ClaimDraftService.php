<?php

namespace App\Services;

use App\Enums\ActivityType;
use App\Enums\ClaimStatus;
use App\Enums\SessionSource;
use App\Exceptions\ClaimOverlapException;
use App\Models\Claim;
use App\Models\ClaimSession;
use App\Models\Semester;
use App\Models\User;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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
    public function findResumable(User $lecturer, string $periodType, CarbonInterface $periodStart, CarbonInterface $periodEnd, ?string $periodLabel = null): ?Claim
    {
        return Claim::query()
            // Two semesters can run on the same dates, so a semester claim is
            // told apart by its label as well.
            ->when($periodType === 'semester', fn ($query) => $query->where('period_label', $periodLabel))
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
        $existing = $this->findResumable($lecturer, $periodType, $periodStart, $periodEnd, $periodLabel);

        if ($existing) {
            return $existing;
        }

        if ($this->overlapGuard->overlaps($lecturer, $periodStart, $periodEnd, null, $periodType, $periodLabel)) {
            throw new ClaimOverlapException(
                "Lecturer #{$lecturer->id} already has a claim overlapping {$periodStart->toDateString()} - {$periodEnd->toDateString()}."
            );
        }

        $claim = Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => $periodType,
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'period_label' => $periodLabel,
            'status' => ClaimStatus::Draft,
        ]);

        $this->archiveSuperseded($claim);

        return $claim;
    }

    /**
     * Permanently removes a draft and everything under it: its sessions,
     * duties and uploaded evidence. Refused for anything that is not a
     * draft, or that already has an approval record.
     *
     * @throws DomainException
     */
    public function deleteDraft(Claim $claim): void
    {
        if ($claim->status !== ClaimStatus::Draft) {
            throw new DomainException('Only a draft can be deleted. This claim has already been submitted.');
        }

        if ($claim->approvals()->exists()) {
            throw new DomainException('This draft has an approval record, so it cannot be deleted.');
        }

        $paths = $claim->sessions()->whereNotNull('evidence_path')->pluck('evidence_path')->all();
        $id = $claim->id;
        $reference = $claim->reference;

        DB::transaction(function () use ($claim) {
            $claim->sessions()->delete();
            $claim->delete();
        });

        // After the commit: a failed delete rolls nothing back, a rolled-back one deletes no file.
        if ($paths !== []) {
            Storage::disk('local')->delete($paths);
        }

        app(AuditLog::class)->record('claim.deleted', 'Deleted a draft claim', null, ['claim_id' => $id, 'reference' => $reference]);
    }

    /**
     * Removes a returned claim from the lecturer's own lists. Nothing else
     * reads archived_at, so reviewers and totals are unchanged.
     *
     * @throws DomainException
     */
    public function archive(Claim $claim): void
    {
        if ($claim->status !== ClaimStatus::Rejected) {
            throw new DomainException('Only a returned claim can be removed from your list.');
        }

        Claim::whereKey($claim->id)->update(['archived_at' => now()]);

        app(AuditLog::class)->record('claim.archived', 'Removed a returned claim from the lecturer list', $claim, ['claim_id' => $claim->id, 'reference' => $claim->reference]);
    }

    /**
     * When a NEW claim comes to cover a period, an older returned claim of
     * the same lecturer over it can no longer be revised, so it is archived.
     * Never the claim itself: a resubmission keeps its own row.
     */
    public function archiveSuperseded(Claim $newer): void
    {
        $older = Claim::query()
            ->where('lecturer_id', $newer->lecturer_id)
            ->where('status', ClaimStatus::Rejected)
            ->whereNull('archived_at')
            ->where('id', '!=', $newer->id)
            ->where('period_start', '<=', $newer->period_end)
            ->where('period_end', '>=', $newer->period_start)
            ->where(fn ($q) => $q->where('created_at', '<', $newer->created_at)
                ->orWhere(fn ($tie) => $tie->where('created_at', $newer->created_at)->where('id', '<', $newer->id)))
            ->get();

        foreach ($older as $claim) {
            Claim::whereKey($claim->id)->update(['archived_at' => now()]);
            app(AuditLog::class)->record('claim.archived', 'A returned claim was replaced by a newer claim for the same period', $claim, ['claim_id' => $claim->id, 'reference' => $claim->reference]);
        }
    }

    /**
     * What a semester claim may be built from: only its own semester's
     * sessions (two semesters run at once, never mixed), and none already
     * ticked on another of the lecturer's live claims. Any other claim is
     * returned untouched.
     *
     * @param  Collection<int, array<string, mixed>>  $fresh
     * @return Collection<int, array<string, mixed>>
     */
    public function limitToClaim(Claim $claim, Collection $fresh): Collection
    {
        if ($claim->period_type !== 'semester') {
            return $fresh;
        }

        $labels = Semester::labelsFor($fresh->pluck('semester_id'));
        $taken = $this->claimedElsewhere($claim)->flip();

        return $fresh
            ->filter(fn (array $s) => $labels->get((string) $s['semester_id']) === $claim->period_label)
            ->reject(fn (array $s) => $taken->has($this->occurrenceKey($s)))
            ->values();
    }

    /**
     * Occurrence keys of timetable sessions ticked on the lecturer's other
     * non-rejected claims within this claim's period (a monthly claim, or a
     * draft of one, already has them).
     *
     * @return Collection<int, string>
     */
    public function claimedElsewhere(Claim $claim): Collection
    {
        return $this->claimedKeys($claim->lecturer, $claim->id, $claim->period_start, $claim->period_end);
    }

    /**
     * Whether a semester has at least one session the lecturer could still
     * claim: dated up to today, in that semester, and not ticked on any of
     * their live claims.
     *
     * @param  Collection<int, array<string, mixed>>  $fresh  expand() output for the semester's window
     */
    public function hasClaimableInSemester(User $lecturer, Collection $fresh, CarbonInterface $start, CarbonInterface $end, string $label): bool
    {
        $taken = $this->claimedKeys($lecturer, null, $start, $end)->flip();
        $labels = Semester::labelsFor($fresh->pluck('semester_id'));

        return $fresh->contains(fn (array $s) => $labels->get((string) $s['semester_id']) === $label
            && ! $taken->has($this->occurrenceKey($s)));
    }

    /** @return Collection<int, string> */
    protected function claimedKeys(User $lecturer, ?int $exceptClaimId, CarbonInterface $start, CarbonInterface $end): Collection
    {
        $others = $this->overlapGuard->blocking($lecturer)
            ->when($exceptClaimId, fn ($q) => $q->where('id', '!=', $exceptClaimId))
            ->pluck('id');

        return ClaimSession::query()
            ->whereIn('claim_id', $others)
            ->where('source', SessionSource::Timetable)
            ->where('confirmed', true)
            ->whereDate('session_date', '>=', $start->toDateString())
            ->whereDate('session_date', '<=', $end->toDateString())
            ->get()
            ->map(fn (ClaimSession $s) => $this->occurrenceKey($this->fieldsOf($s)))
            ->values();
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
                'confirmed' => $this->periods->forDate($session['session_date']) === null && ($session['window_known'] ?? true),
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
     * disagree with the lecturer's current timetable. Drives the "your
     * timetable has changed" banner and never mutates anything.
     *
     * Compared on natural fields only: date, module, class, start and end
     * time, day and room. Never row ids, the stale flag, sync or updated
     * timestamps or a semester label, so an unchanged timetable cannot
     * raise it however often it is synced or refreshed.
     *
     * @param  Collection<int, array<string, mixed>>  $freshSessions
     */
    public function hasDrift(Claim $claim, Collection $freshSessions): bool
    {
        $freshKeys = $freshSessions->map(fn (array $session) => $this->occurrenceKey($session))->flip();

        // A row already flagged as gone, and still gone, was reported by an
        // earlier refresh: it is kept for the lecturer to drop and is not a
        // new change. A flagged row that is present again counts normally.
        $existing = $claim->sessions()->where('source', SessionSource::Timetable)->get()
            ->reject(fn (ClaimSession $session) => $session->stale && ! $freshKeys->has($this->occurrenceKey($this->fieldsOf($session))))
            ->map(fn (ClaimSession $session) => $this->signature($this->fieldsOf($session)))
            ->sort()->values()->all();

        $fresh = $freshSessions
            ->map(fn (array $session) => $this->signature($session))
            ->sort()->values()->all();

        return $existing !== $fresh;
    }

    /**
     * Ids of the claim's persisted timetable sessions that are no longer on
     * the timetable right now. This is the only source of the "No longer on
     * your timetable" flag, so a session still present is never flagged.
     *
     * @param  Collection<int, array<string, mixed>>  $freshSessions
     * @return array<int, int>
     */
    public function missingSessionIds(Claim $claim, Collection $freshSessions): array
    {
        $freshKeys = $freshSessions->map(fn (array $session) => $this->occurrenceKey($session))->flip();

        return $claim->sessions()->where('source', SessionSource::Timetable)->get()
            ->filter(fn (ClaimSession $session) => ! $freshKeys->has($this->occurrenceKey($this->fieldsOf($session))))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    public function keyFor(ClaimSession $session): string
    {
        return $this->occurrenceKey($this->fieldsOf($session));
    }

    /**
     * @return array<string, mixed>
     */
    protected function fieldsOf(ClaimSession $session): array
    {
        return [
            'session_date' => $session->session_date,
            'module_code' => $session->module_code,
            'class_code' => $session->class_code,
            'time' => $session->time,
            'day' => $session->day,
            'room' => $session->room,
        ];
    }

    /** The occurrence key plus the fields that can change without moving the date. */
    protected function signature(array $session): string
    {
        return $this->occurrenceKey($session).'|'.$this->norm($session['day'] ?? null).'|'.$this->norm($session['room'] ?? null);
    }

    protected function norm(mixed $value): string
    {
        return strtolower(trim(preg_replace('/\s+/', ' ', (string) $value)));
    }

    /**
     * Natural identity for a timetable-sourced occurrence: date, module,
     * class and the start-end time, normalised so spacing or case in the
     * source never reads as a change.
     */
    protected function occurrenceKey(array $session): string
    {
        $date = $session['session_date'];

        return implode('|', [
            $date instanceof CarbonInterface ? $date->toDateString() : (string) $date,
            $this->norm($session['module_code'] ?? null),
            $this->norm($session['class_code'] ?? null),
            $this->norm($session['time'] ?? null),
        ]);
    }
}
