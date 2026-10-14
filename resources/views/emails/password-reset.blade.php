@extends('emails.layout')

@section('title', 'Reset your MUBAS Claims password')
@section('actionUrl', $resetUrl)
@section('actionText', 'Reset password')

@section('content')
    <p style="margin: 0 0 16px;">Hello {{ $name }},</p>
    <p style="margin: 0;">
        We received a request to reset the password for your MUBAS Claims account.
    </p>
@endsection

@section('footnote')
    <p style="font-size: 13px; color: #6b7280;">
        This link expires in {{ $expireMinutes }} minutes. If you did not ask for a reset, you can ignore this email and your password will stay the same.
    </p>
@endsection
