MUBAS Claims

Hello {{ $lecturer->name }},

@if ($lecturer->isLecturer())
{{ $lecturer->onboardedBy?->name ?? 'Your Head of Department' }} has given you access to MUBAS Payment Claims, where you submit and track part-time teaching payment claims. Set a password to finish setting up your account.
@else
{{ $lecturer->onboardedBy?->name ?? 'The administrator' }} has given you access to MUBAS Payment Claims as {{ $lecturer->role->label() }}. Set a password to finish setting up your account.
@endif

Set up your account:
{{ $acceptUrl }}

This link expires in 7 days. If it has expired, contact {{ $lecturer->isLecturer() ? 'your Head of Department' : 'the administrator' }} for a new one.
