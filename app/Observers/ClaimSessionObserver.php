<?php

namespace App\Observers;

use App\Exceptions\ClaimNotEditableException;
use App\Models\Claim;
use App\Models\ClaimSession;

class ClaimSessionObserver
{
    public function creating(ClaimSession $session): void
    {
        $this->guard($session);
    }

    public function saving(ClaimSession $session): void
    {
        $this->guard($session);
    }

    public function deleting(ClaimSession $session): void
    {
        $this->guard($session);
    }

    protected function guard(ClaimSession $session): void
    {
        $claim = $session->relationLoaded('claim') ? $session->claim : Claim::find($session->claim_id);

        if ($claim && ! $claim->isEditable()) {
            throw new ClaimNotEditableException(
                "Claim #{$claim->id} is past draft ({$claim->status->value}) — its sessions cannot be modified."
            );
        }
    }
}
