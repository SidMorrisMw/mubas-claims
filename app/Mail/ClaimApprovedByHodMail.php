<?php

namespace App\Mail;

use App\Models\Claim;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class ClaimApprovedByHodMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Claim $claim) {}

    public function build(): self
    {
        return $this
            ->subject("Claim {$this->claim->reference} approved by HOD — awaiting your review")
            ->view('emails.claim-approved-by-hod');
    }
}
