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
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as PdfDocument;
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

    public function __construct(
        protected ClaimSummaryBuilder $summaryBuilder,
        protected ClaimVerification $verification,
    ) {}

    public function build(Claim $claim): ClaimDocumentData
    {
        $claim->loadMissing(['lecturer', 'approvals.approver']);

        $summary = $this->summaryBuilder->build($claim);
        $weeks = $this->buildWeeks($summary->confirmedSessions);

        $department = $claim->lecturer->department_code
            ? Department::where('code', $claim->lecturer->department_code)->first()
            : null;

        $hodApproval = $this->latestApprovalFor($claim, ApprovalStage::Hod);
        $deanApproval = $this->latestApprovalFor($claim, ApprovalStage::Dean);
        $financeApproval = $this->latestApprovalFor($claim, ApprovalStage::Finance);

        $data = new ClaimDocumentData(
            claim: $claim,
            summary: $summary,
            departmentName: $department?->name,
            weeks: $weeks,
            hodApproval: $hodApproval,
            deanApproval: $deanApproval,
            financeApproval: $financeApproval,
            hodSignatureDataUri: $this->signatureDataUri($hodApproval?->approver),
            deanSignatureDataUri: $this->signatureDataUri($deanApproval?->approver),
            financeSignatureDataUri: $this->signatureDataUri($financeApproval?->approver),
            lecturerSignatureDataUri: $this->signatureDataUri($claim->lecturer),
            crestDataUri: $this->crestDataUri(),
            stampText: $this->stampText($claim),
            qrDataUri: $this->verification->qrDataUri($claim),
            density: $this->densityFor($weeks, $summary),
        );

        return $summary->months === null ? $data : $this->withMonthSections($data);
    }

    /**
     * A whole-semester document: the same approvals, signatures and stamp,
     * with one standard form per month. Only the summary page carries the QR
     * code, and the sections are laid out at one fixed density.
     */
    protected function withMonthSections(ClaimDocumentData $data): ClaimDocumentData
    {
        $summary = $data->summary;

        $sections = $summary->months->map(function (array $month) use ($data, $summary) {
            $classes = $month['sessions']
                ->filter(fn (ClaimSession $s) => filled($s->class_code) && filled($s->module_code))
                ->unique(fn (ClaimSession $s) => $s->class_code.'|'.$s->module_code)
                ->map(fn (ClaimSession $s) => ['class_code' => $s->class_code, 'module_code' => $s->module_code, 'module_name' => $s->module_name, 'student_count' => $s->student_count])
                ->sortBy('module_code')->values();

            $monthSummary = new ClaimSummaryData(
                claim: $summary->claim,
                moduleSummaries: collect(),
                classSummaries: $classes,
                confirmedSessions: $month['sessions'],
                duties: $month['duties'],
                odelSessions: $month['odelSessions'],
                ratePerHour: $summary->ratePerHour,
                qualificationLabel: $summary->qualificationLabel,
                rateError: null,
                totalHours: $month['hours'],
                totalAmount: $month['amount'],
                bankName: $summary->bankName,
                bankBranch: $summary->bankBranch,
                accountNumber: $summary->accountNumber,
                accountHolderName: $summary->accountHolderName,
                markingHours: $month['marking_hours'],
                markingScripts: $month['marking_scripts'],
                scriptsPerHour: $summary->scriptsPerHour,
                overriddenSessions: $month['sessions']->filter(fn (ClaimSession $s) => filled($s->override_reason))->values(),
                markingDuties: $month['markingDuties'],
            );

            return new ClaimDocumentData(
                claim: $data->claim,
                summary: $monthSummary,
                departmentName: $data->departmentName,
                weeks: $this->buildWeeks($month['sessions']),
                hodApproval: $data->hodApproval,
                deanApproval: $data->deanApproval,
                financeApproval: $data->financeApproval,
                hodSignatureDataUri: $data->hodSignatureDataUri,
                deanSignatureDataUri: $data->deanSignatureDataUri,
                financeSignatureDataUri: $data->financeSignatureDataUri,
                lecturerSignatureDataUri: $data->lecturerSignatureDataUri,
                crestDataUri: $data->crestDataUri,
                stampText: $data->stampText,
                qrDataUri: null,
                density: 'normal',
                sectionLabel: $month['label'],
            );
        });

        return new ClaimDocumentData(
            claim: $data->claim,
            summary: $summary,
            departmentName: $data->departmentName,
            weeks: collect(),
            hodApproval: $data->hodApproval,
            deanApproval: $data->deanApproval,
            financeApproval: $data->financeApproval,
            hodSignatureDataUri: $data->hodSignatureDataUri,
            deanSignatureDataUri: $data->deanSignatureDataUri,
            financeSignatureDataUri: $data->financeSignatureDataUri,
            lecturerSignatureDataUri: $data->lecturerSignatureDataUri,
            crestDataUri: $data->crestDataUri,
            stampText: $data->stampText,
            qrDataUri: $data->qrDataUri,
            density: 'normal',
            sections: $sections,
        );
    }

    /**
     * How tightly to set the form: by the lines it will carry (week tables
     * two to a row, then duties and the other tables). Few lines get a
     * little more room, many get less, and none goes under 9pt.
     */
    protected function densityFor(Collection $weeks, ClaimSummaryData $summary): string
    {
        $weekLines = $weeks->chunk(2)->sum(fn (Collection $pair) => 2 + $pair->max(fn (array $week) => $week['days']->count()));

        $lines = $weekLines
            + $summary->duties->count()
            + ($summary->markingDuties->isNotEmpty() ? 1 : 0)
            + $summary->odelSessions->count()
            + $summary->overriddenSessions->count();

        return match (true) {
            $lines <= 12 => 'comfortable',
            $lines <= 17 => 'normal',
            default => 'compact',
        };
    }

    /**
     * The claim form as a rendered PDF, with a running header on every
     * page after the first (claim reference, claimant, "Page x of y") and
     * "Page 1 of y" on the first when there is more than one page.
     */
    public function pdf(ClaimDocumentData $data): PdfDocument
    {
        $pdf = Pdf::loadView($data->sections !== null ? 'documents.semester-claim-form' : 'documents.claim-form', ['data' => $data]);
        $pdf->render();

        $dompdf = $pdf->getDomPDF();
        $font = $dompdf->getFontMetrics()->getFont('Times-Roman');
        $left = 45.0;
        $size = 9;

        $dompdf->getCanvas()->page_script(function (int $page, int $count, $canvas, $metrics) use ($data, $font, $left, $size) {
            $line = static::runningHeader($data, $page, $count);
            $y = 14;

            if ($line['left'] !== '') {
                $canvas->text($left, $y, $line['left'], $font, $size);
            }

            if ($line['right'] !== '') {
                $width = $metrics->getTextWidth($line['right'], $font, $size);
                $canvas->text($canvas->get_width() - $left - $width, $y, $line['right'], $font, $size);
            }
        });

        return $pdf;
    }

    /**
     * What the running header says on a page: nothing on a one-page form,
     * "Page 1 of n" on the first of several, and the claim reference,
     * claimant and "Page x of n" on every continuation page.
     *
     * @return array{left: string, right: string}
     */
    public static function runningHeader(ClaimDocumentData $data, int $page, int $count): array
    {
        if ($count <= 1) {
            return ['left' => '', 'right' => ''];
        }

        return [
            'left' => $page > 1 ? 'Claim '.$data->claim->reference.' | '.$data->claim->lecturer->name : '',
            'right' => "Page {$page} of {$count}",
        ];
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
        // A 300px copy of the crest: the form shows it about 1 inch wide, and the
        // full 1651px original alone made every claim PDF about 300 KB.
        $path = public_path('images/MUBAS new logo-pdf.png');

        if (file_exists($path)) {
            return 'data:image/png;base64,'.base64_encode(file_get_contents($path));
        }

        return $this->verification->crestDataUri();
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
     * Confirmed teaching sessions grouped into Monday-start weeks, listing
     * only the dates that actually have a session (hours summed per date).
     * A week with no session does not appear, and neither does a blank day.
     * A weekend date with a session is listed too, and stretches that
     * week's heading to Sunday.
     *
     * @param  Collection<int, ClaimSession>  $confirmedSessions
     * @return Collection<int, array{start: Carbon, end: Carbon, days: Collection<int, array{date: Carbon, hours: float}>}>
     */
    protected function buildWeeks(Collection $confirmedSessions): Collection
    {
        return $confirmedSessions
            ->filter(fn (ClaimSession $session) => $session->session_date !== null)
            ->groupBy(fn (ClaimSession $session) => $session->session_date->copy()->startOfWeek(Carbon::MONDAY)->toDateString())
            ->map(function (Collection $sessions, string $weekStart) {
                $start = Carbon::parse($weekStart);

                $days = $sessions
                    ->groupBy(fn (ClaimSession $session) => $session->session_date->toDateString())
                    ->map(fn (Collection $onDay, string $date) => ['date' => Carbon::parse($date), 'hours' => (float) $onDay->sum('hours')])
                    ->sortKeys()
                    ->values();

                $lastDay = $days->contains(fn (array $day) => $day['date']->isWeekend())
                    ? 6
                    : self::WORKING_DAYS_PER_WEEK - 1;

                return ['start' => $start, 'end' => $start->copy()->addDays($lastDay), 'days' => $days];
            })
            ->sortKeys()
            ->values();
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
