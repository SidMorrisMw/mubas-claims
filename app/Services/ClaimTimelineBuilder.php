<?php

namespace App\Services;

use App\Enums\ApprovalDecision;
use App\Enums\ApprovalStage;
use App\Enums\TimelineStageState;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\Department;
use App\Models\School;
use Illuminate\Support\Collection;

/**
 * Assembles the lecturer-facing journey timeline. A resubmission always
 * opens a fresh HOD-stage row without touching what came before (see
 * ClaimSubmissionService), so the most recent HOD row onward is the
 * "current attempt" and everything earlier is a closed, previous one —
 * no separate bookkeeping of "attempt number" is needed anywhere else.
 */
class ClaimTimelineBuilder
{
    public function build(Claim $claim): ClaimTimelineData
    {
        $claim->loadMissing([
            'approvals' => fn ($query) => $query->orderBy('created_at')->orderBy('id'),
            'approvals.approver',
            'lecturer',
        ]);

        $cycles = $this->splitIntoCycles($claim->approvals);
        $currentCycle = $cycles->pop() ?? collect();

        return new ClaimTimelineData(
            stages: $this->buildCurrentStages($claim, $currentCycle),
            previousAttempts: $cycles->map($this->buildPreviousAttempt(...))->values(),
        );
    }

    /**
     * @param  Collection<int, ClaimApproval>  $approvals
     * @return Collection<int, Collection<int, ClaimApproval>>
     */
    protected function splitIntoCycles(Collection $approvals): Collection
    {
        $cycles = collect();
        $current = collect();

        foreach ($approvals as $approval) {
            if ($approval->stage === ApprovalStage::Hod && $current->isNotEmpty()) {
                $cycles->push($current);
                $current = collect();
            }

            $current->push($approval);
        }

        if ($current->isNotEmpty()) {
            $cycles->push($current);
        }

        return $cycles;
    }

    /**
     * @param  Collection<int, ClaimApproval>  $cycle
     */
    protected function buildPreviousAttempt(Collection $cycle): ClaimTimelineAttempt
    {
        $hod = $cycle->firstWhere('stage', ApprovalStage::Hod);

        return new ClaimTimelineAttempt(
            submittedAt: $hod?->created_at,
            approvals: $cycle->whereNotNull('decision')->values(),
        );
    }

    /**
     * @param  Collection<int, ClaimApproval>  $cycle
     * @return ClaimTimelineStage[]
     */
    protected function buildCurrentStages(Claim $claim, Collection $cycle): array
    {
        $department = $claim->lecturer->department_code
            ? Department::where('code', $claim->lecturer->department_code)->first()
            : null;

        $school = $department?->school_code
            ? School::where('code', $department->school_code)->first()
            : null;

        $rows = [
            ApprovalStage::Hod->value => $cycle->firstWhere('stage', ApprovalStage::Hod),
            ApprovalStage::Dean->value => $cycle->firstWhere('stage', ApprovalStage::Dean),
            ApprovalStage::Finance->value => $cycle->firstWhere('stage', ApprovalStage::Finance),
        ];

        $stages = [
            new ClaimTimelineStage(
                label: 'Submitted',
                state: TimelineStageState::Completed,
                timestamp: $claim->submitted_at,
            ),
        ];

        $blocked = false;

        foreach ($rows as $stageValue => $row) {
            $stage = ApprovalStage::from($stageValue);
            $state = $this->resolveState($row, $blocked);
            $blocked = $blocked || $state !== TimelineStageState::Completed;

            $stages[] = new ClaimTimelineStage(
                label: $this->stageLabel($stage),
                state: $state,
                approval: $row,
                subtitle: $this->subtitleFor($stage, $state, $department, $school),
                helperText: $this->helperTextFor($stage, $state),
            );
        }

        return $stages;
    }

    protected function resolveState(?ClaimApproval $row, bool $blocked): TimelineStageState
    {
        if ($blocked || ! $row) {
            return TimelineStageState::Upcoming;
        }

        return match ($row->decision) {
            null => TimelineStageState::Current,
            ApprovalDecision::Rejected => TimelineStageState::Rejected,
            ApprovalDecision::Approved => TimelineStageState::Completed,
        };
    }

    /**
     * The stage name a lecturer would recognise from the paper process —
     * deliberately not ApprovalStage::label(), which serves the reviewer
     * screens and says "Dean" rather than "Dean of School".
     */
    protected function stageLabel(ApprovalStage $stage): string
    {
        return match ($stage) {
            ApprovalStage::Hod => 'Head of Department',
            ApprovalStage::Dean => 'Dean of School',
            ApprovalStage::Finance => 'Finance',
        };
    }

    /**
     * Once a stage has a decided approval, its own signature block already
     * carries the reviewer's department/school context — this is only for
     * the not-yet-decided states, where the mockup shows who the claim is
     * waiting on (or will wait on) before any name is known.
     */
    protected function subtitleFor(ApprovalStage $stage, TimelineStageState $state, ?Department $department, ?School $school): ?string
    {
        if (! in_array($state, [TimelineStageState::Current, TimelineStageState::Upcoming], true)) {
            return null;
        }

        return match ($stage) {
            ApprovalStage::Hod => $department?->name,
            ApprovalStage::Dean => $school?->name,
            ApprovalStage::Finance => null,
        };
    }

    /**
     * Plain-language "what this means for me" — no turnaround estimates,
     * just what stage it's at, who has it, and whether the lecturer needs
     * to do anything.
     */
    protected function helperTextFor(ApprovalStage $stage, TimelineStageState $state): ?string
    {
        return match (true) {
            $state === TimelineStageState::Rejected => 'This is where the review stopped — see the reason above.',
            $stage === ApprovalStage::Hod && $state === TimelineStageState::Current => "Your Head of Department is reviewing this claim. You don't need to do anything — check back here for updates.",
            $stage === ApprovalStage::Dean && $state === TimelineStageState::Current => 'Approved by your Head of Department. It is now with the Dean of your school for review. You don\'t need to do anything right now.',
            $stage === ApprovalStage::Dean && $state === TimelineStageState::Upcoming => "This claim hasn't reached the Dean yet — it needs Head of Department approval first.",
            $stage === ApprovalStage::Finance && $state === TimelineStageState::Current => "Approved by the Dean. Finance now has this claim and will process your payment. You don't need to do anything right now.",
            $stage === ApprovalStage::Finance && $state === TimelineStageState::Upcoming => "This claim hasn't reached Finance yet.",
            default => null,
        };
    }
}
