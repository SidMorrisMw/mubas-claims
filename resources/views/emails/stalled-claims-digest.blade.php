@extends('emails.layout')

@section('title', 'Claims waiting for your review')
@section('actionUrl', $actionUrl)
@section('actionText', 'Open the queue')

@section('content')
    <p style="margin: 0;">These claims have been waiting for your review at the {{ $stage->label() }} stage.</p>

    <table cellpadding="0" cellspacing="0" style="margin: 16px 0 0;">
        <tr>
            <td style="color: #6b7280; padding-right: 16px;">Reference</td>
            <td style="color: #6b7280; padding-right: 16px;">Lecturer</td>
            <td style="color: #6b7280;">Days waiting</td>
        </tr>
        @foreach ($items as $item)
            <tr>
                <td style="font-weight: 600; padding-right: 16px;">{{ $item['claim']->reference }}</td>
                <td style="padding-right: 16px;">{{ $item['claim']->lecturer->name }}</td>
                <td>{{ $item['days'] }}</td>
            </tr>
        @endforeach
    </table>
@endsection
