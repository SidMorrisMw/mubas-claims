<?php

namespace App\Services;

use App\Enums\ApprovalDecision;
use App\Enums\ClaimStatus;
use App\Models\Claim;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The lecturer's returned claims, with why and by whom, for the dashboard
 * banner. Everything else the lecturer once saw here (totals, last payment,
 * status counts, the paid chart) is in the Reports page. Scoped to the one
 * lecturer; search and filters on the claims list never reach it.
 */
class LecturerClaimsOverviewBuilder
{
    public function build(User $lecturer): LecturerClaimsOverviewData
    {
        // The lecturer's own lists leave out claims they removed and
        // returned claims a newer claim has replaced.
        $mine = Claim::query()->where('claims.lecturer_id', $lecturer->id)->visibleToLecturer();

        return new LecturerClaimsOverviewData(rejected: $this->rejected($mine));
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
