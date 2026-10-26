<?php

namespace App\Http\Controllers\Lecturer;

use App\Enums\ClaimStatus;
use App\Enums\InvigilationType;
use App\Exceptions\ClaimOverlapException;
use App\Exceptions\FutureSessionException;
use App\Exceptions\NonTeachingOverrideException;
use App\Http\Controllers\Controller;
use App\Exceptions\TimetableRefreshFailedException;
use App\Models\Claim;
use App\Models\ClaimSession;
use App\Services\ClaimAutosaveService;
use App\Services\ClaimDraftService;
use App\Services\ClaimSessionExpander;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Everything a lecturer does to a draft outside the initial page render:
 * autosaving edits, refreshing against a changed timetable, dropping a
 * stale session, and deleting the draft outright. ClaimBuilderController
 * keeps the GET page-render flow; this controller is the write side.
 */
class ClaimDraftController extends Controller
{
    public function __construct(
        protected ClaimAutosaveService $autosave,
        protected ClaimDraftService $draftService,
        protected ClaimSessionExpander $expander,
    ) {}

    public function autosave(Request $request, Claim $claim): JsonResponse
    {
        $this->authorizeEditable($request, $claim);

        $validated = $request->validate([
            'sessions' => ['array'],
            'sessions.*.id' => ['required', 'integer'],
            'sessions.*.confirmed' => ['required', 'boolean'],
            'sessions.*.note' => ['nullable', 'string', 'max:1000'],
            'sessions.*.override_reason' => ['nullable', 'string', 'max:255'],
            'student_counts' => ['array'],
            'student_counts.*' => ['nullable', 'integer', 'min:0'],
            'duties' => ['array'],
            'duties.*.client_id' => ['nullable', 'string'],
            'duties.*.id' => ['nullable', 'integer'],
            'duties.*.type' => ['nullable', 'in:marking,invigilation,consultation,other'],
            'duties.*.invigilation_type' => ['nullable', Rule::enum(InvigilationType::class)],
            'duties.*.hours' => ['nullable', 'numeric', 'min:0'],
            'duties.*.description' => ['nullable', 'string', 'max:1000'],
            'duties.*.date' => ['nullable', 'date'],
            'duties.*.script_count' => ['nullable', 'integer', 'min:0'],
            'duties.*.evidence_path' => ['nullable', 'string'],
            'duties.*.evidence_filename' => ['nullable', 'string'],
            'odel_sessions' => ['array'],
            'odel_sessions.*.client_id' => ['nullable', 'string'],
            'odel_sessions.*.id' => ['nullable', 'integer'],
            'odel_sessions.*.date' => ['nullable', 'date'],
            'odel_sessions.*.hours' => ['nullable', 'numeric', 'min:0'],
            'odel_sessions.*.module_code' => ['nullable', 'string', 'max:50'],
            'odel_sessions.*.module_name' => ['nullable', 'string', 'max:255'],
            'odel_sessions.*.class_code' => ['nullable', 'string', 'max:50'],
            'odel_sessions.*.description' => ['nullable', 'string', 'max:1000'],
            'lecturer_note' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $assignments = $this->autosave->save($claim, $validated);
        } catch (NonTeachingOverrideException|FutureSessionException|ClaimOverlapException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $claim->refresh();

        return response()->json([
            'saved_at' => now()->toIso8601String(),
            'total_hours' => (float) $claim->total_hours,
            'total_amount' => (float) $claim->total_amount,
            'duties' => $assignments['duties'],
            'odel_sessions' => $assignments['odel_sessions'],
        ]);
    }

    /**
     * Explicit, lecturer-triggered reconciliation against the live
     * timetable — the only place reconcileSessions() runs. A plain
     * redirect back into the confirm page is simplest and most robust
     * here: this isn't a frequent action, and re-rendering from the
     * now-reconciled draft is far less error-prone than patching the DOM.
     */
    public function refreshSessions(Request $request, Claim $claim): RedirectResponse
    {
        $this->authorizeEditable($request, $claim);

        $user = $request->user();
        try {
            $sessions = $this->expander->expand($user->timetable_username, $claim->period_start, $claim->period_end);
        } catch (TimetableRefreshFailedException) {
            // The draft is left exactly as it was.
            return redirect()->route('lecturer.claims.sessions', ['period' => $claim->periodKey()])
                ->with('timetable_notice', 'The timetable could not be reached. Your claim is unchanged. Try again shortly.');
        }

        $this->draftService->reconcileSessions($claim, $this->draftService->limitToClaim($claim, $sessions));
        $claim->recalculateTotals();

        return redirect()->route('lecturer.claims.sessions', ['period' => $claim->periodKey()])
            ->with('timetable_notice', 'Sessions refreshed.');
    }

    /**
     * Drops a single stale (no-longer-on-the-timetable) session. Restricted
     * to stale rows — a currently-valid session is removed from the claim
     * by unticking it, not deleting it.
     */
    public function destroySession(Request $request, Claim $claim, ClaimSession $session): JsonResponse
    {
        $this->authorizeEditable($request, $claim);
        abort_unless($session->claim_id === $claim->id, 404);

        // Only a session that is really off the timetable right now can be
        // dropped: its flag, or a live look at the timetable, must say so.
        if (! $session->stale) {
            try {
                $live = $this->draftService->limitToClaim($claim, $this->expander->expand($request->user()->timetable_username, $claim->period_start, $claim->period_end));
                $gone = in_array($session->id, $this->draftService->missingSessionIds($claim, $live), true);
            } catch (TimetableRefreshFailedException) {
                $gone = false;
            }

            abort_unless($gone, 403);
        }

        $session->delete();
        $claim->recalculateTotals();

        return response()->json(['deleted' => true]);
    }

    /**
     * Deletion stays draft-only, deliberately narrower than
     * authorizeEditable() — a rejected claim's history (its approval
     * record, its reference) must stay in place, not be deletable this way.
     */
    public function destroy(Request $request, Claim $claim): RedirectResponse
    {
        Gate::authorize('manageOwn', $claim);

        try {
            $this->draftService->deleteDraft($claim);
        } catch (DomainException $e) {
            return redirect()->route('lecturer.dashboard')->with('timetable_notice', $e->getMessage());
        }

        return redirect()->route('lecturer.dashboard')->with('timetable_success', 'Draft claim deleted.');
    }

    /**
     * "Remove from my list" on a returned claim: hides it from the
     * lecturer's own lists only.
     */
    public function archive(Request $request, Claim $claim): RedirectResponse
    {
        Gate::authorize('manageOwn', $claim);

        try {
            $this->draftService->archive($claim);
        } catch (DomainException $e) {
            return redirect()->route('lecturer.dashboard')->with('timetable_notice', $e->getMessage());
        }

        return redirect()->route('lecturer.dashboard')->with('timetable_success', 'The returned claim was removed from your list.');
    }

    /**
     * Autosave, refresh-sessions and dropping a stale session are all
     * legitimate on a rejected claim being revised, not just a draft —
     * Claim::isEditable() is the single source of truth for which
     * statuses that covers.
     */
    protected function authorizeEditable(Request $request, Claim $claim): void
    {
        abort_unless($claim->lecturer_id === $request->user()->id, 403);
        abort_unless($claim->isEditable(), 403);
    }
}
