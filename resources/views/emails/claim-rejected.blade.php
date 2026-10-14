@php
    $actorPhrase = match ($decision->stage->value) {
        'hod' => 'your Head of Department',
        'dean' => 'the Dean',
        'finance' => 'Finance',
        default => $decision->stage->label(),
    };
@endphp
@extends('emails.layout')

@section('title', 'Claim returned for changes')
@section('actionUrl', route('lecturer.dashboard'))
@section('actionText', 'Go to your dashboard')

@section('content')
    <p style="margin: 0;">Your claim has been returned by {{ $actorPhrase }}. It needs some changes before it can be resubmitted.</p>

    <table cellpadding="0" cellspacing="0" style="margin: 16px 0 0;">
        <tr><td style="color: #6b7280; padding-right: 12px;">Reference</td><td style="font-weight: 600;">{{ $claim->reference }}</td></tr>
        <tr><td style="color: #6b7280; padding-right: 12px;">Period</td><td>{{ $claim->period_label ?? $claim->period_start->format('d M Y').' - '.$claim->period_end->format('d M Y') }}</td></tr>
    </table>

    @if ($decision->comment)
        <p style="color: #6b7280; margin: 20px 0 6px;">Reason given:</p>
        <p style="border-left: 3px solid #eef2fb; padding-left: 12px; margin: 0;">{{ $decision->comment }}</p>
    @endif
@endsection
