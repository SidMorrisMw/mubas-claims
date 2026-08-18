<?php

namespace App\Enums;

enum ClaimStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case HodApproved = 'hod_approved';
    case DeanApproved = 'dean_approved';
    case Paid = 'paid';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Submitted => 'Submitted',
            self::HodApproved => 'Approved by HOD',
            self::DeanApproved => 'Approved by Dean',
            self::Paid => 'Paid',
            self::Rejected => 'Rejected',
        };
    }
}
