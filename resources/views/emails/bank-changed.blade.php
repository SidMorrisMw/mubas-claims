@extends('emails.layout')

@section('title', 'Your bank details were changed')

@section('content')
    <p style="margin: 0 0 16px;">Hello {{ $user->name }},</p>
    <p style="margin: 0 0 16px;">
        The bank details on your MUBAS Payment Claims account were changed on {{ $changedAt }} (Blantyre time).
    </p>
    <p style="margin: 0;">
        If this was not you, contact the administrator straight away.
    </p>
@endsection
