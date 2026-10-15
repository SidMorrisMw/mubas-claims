<?php

namespace App\Services;

use App\Enums\ActivityType;
use App\Models\Claim;
use Illuminate\Support\Collection;

/**
 * Everything the summary (pre-submit) and detail (post-submit) claim
 * views need, pre-resolved so neither view nor controller has to reason
 * about draft-vs-submitted data sourcing itself: for a draft, rate and
 * bank fields are the lecturer's live values; once submitted, they're the
 * frozen snapshot. Building this the same way for both screens is what
 * keeps the summary an honest preview of what submission will commit.
 */
final readonly class ClaimSummaryData
{
    public function __construct(
        public Claim $claim,
        public Collection $moduleSummaries,
        public Collection $classSummaries,
        public Collection $confirmedSessions,
        public Collection $duties,
        public Collection $odelSessions,
        public ?string $ratePerHour,
        public ?string $qualificationLabel,
        public ?string $rateError,
        public float $totalHours,
        public ?float $totalAmount,
        public ?string $bankName,
        public ?string $bankBranch,
        public ?string $accountNumber,
        public ?string $accountHolderName,
        public int $sessionsNeedingReason = 0,
        /** Derived marking hours, 0 for a legacy claim or one with no marking. */
        public float $markingHours = 0.0,
        public int $markingScripts = 0,
        public ?int $scriptsPerHour = null,
        /** Claimed timetable sessions that carry a stored non-teaching override. */
        public Collection $overriddenSessions = new Collection,
        /** Marking rows paid from scripts (empty for a legacy claim), shown as one block. */
        public Collection $markingDuties = new Collection,
    ) {}

    public function teachingHours(): float
    {
        return (float) $this->confirmedSessions->sum('hours');
    }

    public function odelHours(): float
    {
        return (float) $this->odelSessions->sum('hours');
    }

    public function invigilationHours(): float
    {
        return (float) $this->duties
            ->filter(fn ($duty) => $duty->activity_type === ActivityType::Invigilation)
            ->sum('hours');
    }

    public function hasBankDetails(): bool
    {
        return filled($this->bankName) && filled($this->bankBranch)
            && filled($this->accountNumber) && filled($this->accountHolderName);
    }

    /**
     * Every digit masked except the last four, grouping/separator
     * characters dropped entirely — e.g. "1234 5678 90" -> "•••••••90".
     */
    public function maskedAccountNumber(): ?string
    {
        if (! $this->accountNumber) {
            return null;
        }

        $digits = preg_replace('/\D/', '', $this->accountNumber);

        if ($digits === null || $digits === '') {
            return $this->accountNumber;
        }

        if (strlen($digits) <= 4) {
            return $digits;
        }

        return str_repeat('•', strlen($digits) - 4).substr($digits, -4);
    }
}
