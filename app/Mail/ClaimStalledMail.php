<?php

namespace App\Mail;

use App\Enums\ApprovalStage;
use App\Models\Claim;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/** Tells the lecturer their claim has been waiting at one stage for a while. */
class ClaimStalledMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Claim $claim, public ApprovalStage $stage, public int $days) {}

    public function build(): self
    {
        return $this
            ->subject("Claim {$this->claim->reference} is still waiting for review")
            ->view('emails.claim-stalled');
    }
}
