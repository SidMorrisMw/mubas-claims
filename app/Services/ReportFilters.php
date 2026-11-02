<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * The filters of the Reports page, read from the query string. Anything
 * invalid falls back to its default, so a hand-edited URL never errors.
 * The department is only honoured for roles that have the filter, and the
 * builder still intersects it with the user's own scope.
 */
final class ReportFilters
{
    public const BASIS_CLAIMED = 'claimed';

    public const BASIS_PAID = 'paid';

    public function __construct(
        public readonly ?int $semester = null,
        public readonly ?string $month = null,
        public readonly string $basis = self::BASIS_CLAIMED,
        public readonly ?string $department = null,
    ) {}

    public static function fromRequest(Request $request, bool $hasDepartment): self
    {
        $month = (string) $request->query('month', '');
        $semester = $request->query('semester');
        $department = trim((string) $request->query('department', ''));

        return new self(
            semester: is_numeric($semester) && (int) $semester > 0 ? (int) $semester : null,
            month: preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) ? $month : null,
            basis: $request->query('basis') === self::BASIS_PAID ? self::BASIS_PAID : self::BASIS_CLAIMED,
            department: $hasDepartment && $department !== '' && mb_strlen($department) <= 20 ? $department : null,
        );
    }

    /** The same filters one month earlier, or null when no month is chosen. */
    public function previousMonth(): ?self
    {
        if ($this->month === null) {
            return null;
        }

        return new self(
            semester: $this->semester,
            month: Carbon::parse($this->month.'-01')->subMonth()->format('Y-m'),
            basis: $this->basis,
            department: $this->department,
        );
    }

    public function paidBasis(): bool
    {
        return $this->basis === self::BASIS_PAID;
    }

    /** The first moment of the chosen month in Blantyre, as UTC (for paid_at). */
    public function monthStartUtc(): ?Carbon
    {
        return $this->month ? Carbon::parse($this->month.'-01', ClaimDay::TIMEZONE)->utc() : null;
    }

    /** The first moment after the chosen month in Blantyre, as UTC. */
    public function monthEndUtc(): ?Carbon
    {
        return $this->month ? Carbon::parse($this->month.'-01', ClaimDay::TIMEZONE)->addMonth()->utc() : null;
    }

    /** First day of the chosen month, for comparing with session dates. */
    public function monthFirstDay(): ?string
    {
        return $this->month ? $this->month.'-01' : null;
    }

    public function monthLastDay(): ?string
    {
        return $this->month ? Carbon::parse($this->month.'-01')->endOfMonth()->toDateString() : null;
    }

    /** @return array<string, string> */
    public function toQuery(): array
    {
        return array_filter([
            'semester' => $this->semester,
            'month' => $this->month,
            'basis' => $this->basis === self::BASIS_PAID ? self::BASIS_PAID : null,
            'department' => $this->department,
        ], fn ($value) => $value !== null && $value !== '');
    }
}
