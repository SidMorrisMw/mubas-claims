<?php

namespace App\Http\Controllers\Hod;

use App\Enums\ApprovalDecision;
use App\Enums\ApprovalStage;
use App\Enums\ClaimStatus;
use App\Http\Controllers\Controller;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Services\HodClaimReviewBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ApprovalsController extends Controller
{
    public function __construct(protected HodClaimReviewBuilder $reviewBuilder) {}

    public function index(Request $request): View
    {
        $hod = $request->user();

        $claims = Claim::awaitingHodDecision($hod)
            ->with('lecturer')
            ->orderBy('submitted_at')
            ->get();

        return view('hod.approvals.index', ['claims' => $claims]);
    }

    public function show(Request $request, Claim $claim): View
    {
        Gate::authorize('review', $claim);

        $canDecide = $claim->status === ClaimStatus::Submitted;

        $previewApproval = null;

        if ($canDecide) {
            // Never persisted — purely so the confirmation dialog can
            // render the same signature-block component the real,
            // saved decision will produce.
            $previewApproval = new ClaimApproval([
                'stage' => ApprovalStage::Hod,
                'decision' => ApprovalDecision::Approved,
            ]);
            $previewApproval->decided_at = now();
            $previewApproval->setRelation('approver', $request->user());
            $previewApproval->setRelation('claim', $claim);
        }

        $decidedHodApproval = $claim->approvals
            ->where('stage', ApprovalStage::Hod)
            ->whereNotNull('decision')
            ->sortByDesc('decided_at')
            ->first();

        return view('hod.approvals.show', [
            'data' => $this->reviewBuilder->build($claim),
            'canDecide' => $canDecide,
            'previewApproval' => $previewApproval,
            'decidedHodApproval' => $decidedHodApproval,
        ]);
    }

    /**
     * "Claims I have processed" — this HOD's own decision history, not
     * their own submissions (a HOD never has claims of their own).
     * Scoped at query level via decidedByHod(): a HOD only ever sees
     * decisions they personally made.
     */
    public function history(Request $request): View
    {
        $hod = $request->user();

        $claims = Claim::decidedByHod($hod)
            ->with([
                'lecturer',
                'approvals' => fn ($query) => $query
                    ->where('stage', ApprovalStage::Hod)
                    ->where('approver_id', $hod->id)
                    ->whereNotNull('decision')
                    ->orderByDesc('decided_at'),
            ])
            ->get()
            // Ordered by when THIS decision was made, not the claim's
            // updated_at — a claim's updated_at keeps moving as it
            // progresses through later stages, which isn't the same thing.
            ->sortByDesc(fn (Claim $claim) => $claim->approvals->first()?->decided_at)
            ->values();

        return view('hod.approvals.history', ['claims' => $claims]);
    }
}
