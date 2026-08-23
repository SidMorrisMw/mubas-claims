<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #374151; font-size: 14px; line-height: 1.6;">
    <p>A claim has been approved by the Dean and is ready for payment.</p>

    <table cellpadding="0" cellspacing="0" style="margin: 16px 0;">
        <tr><td style="color: #6b7280; padding-right: 12px;">Reference</td><td style="font-weight: 600;">{{ $claim->reference }}</td></tr>
        <tr><td style="color: #6b7280; padding-right: 12px;">Lecturer</td><td>{{ $claim->lecturer->name }}</td></tr>
        <tr><td style="color: #6b7280; padding-right: 12px;">Period</td><td>{{ $claim->period_label ?? $claim->period_start->format('d M Y').' - '.$claim->period_end->format('d M Y') }}</td></tr>
        <tr><td style="color: #6b7280; padding-right: 12px;">Total</td><td style="font-weight: 600;">MWK {{ number_format((float) $claim->total_amount, 2) }}</td></tr>
    </table>

    <p>
        <a href="{{ route('finance.approvals') }}" style="color: #1c1669;">Process this claim</a>
    </p>
</body>
</html>
