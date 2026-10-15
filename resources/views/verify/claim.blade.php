<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>{{ $reference ? 'Claim verification' : 'Claim not verified' }}</title>
<style>
    body { margin: 0; background: #eef2fb; color: #1f2937; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif; line-height: 1.5; }
    main { max-width: 28rem; margin: 0 auto; padding: 1.5rem 1rem; }
    .card { background: #fff; border: 1px solid #e5e7eb; border-radius: 0.75rem; padding: 1.25rem; }
    .uni { font-size: 0.8rem; font-weight: 700; letter-spacing: 0.04em; text-transform: uppercase; color: #1c1669; margin: 0 0 1rem; }
    h1 { font-size: 1.15rem; margin: 0 0 1rem; }
    dl { margin: 0; }
    dt { font-size: 0.75rem; color: #6b7280; margin-top: 0.85rem; }
    dd { margin: 0.1rem 0 0; font-size: 1rem; font-weight: 600; word-break: break-word; }
    .muted { color: #6b7280; font-size: 0.9rem; margin: 0; }
</style>
</head>
<body>
<main>
    <div class="card">
        <p class="uni">Malawi University of Business and Applied Sciences</p>

        @if ($reference)
            <h1>Claim verification</h1>
            <dl>
                <dt>Claim reference</dt>
                <dd>{{ $reference }}</dd>
                <dt>Period</dt>
                <dd>{{ $period }}</dd>
                <dt>Status</dt>
                <dd>{{ $status }}</dd>
                @if ($paidDate)
                    <dt>Paid on</dt>
                    <dd>{{ $paidDate }}</dd>
                @endif
            </dl>
        @else
            <h1>This claim could not be verified</h1>
            <p class="muted">The link is not valid. Check that you scanned the code printed on the claim form.</p>
        @endif
    </div>
</main>
</body>
</html>
