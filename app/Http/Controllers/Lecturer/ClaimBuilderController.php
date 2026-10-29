<?php

namespace App\Http\Controllers\Lecturer;

use App\Enums\ApprovalDecision;
use App\Enums\ClaimStatus;
use App\Enums\SessionSource;
use App\Exceptions\ClaimOverlapException;
use App\Exceptions\NoApplicableRateException;
use App\Exceptions\TimetableRefreshFailedException;
use App\Http\Controllers\Controller;
use App\Models\ClaimSession;
use App\Models\HourlyRate;
use App\Models\Module;
use App\Models\SchoolClass;
use App\Models\Semester;
use App\Models\User;
use App\Services\ClaimDraftService;
use App\Services\ClaimOverlapGuard;
use App\Services\ClaimSessionExpander;
use App\Services\ClaimTotalCalculator;
use App\Services\NonTeachingPeriods;
use App\Services\RosterImporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Throwable;

class ClaimBuilderController extends Controller
{
    public function __construct(
        protected ClaimSessionExpander $expander,
        protected ClaimTotalCalculator $calculator,
        protected RosterImporter $rosterImporter,
        protected ClaimDraftService $draftService,
        protected NonTeachingPeriods $periods,
        protected ClaimOverlapGuard $overlapGuard,
    ) {}

    public function selectPeriod(Request $request): View
    {
        $user = $request->user();

        if (! $user->timetable_username) {
            return view('lecturer.claims.create', ['notLinked' => true, 'periods' => collect(), 'allTaken' => false, 'someTaken' => false]);
        }

        // Periods this lecturer already has a blocking claim for are not
        // offered; the server-side refusal stays as the safety net.
        $all = $this->expander->availablePeriods($user->timetable_username);
        $periods = $this->withClaimableSessions($user, $this->overlapGuard->free($user, $all));

        return view('lecturer.claims.create', [
            'notLinked' => false,
            'periods' => $periods,
            'allTaken' => $all->isNotEmpty() && $periods->isEmpty(),
            'someTaken' => $periods->count() < $all->count(),
        ]);
    }

    /**
     * Drops whole-semester options with nothing left to claim: no session of
     * the lecturer's in that semester that is not already on a live claim.
     * Uses the cached timetable (a fetch only when none is cached); when no
     * timetable can be read at all, the options stay and the builder decides.
     */
    protected function withClaimableSessions(User $user, Collection $periods): Collection
    {
        if ($periods->where('type', 'semester')->isEmpty()) {
            return $periods;
        }

        try {
            $known = $this->expander->knownSessions($user->timetable_username);
        } catch (TimetableRefreshFailedException) {
            return $periods;
        }

        return $periods->filter(function (array $period) use ($user, $known) {
            if ($period['type'] !== 'semester') {
                return true;
            }

            [, $start, $end, $label] = explode('|', $period['key'], 4);
            $start = Carbon::parse($start);
            $end = Carbon::parse($end);

            return $this->draftService->hasClaimableInSemester(
                $user, $this->expander->expand($user->timetable_username, $start, $end, $known), $start, $end, $label
            );
        })->values();
    }

    public function confirmSessions(Request $request): View
    {
        $request->validate(['period' => ['required', 'string']]);

        $parsed = $this->parsePeriodKey($request->string('period')->toString());

        if (! $parsed) {
            abort(400, 'Invalid period selection.');
        }

        [$periodType, $periodStart, $periodEnd, $periodLabel] = $parsed;

        $user = $request->user();
        $rateError = null;
        $ratePerHour = null;
        $teachesOdel = (bool) $user->teaches_odel;
        // ODeL isn't in the timetable feed, but the modules and classes it
        // teaches are in the synced master data, so the form suggests from
        // that instead of relying on free typing. The lecturer's own
        // department comes first in the list.
        $odelModules = $teachesOdel
            ? Module::query()
                ->orderByRaw('department_code = ? desc', [$user->department_code])
                ->orderBy('code')
                ->get(['code', 'name'])
            : collect();
        // An ODeL class is its regular class with an O added (BIS2 becomes
        // BIS2O). Those codes aren't in the synced data, so they're derived.
        $odelClasses = $teachesOdel
            ? SchoolClass::query()->orderBy('code')->pluck('code')->map(fn ($code) => $code.'O')
            : collect();
        $odelBaseClasses = $teachesOdel ? SchoolClass::query()->pluck('code')->map(fn ($code) => strtoupper($code)) : collect();

        if (! $user->timetable_username) {
            $rateError = "Your account isn't linked to the timetable system yet. Contact your Head of Department.";
        } elseif (! $user->qualification) {
            $rateError = "Your qualification isn't set yet, so we can't work out a rate. Contact your Head of Department.";
        } else {
            // Resolved against the period's END (clipped to today, same rule
            // expand() uses), not its start: a claim is made after the work
            // is done, so the rate in effect when the period actually
            // finished is the one that applied for most of it. A rate
            // introduced partway through the period must not block the claim.
            $rateResolutionDate = $this->expander->effectivePeriodEnd($periodEnd);

            try {
                $ratePerHour = HourlyRate::resolveRatePerHourOrFail($user->qualification, $rateResolutionDate);
            } catch (NoApplicableRateException) {
                $rateError = 'No hourly rate is set for your qualification yet. Contact an administrator before starting a claim.';
            }
        }

        if ($rateError) {
            return $this->blockedView($periodLabel, $rateError, $teachesOdel, $odelModules, $odelClasses, $odelBaseClasses);
        }

        // The picker is the list of what can be claimed, but only a NEW
        // draft is held to it: resuming an existing draft or rejected claim
        // (whatever period key it was created with) is never blocked.
        $resumable = $this->draftService->findResumable($user, $periodType, $periodStart, $periodEnd, $periodLabel);

        if (! $resumable && ! $this->expander->isOffered($user->timetable_username, $periodType, $periodStart, $periodEnd)) {
            return $this->blockedView($periodLabel, "That period isn't available to claim. Choose a period from the list.", $teachesOdel, $odelModules, $odelClasses, $odelBaseClasses);
        }

        try {
            $claim = $this->draftService->startOrResume($user, $periodType, $periodStart, $periodEnd, $periodLabel);
        } catch (ClaimOverlapException) {
            return $this->blockedView($periodLabel, 'You already have a claim that overlaps this period. Check your dashboard, or choose a different period.', $teachesOdel, $odelModules, $odelClasses, $odelBaseClasses);
        }

        $this->draftService->pruneFutureSessions($claim);

        // A failed fetch must not take the page down: duties don't need the
        // timetable, and sessions already on the draft are still shown.
        $fetchFailed = false;
        $driftNotice = false;
        $missingIds = [];

        $fallbackUsed = false;
        $fallbackSyncedAt = null;

        try {
            ['sessions' => $freshSessions, 'fallback_used' => $fallbackUsed, 'fallback_synced_at' => $fallbackSyncedAt] = $this->expander->expandWithFallback($user->timetable_username, $periodStart, $periodEnd);
        } catch (TimetableRefreshFailedException) {
            $freshSessions = null;
            $fetchFailed = true;
        }

        if ($freshSessions !== null) {
            $freshSessions = $this->draftService->limitToClaim($claim, $freshSessions);
            $alreadySeeded = $claim->sessions()->where('source', SessionSource::Timetable)->exists();

            if (! $alreadySeeded) {
                $this->draftService->reconcileSessions($claim, $freshSessions);
            } else {
                $driftNotice = $this->draftService->hasDrift($claim, $freshSessions);
                $missingIds = $this->draftService->missingSessionIds($claim, $freshSessions);
            }
        } else {
            // No live timetable to compare with: show what was last recorded.
            $missingIds = $claim->sessions()->where('source', SessionSource::Timetable)->where('stale', true)->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        $claim->recalculateTotals();
        $claim->load('sessions');

        // Each session's label comes from its own semester reference, mapped
        // through external_id on every load (never the frozen copy, never a
        // date). A reference with no semesters row gets no label.
        $labels = Semester::labelsFor($claim->sessions->where('source', SessionSource::Timetable)->pluck('semester_id'));

        $timetableSessions = $claim->sessions
            ->where('source', SessionSource::Timetable)
            ->sortBy('session_date')
            ->map(fn (ClaimSession $s) => [
                'id' => $s->id,
                'session_date' => $s->session_date,
                'day' => $s->day,
                'time' => $s->time,
                'module_code' => $s->module_code,
                'module_name' => $s->module_name,
                'class_code' => $s->class_code,
                'room' => $s->room,
                'semester_id' => $s->semester_id,
                // The live mapping wins; with no row, the label recorded from
                // this session's own reference when it was added is kept.
                'semester_name' => $labels->get((string) $s->semester_id) ?? ($s->semester_name ?: null),
                'semester_short' => $labels->get((string) $s->semester_id) ?? ($s->semester_name ?: null),
                'hours' => (float) $s->hours,
                'confirmed' => $s->confirmed,
                'lecturer_note' => $s->lecturer_note,
                'stale' => in_array((int) $s->id, $missingIds, true),
                'student_count' => $s->student_count,
                'period' => $this->periods->forDate($s->session_date)?->name,
                'override_reason' => $s->override_reason,
            ])
            ->values();

        $duties = $claim->duties();
        $odelSessions = $claim->odelSessions();

        $sessionsByWeek = $this->expander->groupByWeek($timetableSessions);
        $classes = $this->expander->distinctClasses($timetableSessions);

        // Prefill each class's student count from any one of its persisted
        // sessions — the count is fanned out to every session of a class,
        // never a per-session value in its own right.
        $studentCounts = [];
        foreach ($classes as $class) {
            $key = $class['class_code'].'|'.$class['module_code'];
            $match = $timetableSessions->first(fn ($s) => $s['class_code'] === $class['class_code']
                && $s['module_code'] === $class['module_code']
                && $s['student_count'] !== null);
            $studentCounts[$key] = $match['student_count'] ?? null;
        }

        // The same formula submission uses, so the page can never show a
        // marking figure the server would not store.
        $totals = $this->calculator->forClaim($claim, (float) $ratePerHour, $this->calculator->scriptsPerHourFor($claim));

        return view('lecturer.claims.confirm', [
            'periodLabel' => $periodLabel,
            'rateError' => null,
            'ratePerHour' => $ratePerHour,
            'claim' => $claim,
            // The same latest rejection the claim page shows.
            'rejectionApproval' => $claim->status === ClaimStatus::Rejected
                ? $claim->approvals()->where('decision', ApprovalDecision::Rejected)->orderByDesc('decided_at')->with('approver')->first()
                : null,
            'sessionsByWeek' => $sessionsByWeek,
            'classes' => $classes,
            'studentCounts' => $studentCounts,
            'duties' => $duties,
            'odelSessions' => $odelSessions,
            'teachesOdel' => $teachesOdel,
            'odelModules' => $odelModules,
            'odelClasses' => $odelClasses,
            'odelBaseClasses' => $odelBaseClasses,
            'totals' => $totals,
            'scriptsPerHour' => $totals['scripts_per_hour'],
            'driftNotice' => $driftNotice,
            'markingElsewhere' => $this->draftService->markingElsewhere($claim),
            'fetchFailed' => $fetchFailed,
            'fallbackUsed' => $fallbackUsed,
            'fallbackSyncedAt' => $fallbackSyncedAt?->copy()->timezone(config('app.timezone')),
        ]);
    }

    /**
     * Parses an uploaded class roster CSV and returns a preview of what
     * matched — never applied directly, the lecturer accepts or discards
     * client-side before any input value changes.
     */
    public function importRoster(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
            'classes' => ['required', 'string'],
        ]);

        $classCodes = json_decode($request->string('classes')->toString(), true);

        $result = $this->rosterImporter->parse($request->file('file'), is_array($classCodes) ? $classCodes : []);

        return response()->json([
            'matched' => $result->matched,
            'unmatched' => $result->unmatched,
            'warnings' => $result->warnings,
        ]);
    }

    /**
     * Stores a duty's evidence file ahead of submission (D2a has no claim
     * to attach it to yet) and returns the storage path for the lecturer's
     * in-progress duty row to carry until D2c submits it.
     */
    public function uploadEvidence(Request $request): JsonResponse
    {
        $request->validate([
            'evidence' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $path = $request->file('evidence')->store('claim-evidence', 'local');

        return response()->json([
            'path' => $path,
            'filename' => $request->file('evidence')->getClientOriginalName(),
        ]);
    }

    /**
     * The confirm page in its "can't start this claim" state: a message, no
     * claim and no builder.
     */
    protected function blockedView(string $periodLabel, string $message, bool $teachesOdel, Collection $odelModules, Collection $odelClasses, Collection $odelBaseClasses): View
    {
        return view('lecturer.claims.confirm', [
            'periodLabel' => $periodLabel,
            'rateError' => $message,
            'ratePerHour' => null,
            'claim' => null,
            'sessionsByWeek' => collect(),
            'classes' => collect(),
            'studentCounts' => [],
            'duties' => collect(),
            'odelSessions' => collect(),
            'teachesOdel' => $teachesOdel,
            'odelModules' => $odelModules,
            'odelClasses' => $odelClasses,
            'odelBaseClasses' => $odelBaseClasses,
            'totals' => null,
            'driftNotice' => false,
            'fetchFailed' => false,
            'fallbackUsed' => false,
            'fallbackSyncedAt' => null,
        ]);
    }

    /**
     * @return array{0: string, 1: Carbon, 2: Carbon, 3: string}|null
     */
    protected function parsePeriodKey(string $key): ?array
    {
        $parts = explode('|', $key, 4);

        if (count($parts) !== 4 || ! in_array($parts[0], ['monthly', 'semester'], true)) {
            return null;
        }

        [$type, $start, $end, $label] = $parts;

        try {
            $periodStart = Carbon::parse($start)->startOfDay();
            $periodEnd = Carbon::parse($end)->endOfDay();
        } catch (Throwable) {
            return null;
        }

        return [$type, $periodStart, $periodEnd, $label];
    }
}
