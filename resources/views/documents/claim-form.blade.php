<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page {
        margin: 22mm 18mm;
    }

    body {
        font-family: 'Times New Roman', Times, serif;
        font-size: 11pt;
        color: #000;
        line-height: 1.45;
    }

    .bank-details {
        margin-bottom: 6px;
    }

    .bank-details p {
        margin: 0;
    }

    .letterhead {
        text-align: center;
        margin: 10px 0 18px;
    }

    .letterhead .crest {
        height: 120px;
        margin: 0 auto 6px;
        display: block;
    }

    .letterhead .form-title {
        font-size: 13pt;
        font-weight: bold;
        margin-top: 10px;
        text-decoration: underline;
    }

    .field-line {
        margin: 8px 0;
    }

    .field-label {
        font-weight: bold;
    }

    .note {
        font-size: 9.5pt;
        font-style: italic;
        margin: 4px 0 10px 20px;
    }

    .section {
        margin: 12px 0;
    }

    .section-heading {
        font-weight: bold;
        margin-bottom: 4px;
    }

    table.grid {
        width: 100%;
        border-collapse: collapse;
        margin-top: 4px;
    }

    table.grid th,
    table.grid td {
        border: 1px solid #000;
        padding: 4px 6px;
        font-size: 10pt;
        vertical-align: top;
    }

    table.courses th {
        background: #eee;
        text-align: left;
        width: 140px;
    }

    table.week-grid th {
        background: #eee;
        text-align: center;
    }

    table.week-grid td {
        text-align: center;
        width: 10%;
    }

    table.week-grid td.date-cell {
        text-align: left;
    }

    .week-page {
        margin-top: 10px;
    }

    .week-page.continued {
        page-break-before: always;
        padding-top: 4px;
    }

    .continued-marker {
        font-size: 9.5pt;
        font-style: italic;
        margin-bottom: 4px;
    }

    .odel-block,
    .override-block {
        page-break-inside: avoid;
    }

    .override-heading {
        margin-top: 12px;
    }

    table.override-grid th {
        background: #eee;
        text-align: left;
    }

    table.override-grid td:nth-child(3) {
        text-align: center;
        white-space: nowrap;
    }

    .odel-heading {
        margin-top: 12px;
    }

    table.odel-grid th {
        background: #eee;
        text-align: left;
    }

    table.odel-grid td:last-child,
    table.odel-grid th:last-child {
        text-align: center;
        white-space: nowrap;
    }

    .duty-row td.date-cell {
        font-weight: bold;
    }

    /* The scripts note under a marking line's hours: smaller, so the hours
       figure Finance reads first stays the prominent part of the cell. */
    .cell-note {
        font-size: 8pt;
        font-weight: normal;
    }

    .divider {
        border: none;
        border-top: 1px solid #000;
        margin: 14px 0;
    }

    .signature-block {
        margin-top: 8px;
        page-break-inside: avoid;
    }

    .approval-section {
        page-break-inside: avoid;
    }

    .signature-image {
        height: 40px;
        max-width: 160px;
        display: block;
        margin-bottom: 4px;
    }

    .signature-name {
        font-weight: bold;
        margin: 4px 0 2px;
    }

    .signature-meta {
        font-size: 9.5pt;
        color: #333;
        margin: 1px 0;
    }

    .empty-note {
        font-size: 10pt;
        font-style: italic;
        color: #555;
    }

    .approval-comment {
        font-size: 10pt;
        font-style: italic;
        margin-top: 3px;
    }

    .stamp-banner {
        border: 2px solid #444;
        color: #333;
        text-align: center;
        font-weight: bold;
        font-size: 12pt;
        letter-spacing: 0.5px;
        padding: 8px;
        margin: 0 0 16px;
    }

    .stamp-banner.rejected {
        border-color: #b91c1c;
        color: #b91c1c;
    }

    footer.doc-footer {
        page-break-inside: avoid;
        margin-top: 16px;
        padding-top: 8px;
        border-top: 1px solid #999;
        font-size: 8.5pt;
        color: #444;
        text-align: center;
    }
</style>
</head>
<body>

    <div class="bank-details">
        <p><strong>BANK ACCOUNT DETAILS</strong></p>
        <p>Bank Name: {{ $data->summary->bankName ?? '-' }}</p>
        <p>ACC No: {{ $data->summary->accountNumber ?? '-' }}</p>
    </div>

    <div class="letterhead">
        @if ($data->crestDataUri)
            <img src="{{ $data->crestDataUri }}" class="crest">
        @endif
        <div class="form-title">CLAIM FORM FOR PART-TIME APPOINTMENT</div>
    </div>

    @if ($data->stampText)
        <div class="stamp-banner {{ $data->stampText === 'REJECTED' ? 'rejected' : '' }}">{{ $data->stampText }}</div>
    @endif

    <div class="field-line">
        <span class="field-label">TO:</span> THE HEAD OF {{ strtoupper($data->departmentName ?? $data->claim->lecturer->department_code ?? '.......................') }} DEPARTMENT
    </div>
    <p class="note">
        (NB: This form duly completed should be submitted to the Head of the Department concerned who should in
        turn pass it on to the Registrar by the 15th day of each month)
    </p>

    <div class="field-line">
        <span class="field-label">(a)</span> Name of Demonstrator/Lecturer: {{ $data->claim->lecturer->name }}
    </div>

    {{-- Course and student counts only make sense with timetable sessions. --}}
    @if ($data->claim->sessions->where('source', \App\Enums\SessionSource::Timetable)->isNotEmpty())
    <div class="section">
        <p class="section-heading">(b) Details of demonstrating or part-time lectures/tutorials</p>

        @forelse ($data->summary->classSummaries->chunk(4) as $columns)
            <table class="grid courses">
                <tr>
                    <th>Course (Code &amp; No.)</th>
                    @foreach ($columns as $column)
                        <td>{{ trim(($column['class_code'] ?? '').' '.($column['module_code'] ?? $column['module_name'] ?? '-')) }}</td>
                    @endforeach
                </tr>
                <tr>
                    <th>Number of students</th>
                    @foreach ($columns as $column)
                        <td>{{ $column['student_count'] ?? '-' }}</td>
                    @endforeach
                </tr>
            </table>
        @empty
            <table class="grid courses">
                <tr><th>Course (Code &amp; No.)</th><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td></tr>
                <tr><th>Number of students</th><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td></tr>
            </table>
        @endforelse
    </div>
    @endif

    <div class="section">
        <p class="section-heading">(c) Actual daily contact hours of demonstrating/tutorial/lecturing</p>

        @php
            $hoursText = fn ($h) => rtrim(rtrim(number_format((float) $h, 2), '0'), '.');
            $summary = $data->summary;

            // One line per other duty, and every marking row combined into
            // one: "Marking" with the derived hours and the scripts in brackets.
            $dutyLines = $summary->duties->map(function ($duty) use ($hoursText) {
                $label = $duty->invigilation_type
                    ? trim(($duty->session_date?->format('d/m/Y') ?? '').' '.$duty->invigilation_type->label())
                    : $duty->activity_type->label().($duty->description ? ', '.$duty->description : '');

                return ['label' => $label, 'hours' => $hoursText($duty->hours), 'note' => null];
            })->values();

            if ($summary->markingDuties->isNotEmpty()) {
                $markedHours = $hoursText($summary->markingHours);
                $dutyLines->push([
                    'label' => 'Marking',
                    'hours' => $markedHours.($markedHours === '1' ? ' hour' : ' hours'),
                    'note' => '('.$summary->markingScripts.($summary->markingScripts === 1 ? ' script' : ' scripts').' marked)',
                ]);
            }

            $hasWeeks = $data->weekPages->first()->isNotEmpty();
        @endphp

        @if (! $hasWeeks && $dutyLines->isNotEmpty())
            {{-- No timetable sessions: no empty week grid, just the duties. --}}
            <table class="grid week-grid">
                <tr>
                    <th>Duty</th>
                    <th>No. of Hours</th>
                </tr>
                @foreach ($dutyLines as $line)
                    <tr class="duty-row">
                        <td class="date-cell">{{ $line['label'] }}</td>
                        <td>{{ $line['hours'] }}@if ($line['note'])<br><span class="cell-note">{{ $line['note'] }}</span>@endif</td>
                    </tr>
                @endforeach
            </table>
        @endif

        @foreach ($hasWeeks ? $data->weekPages : [] as $pageIndex => $weeks)
            <div class="week-page {{ $pageIndex > 0 ? 'continued' : '' }}">
                @if ($pageIndex > 0)
                    <p class="continued-marker">(continued), Claim {{ $data->claim->reference }}</p>
                @endif

                <table class="grid week-grid">
                    <tr>
                        @foreach ($weeks as $week)
                            <th colspan="2">WEEK {{ $week['start']->format('d/m') }}&ndash;{{ $week['end']->format('d/m') }}</th>
                        @endforeach
                    </tr>
                    <tr>
                        @foreach ($weeks as $week)
                            <th>Date</th>
                            <th>No. of Hours</th>
                        @endforeach
                    </tr>
                    @for ($row = 0; $row < 5; $row++)
                        <tr>
                            @foreach ($weeks as $week)
                                @php $day = $week['days'][$row]; @endphp
                                <td class="date-cell">{{ $day['date']?->format('d/m/Y') }}</td>
                                <td>{{ $day['hours'] > 0 ? rtrim(rtrim(number_format($day['hours'], 2), '0'), '.') : '' }}</td>
                            @endforeach
                        </tr>
                    @endfor

                    @if ($loop->last)
                        @foreach ($dutyLines as $line)
                            <tr class="duty-row">
                                {{-- An invigilation line is dated with its sitting type as the tag. --}}
                                <td class="date-cell">{{ $line['label'] }}</td>
                                <td>{{ $line['hours'] }}@if ($line['note'])<br><span class="cell-note">{{ $line['note'] }}</span>@endif</td>
                                @for ($i = 1; $i < count($weeks); $i++)
                                    <td colspan="2">&nbsp;</td>
                                @endfor
                            </tr>
                        @endforeach
                    @endif
                </table>
            </div>
        @endforeach

        @if ($data->summary->overriddenSessions->isNotEmpty())
            <div class="override-block">
            <p class="section-heading override-heading">Sessions on non-teaching days</p>
            <table class="grid override-grid">
                <tr>
                    <th>Date</th>
                    <th>Class</th>
                    <th>No. of Hours</th>
                    <th>Period</th>
                    <th>Reason</th>
                </tr>
                @foreach ($data->summary->overriddenSessions as $session)
                    <tr>
                        <td class="date-cell">{{ $session->session_date?->format('d/m/Y') ?? '-' }}</td>
                        <td>{{ $session->class_code ?: '-' }}</td>
                        <td>{{ rtrim(rtrim(number_format((float) $session->hours, 2), '0'), '.') }}</td>
                        <td>{{ $session->override_period_name }}</td>
                        <td>{{ $session->override_reason }}</td>
                    </tr>
                @endforeach
            </table>
            </div>
        @endif

        @if ($data->summary->odelSessions->isNotEmpty())
            <div class="odel-block">
            <p class="section-heading odel-heading">ODeL sessions</p>
            <table class="grid odel-grid">
                <tr>
                    <th>Date</th>
                    <th>Module</th>
                    <th>Class</th>
                    <th>No. of Hours</th>
                </tr>
                @foreach ($data->summary->odelSessions->sortBy(fn ($odel) => $odel->session_date?->timestamp ?? PHP_INT_MAX) as $odel)
                    <tr>
                        <td class="date-cell">{{ $odel->session_date?->format('d/m/Y') ?? '-' }}</td>
                        <td>{{ $odel->module_name ?: $odel->module_code ?: 'Module not set' }}{{ $odel->module_code && $odel->module_name ? ' ('.$odel->module_code.')' : '' }}</td>
                        <td>{{ $odel->class_code ?: '—' }}</td>
                        <td>{{ rtrim(rtrim(number_format((float) $odel->hours, 2), '0'), '.') }}</td>
                    </tr>
                @endforeach
            </table>
            </div>
        @endif
    </div>

    <div class="field-line">
        <span class="field-label">(d)</span> Total contact hours of demonstrating/tutorials/lecturing during the above period:
        <strong>{{ rtrim(rtrim(number_format($data->summary->totalHours, 2), '0'), '.') }} hours</strong>
    </div>
    @if ($data->summary->markingDuties->isNotEmpty())
        <div class="field-line">
            Made up of: teaching {{ $hoursText($data->summary->teachingHours()) }} hours,
            ODeL {{ $hoursText($data->summary->odelHours()) }} hours,
            marking {{ $hoursText($data->summary->markingHours) }} hours,
            invigilation {{ $hoursText($data->summary->invigilationHours()) }} hours
        </div>
    @endif

    <div class="field-line">
        <span class="field-label">(e)</span> Rate per hour K {{ number_format((float) $data->summary->ratePerHour, 2) }}
        / Total payment due K {{ number_format((float) $data->summary->totalAmount, 2) }}
    </div>
    <div class="signature-block">
        @if ($data->lecturerSignatureDataUri)
            <img src="{{ $data->lecturerSignatureDataUri }}" class="signature-image">
        @endif
        <p class="field-line">
            Signature of Claimant: {{ $data->claim->lecturer->name }}
            &nbsp;&nbsp;&nbsp; Date: {{ $data->claim->submitted_at?->format('d/m/Y') ?? '-' }}
        </p>
    </div>

    <hr class="divider">

    <div class="section approval-section">
        <p class="field-line">
            <span class="field-label">(f)</span> I confirm the claim and recommend that payment of
            K {{ number_format((float) $data->summary->totalAmount, 2) }} should be made to
            {{ $data->claim->lecturer->name }}.
        </p>

        @if ($data->hodApproval && $data->hodApproval->decision)
            <div class="signature-block">
                @if ($data->hodApproval->decision->value === 'approved' && $data->hodSignatureDataUri)
                    <img src="{{ $data->hodSignatureDataUri }}" class="signature-image">
                @endif
                <p class="signature-name">{{ $data->hodApproval->approver->name }}</p>
                <p class="signature-meta">
                    {{ $data->hodApproval->decision->value === 'approved' ? 'Approved' : 'Rejected' }}
                    &middot; Head of Department &middot; {{ $data->hodApproval->decided_at?->format('d/m/Y') }}
                </p>
                @if ($data->hodApproval->reference)
                    <p class="signature-meta">Approval ref {{ $data->hodApproval->reference }}</p>
                @endif
                @if ($data->hodApproval->comment)
                    <p class="approval-comment">&ldquo;{{ $data->hodApproval->comment }}&rdquo;</p>
                @endif
            </div>
        @else
            <p class="empty-note">Awaiting Head of Department review.</p>
        @endif
    </div>

    <hr class="divider">

    <div class="section approval-section">
        <p class="field-line"><span class="field-label">TO:</span> Executive Dean</p>
        <p class="field-line">I approve the above payment.</p>

        @if ($data->deanApproval && $data->deanApproval->decision)
            <div class="signature-block">
                @if ($data->deanApproval->decision->value === 'approved' && $data->deanSignatureDataUri)
                    <img src="{{ $data->deanSignatureDataUri }}" class="signature-image">
                @endif
                <p class="signature-name">{{ $data->deanApproval->approver->name }}</p>
                <p class="signature-meta">
                    {{ $data->deanApproval->decision->value === 'approved' ? 'Approved' : 'Rejected' }}
                    &middot; Executive Dean &middot; {{ $data->deanApproval->decided_at?->format('d/m/Y') }}
                </p>
                @if ($data->deanApproval->reference)
                    <p class="signature-meta">Approval ref {{ $data->deanApproval->reference }}</p>
                @endif
                @if ($data->deanApproval->comment)
                    <p class="approval-comment">&ldquo;{{ $data->deanApproval->comment }}&rdquo;</p>
                @endif
            </div>
        @else
            <p class="empty-note">Awaiting Executive Dean approval.</p>
        @endif
    </div>

    <hr class="divider">

    <div class="section approval-section">
        <p class="field-line"><span class="field-label">TO:</span> The Director of Finance for payment</p>

        @if ($data->financeApproval && $data->financeApproval->decision)
            <div class="signature-block">
                @if ($data->financeApproval->decision->value === 'approved' && $data->financeSignatureDataUri)
                    <img src="{{ $data->financeSignatureDataUri }}" class="signature-image">
                @endif
                <p class="signature-name">{{ $data->financeApproval->approver->name }}</p>
                <p class="signature-meta">
                    {{ $data->financeApproval->decision->value === 'approved' ? 'Marked as paid' : 'Rejected' }}
                    &middot; Director of Finance
                    @if ($data->financeApproval->decision->value === 'approved' && $data->claim->paid_at)
                        &middot; Paid {{ $data->claim->paid_at->format('d/m/Y') }}
                    @else
                        &middot; {{ $data->financeApproval->decided_at?->format('d/m/Y') }}
                    @endif
                </p>
                @if ($data->financeApproval->payment_reference)
                    <p class="signature-meta">Payment ref {{ $data->financeApproval->payment_reference }}</p>
                @endif
                @if ($data->financeApproval->comment)
                    <p class="approval-comment">&ldquo;{{ $data->financeApproval->comment }}&rdquo;</p>
                @endif
            </div>
        @else
            <p class="empty-note">Awaiting payment processing.</p>
        @endif
    </div>

    <footer class="doc-footer">
        This is a system-generated document and does not require a physical signature.
        Claim reference: {{ $data->claim->reference }}. Verify via the MUBAS Payment Claims system.
    </footer>

</body>
</html>
