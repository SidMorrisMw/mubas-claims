<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/** Tells a lecturer last month's claim is not submitted yet, ahead of the monthly deadline. */
class ClaimDeadlineReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $lecturer,
        public string $monthLabel,
        public string $deadline,
        public bool $final,
        public string $startUrl,
    ) {}

    public function build(): self
    {
        return $this
            ->subject($this->final
                ? "Last reminder: submit your {$this->monthLabel} claim by {$this->deadline}"
                : "Your {$this->monthLabel} claim is not submitted yet")
            ->view('emails.claim-deadline-reminder');
    }
}
