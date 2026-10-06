<?php

namespace App\Http\Controllers\Approvals;

use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Approvals\ApproveClaimRequest;
use App\Http\Requests\Approvals\BulkApproveClaimsRequest;
use App\Http\Requests\Approvals\RejectClaimRequest;
use App\Models\Claim;
use App\Models\User;
use App\Services\ClaimBulkApprovalService;
use App\Services\ClaimDecisionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Approve/reject (and, for Finance, "mark as paid" — the same act under a
 * different name) for every reviewing role, sharing one implementation:
 * which stage is being decided comes from the authenticated user's role,
 * not from three separate controllers repeating the same wiring.
 */
class ClaimDecisionController extends Controller
{
    public function __construct(
        protected ClaimDecisionService $decisions,
        protected ClaimBulkApprovalService $bulkApprovals,
    ) {}

    public function approve(ApproveClaimRequest $request, Claim $claim): RedirectResponse
    {
        Gate::authorize('review', $claim);

        $user = $request->user();
        $stage = $this->stageFor($user);

        $decided = $this->decisions->approve($claim, $user, $stage, $request->validated('comment'), $request->validated('payment_reference'));
        $this->decisions->notifyOnApproval($decided, $stage);

        return redirect()->route($this->queueRoute($user))->with('claim_approved', $decided->id);
    }

    public function reject(RejectClaimRequest $request, Claim $claim): RedirectResponse
    {
        Gate::authorize('review', $claim);

        $user = $request->user();
        $stage = $this->stageFor($user);

        $decided = $this->decisions->reject($claim, $user, $stage, $request->validated('comment'));

        $rejection = $decided->approvals()
            ->where('stage', $stage)
            ->where('decision', 'rejected')
            ->latest('decided_at')
            ->firstOrFail();

        $this->decisions->notifyOnRejection($decided, $rejection);

        return redirect()->route($this->queueRoute($user))->with('claim_rejected', $decided->id);
    }

    /**
     * "Approve selected" — one call to ClaimBulkApprovalService, which
     * runs every claim through the exact same approve() path as an
     * individual approval. The posted ID list is untrusted input: shape
     * validated here (BulkApproveClaimsRequest), authorisation and
     * view-eligibility re-checked per claim inside the service.
     */
    public function bulkApprove(BulkApproveClaimsRequest $request): RedirectResponse
    {
        $user = $request->user();
        $stage = $this->stageFor($user);

        $claimIds = collect($request->validated('claim_ids'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $result = $this->bulkApprovals->approve($user, $stage, $claimIds, $request->validated('payment_reference'));

        return redirect()->route($this->queueRoute($user))->with('bulk_approval_result', [
            'succeeded' => $result->succeeded->count(),
            'failed' => $result->failed->all(),
        ]);
    }

    protected function stageFor(User $user): ApprovalStage
    {
        return ApprovalStage::forRole($user->role) ?? abort(403);
    }

    protected function queueRoute(User $user): string
    {
        return match ($user->role) {
            UserRole::Hod => 'hod.approvals',
            UserRole::Dean => 'dean.approvals',
            UserRole::Finance => 'finance.approvals',
            default => abort(403),
        };
    }
}
