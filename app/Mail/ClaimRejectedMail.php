<?php

namespace App\Mail;

use App\Models\Claim;
use App\Models\ClaimApproval;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Sent to the lecturer at any rejection stage. Takes the specific
 * rejection decision directly — the caller already knows exactly which
 * approval row was just rejected, so there's no need (and no risk of
 * guessing wrong) to re-derive it from the claim's history.
 */
class ClaimRejectedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Claim $claim, public ClaimApproval $decision) {}

    public function build(): self
    {
        return $this
            ->subject("Claim {$this->claim->reference} returned for changes")
            ->view('emails.claim-rejected');
    }
}
