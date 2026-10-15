<?php

namespace App\Policies;

use App\Enums\ApprovalStage;
use App\Enums\ClaimStatus;
use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\Department;
use App\Models\User;

/**
 * Who can open (and, via the same check inside ClaimDecisionService,
 * decide) a given claim — checked here, not just via each queue's query
 * scope, so opening a claim directly by URL (guessing an id) is refused
 * the same as it would never have appeared in a list. A query scope alone
 * only protects what gets listed, not what a direct route hit can reach.
 *
 * Each role's rule is genuinely different, not a parameterised variant of
 * the same query: HOD is department-scoped, Dean is school-scoped (via
 * the lecturer's department), Finance sees everything.
 */
class ClaimPolicy
{
    /**
     * Deleting a draft and removing a returned claim from a list are the
     * lecturer's own actions on their own claim, and nobody else's.
     */
    public function manageOwn(User $user, Claim $claim): bool
    {
        return $user->role === UserRole::Lecturer && $claim->lecturer_id === $user->id;
    }

    public function review(User $user, Claim $claim): bool
    {
        // A draft is the lecturer's private work in progress, not yet
        // submitted for anyone to review.
        if ($claim->status === ClaimStatus::Draft) {
            return false;
        }

        $claim->loadMissing('lecturer');

        return match ($user->role) {
            UserRole::Hod => $user->department_code !== null
                && $user->department_code === $claim->lecturer->department_code,
            UserRole::Dean => $this->deanCanReview($user, $claim),
            UserRole::Finance => $this->reachedFinance($claim),
            default => false,
        };
    }

    /**
     * Who may download the claim form PDF: the lecturer it belongs to, or
     * any reviewer scoped to see it — the same department/school rule as
     * review(), but not limited to whichever stage it currently sits at.
     * An HOD can still pull the document after a claim has moved on to
     * the Dean or been paid, not only while it's their turn to decide.
     */
    public function download(User $user, Claim $claim): bool
    {
        $claim->loadMissing('lecturer');

        if ($user->role === UserRole::Lecturer) {
            return $claim->lecturer_id === $user->id;
        }

        return $this->review($user, $claim);
    }

    /**
     * Who may open a duty's uploaded evidence: the claim's own lecturer, an
     * HOD of the lecturer's department, a Dean of their school, and Finance
     * once the claim has actually reached Finance. Nobody else.
     */
    public function viewEvidence(User $user, Claim $claim): bool
    {
        return match ($user->role) {
            UserRole::Lecturer => $claim->lecturer_id === $user->id,
            UserRole::Hod, UserRole::Dean, UserRole::Finance => $this->review($user, $claim),
            default => false,
        };
    }

    /**
     * Finance sees a claim once it has reached Finance (approved by the
     * Dean, paid, or carrying a Finance decision), not while it is still
     * with the HOD or the Dean.
     */
    protected function reachedFinance(Claim $claim): bool
    {
        return in_array($claim->status, [ClaimStatus::DeanApproved, ClaimStatus::Paid], true)
            || $claim->approvals()->where('stage', ApprovalStage::Finance)->exists();
    }

    protected function deanCanReview(User $dean, Claim $claim): bool
    {
        if ($dean->school_code === null || $claim->lecturer->department_code === null) {
            return false;
        }

        $department = Department::where('code', $claim->lecturer->department_code)->first();

        return $department !== null && $department->school_code === $dean->school_code;
    }
}
