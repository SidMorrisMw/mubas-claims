<?php

namespace App\Mail;

use App\Models\User;
use App\Services\ClaimDay;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Tells a user their bank details changed. Carries the time only, never a
 * bank value.
 */
class BankDetailsChangedMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $changedAt;

    public function __construct(public User $user)
    {
        $this->changedAt = now()->timezone(ClaimDay::TIMEZONE)->format('d M Y, H:i');
    }

    public function build(): self
    {
        return $this
            ->subject('Your bank details were changed')
            ->view('emails.bank-changed')
            ->text('emails.bank-changed-text');
    }
}
