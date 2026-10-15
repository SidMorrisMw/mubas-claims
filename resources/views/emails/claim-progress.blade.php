@extends('emails.layout')

@section('title', 'Claim progress')
@section('actionUrl', route('lecturer.claims.show', $claim))
@section('actionText', 'Track this claim')

@section('content')
    <p style="margin: 0;">{{ $headline }}.</p>

    <table cellpadding="0" cellspacing="0" style="margin: 16px 0 0;">
        <tr><td style="color: #6b7280; padding-right: 12px;">Reference</td><td style="font-weight: 600;">{{ $claim->reference }}</td></tr>
        <tr><td style="color: #6b7280; padding-right: 12px;">Period</td><td>{{ $claim->period_label ?? $claim->period_start->format('d M Y').' - '.$claim->period_end->format('d M Y') }}</td></tr>
        @if ($approvalReference)
            <tr><td style="color: #6b7280; padding-right: 12px;">Approval ref</td><td style="font-weight: 600;">{{ $approvalReference }}</td></tr>
        @endif
    </table>
@endsection
