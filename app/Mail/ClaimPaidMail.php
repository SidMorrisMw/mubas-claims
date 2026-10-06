<?php

namespace App\Mail;

use App\Enums\ApprovalStage;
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
            ->view('emails.claim-paid', [
                'paymentReference' => $this->claim->approvals()
                    ->where('stage', ApprovalStage::Finance)
                    ->whereNotNull('payment_reference')
                    ->latest('decided_at')
                    ->value('payment_reference'),
            ]);
    }
}
