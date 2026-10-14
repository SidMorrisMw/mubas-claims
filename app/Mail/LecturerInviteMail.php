<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class LecturerInviteMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public User $lecturer, public string $acceptUrl) {}

    public function build(): self
    {
        return $this
            ->subject('You have been added to MUBAS Payment Claims')
            ->view('emails.lecturer-invite')
            ->text('emails.lecturer-invite-text');
    }
}
