{{-- The report body, shared by the page and the PDF. Expects $report (ReportData). --}}
@php
    $b = $report->body;
    $money = fn ($v) => 'MWK '.number_format((float) $v, 2);
    $hours = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.') ?: '0';
    $dash = fn ($v) => filled($v) ? $v : '-';
    $days = fn ($v) => $v === null ? '-' : $hours($v).' days';
@endphp

@include('reports.partials.styles')

<div class="report">
@if ($report->role === 'lecturer')
    <h2>Headline figures</h2>
    <table class="figures">
        <tr><td class="label">Paid amount</td><td class="value">{{ $money($b['paid_amount']) }}</td></tr>
        <tr><td class="label">Pending amount (submitted or approved, not yet paid)</td><td class="value">{{ $money($b['pending_amount']) }}</td></tr>
        <tr><td class="label">Average days from submitted to paid</td><td class="value">{{ $days($b['average_days_to_paid']) }}</td></tr>
        <tr><td class="label">Last payment</td><td class="value">
            @if ($b['last_payment'])
                {{ $money($b['last_payment']['amount']) }} on {{ $b['last_payment']['paid_on'] }}, payment reference {{ $dash($b['last_payment']['payment_reference']) }}
            @else
                No payments yet
            @endif
        </td></tr>
    </table>

    <h2>Claims by status</h2>
    @if ($b['by_status']->isEmpty())
        <p class="note">No claims match these filters.</p>
    @else
        <table>
            <thead><tr><th>Status</th><th class="num">Claims</th></tr></thead>
            <tbody>
            @foreach ($b['by_status'] as $row)
                <tr><td>{{ $row['status'] }}</td><td class="num">{{ $row['claims'] }}</td></tr>
            @endforeach
            </tbody>
        </table>
    @endif

    @if ($b['paid_by_month']->isNotEmpty())
        <h2>Paid by month paid</h2>
        <table>
            <thead><tr><th>Month</th><th class="num">Claims</th><th class="num">Amount</th></tr></thead>
            <tbody>
            @foreach ($b['paid_by_month'] as $row)
                <tr><td>{{ $row['month'] }}</td><td class="num">{{ $row['count'] }}</td><td class="num">{{ $money($row['amount']) }}</td></tr>
            @endforeach
            </tbody>
        </table>
    @endif

    <h2>Claims</h2>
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

@elseif ($report->role === 'hod')
    <h2>Headline figures</h2>
    <table class="figures">
        <tr><td class="label">Claims waiting for the HOD</td><td class="value">{{ $b['waiting']->count() }} ({{ $money($b['waiting_amount']) }})</td></tr>
        <tr><td class="label">Claims in the department</td><td class="value">{{ $b['totals']['claims'] }}</td></tr>
        <tr><td class="label">Total hours</td><td class="value">{{ $hours($b['totals']['hours']) }}</td></tr>
        <tr><td class="label">Total amount</td><td class="value">{{ $money($b['totals']['amount']) }}</td></tr>
        <tr><td class="label">Rejections</td><td class="value">{{ $b['rejection_count'] }}</td></tr>
        <tr><td class="label">Average days from submitted to paid</td><td class="value">{{ $days($b['average_days_to_paid']) }}</td></tr>
    </table>

    <h2>Claims by status</h2>
    @if ($b['by_status']->isEmpty())
        <p class="note">No claims match these filters.</p>
    @else
        <table>
            <thead><tr><th>Status</th><th class="num">Claims</th></tr></thead>
            <tbody>
            @foreach ($b['by_status'] as $row)
                <tr><td>{{ $row['status'] }}</td><td class="num">{{ $row['claims'] }}</td></tr>
            @endforeach
            </tbody>
        </table>
    @endif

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

    @if ($b['paid_by_month']->isNotEmpty())
        <h2>Paid by month paid</h2>
        <table>
            <thead><tr><th>Month</th><th class="num">Claims</th><th class="num">Amount</th></tr></thead>
            <tbody>
            @foreach ($b['paid_by_month'] as $row)
                <tr><td>{{ $row['month'] }}</td><td class="num">{{ $row['count'] }}</td><td class="num">{{ $money($row['amount']) }}</td></tr>
            @endforeach
            </tbody>
        </table>
    @endif

    <h2>Per lecturer, by status</h2>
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

    <h2>Rejections</h2>
    <p class="note" style="margin-bottom: 4px;">{{ $b['rejection_count'] }} {{ $b['rejection_count'] === 1 ? 'rejection' : 'rejections' }} recorded.</p>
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

@elseif ($report->role === 'dean')
    <h2>Claims at each stage</h2>
    <table class="figures">
        @foreach ($b['stages'] as $label => $count)
            <tr><td class="label">{{ $label }}</td><td class="value">{{ $count }}</td></tr>
        @endforeach
    </table>

    <h2>Average days per stage</h2>
    <table class="figures">
        @foreach ($b['stage_days'] as $label => $value)
            <tr><td class="label">{{ $label }}</td><td class="value">{{ $days($value) }}</td></tr>
        @endforeach
    </table>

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

    <h2>Hours by duty type</h2>
    <table class="figures">
        @foreach (['teaching' => 'Teaching', 'marking' => 'Marking', 'invigilation' => 'Invigilation', 'odel' => 'ODeL', 'other' => 'Other'] as $key => $label)
            <tr><td class="label">{{ $label }}</td><td class="value">{{ $hours($b['hours_by_type'][$key]) }} hrs</td></tr>
        @endforeach
    </table>

    @if ($b['paid_by_month']->isNotEmpty())
        <h2>Paid by month paid</h2>
        <table>
            <thead><tr><th>Month</th><th class="num">Claims</th><th class="num">Amount</th></tr></thead>
            <tbody>
            @foreach ($b['paid_by_month'] as $row)
                <tr><td>{{ $row['month'] }}</td><td class="num">{{ $row['count'] }}</td><td class="num">{{ $money($row['amount']) }}</td></tr>
            @endforeach
            </tbody>
        </table>
    @endif

    <h2>Per department</h2>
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

@elseif ($report->role === 'finance')
    <h2>Payment backlog (approved by the Dean, unpaid)</h2>
    <table class="figures">
        <tr><td class="label">Claims awaiting payment</td><td class="value">{{ $b['backlog_count'] }}</td></tr>
        <tr><td class="label">Total awaiting payment</td><td class="value">{{ $money($b['backlog_amount']) }}</td></tr>
    </table>
    <table>
        <thead><tr><th>Age since Dean approval</th><th class="num">Claims</th><th class="num">Amount</th></tr></thead>
        <tbody>
        @foreach ($b['buckets'] as $label => $bucket)
            <tr><td>{{ $label }}</td><td class="num">{{ $bucket['count'] }}</td><td class="num">{{ $money($bucket['amount']) }}</td></tr>
        @endforeach
        </tbody>
    </table>

    <h2>Backlog list, oldest first</h2>
    @if ($b['backlog']->isEmpty())
        <p class="note">Nothing is waiting for payment.</p>
    @else
        <table>
            <thead><tr><th>Reference</th><th>Lecturer</th><th>Department</th><th class="num">Amount</th><th class="num">Days</th></tr></thead>
            <tbody>
            @foreach ($b['backlog'] as $row)
                <tr><td>{{ $row['reference'] }}</td><td>{{ $row['lecturer'] }}</td><td>{{ $row['department'] }}</td><td class="num">{{ $money($row['amount']) }}</td><td class="num">{{ $row['days'] }}</td></tr>
            @endforeach
            </tbody>
        </table>
    @endif

    <h2>Paid in the period</h2>
    <table class="figures">
        <tr><td class="label">Claims paid</td><td class="value">{{ $b['paid_count'] }}</td></tr>
        <tr><td class="label">Total paid</td><td class="value">{{ $money($b['paid_amount']) }}</td></tr>
    </table>

    @if ($b['paid_by_month']->isNotEmpty())
        <h2>Paid by month paid</h2>
        <table>
            <thead><tr><th>Month</th><th class="num">Claims</th><th class="num">Amount</th></tr></thead>
            <tbody>
            @foreach ($b['paid_by_month'] as $row)
                <tr><td>{{ $row['month'] }}</td><td class="num">{{ $row['count'] }}</td><td class="num">{{ $money($row['amount']) }}</td></tr>
            @endforeach
            </tbody>
        </table>

        <h2>Paid by department</h2>
        <table>
            <thead><tr><th>Department</th><th class="num">Claims</th><th class="num">Amount</th></tr></thead>
            <tbody>
            @foreach ($b['paid_by_department'] as $row)
                <tr><td>{{ $row['department'] }}</td><td class="num">{{ $row['count'] }}</td><td class="num">{{ $money($row['amount']) }}</td></tr>
            @endforeach
            </tbody>
        </table>
    @endif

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
@endif
</div>
