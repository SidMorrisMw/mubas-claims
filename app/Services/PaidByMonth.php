<?php

namespace App\Services;

use App\Enums\ClaimStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Amount paid per calendar month, last N months, oldest first and
 * zero-filled. paid_at is stored in UTC, so rows are bucketed in PHP by
 * their Blantyre month: a payment at 23:30 UTC on the last day of a month
 * is already the next month in Blantyre. The window is a few hundred rows
 * at most, so fetching two columns is cheap. Amounts are the stored claim
 * totals.
 */
final class PaidByMonth
{
    /**
     * @param  Builder  $claims  a claims query already scoped to the department or school
     * @return Collection<int, array{label: string, amount: float, count: int}>
     */
    public static function last(Builder $claims, int $months = 6): Collection
    {
        $first = ClaimDay::today()->startOfMonth()->subMonths($months - 1);
        $startUtc = Carbon::parse($first->toDateString(), ClaimDay::TIMEZONE)->utc();

        $totals = (clone $claims)
            ->where('claims.status', ClaimStatus::Paid->value)
            ->where('claims.paid_at', '>=', $startUtc)
            ->get(['claims.paid_at', 'claims.total_amount'])
            ->groupBy(fn ($claim) => $claim->paid_at->copy()->timezone(ClaimDay::TIMEZONE)->format('Y-m'))
            ->map(fn (Collection $group) => ['amount' => (float) $group->sum('total_amount'), 'count' => $group->count()]);

        return collect(range(0, $months - 1))->map(function (int $offset) use ($first, $totals) {
            $month = $first->copy()->addMonths($offset);

            $paid = $totals->get($month->format('Y-m'), ['amount' => 0.0, 'count' => 0]);

            return ['label' => $month->format('M Y'), 'amount' => $paid['amount'], 'count' => $paid['count']];
        });
    }
}
