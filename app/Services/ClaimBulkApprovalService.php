<?php

namespace App\Services;

use App\Enums\ApprovalStage;
use App\Exceptions\ClaimDecisionNotAllowedException;
use App\Models\Claim;
use App\Models\ClaimView;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Bulk approval is nothing but a loop over the same single-claim path a
 * HOD, Dean or Finance user already goes through one click at a time —
 * ClaimDecisionService::approve() is called once per claim, unchanged,
 * so every claim still gets its own approval row, status transition,
 * next-stage pending row and notification.
 *
 * Each claim is its own transaction (approve() already wraps itself in
 * one) rather than the whole batch being a single transaction. A HOD
 * selecting fifteen claims has done real, deliberate work reviewing each
 * one; if claim #12 fails — someone else decided it moments ago, say —
 * rolling back the other fourteen that succeeded would throw that work
 * away and force starting over, for a failure that has nothing to do
 * with them. Per-claim transactions mean the fourteen legitimate
 * approvals go through and the response says exactly which one failed
 * and why, so it can be looked at on its own.
 *
 * Authorisation and view-eligibility are re-checked here for every claim
 * against the database, never trusting the posted list of IDs — a
 * disabled checkbox in the UI is a hint, not a control.
 */
class ClaimBulkApprovalService
{
    public function __construct(protected ClaimDecisionService $decisions) {}

    /**
     * @param  array<int, int>  $claimIds
     */
    public function approve(User $approver, ApprovalStage $stage, array $claimIds, ?string $paymentReference = null): ClaimBulkApprovalResult
    {
        $succeeded = collect();
        $failed = collect();

        foreach ($claimIds as $claimId) {
            $claim = Claim::find($claimId);

            try {
                if (! $claim) {
                    throw new ClaimDecisionNotAllowedException("Claim #{$claimId} no longer exists.");
                }

                Gate::forUser($approver)->authorize('review', $claim);

                if (! $this->hasBeenViewed($claim, $approver)) {
                    throw new ClaimDecisionNotAllowedException(
                        "Claim {$claim->reference} has not been opened yet — open it before approving."
                    );
                }

                $decided = $this->decisions->approve($claim, $approver, $stage, null, $paymentReference);
                $this->decisions->notifyOnApproval($decided, $stage);

                $succeeded->push($decided);
            } catch (Throwable $e) {
                Log::warning('Bulk approval skipped a claim.', [
                    'claim_id' => $claimId,
                    'approver_id' => $approver->id,
                    'stage' => $stage->value,
                    'message' => $e->getMessage(),
                ]);

                $failed->push([
                    'claim_id' => $claimId,
                    'reference' => $claim?->reference,
                    'reason' => $e->getMessage(),
                ]);
            }
        }

        return new ClaimBulkApprovalResult(succeeded: $succeeded->values(), failed: $failed->values());
    }

    protected function hasBeenViewed(Claim $claim, User $approver): bool
    {
        return ClaimView::where('claim_id', $claim->id)
            ->where('user_id', $approver->id)
            ->exists();
    }
}
