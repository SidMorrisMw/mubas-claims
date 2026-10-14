<?php

namespace App\Observers;

use App\Enums\ClaimStatus;
use App\Exceptions\ClaimNotEditableException;
use App\Models\Claim;

class ClaimObserver
{
    /**
     * Fields frozen once a claim has moved past draft/rejected. 'status'
     * (and 'reference'/'submitted_at', which move alongside it) are
     * deliberately excluded — that's how the approval workflow progresses.
     */
    protected const PROTECTED_FIELDS = [
        'lecturer_id',
        'period_type',
        'period_start',
        'period_end',
        'qualification_snapshot',
        'rate_snapshot',
        'scripts_per_hour_snapshot',
        'bank_name_snapshot',
        'bank_branch_snapshot',
        'account_number_snapshot',
        'account_holder_name_snapshot',
        'total_hours',
        'total_amount',
    ];

    public function saving(Claim $claim): void
    {
        if (! $claim->exists) {
            return;
        }

        $originalStatusRaw = $claim->getOriginal('status');
        $originalStatus = $originalStatusRaw instanceof ClaimStatus ? $originalStatusRaw : ClaimStatus::from($originalStatusRaw);

        if (in_array($originalStatus, [ClaimStatus::Draft, ClaimStatus::Rejected], true)) {
            return;
        }

        foreach (self::PROTECTED_FIELDS as $field) {
            if ($claim->isDirty($field)) {
                throw new ClaimNotEditableException(
                    "Claim #{$claim->id} is past draft ({$originalStatus->value}) — {$field} cannot be changed."
                );
            }
        }
    }
}
