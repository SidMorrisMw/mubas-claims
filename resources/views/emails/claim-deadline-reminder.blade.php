@extends('emails.layout')

@section('title', $final ? 'Last reminder to submit your claim' : 'Your claim is not submitted yet')
@section('actionUrl', $startUrl)
@section('actionText', 'Start your claim')

@section('content')
    <p style="margin: 0 0 12px;">Hello {{ $lecturer->name }},</p>
    <p style="margin: 0;">Your {{ $monthLabel }} claim is not submitted yet. Submit it by {{ $deadline }} so your Head of Department can pass it on to the Registrar in time.@if ($final) This is the last reminder before that date.@endif</p>
@endsection
