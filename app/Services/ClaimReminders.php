<?php

namespace App\Services;

use App\Enums\ApprovalDecision;
use App\Enums\ApprovalStage;
use App\Enums\ClaimStatus;
use App\Enums\UserRole;
use App\Mail\ClaimStalledMail;
use App\Mail\StalledClaimsDigestMail;
use App\Models\AppSetting;
use App\Models\AuditEntry;
use App\Models\Claim;
use App\Models\Department;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Reminders for claims stalled at an approval stage. A claim is stalled once
 * it has waited N whole Blantyre days since it entered its current stage (the
 * submission, or the previous approval), and is reminded again no sooner than
 * N days after its last reminder. Each reminder is written to the audit log
 * (claim.reminded), which is also where the last one is read back from.
 */
class ClaimReminders
{
    public const ACTION = 'claim.reminded';

    public function __construct(
        protected ClaimDecisionService $decisions,
        protected AuditLog $audit,
    ) {}

    /**
     * What would be sent right now, without sending anything.
     *
     * @return array{digests: Collection<int, array{email: string, stage: ApprovalStage, items: Collection}>, lecturers: Collection<int, array{claim: Claim, stage: ApprovalStage, days: int}>}
     */
    public function plan(): array
    {
        $due = $this->due();

        $digests = $due
            ->flatMap(fn (array $item) => $this->recipients($item['claim'], $item['stage'])->map(fn (string $email) => ['email' => $email] + $item))
            ->groupBy(fn (array $row) => $row['email'].'|'.$row['stage']->value)
            ->map(fn (Collection $rows) => [
                'email' => $rows->first()['email'],
                'stage' => $rows->first()['stage'],
                'items' => $rows->map(fn (array $row) => ['claim' => $row['claim'], 'days' => $row['days']])->values(),
            ])
            ->values();

        return ['digests' => $digests, 'lecturers' => $due->values()];
    }

    /**
     * Sends a plan. A failed send is logged and skipped; a claim is recorded
     * as reminded only if at least one of its emails went out, so a total
     * failure is tried again on the next run.
     *
     * @param  array{digests: Collection, lecturers: Collection}  $plan
     * @return int claims reminded
     */
    public function send(array $plan): int
    {
        $reminded = collect();

        foreach ($plan['digests'] as $digest) {
            $ok = $this->decisions->send($digest['email'], new StalledClaimsDigestMail($digest['stage'], $digest['items']), 'stalled claims digest');

            if ($ok) {
                $digest['items']->each(fn (array $i) => $reminded->put($i['claim']->id, ['claim' => $i['claim'], 'stage' => $digest['stage'], 'days' => $i['days']]));
            }
        }

        foreach ($plan['lecturers'] as $item) {
            $claim = $item['claim'];
            $ok = $this->decisions->send($claim->lecturer->email, new ClaimStalledMail($claim, $item['stage'], $item['days']), 'stalled claim lecturer reminder');

            if ($ok) {
                $reminded->put($claim->id, $item);
            }
        }

        foreach ($reminded as $item) {
            $this->audit->record(self::ACTION, "Reminded about claim {$item['claim']->reference} waiting at {$item['stage']->label()}", $item['claim'], [
                'stage' => $item['stage']->value,
                'days_waiting' => $item['days'],
            ]);
        }

        return $reminded->count();
    }

    /**
     * Stalled claims that have not been reminded within the last N days.
     *
     * @return Collection<int, array{claim: Claim, stage: ApprovalStage, days: int}>
     */
    public function due(): Collection
    {
        $threshold = AppSetting::remindAfterDays();
        $today = ClaimDay::today();

        $claims = Claim::query()
            ->whereIn('status', [ClaimStatus::Submitted, ClaimStatus::HodApproved, ClaimStatus::DeanApproved])
            ->with(['lecturer', 'approvals'])
            ->get();

        $lastReminded = AuditEntry::query()
            ->where('action', self::ACTION)
            ->where('subject_type', Claim::class)
            ->whereIn('subject_id', $claims->pluck('id'))
            ->get(['subject_id', 'created_at'])
            ->groupBy('subject_id')
            ->map(fn (Collection $rows) => $rows->max('created_at'));

        return $claims
            ->map(function (Claim $claim) use ($threshold, $today, $lastReminded) {
                $stage = $this->stageOf($claim);
                $entered = $this->enteredStageAt($claim, $stage);
                $days = $this->daysBetween($entered, $today);

                if ($days < $threshold) {
                    return null;
                }

                // Only a reminder sent while it was at this stage counts.
                $last = $lastReminded->get($claim->id);

                if ($last && $last->gte($entered) && $this->daysBetween($last, $today) < $threshold) {
                    return null;
                }

                return ['claim' => $claim, 'stage' => $stage, 'days' => $days];
            })
            ->filter()
            ->values();
    }

    protected function stageOf(Claim $claim): ApprovalStage
    {
        return match ($claim->status) {
            ClaimStatus::Submitted => ApprovalStage::Hod,
            ClaimStatus::HodApproved => ApprovalStage::Dean,
            default => ApprovalStage::Finance,
        };
    }

    /** When the claim reached the stage it is now waiting at. */
    protected function enteredStageAt(Claim $claim, ApprovalStage $stage): Carbon
    {
        $previous = match ($stage) {
            ApprovalStage::Hod => null,
            ApprovalStage::Dean => ApprovalStage::Hod,
            ApprovalStage::Finance => ApprovalStage::Dean,
        };

        $entered = $previous
            ? $claim->approvals->where('stage', $previous)->where('decision', ApprovalDecision::Approved)->max('decided_at')
            : null;

        return $entered ?? $claim->submitted_at ?? $claim->updated_at;
    }

    /** Whole Blantyre calendar days from a moment to today. */
    protected function daysBetween(Carbon $from, Carbon $today): int
    {
        $start = Carbon::parse($from->copy()->timezone(ClaimDay::TIMEZONE)->toDateString());

        return (int) max(0, $start->diffInDays($today));
    }

    /**
     * Who hears about a stalled claim at this stage, resolved the way the
     * stage's own notification does: the department email for the HOD, the
     * Dean resolution, every Finance user. None resolved is logged and skipped.
     *
     * @return Collection<int, string>
     */
    protected function recipients(Claim $claim, ApprovalStage $stage): Collection
    {
        $emails = match ($stage) {
            ApprovalStage::Hod => $this->hodEmail($claim),
            ApprovalStage::Dean => collect([$this->decisions->resolveDeanEmail($claim)]),
            ApprovalStage::Finance => User::where('role', UserRole::Finance)->pluck('email'),
        };

        $emails = $emails->filter(fn ($email) => filled($email))->values();

        if ($emails->isEmpty() && $stage === ApprovalStage::Finance) {
            Log::warning("Claim #{$claim->id} is stalled at Finance but no Finance user accounts exist to remind. Needs admin attention.", ['claim_id' => $claim->id]);
        }

        return $emails;
    }

    /** @return Collection<int, ?string> */
    protected function hodEmail(Claim $claim): Collection
    {
        $code = $claim->lecturer->department_code;
        $department = $code ? Department::where('code', $code)->first() : null;

        if (! $department || blank($department->email)) {
            Log::warning('Stalled claim has no resolvable HOD email, so no reminder was sent to the HOD. Needs admin attention.', [
                'claim_id' => $claim->id,
                'department_code' => $code,
            ]);
        }

        return collect([$department?->email]);
    }
}
