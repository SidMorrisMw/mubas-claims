{{-- The report body, shared by the page and the PDF. Expects $report (ReportData). --}}
@php
    $b = $report->body;
    $money = fn ($v) => 'MWK '.number_format((float) $v, 2);
    $hours = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.') ?: '0';
    $dash = fn ($v) => filled($v) ? $v : '-';
    $claimedMonth = $report->monthChosen && ! $report->paidBasis;
    $claimsN = fn ($n) => $n.' '.($n === 1 ? 'claim' : 'claims');
    $daysBased = fn ($v, $n) => $v === null ? '-' : \App\Services\Days::label(round((float) $v, 2)).', based on '.$claimsN($n);
    $statusRows = fn ($rows) => $rows->map(fn ($row) => ['label' => $row['status'], 'value' => $row['claims'], 'text' => (string) $row['claims']])->all();
    // A short section stays on one page with its heading; a long list may split but never strands its heading.
    $keep = fn ($rows) => $rows <= 12 ? 'keep' : '';
    // "up 12% from September 2026" beside a headline figure, or nothing when there is nothing to compare.
    $changeNote = function ($change, string $key) {
        if (! $change || $change[$key]['previous'] <= 0) {
            return '';
        }

        $current = $change[$key]['current'];
        $previous = $change[$key]['previous'];
        $gap = $current - $previous;

        if ($key === 'claims') {
            $how = $gap === 0 ? 'same as' : ($gap > 0 ? 'up '.$gap.' from' : 'down '.abs($gap).' from');
        } else {
            $pct = (int) round(abs($gap) / $previous * 100);
            $how = $pct === 0 ? 'same as' : ($gap > 0 ? "up {$pct}% from" : "down {$pct}% from");
        }

        return $how.' '.$change['label'];
    };
@endphp

@include('reports.partials.styles')

<div class="report">
@if (! empty($b['attention']))
    <div class="attention keep">
        <p class="attention-title">Needs attention</p>
        @foreach ($b['attention'] as $line)
            <p>{{ $line }}</p>
        @endforeach
    </div>
@endif

@if ($report->role === 'lecturer')
    <div class="keep">
        <h2>Headline figures</h2>
        <table class="figures">
            <tr><td class="label">Paid amount</td><td class="value">{{ $money($b['paid_amount']) }}</td></tr>
            <tr><td class="label">Pending amount (submitted or approved, not yet paid)</td><td class="value">{{ $money($b['pending_amount']) }}</td></tr>
            <tr><td class="label">Average days from submitted to paid</td><td class="value">{{ $daysBased($b['average_days_to_paid'], $b['average_days_to_paid_count']) }}</td></tr>
            <tr><td class="label">Last payment</td><td class="value">
                @if ($b['last_payment'])
                    {{ $money($b['last_payment']['amount']) }} on {{ $b['last_payment']['paid_on'] }}, payment reference {{ $dash($b['last_payment']['payment_reference']) }}
                @else
                    No payments yet
                @endif
            </td></tr>
        </table>
    </div>

    <div class="keep">
        <h2>Claims by status</h2>
        <x-report-bars caption="Claims per status" :rows="$statusRows($b['by_status'])" />
        @if ($b['by_status']->isEmpty())
            <p class="note">No claims match these filters.</p>
        @endif
    </div>

    @include('reports.partials.paid-by-month', ['rows' => $b['paid_by_month']])

    <div class="{{ $keep($b['claims']->count()) }}">
        <h2>All claims</h2>
        @if ($b['claims']->isEmpty())
            <p class="note">No claims match these filters.</p>
        @else
            <table>
                <thead><tr><th>Reference</th><th>Period</th><th>Status</th><th class="num">Hours</th><th class="num">Amount</th><th>Paid on</th><th>Payment reference</th></tr></thead>
                <tbody>
                @foreach ($b['claims'] as $row)
                    <tr>
                        <td>{{ $row['reference'] }}</td><td>{{ $row['period'] }}</td><td>{{ $row['status'] }}</td>
                        <td class="num">{{ $hours($row['hours']) }}</td><td class="num">{{ $money($row['amount']) }}</td><td>{{ $dash($row['paid_on']) }}</td><td>{{ $dash($row['payment_reference']) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>

@elseif ($report->role === 'hod')
    @if ($b['open_note'])
        <p class="note">Filter by is set to month paid, so the waiting figures and lists show all claims waiting now, not only those of the month.</p>
    @endif
    <div class="keep">
        <h2>Headline figures</h2>
        <table class="figures">
            <tr><td class="label">Claims waiting for the HOD</td><td class="value">{{ $b['waiting']->count() }} ({{ $money($b['waiting_amount']) }})</td></tr>
            <tr><td class="label">Claims in the department</td><td class="value">{{ $b['totals']['claims'] }}@if ($note = $changeNote($b['change'], 'claims'))<span class="chg">{{ $note }}</span>@endif</td></tr>
            <tr><td class="label">Total hours</td><td class="value">{{ $hours($b['totals']['hours']) }}</td></tr>
            <tr><td class="label">Total amount (excluding rejected claims)</td><td class="value">{{ $money($b['totals']['amount']) }}@if ($note = $changeNote($b['change'], 'amount'))<span class="chg">{{ $note }}</span>@endif</td></tr>
            <tr><td class="label">Rejections</td><td class="value">{{ $b['rejection_count'] }}</td></tr>
            <tr><td class="label">Average days from submitted to paid</td><td class="value">{{ $daysBased($b['average_days_to_paid'], $b['average_days_to_paid_count']) }}</td></tr>
        </table>
    </div>

    <div class="keep">
        <h2>Claims by status</h2>
        <x-report-bars caption="Claims per status" :rows="$statusRows($b['by_status'])" />
        @if ($b['by_status']->isEmpty())
            <p class="note">No claims match these filters.</p>
        @endif
    </div>

    @include('reports.partials.stage-days', ['b' => $b])

    <div class="{{ $keep($b['waiting']->count()) }}">
        <h2>Waiting for the HOD, oldest first</h2>
        @if ($b['waiting']->isEmpty())
            <p class="note">Nothing is waiting.</p>
        @else
            <table>
                <thead><tr><th>Reference</th><th>Lecturer</th><th class="num">Amount</th><th class="num">Days waiting</th></tr></thead>
                <tbody>
                @foreach ($b['waiting'] as $row)
                    <tr><td>{{ $row['reference'] }}</td><td>{{ $row['lecturer'] }}</td><td class="num">{{ $money($row['amount']) }}</td><td class="num">{{ $row['days'] }}</td></tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="{{ $keep($b['waiting_by_lecturer']->count()) }}">
        <h2>Waiting for the HOD, by lecturer</h2>
        @if ($b['waiting_by_lecturer']->isEmpty())
            <p class="note">Nothing is waiting.</p>
        @else
            <table>
                <thead><tr><th>Lecturer</th><th class="num">Claims</th><th class="num">Oldest, days waiting</th></tr></thead>
                <tbody>
                @foreach ($b['waiting_by_lecturer'] as $row)
                    <tr><td>{{ $row['lecturer'] }}</td><td class="num">{{ $row['claims'] }}</td><td class="num">{{ $row['oldest_days'] }}</td></tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>

    @include('reports.partials.paid-by-month', ['rows' => $b['paid_by_month']])

    <div>
        <h2>Per lecturer, by status</h2>
        <p class="note" style="margin-bottom: 4px;">Lecturer totals leave out rejected claims. Their rejected rows are shown for information.</p>
        @if ($b['per_lecturer']->isEmpty())
            <p class="note">No claims match these filters.</p>
        @else
            <table>
                <thead><tr><th>Lecturer</th><th>Status</th><th class="num">Claims</th><th class="num">Hours</th><th class="num">Amount</th></tr></thead>
                <tbody>
                @foreach ($b['per_lecturer'] as $lecturer)
                    @foreach ($lecturer['statuses'] as $row)
                        <tr>
                            <td>{{ $loop->first ? $lecturer['lecturer'] : '' }}</td><td>{{ $row['status'] }}</td>
                            <td class="num">{{ $row['claims'] }}</td><td class="num">{{ $hours($row['hours']) }}</td><td class="num">{{ $money($row['amount']) }}</td>
                        </tr>
                    @endforeach
                    <tr class="total"><td>{{ $lecturer['lecturer'] }} total</td><td></td><td class="num">{{ $lecturer['claims'] }}</td><td class="num">{{ $hours($lecturer['hours']) }}</td><td class="num">{{ $money($lecturer['amount']) }}</td></tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="{{ $keep($b['rejections']->count()) }}">
        <h2>Rejections</h2>
        <p class="note" style="margin-bottom: 4px;">{{ $b['rejection_count'] }} {{ $b['rejection_count'] === 1 ? 'rejection' : 'rejections' }}, {{ $b['rejections']->count() }} with a recorded reason.</p>
        @if ($b['rejections']->isNotEmpty())
            <table>
                <thead><tr><th>Reference</th><th>Lecturer</th><th>Rejected by</th><th>Date</th><th>Reason</th></tr></thead>
                <tbody>
                @foreach ($b['rejections'] as $row)
                    <tr><td>{{ $row['reference'] }}</td><td>{{ $row['lecturer'] }}</td><td>{{ $row['stage'] }}</td><td>{{ $dash($row['date']) }}</td><td>{{ $row['reason'] }}</td></tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>

@elseif ($report->role === 'dean')
    @if ($b['open_note'])
        <p class="note">Filter by is set to month paid, so the claims still with the HOD, Dean or Finance, the oldest waiting list and the committed amounts show all current claims, not only those of the month.</p>
    @endif
    <div class="keep">
        <h2>Headline figures</h2>
        <table class="figures">
            <tr><td class="label">Claims waiting for the Dean</td><td class="value">{{ $b['waiting_total'] }} ({{ $money($b['waiting_amount']) }})</td></tr>
            <tr><td class="label">Claims in the school</td><td class="value">{{ $b['totals']['claims'] }}@if ($note = $changeNote($b['change'], 'claims'))<span class="chg">{{ $note }}</span>@endif</td></tr>
            <tr><td class="label">Total hours</td><td class="value">{{ $hours($b['totals']['hours']) }}</td></tr>
            <tr><td class="label">Total amount (excluding rejected claims)</td><td class="value">{{ $money($b['totals']['amount']) }}@if ($note = $changeNote($b['change'], 'amount'))<span class="chg">{{ $note }}</span>@endif</td></tr>
            <tr><td class="label">Rejections</td><td class="value">{{ $b['rejection_count'] }}</td></tr>
        </table>
    </div>

    <div class="keep">
        <h2>Claims at each stage</h2>
        <x-report-bars caption="Claims per stage" :rows="collect($b['stages'])->map(fn ($count, $label) => ['label' => $label, 'value' => $count, 'text' => (string) $count])->values()->all()" />
    </div>

    @include('reports.partials.stage-days', ['b' => $b])

    <div class="{{ $keep($b['oldest']->count()) }}">
        <h2>Oldest waiting at the Dean</h2>
        @if ($b['oldest']->isEmpty())
            <p class="note">Nothing is waiting.</p>
        @else
            <p class="note" style="margin-bottom: 4px;">Showing {{ $b['oldest']->count() }} of {{ $b['waiting_total'] }}, oldest first.</p>
            <table>
                <thead><tr><th>Reference</th><th>Lecturer</th><th>Department</th><th class="num">Amount</th><th class="num">Days waiting</th></tr></thead>
                <tbody>
                @foreach ($b['oldest'] as $row)
                    <tr><td>{{ $row['reference'] }}</td><td>{{ $row['lecturer'] }}</td><td>{{ $row['department'] }}</td><td class="num">{{ $money($row['amount']) }}</td><td class="num">{{ $row['days'] }}</td></tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="{{ $keep($b['committed']->count()) }}">
        <h2>Committed, approved by the Dean and not yet paid</h2>
        @if ($b['committed']->isEmpty())
            <p class="note">Nothing is approved and waiting for payment.</p>
        @else
            <table>
                <thead><tr><th>Department</th><th class="num">Amount</th></tr></thead>
                <tbody>
                @foreach ($b['committed'] as $row)
                    <tr><td>{{ $row['department'] }}</td><td class="num">{{ $money($row['amount']) }}</td></tr>
                @endforeach
                <tr class="total"><td>Total</td><td class="num">{{ $money($b['committed_total']) }}</td></tr>
                </tbody>
            </table>
        @endif
    </div>

    <div class="keep">
        <h2>Hours by duty type</h2>
        <table class="figures">
            @foreach (['teaching' => 'Teaching', 'marking' => 'Marking', 'invigilation' => 'Invigilation', 'odel' => 'ODeL', 'other' => 'Other'] as $key => $label)
                <tr><td class="label">{{ $label }}</td><td class="value">{{ $hours($b['hours_by_type'][$key]) }} hrs</td></tr>
            @endforeach
        </table>
    </div>

    @include('reports.partials.paid-by-month', ['rows' => $b['paid_by_month']])

    <div class="{{ $keep($b['departments']->count()) }}">
        <h2>Per department</h2>
        <p class="note" style="margin-bottom: 4px;">Amounts leave out rejected claims.</p>
        <x-report-bars
            caption="Amount per department, largest first, in MWK"
            :rows="$b['departments']->sortByDesc('amount')->map(fn ($row) => ['label' => $row['department'], 'value' => $row['amount'], 'text' => $money($row['amount'])])->values()->all()" />
        @if ($b['departments']->isEmpty())
            <p class="note">No claims match these filters.</p>
        @else
            <table>
                <thead><tr><th>Department</th><th class="num">Claims</th><th class="num">Hours</th><th class="num">Amount</th></tr></thead>
                <tbody>
                @foreach ($b['departments'] as $row)
                    <tr><td>{{ $row['department'] }}</td><td class="num">{{ $row['claims'] }}</td><td class="num">{{ $hours($row['hours']) }}</td><td class="num">{{ $money($row['amount']) }}</td></tr>
                @endforeach
                <tr class="total"><td>Total</td><td class="num">{{ $b['totals']['claims'] }}</td><td class="num">{{ $hours($b['totals']['hours']) }}</td><td class="num">{{ $money($b['totals']['amount']) }}</td></tr>
                </tbody>
            </table>
        @endif
    </div>

@elseif ($report->role === 'finance')
    @if ($b['open_note'])
        <p class="note">Filter by is set to month paid, so the payment backlog and its list show all claims awaiting payment now, not only those of the month.</p>
    @endif
    <div class="keep">
        <h2>Payment backlog (approved by the Dean, unpaid)</h2>
        <x-report-bars
            caption="Amount awaiting payment by age since Dean approval, in MWK"
            empty-text="Nothing awaiting payment"
            :rows="collect($b['buckets'])->map(fn ($bucket, $label) => ['label' => $label, 'value' => $bucket['amount'], 'text' => $money($bucket['amount']).' ('.$claimsN($bucket['count']).')', 'warn' => $label === \App\Services\ReportBuilder::BACKLOG_BUCKETS[2]])->values()->all()" />
        @if ($b['backlog_count'] > 0)
            <table class="figures">
                <tr><td class="label">Claims awaiting payment</td><td class="value">{{ $b['backlog_count'] }}</td></tr>
                <tr><td class="label">Total awaiting payment</td><td class="value">{{ $money($b['backlog_amount']) }}</td></tr>
            </table>
        @endif
    </div>

    @if ($b['backlog']->isNotEmpty())
        <div class="{{ $keep($b['backlog']->count()) }}">
            <h2>Backlog list, oldest first</h2>
            <table>
                <thead><tr><th>Reference</th><th>Lecturer</th><th>Department</th><th class="num">Amount</th><th class="num">Days</th></tr></thead>
                <tbody>
                @foreach ($b['backlog'] as $row)
                    <tr><td>{{ $row['reference'] }}</td><td>{{ $row['lecturer'] }}</td><td>{{ $row['department'] }}</td><td class="num">{{ $money($row['amount']) }}</td><td class="num">{{ $row['days'] }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <div class="keep">
        <h2>Paid in the period</h2>
        <table class="figures">
            <tr><td class="label">Claims paid</td><td class="value">{{ $b['paid_count'] }}</td></tr>
            <tr><td class="label">Total paid</td><td class="value">{{ $money($b['paid_amount']) }}</td></tr>
        </table>
    </div>

    @include('reports.partials.paid-by-month', ['rows' => $b['paid_by_month']])

    <div class="{{ $keep($b['paid_by_department']->count()) }}">
        <h2>Paid by department</h2>
        <x-report-bars
            caption="Amount paid per department, largest first, in MWK"
            :rows="$b['paid_by_department']->sortByDesc('amount')->map(fn ($row) => ['label' => $row['department'], 'value' => $row['amount'], 'text' => $money($row['amount'])])->values()->all()" />
        @if ($b['paid_by_department']->isEmpty())
            <p class="note">Nothing has been paid in this selection.</p>
        @else
            <table>
                <thead><tr><th>Department</th><th class="num">Claims</th><th class="num">Amount</th></tr></thead>
                <tbody>
                @foreach ($b['paid_by_department'] as $row)
                    <tr><td>{{ $row['department'] }}</td><td class="num">{{ $row['count'] }}</td><td class="num">{{ $money($row['amount']) }}</td></tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div>
        <h2>Reconciliation</h2>
        @if ($b['reconciliation']->isEmpty())
            <p class="note">No payments in this period.</p>
        @else
            <table>
                <thead><tr><th>Payment reference</th><th>Paid on</th><th>Lecturer</th><th class="num">Amount</th></tr></thead>
                <tbody>
                @foreach ($b['reconciliation'] as $row)
                    <tr><td>{{ $dash($row['payment_reference']) }}</td><td>{{ $dash($row['paid_on']) }}</td><td>{{ $row['lecturer'] }}</td><td class="num">{{ $money($row['amount']) }}</td></tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endif
</div>
