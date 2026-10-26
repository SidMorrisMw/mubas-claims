<?php

namespace App\Services;

use App\Casts\EncryptedBankField;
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
        /** Whole-semester claims only: the claim month by month, each with a subtotal. Null for a monthly claim. */
        public ?Collection $months = null,
        /** Semester draft only: other live claims of the lecturer holding marking, each {reference, scripts}. */
        public Collection $markingElsewhere = new Collection,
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

    /** Last four digits only. The masking rule lives in EncryptedBankField::mask(). */
    public function maskedAccountNumber(): ?string
    {
        return EncryptedBankField::mask($this->accountNumber);
    }
}
