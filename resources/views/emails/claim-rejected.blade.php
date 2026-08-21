@php
    $actorPhrase = match ($decision->stage->value) {
        'hod' => 'your Head of Department',
        'dean' => 'the Dean',
        'finance' => 'Finance',
        default => $decision->stage->label(),
    };
@endphp
<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #374151; font-size: 14px; line-height: 1.6;">
    <p>Your claim has been returned by {{ $actorPhrase }}. It needs some changes before it can be resubmitted.</p>

    <table cellpadding="0" cellspacing="0" style="margin: 16px 0;">
        <tr><td style="color: #6b7280; padding-right: 12px;">Reference</td><td style="font-weight: 600;">{{ $claim->reference }}</td></tr>
        <tr><td style="color: #6b7280; padding-right: 12px;">Period</td><td>{{ $claim->period_label ?? $claim->period_start->format('d M Y').' - '.$claim->period_end->format('d M Y') }}</td></tr>
    </table>

    @if ($decision->comment)
        <p style="color: #6b7280;">Reason given:</p>
        <p style="border-left: 3px solid #eef2fb; padding-left: 12px;">{{ $decision->comment }}</p>
    @endif

    <p>
        <a href="{{ route('lecturer.dashboard') }}" style="color: #1c1669;">Go to your dashboard to revise and resubmit</a>
    </p>
</body>
</html>
