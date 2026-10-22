@extends('emails.layout')

@section('title', 'Your claim is still waiting')
@section('actionUrl', route('lecturer.claims.show', $claim))
@section('actionText', 'Track this claim')

@section('content')
    <p style="margin: 0;">Your claim {{ $claim->reference }} has been waiting at the {{ $stage->label() }} stage for {{ $days }} {{ $days === 1 ? 'day' : 'days' }}.</p>
@endsection
