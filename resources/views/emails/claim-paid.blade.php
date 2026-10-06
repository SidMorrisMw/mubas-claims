<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #374151; font-size: 14px; line-height: 1.6;">
    <p>Your claim has been paid.</p>

    <table cellpadding="0" cellspacing="0" style="margin: 16px 0;">
        <tr><td style="color: #6b7280; padding-right: 12px;">Reference</td><td style="font-weight: 600;">{{ $claim->reference }}</td></tr>
        <tr><td style="color: #6b7280; padding-right: 12px;">Period</td><td>{{ $claim->period_label ?? $claim->period_start->format('d M Y').' - '.$claim->period_end->format('d M Y') }}</td></tr>
        <tr><td style="color: #6b7280; padding-right: 12px;">Total</td><td style="font-weight: 600;">MWK {{ number_format((float) $claim->total_amount, 2) }}</td></tr>
        <tr><td style="color: #6b7280; padding-right: 12px;">Paid</td><td>{{ $claim->paid_at?->format('d M Y') }}</td></tr>
        @if ($paymentReference)
            <tr><td style="color: #6b7280; padding-right: 12px;">Payment ref</td><td style="font-weight: 600;">{{ $paymentReference }}</td></tr>
        @endif
    </table>

    <p>
        <a href="{{ route('lecturer.claims.show', $claim) }}" style="color: #1c1669;">View this claim</a>
    </p>
</body>
</html>
