
    {{-- Bank details beside the crest, so the header takes one band. --}}
    <table class="header-row">
        <tr>
            <td class="header-bank">
                <p><strong>BANK ACCOUNT DETAILS</strong></p>
                <p>Bank Name: {{ $data->summary->bankName ?? '-' }}</p>
                <p>ACC No: {{ $data->summary->accountNumber ?? '-' }}</p>
            </td>
            <td class="header-crest">
                @if ($data->crestDataUri)
                    <img src="{{ $data->crestDataUri }}" class="crest">
                @endif
            </td>
            <td class="header-qr">
                @if ($data->qrDataUri)
                    <img src="{{ $data->qrDataUri }}" class="qr">
                    <p class="qr-caption">Scan to verify this claim</p>
                @endif
            </td>
        </tr>
    </table>

    <div class="letterhead">
        <div class="form-title">CLAIM FORM FOR PART-TIME APPOINTMENT</div>
    </div>
    <p class="system-note">System-generated document, no physical signature required. Claim reference: {{ $data->claim->reference }}.</p>
    @if ($data->sectionLabel)
        <p class="system-note"><strong>{{ $data->claim->period_label }}: {{ $data->sectionLabel }}</strong></p>
    @endif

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
    @if ($data->sectionLabel ? $data->summary->confirmedSessions->isNotEmpty() : $data->claim->sessions->where('source', \App\Enums\SessionSource::Timetable)->isNotEmpty())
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
                    ? $duty->invigilation_type->dutyLabel().($duty->session_date ? ', '.$duty->session_date->format('d/m/Y') : '')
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

        @endphp

        {{-- One small table per week that has entries, two per row, left to right then down. --}}
        @if ($data->weeks->isNotEmpty())
            <table class="week-layout">
                @foreach ($data->weeks->chunk(2) as $pair)
                    <tr>
                        @foreach ($pair as $week)
                            <td class="{{ $loop->first ? 'left' : 'right' }}">
                                <table class="grid week-grid">
                                    <tr>
                                        <th colspan="2">WEEK {{ $week['start']->format('d/m') }}&ndash;{{ $week['end']->format('d/m') }}</th>
                                    </tr>
                                    <tr>
                                        <th>Date</th>
                                        <th>No. of Hours</th>
                                    </tr>
                                    @foreach ($week['days'] as $day)
                                        <tr>
                                            <td class="date-cell">{{ $day['date']->format('d/m/Y') }}</td>
                                            <td>{{ $hoursText($day['hours']) }}</td>
                                        </tr>
                                    @endforeach
                                </table>
                            </td>
                        @endforeach
                        @if ($pair->count() === 1)
                            {{-- An odd last week leaves an empty cell with no border. --}}
                            <td class="right"></td>
                        @endif
                    </tr>
                @endforeach
            </table>
        @endif

        @if ($dutyLines->isNotEmpty())
            <div class="week-block">
                <table class="grid week-grid">
                    <tr>
                        <th>Duty</th>
                        <th>No. of Hours</th>
                    </tr>
                    @foreach ($dutyLines as $line)
                        <tr class="duty-row">
                            {{-- An invigilation line is dated with its sitting type as the tag. --}}
                            <td class="date-cell">{{ $line['label'] }}</td>
                            <td>{{ $line['hours'] }}@if ($line['note'])<br><span class="cell-note">{{ $line['note'] }}</span>@endif</td>
                        </tr>
                    @endforeach
                </table>
            </div>
        @endif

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

    <div class="closing">
    <div class="field-line">
        <span class="field-label">(d)</span> Total contact hours of demonstrating/tutorials/lecturing during the above period:
        <strong>{{ rtrim(rtrim(number_format($data->summary->totalHours, 2), '0'), '.') }} hours</strong>
    </div>
    @php
        $madeUp = collect([
            'Teaching' => $data->summary->teachingHours(),
            'ODeL' => $data->summary->odelHours(),
            'Marking' => $data->summary->markingHours,
        ]);

        // Invigilation by sitting, worded exactly as its duty rows are.
        $data->summary->duties
            ->filter(fn ($duty) => $duty->activity_type === \App\Enums\ActivityType::Invigilation)
            ->groupBy(fn ($duty) => $duty->invigilation_type?->dutyLabel() ?? 'Invigilation')
            ->each(fn ($group, $label) => $madeUp->put($label, (float) $group->sum('hours')));

        $madeUp = $madeUp->filter(fn ($hours) => (float) $hours > 0)
            ->map(fn ($hours, $label) => $label.' '.$hoursText($hours).((float) $hours === 1.0 ? ' hour' : ' hours'));
    @endphp
    @if ($data->summary->markingDuties->isNotEmpty() && $madeUp->isNotEmpty())
        <div class="field-line">Made up of: {{ $madeUp->implode(', ') }}</div>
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
        <p class="field-line"><span class="field-label">TO:</span> Executive Dean. I approve the above payment.</p>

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
    </div>

