<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
@include('documents.partials.claim-form-styles')

    /* Each month starts a new page; nothing breaks after the last one, so no
       trailing page can be left holding only the running header. */
    .month-section {
        page-break-before: always;
    }

    table.month-totals th {
        background: #eee;
        text-align: left;
    }

    table.month-totals td.num,
    table.month-totals th.num {
        text-align: right;
    }

    table.month-totals tr.grand td {
        font-weight: bold;
    }
</style>
</head>
<body class="density-{{ $data->density }}">

    {{-- Summary page: totals per month, the grand total and the one QR code. --}}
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
        <div class="section-heading">Whole semester claim: summary</div>
    </div>
    <p class="system-note">System-generated document, no physical signature required. Claim reference: {{ $data->claim->reference }}.</p>

    @if ($data->stampText)
        <div class="stamp-banner {{ $data->stampText === 'REJECTED' ? 'rejected' : '' }}">{{ $data->stampText }}</div>
    @endif

    @php $hoursText = fn ($h) => rtrim(rtrim(number_format((float) $h, 2), '0'), '.') ?: '0'; @endphp

    <div class="field-line"><span class="field-label">Name of Demonstrator/Lecturer:</span> {{ $data->claim->lecturer->name }}</div>
    <div class="field-line"><span class="field-label">Department:</span> {{ $data->departmentName ?? $data->claim->lecturer->department_code ?? '-' }}</div>
    <div class="field-line"><span class="field-label">Semester:</span> {{ $data->claim->period_label }} ({{ $data->claim->period_start->format('d/m/Y') }} to {{ $data->claim->period_end->format('d/m/Y') }})</div>
    <div class="field-line"><span class="field-label">Rate per hour:</span> K {{ number_format((float) $data->summary->ratePerHour, 2) }}</div>

    <table class="grid month-totals">
        <tr>
            <th>Month</th>
            <th class="num">No. of Hours</th>
            <th class="num">Amount (K)</th>
        </tr>
        @foreach ($data->sections as $section)
            <tr>
                <td>{{ $section->sectionLabel }}</td>
                <td class="num">{{ $hoursText($section->summary->totalHours) }}</td>
                <td class="num">{{ number_format((float) $section->summary->totalAmount, 2) }}</td>
            </tr>
        @endforeach
        <tr class="grand">
            <td>Grand total</td>
            <td class="num">{{ $hoursText($data->summary->totalHours) }}</td>
            <td class="num">{{ number_format((float) $data->summary->totalAmount, 2) }}</td>
        </tr>
    </table>

    <p class="note">Each month follows as a standard Form R.2704 section.</p>

    @foreach ($data->sections as $section)
        <div class="month-section">
            @include('documents.partials.claim-form-body', ['data' => $section])
        </div>
    @endforeach

</body>
</html>
