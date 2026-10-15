<?php

namespace App\Http\Controllers\Approvals;

use App\Enums\ApprovalDecision;
use App\Enums\ApprovalStage;
use App\Enums\ClaimStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\ClaimView;
use App\Models\User;
use App\Services\ClaimReviewBuilder;
use App\Services\DeanOverviewBuilder;
use App\Services\FinanceOverviewBuilder;
use App\Services\HodDashboardBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * The read-only pages (queue, detail, decision history) shared by every
 * reviewing role — HOD, Dean, Finance. Which stage a request is "acting
 * as" is inferred from the authenticated user's role
 * (ApprovalStage::forRole()), so this is one controller, not three
 * near-identical ones. Each role keeps its own view files
 * (resources/views/{role}/approvals/*) since their content genuinely
 * differs — this only shares the logic that's actually identical.
 */
class ApprovalsController extends Controller
{
    protected const PER_PAGE = 15;

    public function __construct(
        protected ClaimReviewBuilder $reviewBuilder,
        protected HodDashboardBuilder $dashboardBuilder,
        protected DeanOverviewBuilder $deanOverview,
        protected FinanceOverviewBuilder $financeOverview,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $stage = ApprovalStage::forRole($user->role) ?? abort(403);

        $claims = match ($stage) {
            ApprovalStage::Hod => Claim::awaitingHodDecision($user),
            ApprovalStage::Dean => Claim::awaitingDeanDecision($user),
            ApprovalStage::Finance => Claim::awaitingFinanceDecision(),
        };

        $q = Claim::searchTerm($request->query('q'));
        $dashboard = null;
        $groups = null;

        if ($stage === ApprovalStage::Dean) {
            // The Dean's queue is grouped by department; the summary is
            // school-wide and ignores the search.
            $claims = $this->deanOverview->queue($user, $q, self::PER_PAGE)->withQueryString();
            $groups = $this->deanOverview->queueGroups($user, $q, $claims->getCollection());
            $dashboard = $this->deanOverview->build($user, $request->integer('semester') ?: null);
        } elseif ($stage === ApprovalStage::Finance) {
            // Finance's queue is every school; the summary ignores the search.
            $claims = $claims->search($q)->with('lecturer')->orderBy('submitted_at')
                ->paginate(self::PER_PAGE)->withQueryString();
            $dashboard = $this->financeOverview->build();
        } elseif ($stage === ApprovalStage::Hod) {
            // Search narrows the HOD's own queue; it never widens it.
            $claims = $claims->search($q)->with('lecturer')->orderBy('submitted_at')
                ->paginate(self::PER_PAGE)->withQueryString();
            $dashboard = $this->dashboardBuilder->build($user, $request->integer('semester') ?: null);
        } else {
            $claims = $claims->with('lecturer')->orderBy('submitted_at')->get();
        }

        $viewedClaimIds = ClaimView::where('user_id', $user->id)
            ->whereIn('claim_id', $claims->pluck('id'))
            ->pluck('claim_id');

        return view($this->viewPrefix($user).'.index', [
            'claims' => $claims,
            'viewedClaimIds' => $viewedClaimIds,
            'q' => $q,
            'dashboard' => $dashboard,
            'groups' => $groups,
        ]);
    }

    public function show(Request $request, Claim $claim): View
    {
        Gate::authorize('review', $claim);

        $user = $request->user();
        $stage = ApprovalStage::forRole($user->role);

        // The evidence bulk approval leans on — and part of the audit
        // trail regardless: a record that this approver actually opened
        // the claim, not just that a decision exists. Refreshed on every
        // visit rather than kept as a first-view timestamp.
        ClaimView::updateOrCreate(
            ['claim_id' => $claim->id, 'user_id' => $user->id],
            ['viewed_at' => now()]
        );

        $canDecide = $stage !== null && $claim->status === $stage->requiredCurrentStatus();

        $previewApproval = null;

        if ($canDecide) {
            // Never persisted — purely so the confirmation dialog can
            // render the same signature-block component the real, saved
            // decision will produce.
            $previewApproval = new ClaimApproval([
                'stage' => $stage,
                'decision' => ApprovalDecision::Approved,
            ]);
            $previewApproval->decided_at = now();
            $previewApproval->setRelation('approver', $user);
            $previewApproval->setRelation('claim', $claim);
        }

        $myDecidedApproval = $stage
            ? $claim->approvals->where('stage', $stage)->whereNotNull('decision')->sortByDesc('decided_at')->first()
            : null;

        return view($this->viewPrefix($user).'.show', [
            'data' => $this->reviewBuilder->build($claim),
            'stage' => $stage,
            'canDecide' => $canDecide,
            'previewApproval' => $previewApproval,
            'myDecidedApproval' => $myDecidedApproval,
        ]);
    }

    /**
     * "Claims I have processed" — decision history for whichever stage
     * this role acts at. Scoped at query level via decidedByAt(): each
     * role only ever sees decisions they personally made.
     */
    public function history(Request $request): View
    {
        $user = $request->user();
        $stage = ApprovalStage::forRole($user->role) ?? abort(403);

        $q = Claim::searchTerm($request->query('q'));
        $status = in_array($request->query('status'), ['approved', 'rejected', 'paid'], true) ? $request->query('status') : 'all';

        $paged = in_array($stage, [ApprovalStage::Hod, ApprovalStage::Dean, ApprovalStage::Finance], true);

        $claims = Claim::decidedByAt($stage, $user)
            ->when($paged, fn ($query) => $query->search($q)->when($status !== 'all', fn ($qq) => match ($status) {
                'paid' => $qq->where('status', ClaimStatus::Paid),
                default => $qq->whereHas('approvals', fn ($a) => $a->where('stage', $stage)
                    ->where('approver_id', $user->id)
                    ->where('decision', $status === 'approved' ? ApprovalDecision::Approved : ApprovalDecision::Rejected)),
            }))
            ->with([
                'lecturer',
                'paymentApproval',
                'approvals' => fn ($query) => $query
                    ->where('stage', $stage)
                    ->where('approver_id', $user->id)
                    ->whereNotNull('decision')
                    ->orderByDesc('decided_at'),
            ])
            ->when(
                $paged,
                fn ($query) => $query
                    // Ordered by when THIS decision was made, in SQL so the
                    // HOD's history can be paged.
                    ->orderByDesc(ClaimApproval::query()->select('decided_at')
                        ->whereColumn('claim_approvals.claim_id', 'claims.id')
                        ->where('stage', $stage)
                        ->where('approver_id', $user->id)
                        ->whereNotNull('decision')
                        ->orderByDesc('decided_at')
                        ->limit(1))
                    ->paginate(self::PER_PAGE)->withQueryString(),
                fn ($query) => $query->get()
                    // Ordered by when THIS decision was made, not the claim's
                    // updated_at, which keeps moving as the claim progresses
                    // through later stages.
                    ->sortByDesc(fn (Claim $claim) => $claim->approvals->first()?->decided_at)
                    ->values()
            );

        return view($this->viewPrefix($user).'.history', ['claims' => $claims, 'q' => $q, 'status' => $status]);
    }

    protected function viewPrefix(User $user): string
    {
        return match ($user->role) {
            UserRole::Hod => 'hod.approvals',
            UserRole::Dean => 'dean.approvals',
            UserRole::Finance => 'finance.approvals',
            default => abort(403),
        };
    }
}
