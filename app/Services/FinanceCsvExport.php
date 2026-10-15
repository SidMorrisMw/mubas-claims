<?php

namespace App\Services;

use App\Enums\ApprovalStage;
use App\Enums\ClaimStatus;
use App\Models\Claim;
use App\Models\Department;
use App\Models\School;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The two Finance CSV exports, streamed straight to the response in
 * chunks (no temp file, flat memory). Excel-friendly: UTF-8 with a BOM,
 * amounts as plain two-decimal numbers, and every text cell neutralised
 * against spreadsheet formula injection. Bank details are read through
 * the claim's attributes, so encrypting them later changes nothing here.
 */
class FinanceCsvExport
{
    protected const CHUNK = 200;

    /** All claims approved by the Dean and not yet paid. */
    public function paymentRun(): StreamedResponse
    {
        $departments = Department::all()->keyBy('code');
        $schools = School::pluck('name', 'code');

        $headings = [
            'Claim reference', 'Lecturer', 'Department', 'School', 'Period', 'Hours', 'Amount',
            'Bank name', 'Account number', 'HOD approval ID', 'Dean approval ID',
        ];

        $query = Claim::query()
            ->where('status', ClaimStatus::DeanApproved)
            ->with(['lecturer', 'approvals']);

        return $this->stream('payment-run-'.ClaimDay::today()->toDateString().'.csv', $headings, $query, function (Claim $claim) use ($departments, $schools) {
            $department = $departments[$claim->lecturer->department_code] ?? null;
            $approvalId = fn (ApprovalStage $stage) => $claim->approvals
                ->where('stage', $stage)->whereNotNull('decision')->sortByDesc('decided_at')->first()?->reference;

            return [
                $claim->reference,
                $claim->lecturer->name,
                $department?->name ?? $claim->lecturer->department_code,
                $schools[$department?->school_code] ?? $department?->school_code,
                $this->period($claim),
                $this->number($claim->total_hours),
                $this->number($claim->total_amount),
                // The details frozen at submission: where this claim is paid.
                $claim->bank_name_snapshot ?? $claim->lecturer->bank_name,
                $claim->account_number_snapshot ?? $claim->lecturer->account_number,
                $approvalId(ApprovalStage::Hod),
                $approvalId(ApprovalStage::Dean),
            ];
        }, numeric: [5, 6], accountColumn: 8);
    }

    /** Claims paid between two Blantyre dates, inclusive. */
    public function paidReport(Carbon $from, Carbon $to): StreamedResponse
    {
        $departments = Department::pluck('name', 'code');

        $startUtc = Carbon::parse($from->toDateString(), ClaimDay::TIMEZONE)->utc();
        $endUtc = Carbon::parse($to->copy()->addDay()->toDateString(), ClaimDay::TIMEZONE)->utc();

        $headings = ['Claim reference', 'Lecturer', 'Department', 'Period', 'Hours', 'Amount', 'Payment reference', 'Paid date'];

        $query = Claim::query()
            ->where('status', ClaimStatus::Paid)
            ->where('paid_at', '>=', $startUtc)
            ->where('paid_at', '<', $endUtc)
            ->with(['lecturer', 'paymentApproval']);

        $name = 'paid-'.$from->toDateString().'-to-'.$to->toDateString().'.csv';

        return $this->stream($name, $headings, $query, fn (Claim $claim) => [
            $claim->reference,
            $claim->lecturer->name,
            $departments[$claim->lecturer->department_code] ?? $claim->lecturer->department_code,
            $this->period($claim),
            $this->number($claim->total_hours),
            $this->number($claim->total_amount),
            $claim->paymentReference(),
            $claim->paid_at?->copy()->timezone(ClaimDay::TIMEZONE)->format('d M Y'),
        ], numeric: [4, 5]);
    }

    /**
     * @param  array<int, string>  $headings
     * @param  array<int, int>  $numeric  column positions that are plain numbers, not text
     * @param  int|null  $accountColumn  the account number column, kept as text when all digits
     */
    protected function stream(string $filename, array $headings, $query, callable $row, array $numeric, ?int $accountColumn = null): StreamedResponse
    {
        return response()->streamDownload(function () use ($headings, $query, $row, $numeric, $accountColumn) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headings);

            // chunkById keeps memory flat however large the run is.
            $query->orderBy('id')->chunkById(self::CHUNK, function (Collection $claims) use ($out, $row, $numeric, $accountColumn) {
                foreach ($claims as $claim) {
                    $cells = $row($claim);

                    foreach ($cells as $index => $cell) {
                        $cells[$index] = match (true) {
                            in_array($index, $numeric, true) => $cell,
                            $index === $accountColumn => $this->account($cell),
                            default => $this->safe($cell),
                        };
                    }

                    fputcsv($out, $cells);
                }
            });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * A cell a spreadsheet would read as a formula is prefixed with a
     * single quote, so it displays as text and never runs.
     */
    protected function safe(mixed $value): string
    {
        $text = (string) $value;

        return $text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$text : $text;
    }

    /**
     * An account number made only of digits is written as ="0012345678",
     * which Excel shows as text, so leading zeros survive and long numbers
     * are not turned into scientific notation. Anything else (letters,
     * spaces, symbols, a leading = + - @) goes through the normal
     * neutralisation and never takes this form.
     */
    protected function account(mixed $value): string
    {
        $text = (string) $value;

        return preg_match('/^[0-9]+$/', $text) === 1 ? '="'.$text.'"' : $this->safe($text);
    }

    protected function number(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    protected function period(Claim $claim): string
    {
        return $claim->period_label
            ?? $claim->period_start->format('d M Y').' to '.$claim->period_end->format('d M Y');
    }
}
