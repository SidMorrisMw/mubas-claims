@php
    $rejectorPhrase = match ($rejection->stage->value) {
        'dean' => 'the Dean',
        'finance' => 'Finance',
        default => $rejection->stage->label(),
    };
@endphp
@extends('emails.layout')

@section('title', 'Claim rejected after your approval')

@section('content')
    <p style="margin: 0;">A claim you approved has been rejected by {{ $rejectorPhrase }} and returned to the lecturer for changes.</p>

    <table cellpadding="0" cellspacing="0" style="margin: 16px 0 0;">
        <tr><td style="color: #6b7280; padding-right: 12px;">Reference</td><td style="font-weight: 600;">{{ $claim->reference }}</td></tr>
        <tr><td style="color: #6b7280; padding-right: 12px;">Lecturer</td><td>{{ $claim->lecturer->name }}</td></tr>
    </table>

    @if ($rejection->comment)
        <p style="color: #6b7280; margin: 20px 0 6px;">Reason given:</p>
        <p style="border-left: 3px solid #eef2fb; padding-left: 12px; margin: 0;">{{ $rejection->comment }}</p>
    @endif

    <p style="margin: 20px 0 0;">You'll see this claim again once the lecturer has revised and resubmitted it.</p>
@endsection
