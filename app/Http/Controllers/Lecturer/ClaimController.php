<?php

namespace App\Http\Controllers\Lecturer;

use App\Enums\ApprovalDecision;
use App\Enums\ClaimStatus;
use App\Http\Controllers\Controller;
use App\Models\Claim;
use App\Services\ClaimSummaryBuilder;
use App\Services\ClaimTimelineBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The read-only landing page for a claim once it exists as more than a
 * draft — the lecturer's answer to "where is my money". A draft has
 * nothing to show here yet, so it's sent back to the builder instead. A
 * rejected claim DOES belong here: it needs to show why it was returned
 * before sending the lecturer on to revise it.
 */
class ClaimController extends Controller
{
    public function __construct(
        protected ClaimSummaryBuilder $summaryBuilder,
        protected ClaimTimelineBuilder $timelineBuilder,
    ) {}

    public function show(Request $request, Claim $claim): View|RedirectResponse
    {
        abort_unless($claim->lecturer_id === $request->user()->id, 403);

        if ($claim->status === ClaimStatus::Draft) {
            return redirect()->route('lecturer.claims.sessions', ['period' => $claim->periodKey()]);
        }

        $rejectionApproval = null;

        if ($claim->status === ClaimStatus::Rejected) {
            $rejectionApproval = $claim->approvals()
                ->where('decision', ApprovalDecision::Rejected)
                ->orderByDesc('decided_at')
                ->first();
        }

        return view('lecturer.claims.show', [
            'data' => $this->summaryBuilder->build($claim),
            'timeline' => $this->timelineBuilder->build($claim),
            'rejectionApproval' => $rejectionApproval,
            // A newer claim already covers this period: nothing to revise.
            'superseded' => $claim->status === ClaimStatus::Rejected && $claim->isHiddenFromLecturer(),
        ]);
    }

    /**
     * "Track claim" in the nav has no claim ID to work from. Whether to
     * jump straight to a claim or show a picker is about how many claims
     * exist at all, not how many are still active — a lecturer with one
     * paid and one rejected claim still has two things they might want to
     * look at, and skipping straight to whichever is "most recent" would
     * strand them with no way back to the other.
     */
    public function track(Request $request): View|RedirectResponse
    {
        $lecturer = $request->user();

        $activeClaims = $lecturer->claims()->visibleToLecturer()
            ->whereIn('status', [ClaimStatus::Submitted, ClaimStatus::HodApproved, ClaimStatus::DeanApproved])
            ->orderByDesc('submitted_at')
            ->get();

        $pastClaims = $lecturer->claims()->visibleToLecturer()
            ->whereIn('status', [ClaimStatus::Paid, ClaimStatus::Rejected])
            ->orderByDesc('submitted_at')
            ->get();

        $claims = $activeClaims->concat($pastClaims);

        if ($claims->count() === 1) {
            return redirect()->route('lecturer.claims.show', $claims->first());
        }

        return view('lecturer.claims.track', ['claims' => $claims]);
    }
}
