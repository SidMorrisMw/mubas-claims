<?php

namespace App\Mail;

use App\Enums\ApprovalStage;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

/**
 * One digest per approver: the claims waiting with them for longer than the
 * reminder threshold. Carries no amounts or bank details.
 */
class StalledClaimsDigestMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  Collection<int, array{claim: \App\Models\Claim, days: int}>  $items
     */
    public function __construct(public ApprovalStage $stage, public Collection $items) {}

    public function build(): self
    {
        $count = $this->items->count();

        return $this
            ->subject($count === 1 ? '1 claim is waiting for your review' : "{$count} claims are waiting for your review")
            ->view('emails.stalled-claims-digest', [
                'actionUrl' => route($this->stage->value.'.approvals'),
            ]);
    }
}
