<?php

namespace App\Services;

use App\Enums\ClaimStatus;
use App\Models\Claim;
use App\Models\Department;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The Finance summary: what is waiting to be paid, what was paid this and
 * last Blantyre month, and the same by department. Aggregate queries on
 * stored claim totals, never a loop over claims.
 */
class FinanceOverviewBuilder
{
    public function build(): FinanceOverviewData
    {
        $months = PaidByMonth::last(Claim::query(), 2);

        $awaiting = Claim::awaitingFinanceDecision()
            ->selectRaw('claims.lecturer_id as lecturer_id, count(*) as total, sum(claims.total_amount) as amount')
            ->groupBy('claims.lecturer_id')
            ->get();

        $start = Carbon::parse(ClaimDay::today()->startOfMonth()->toDateString(), ClaimDay::TIMEZONE)->utc();
        $end = Carbon::parse(ClaimDay::today()->startOfMonth()->addMonth()->toDateString(), ClaimDay::TIMEZONE)->utc();

        $paid = Claim::query()
            ->where('claims.status', ClaimStatus::Paid->value)
            ->where('claims.paid_at', '>=', $start)
            ->where('claims.paid_at', '<', $end)
            ->selectRaw('claims.lecturer_id as lecturer_id, count(*) as total, sum(claims.total_amount) as amount')
            ->groupBy('claims.lecturer_id')
            ->get();

        $departmentOf = User::whereIn('id', $awaiting->pluck('lecturer_id')->merge($paid->pluck('lecturer_id'))->unique())
            ->pluck('department_code', 'id');
        $names = Department::pluck('name', 'code');

        $fold = fn (Collection $rows) => $rows
            ->groupBy(fn ($row) => (string) ($departmentOf[$row->lecturer_id] ?? ''))
            ->map(fn (Collection $group) => ['count' => (int) $group->sum('total'), 'amount' => (float) $group->sum('amount')]);

        $awaitingBy = $fold($awaiting);
        $paidBy = $fold($paid);

        $departments = $awaitingBy->keys()->merge($paidBy->keys())->unique()
            ->map(fn (string $code) => [
                'code' => $code,
                'name' => $code === '' ? 'No department' : ($names[$code] ?? $code),
                'awaiting_count' => $awaitingBy[$code]['count'] ?? 0,
                'awaiting_amount' => $awaitingBy[$code]['amount'] ?? 0.0,
                'paid_count' => $paidBy[$code]['count'] ?? 0,
                'paid_amount' => $paidBy[$code]['amount'] ?? 0.0,
            ])
            ->sortBy('name')
            ->values();

        return new FinanceOverviewData(
            awaitingCount: (int) $awaiting->sum('total'),
            awaitingAmount: (float) $awaiting->sum('amount'),
            paidThisMonth: $months->last(),
            paidLastMonth: $months->first(),
            departments: $departments,
        );
    }
}
