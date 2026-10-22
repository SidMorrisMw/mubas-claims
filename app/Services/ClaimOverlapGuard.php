<?php

namespace App\Services;

use App\Enums\ClaimStatus;
use App\Models\Claim;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * A lecturer cannot hold two non-rejected claims whose date ranges overlap.
 * Claims are ranges, not months, so "same calendar month" isn't enough —
 * Sept 1–30 and Sept 15–Oct 15 must both be caught.
 */
class ClaimOverlapGuard
{
    public function overlaps(User $lecturer, CarbonInterface $start, CarbonInterface $end, ?Claim $excluding = null, string $periodType = 'monthly', ?string $label = null): bool
    {
        return $this->findOverlapping($lecturer, $start, $end, $excluding, $periodType, $label) !== null;
    }

    /**
     * Same rule as overlaps(), but returns the actual conflicting claim —
     * for callers (like a blocked resubmission) that need to name it
     * rather than just refuse.
     *
     * A semester claim is the one exception to "any overlap blocks": it may
     * sit beside monthly claims (their sessions are left out of it session by
     * session), so it only conflicts with another claim for the same semester.
     */
    public function findOverlapping(User $lecturer, CarbonInterface $start, CarbonInterface $end, ?Claim $excluding = null, string $periodType = 'monthly', ?string $label = null): ?Claim
    {
        return $this->blocking($lecturer)
            ->when($periodType === 'semester', fn ($query) => $query->where('period_type', 'semester')->where('period_label', $label))
            ->when($excluding, fn ($query) => $query->where('id', '!=', $excluding->id))
            ->where('period_start', '<=', $end)
            ->where('period_end', '>=', $start)
            ->first();
    }

    /**
     * The one definition of which of a lecturer's claims block a period:
     * everything except a returned claim (and so anything archived).
     * The draft service, submission and the period picker all use it.
     */
    public function blocking(User $lecturer): Builder
    {
        return Claim::query()
            ->where('lecturer_id', $lecturer->id)
            ->where('status', '!=', ClaimStatus::Rejected)
            ->whereNull('archived_at');
    }

    /**
     * The picker's periods without the ones this lecturer's blocking claims
     * already cover, by the same date-range rule as findOverlapping().
     *
     * @param  Collection<int, array{key: string}>  $periods  each key is "type|start|end|label"
     * @return Collection<int, array{key: string}>
     */
    public function free(User $lecturer, Collection $periods): Collection
    {
        $taken = $this->blocking($lecturer)->get(['period_start', 'period_end', 'period_type', 'period_label']);

        return $periods->reject(function (array $period) use ($taken) {
            [$type, $start, $end, $label] = array_pad(explode('|', $period['key'], 4), 4, null);

            return $start !== null && $end !== null && $taken->contains(
                fn (Claim $claim) => ($type !== 'semester' || ($claim->period_type === 'semester' && $claim->period_label === $label))
                    && $claim->period_start->toDateString() <= $end && $claim->period_end->toDateString() >= $start
            );
        })->values();
    }
}
