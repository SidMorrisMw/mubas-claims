<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Services\ClaimDay;
use App\Services\FinanceCsvExport;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Finance CSV downloads. The role middleware on the route group is the
 * gate; the export itself lives in FinanceCsvExport.
 */
class ExportController extends Controller
{
    public const MAX_DAYS = 366;

    public function __construct(protected FinanceCsvExport $exports) {}

    public function paymentRun(): StreamedResponse
    {
        return $this->exports->paymentRun();
    }

    public function paid(Request $request): StreamedResponse
    {
        $today = ClaimDay::today();

        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ], [
            'from.date' => 'Enter the start date as a valid date.',
            'to.date' => 'Enter the end date as a valid date.',
            'to.after_or_equal' => 'The end date cannot be before the start date.',
        ]);

        $from = Carbon::parse($validated['from'] ?? $today->copy()->startOfMonth()->toDateString())->startOfDay();
        $to = Carbon::parse($validated['to'] ?? $today->toDateString())->startOfDay();

        if ($to->lt($from)) {
            abort(redirect()->back()->withErrors(['to' => 'The end date cannot be before the start date.']));
        }

        if ($from->diffInDays($to) + 1 > self::MAX_DAYS) {
            abort(redirect()->back()->withErrors(['to' => 'Choose a range of at most '.self::MAX_DAYS.' days.']));
        }

        return $this->exports->paidReport($from, $to);
    }
}
