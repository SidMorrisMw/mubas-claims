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
        ]);
    }

    /**
     * "Track claim" in the nav has no claim ID to work from, so it has to
     * decide which claim the lecturer most likely means: straight through
     * if there's exactly one still moving through the chain, a short pick
     * list if there's more than one, otherwise their most recent past
     * claim — and only truly nothing to show once none of that applies.
     */
    public function track(Request $request): View|RedirectResponse
    {
        $lecturer = $request->user();

        $activeClaims = $lecturer->claims()
            ->whereIn('status', [ClaimStatus::Submitted, ClaimStatus::HodApproved, ClaimStatus::DeanApproved])
            ->orderByDesc('submitted_at')
            ->get();

        if ($activeClaims->count() === 1) {
            return redirect()->route('lecturer.claims.show', $activeClaims->first());
        }

        if ($activeClaims->isNotEmpty()) {
            return view('lecturer.claims.track', ['claims' => $activeClaims]);
        }

        $mostRecentPastClaim = $lecturer->claims()
            ->whereIn('status', [ClaimStatus::Paid, ClaimStatus::Rejected])
            ->orderByDesc('submitted_at')
            ->first();

        if ($mostRecentPastClaim) {
            return redirect()->route('lecturer.claims.show', $mostRecentPastClaim);
        }

        return view('lecturer.claims.track', ['claims' => collect()]);
    }
}
