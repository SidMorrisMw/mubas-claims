<?php

namespace App\Mail;

use App\Enums\ApprovalDecision;
use App\Enums\ApprovalStage;
use App\Models\Claim;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Tells the lecturer their claim moved to a new stage. Deliberately carries
 * no amounts or bank details; those stay on the tracking page.
 */
class ClaimProgressMail extends Mailable
{
    use Queueable, SerializesModels;

    public const STAGE_SUBMITTED = 'submitted';

    /**
     * @param  string  $stage  'submitted', or the ApprovalStage value that just approved ('hod', 'dean')
     */
    public function __construct(public Claim $claim, public string $stage) {}

    public function build(): self
    {
        $approvalStage = ApprovalStage::tryFrom($this->stage);

        $approvalReference = $approvalStage
            ? $this->claim->approvals()
                ->where('stage', $approvalStage)
                ->where('decision', ApprovalDecision::Approved)
                ->whereNotNull('reference')
                ->latest('decided_at')
                ->value('reference')
            : null;

        return $this
            ->subject("Claim {$this->claim->reference}: ".$this->headline())
            ->view('emails.claim-progress', [
                'headline' => $this->headline(),
                'approvalReference' => $approvalReference,
            ]);
    }

    protected function headline(): string
    {
        return match ($this->stage) {
            self::STAGE_SUBMITTED => "Your claim {$this->claim->reference} has been submitted and is with your Head of Department",
            ApprovalStage::Hod->value => 'Approved by the Head of Department, now with the Dean',
            ApprovalStage::Dean->value => 'Approved by the Dean, now with Finance',
            default => 'Your claim has moved to a new stage',
        };
    }
}
