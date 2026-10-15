<?php

namespace App\Services;

use App\Enums\ApprovalDecision;
use App\Enums\ClaimStatus;
use App\Models\Claim;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Builds the lecturer's own claims summary from aggregate queries on
 * stored totals. Everything is scoped to the one lecturer; search and
 * filters on the claims list never reach it.
 */
class LecturerClaimsOverviewBuilder
{
    public function __construct(protected ClaimSemesters $semesters) {}

    public function build(User $lecturer): LecturerClaimsOverviewData
    {
        $mine = fn (): Builder => Claim::query()->where('claims.lecturer_id', $lecturer->id);

        $semesters = $this->semesters->withClaims($mine());
        $selected = $this->semesters->select($semesters, null);

        $paidInSemester = $selected
            ? $mine()
                ->where('claims.status', ClaimStatus::Paid->value)
                ->whereDate('claims.period_start', '>=', $selected['start'])
                ->whereDate('claims.period_start', '<=', $selected['end'])
                ->selectRaw('count(*) as total, sum(claims.total_amount) as amount')
                ->first()
            : null;

        $byStatus = $mine()
            ->selectRaw('claims.status as status, count(*) as total, sum(claims.total_amount) as amount')
            ->groupBy('claims.status')
            ->get()
            ->mapWithKeys(fn ($row) => [
                ($row->status instanceof ClaimStatus ? $row->status->value : $row->status) => ['count' => (int) $row->total, 'amount' => (float) $row->amount],
            ]);

        $count = fn (string $status) => $byStatus[$status]['count'] ?? 0;
        $waiting = collect(['submitted', 'hod_approved', 'dean_approved']);

        $monthlyPaid = PaidByMonth::last($mine());

        return new LecturerClaimsOverviewData(
            semester: $selected ? ['id' => $selected['id'], 'label' => $selected['label']] : null,
            paidThisSemester: (float) ($paidInSemester->amount ?? 0),
            paidThisSemesterCount: (int) ($paidInSemester->total ?? 0),
            waitingAmount: (float) $waiting->sum(fn ($status) => $byStatus[$status]['amount'] ?? 0),
            waitingCount: (int) $waiting->sum(fn ($status) => $count($status)),
            rejectedCount: $count('rejected'),
            draftCount: $count('draft'),
            lastPayment: $this->lastPayment($mine()),
            monthlyPaid: $monthlyPaid,
            maxMonthlyPaid: (float) $monthlyPaid->max('amount'),
            statusCounts: [
                'draft' => $count('draft'),
                'submitted' => $byStatus->except('draft')->sum('count'),
                'with_hod' => $count('submitted'),
                'with_dean' => $count('hod_approved'),
                'with_finance' => $count('dean_approved'),
                'paid' => $count('paid'),
                'rejected' => $count('rejected'),
            ],
            rejected: $this->rejected($mine()),
        );
    }

    /**
     * @return array{amount: float, paid_on: string, reference: ?string}|null
     */
    protected function lastPayment(Builder $claims): ?array
    {
        $claim = $claims
            ->where('claims.status', ClaimStatus::Paid->value)
            ->whereNotNull('claims.paid_at')
            ->with('paymentApproval')
            ->orderByDesc('claims.paid_at')
            ->first();

        if (! $claim) {
            return null;
        }

        return [
            'amount' => (float) $claim->total_amount,
            'paid_on' => $claim->paid_at->copy()->timezone(ClaimDay::TIMEZONE)->format('d M Y'),
            'reference' => $claim->paymentReference(),
        ];
    }

    /**
     * Rejected claims with why and by whom, from each one's latest
     * rejection (eager loaded, two queries however many there are).
     *
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    protected function rejected(Builder $claims)
    {
        return $claims
            ->where('claims.status', ClaimStatus::Rejected->value)
            ->with(['approvals' => fn ($query) => $query
                ->where('decision', ApprovalDecision::Rejected->value)
                ->orderByDesc('decided_at')
                ->with('approver'),
            ])
            ->orderByDesc('claims.updated_at')
            ->get()
            ->map(function (Claim $claim) {
                $rejection = $claim->approvals->first();

                return [
                    'period' => $claim->period_label ?? $claim->period_start->format('d M Y'),
                    'reference' => $claim->reference,
                    'reason' => $rejection?->comment,
                    'by' => trim(($rejection?->approver?->name ?? 'A reviewer').($rejection ? ', '.$rejection->stage->label() : '')),
                    'fix_url' => route('lecturer.claims.sessions', ['period' => $claim->periodKey()]),
                ];
            });
    }
}
