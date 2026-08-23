<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #374151; font-size: 14px; line-height: 1.6;">
    <p>Hello {{ $lecturer->name }},</p>

    <p>
        {{ $lecturer->onboardedBy?->name ?? 'Your Head of Department' }} has given you access to MUBAS Payment
        Claims — the system used to submit and track part-time teaching payment claims.
    </p>

    <p>To finish setting up your account, set a password and your bank details:</p>

    <p>
        <a href="{{ $acceptUrl }}" style="display: inline-block; background: #1c1669; color: #ffffff; text-decoration: none; padding: 10px 20px; border-radius: 6px; font-weight: 600;">
            Set up your account
        </a>
    </p>

    <p style="color: #6b7280;">
        This link expires in 7 days. If it has expired by the time you click it, contact your Head of Department
        for a new one.
    </p>
</body>
</html>
