<?php

namespace App\Services;

use App\Enums\ApprovalStage;
use App\Enums\ClaimStatus;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\ClaimSession;
use App\Models\Department;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Assembles the claim form PDF's view model. Reuses ClaimSummaryBuilder
 * for everything it already gets right (snapshot totals, rate, bank
 * details, qualification, course/student breakdown, duties) and adds
 * what only this document needs: the weekly contact-hours grid and each
 * stage's signature block.
 */
class ClaimDocumentBuilder
{
    protected const WORKING_DAYS_PER_WEEK = 5;

    protected const WEEKS_PER_PAGE = 5;

    public function __construct(protected ClaimSummaryBuilder $summaryBuilder) {}

    public function build(Claim $claim): ClaimDocumentData
    {
        $claim->loadMissing(['lecturer', 'approvals.approver']);

        $summary = $this->summaryBuilder->build($claim);

        $department = $claim->lecturer->department_code
            ? Department::where('code', $claim->lecturer->department_code)->first()
            : null;

        $hodApproval = $this->latestApprovalFor($claim, ApprovalStage::Hod);
        $deanApproval = $this->latestApprovalFor($claim, ApprovalStage::Dean);
        $financeApproval = $this->latestApprovalFor($claim, ApprovalStage::Finance);

        return new ClaimDocumentData(
            claim: $claim,
            summary: $summary,
            departmentName: $department?->name,
            weekPages: $this->buildWeekPages($summary->confirmedSessions, $claim->period_start, $claim->period_end),
            hodApproval: $hodApproval,
            deanApproval: $deanApproval,
            financeApproval: $financeApproval,
            hodSignatureDataUri: $this->signatureDataUri($hodApproval?->approver),
            deanSignatureDataUri: $this->signatureDataUri($deanApproval?->approver),
            financeSignatureDataUri: $this->signatureDataUri($financeApproval?->approver),
            lecturerSignatureDataUri: $this->signatureDataUri($claim->lecturer),
            crestDataUri: $this->crestDataUri(),
            stampText: $this->stampText($claim),
        );
    }

    /**
     * Only a paid claim renders clean and unstamped — every other status
     * gets a banner naming exactly where it currently sits, using this
     * document's own terminology ("Executive Dean", not "Dean") so the
     * stamp reads consistently with the rest of the page.
     */
    protected function stampText(Claim $claim): ?string
    {
        return match ($claim->status) {
            ClaimStatus::Submitted => 'AWAITING HEAD OF DEPARTMENT REVIEW',
            ClaimStatus::HodApproved => 'AWAITING EXECUTIVE DEAN APPROVAL',
            ClaimStatus::DeanApproved => 'AWAITING FINANCE PAYMENT',
            ClaimStatus::Rejected => 'REJECTED',
            default => null,
        };
    }

    /**
     * The MUBAS crest, embedded the same way as a signature — dompdf
     * can't fetch the external URL the rest of the app uses for it, so
     * this reads the local copy off disk instead. Missing file falls
     * back to null, and the template renders the styled text letterhead
     * alone, same fallback shape as a missing signature.
     */
    protected function crestDataUri(): ?string
    {
        $path = public_path('images/MUBAS new logo.png');

        if (! file_exists($path)) {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode(file_get_contents($path));
    }

    /**
     * The most recent row at a stage — for a resubmitted claim this is the
     * current cycle's row (whether decided or still pending), since a
     * resubmission always opens a fresh one without touching what came
     * before. The PDF mirrors the paper form's shape: one block per
     * stage, not a full multi-attempt history (the on-screen tracking
     * timeline already serves that purpose).
     */
    protected function latestApprovalFor(Claim $claim, ApprovalStage $stage): ?ClaimApproval
    {
        return $claim->approvals
            ->where('stage', $stage)
            ->sortByDesc('created_at')
            ->first();
    }

    /**
     * Confirmed teaching sessions grouped into Monday-start weeks, each
     * week showing its five working days with that day's hours summed —
     * a lecturer teaching two sessions on the same date gets one figure
     * for that day, not two grid entries. Chunked into pages of five
     * weeks each, matching the paper form's five-week-column grid; a
     * full-semester claim's later weeks continue onto further pages
     * rather than being crammed into one.
     *
     * A week is a calendar Monday-to-Friday regardless of the claim
     * period, so the first or last week in a claim can run past either
     * boundary (e.g. a period ending mid-week). Days outside
     * [period_start, period_end] are blanked rather than dropped from the
     * row entirely — every week-column in a page still has five rows, so
     * columns stay aligned — and blanking never touches an hours figure,
     * since a session can only exist on a date already inside the period.
     *
     * @param  Collection<int, ClaimSession>  $confirmedSessions
     * @return Collection<int, Collection<int, array{start: Carbon, end: Carbon, days: Collection<int, array{date: ?Carbon, hours: float}>}>>
     */
    protected function buildWeekPages(Collection $confirmedSessions, Carbon $periodStart, Carbon $periodEnd): Collection
    {
        $weeks = $confirmedSessions
            ->groupBy(fn (ClaimSession $session) => $session->session_date->copy()->startOfWeek(Carbon::MONDAY)->toDateString())
            ->map(function (Collection $sessions, string $weekStart) use ($periodStart, $periodEnd) {
                $start = Carbon::parse($weekStart);

                $days = collect(range(0, self::WORKING_DAYS_PER_WEEK - 1))->map(function (int $offset) use ($start, $sessions, $periodStart, $periodEnd) {
                    $date = $start->copy()->addDays($offset);

                    if ($date->lt($periodStart) || $date->gt($periodEnd)) {
                        return ['date' => null, 'hours' => 0.0];
                    }

                    $hours = $sessions
                        ->filter(fn (ClaimSession $session) => $session->session_date->isSameDay($date))
                        ->sum('hours');

                    return ['date' => $date, 'hours' => (float) $hours];
                });

                return [
                    'start' => $start,
                    'end' => $start->copy()->addDays(self::WORKING_DAYS_PER_WEEK - 1),
                    'days' => $days,
                ];
            })
            ->sortBy(fn (array $week) => $week['start'])
            ->values();

        if ($weeks->isEmpty()) {
            return collect([collect()]);
        }

        return $weeks->chunk(self::WEEKS_PER_PAGE)->values();
    }

    /**
     * dompdf fetches nothing over HTTP, so the signature route that
     * serves the on-screen component is useless here — the file is read
     * straight off disk and embedded as a data URI instead. A missing
     * upload (or no approver at all, for a stage not yet reached) falls
     * back to null, and the template renders the text-only attestation
     * block, same as <x-approval-signature> already does on screen.
     */
    protected function signatureDataUri(?User $approver): ?string
    {
        if (! $approver?->signature_path) {
            return null;
        }

        if (! Storage::disk('local')->exists($approver->signature_path)) {
            return null;
        }

        $contents = Storage::disk('local')->get($approver->signature_path);
        $mime = Storage::disk('local')->mimeType($approver->signature_path) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode($contents);
    }
}
