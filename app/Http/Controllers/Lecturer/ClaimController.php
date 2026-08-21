<?php

namespace App\Http\Controllers\Lecturer;

use App\Enums\ApprovalDecision;
use App\Enums\ApprovalStage;
use App\Enums\ClaimStatus;
use App\Http\Controllers\Controller;
use App\Models\Claim;
use App\Services\ClaimSummaryBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The read-only landing page for a claim once it exists as more than a
 * draft — where D3's tracking timeline will attach. A draft has nothing
 * to show here yet, so it's sent back to the builder instead. A rejected
 * claim DOES belong here: it needs to show why it was returned before
 * sending the lecturer on to revise it.
 */
class ClaimController extends Controller
{
    public function __construct(protected ClaimSummaryBuilder $summaryBuilder) {}

    public function show(Request $request, Claim $claim): View|RedirectResponse
    {
        abort_unless($claim->lecturer_id === $request->user()->id, 403);

        if ($claim->status === ClaimStatus::Draft) {
            return redirect()->route('lecturer.claims.sessions', ['period' => $claim->periodKey()]);
        }

        $rejectionApproval = null;

        if ($claim->status === ClaimStatus::Rejected) {
            $rejectionApproval = $claim->approvals()
                ->where('stage', ApprovalStage::Hod)
                ->where('decision', ApprovalDecision::Rejected)
                ->orderByDesc('decided_at')
                ->first();
        }

        return view('lecturer.claims.show', [
            'data' => $this->summaryBuilder->build($claim),
            'rejectionApproval' => $rejectionApproval,
        ]);
    }
}
