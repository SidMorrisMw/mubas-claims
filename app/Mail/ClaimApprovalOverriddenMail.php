<?php

namespace App\Mail;

use App\Models\Claim;
use App\Models\ClaimApproval;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Sent to an earlier-stage approver when a later stage rejects a claim
 * they approved — their judgement was overridden, and they'll see the
 * claim again once it's revised and resubmitted.
 */
class ClaimApprovalOverriddenMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Claim $claim, public ClaimApproval $rejection) {}

    public function build(): self
    {
        return $this
            ->subject("Claim {$this->claim->reference} was rejected after your approval")
            ->view('emails.claim-approval-overridden');
    }
}
