<?php

namespace App\Enums;

enum ApprovalStage: string
{
    case Hod = 'hod';
    case Dean = 'dean';
    case Finance = 'finance';

    /**
     * The stage that maps to a given approver's role — the one place that
     * mapping is defined, so a shared controller/service can work out
     * "which stage is this person acting at" from auth()->user() alone.
     */
    public static function forRole(UserRole $role): ?self
    {
        return match ($role) {
            UserRole::Hod => self::Hod,
            UserRole::Dean => self::Dean,
            UserRole::Finance => self::Finance,
            default => null,
        };
    }

    /**
     * The status a claim must be in for this stage's decision to be
     * possible — the precondition ClaimDecisionService re-checks before
     * touching anything.
     */
    public function requiredCurrentStatus(): ClaimStatus
    {
        return match ($this) {
            self::Hod => ClaimStatus::Submitted,
            self::Dean => ClaimStatus::HodApproved,
            self::Finance => ClaimStatus::DeanApproved,
        };
    }

    /**
     * The status a claim moves to once this stage approves it. For
     * Finance this is the terminal 'paid' — "approving" at this stage
     * means marking it paid, not forwarding it further.
     */
    public function statusAfterApproval(): ClaimStatus
    {
        return match ($this) {
            self::Hod => ClaimStatus::HodApproved,
            self::Dean => ClaimStatus::DeanApproved,
            self::Finance => ClaimStatus::Paid,
        };
    }

    /**
     * The stage a fresh pending approval row is opened at once this one
     * approves — null for Finance, since there's nowhere further to go.
     */
    public function nextStage(): ?self
    {
        return match ($this) {
            self::Hod => self::Dean,
            self::Dean => self::Finance,
            self::Finance => null,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Hod => 'Head of Department',
            self::Dean => 'Dean',
            self::Finance => 'Finance',
        };
    }
}
