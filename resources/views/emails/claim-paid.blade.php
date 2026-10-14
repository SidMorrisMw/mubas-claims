@extends('emails.layout')

@section('title', 'Claim paid')
@section('actionUrl', route('lecturer.claims.show', $claim))
@section('actionText', 'View this claim')

@section('content')
    <p style="margin: 0;">Your claim has been paid.</p>

    <table cellpadding="0" cellspacing="0" style="margin: 16px 0 0;">
        <tr><td style="color: #6b7280; padding-right: 12px;">Reference</td><td style="font-weight: 600;">{{ $claim->reference }}</td></tr>
        <tr><td style="color: #6b7280; padding-right: 12px;">Period</td><td>{{ $claim->period_label ?? $claim->period_start->format('d M Y').' - '.$claim->period_end->format('d M Y') }}</td></tr>
        <tr><td style="color: #6b7280; padding-right: 12px;">Total</td><td style="font-weight: 600;">MWK {{ number_format((float) $claim->total_amount, 2) }}</td></tr>
        <tr><td style="color: #6b7280; padding-right: 12px;">Paid</td><td>{{ $claim->paid_at?->format('d M Y') }}</td></tr>
        @if ($paymentReference)
            <tr><td style="color: #6b7280; padding-right: 12px;">Payment ref</td><td style="font-weight: 600;">{{ $paymentReference }}</td></tr>
        @endif
    </table>
@endsection
