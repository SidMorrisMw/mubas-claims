<?php

namespace App\Mail;

use App\Models\Claim;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class ClaimPaidMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Claim $claim) {}

    public function build(): self
    {
        return $this
            ->subject("Claim {$this->claim->reference} has been paid")
            ->view('emails.claim-paid');
    }
}
