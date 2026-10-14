@extends('emails.layout')

@section('title', 'Set up your MUBAS Claims account')
@section('actionUrl', $acceptUrl)
@section('actionText', 'Set up your account')

@section('content')
    <p style="margin: 0 0 16px;">Hello {{ $lecturer->name }},</p>
    <p style="margin: 0;">
        {{ $lecturer->onboardedBy?->name ?? 'Your Head of Department' }} has given you access to MUBAS Payment
        Claims, where you submit and track part-time teaching payment claims. Set a password and your bank
        details to finish setting up your account.
    </p>
@endsection

@section('footnote')
    <p style="font-size: 13px; color: #6b7280;">
        This link expires in 7 days. If it has expired, contact your Head of Department for a new one.
    </p>
@endsection
