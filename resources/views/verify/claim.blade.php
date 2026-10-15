<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>{{ $reference ? 'Claim Verification' : 'Claim not verified' }}</title>
<style>
    :root {
        --ink: #111827;
        --muted: #4b5563;
        --line: #e5e7eb;
        --brand: #1c1669;
        --page: #eef2fb;
    }

    * { box-sizing: border-box; }

    body {
        margin: 0;
        background: var(--page);
        color: var(--ink);
        font-family: system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
        line-height: 1.5;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    header.band {
        background: var(--brand);
        color: #fff;
        padding: 14px 16px;
    }

    header.band .inner {
        max-width: 40rem;
        margin: 0 auto;
        display: flex;
        align-items: center;
        gap: 12px;
    }

    header.band img { width: 44px; height: 44px; flex: none; background: #fff; border-radius: 50%; padding: 2px; }
    header.band .name { font-size: 0.95rem; font-weight: 700; line-height: 1.25; }

    main { max-width: 40rem; margin: 0 auto; padding: 20px 16px 32px; }

    h1 { font-size: 1.35rem; margin: 0 0 14px; }

    .card {
        background: #fff;
        border: 1px solid var(--line);
        border-radius: 14px;
        padding: 18px;
        margin-bottom: 14px;
    }

    .result { display: flex; gap: 14px; align-items: flex-start; }
    .result .icon { flex: none; width: 44px; height: 44px; border-radius: 50%; display: flex; align-items: center; justify-content: center; }
    .result.ok { border-color: #86efac; background: #f0fdf4; }
    .result.ok .icon { background: #16a34a; }
    .result.warn { border-color: #fcd34d; background: #fffbeb; }
    .result.warn .icon { background: #d97706; }
    .result h2 { margin: 0; font-size: 1.1rem; }
    .result p { margin: 2px 0 0; color: var(--muted); font-size: 0.92rem; }

    .badge {
        display: inline-block;
        font-size: 1.15rem;
        font-weight: 800;
        padding: 8px 16px;
        border-radius: 999px;
        margin-top: 4px;
    }
    .tone-blue { background: #dbeafe; color: #1e3a8a; }
    .tone-indigo { background: #e0e7ff; color: #312e81; }
    .tone-teal { background: #ccfbf1; color: #115e59; }
    .tone-green { background: #dcfce7; color: #14532d; }
    .tone-amber { background: #fef3c7; color: #78350f; }
    .tone-grey { background: #f3f4f6; color: #374151; }

    dl { margin: 14px 0 0; display: grid; grid-template-columns: 1fr; gap: 12px; }
    dt { font-size: 0.78rem; color: var(--muted); text-transform: uppercase; letter-spacing: 0.04em; }
    dd { margin: 2px 0 0; font-size: 1.02rem; font-weight: 600; overflow-wrap: anywhere; }

    ol.tracker { list-style: none; margin: 14px 0 0; padding: 0; display: flex; }
    ol.tracker li { flex: 1; text-align: center; position: relative; font-size: 0.78rem; color: var(--muted); }
    ol.tracker li::before {
        content: '';
        position: absolute; top: 11px; left: -50%; width: 100%; height: 3px; background: var(--line); z-index: 0;
    }
    ol.tracker li:first-child::before { display: none; }
    ol.tracker li.done::before { background: #16a34a; }
    ol.tracker .dot {
        position: relative; z-index: 1;
        width: 24px; height: 24px; border-radius: 50%;
        margin: 0 auto 6px;
        border: 3px solid var(--line); background: #fff;
        display: flex; align-items: center; justify-content: center;
    }
    ol.tracker li.done .dot { background: #16a34a; border-color: #16a34a; }
    ol.tracker li.done { color: var(--ink); font-weight: 600; }

    .meta { font-size: 0.85rem; color: var(--muted); }
    footer.note { font-size: 0.82rem; color: var(--muted); text-align: center; padding: 4px 8px; }

    @media (min-width: 560px) {
        header.band { padding: 18px 24px; }
        header.band .name { font-size: 1.05rem; }
        main { padding: 28px 24px 32px; }
        dl { grid-template-columns: 1fr 1fr; }
        .card { padding: 22px; }
    }

    @media print {
        body { background: #fff; }
        .card { break-inside: avoid; }
    }
</style>
</head>
<body>
<header class="band">
    <div class="inner">
        @if ($crest)
            <img src="{{ $crest }}" alt="MUBAS crest" width="44" height="44">
        @endif
        <span class="name">Malawi University of Business and Applied Sciences</span>
    </div>
</header>

<main>
    <h1>{{ $reference ? 'Claim Verification' : 'Claim not verified' }}</h1>

    @if ($reference)
        <section class="card result ok" aria-live="polite">
            <span class="icon" aria-hidden="true">
                <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7"/></svg>
            </span>
            <div>
                <h2>This claim is genuine and recorded</h2>
                <p>It exists in the MUBAS Payment Claims system.</p>
            </div>
        </section>

        <section class="card">
            <span class="badge tone-{{ $badge['tone'] }}">{{ $badge['label'] }}</span>

            <dl>
                <div>
                    <dt>Reference</dt>
                    <dd>{{ $reference }}</dd>
                </div>
                <div>
                    <dt>Period</dt>
                    <dd>{{ $period }}</dd>
                </div>
                <div>
                    <dt>Status</dt>
                    <dd>{{ $status }}</dd>
                </div>
                @if ($paidDate)
                    <div>
                        <dt>Paid on</dt>
                        <dd>{{ $paidDate }}</dd>
                    </div>
                @endif
            </dl>
        </section>

        <section class="card" aria-label="Progress">
            <ol class="tracker">
                @foreach ($stages as $stage)
                    <li class="{{ $stage['reached'] ? 'done' : '' }}">
                        <span class="dot" aria-hidden="true">
                            @if ($stage['reached'])
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7"/></svg>
                            @endif
                        </span>
                        {{ $stage['label'] }}
                        @if ($stage['reached'])<span style="position:absolute;left:-9999px">reached</span>@endif
                    </li>
                @endforeach
            </ol>
        </section>

        <p class="meta" style="text-align:center;margin:0 0 10px">Checked {{ $checkedAt }} (Blantyre time)</p>
    @else
        <section class="card result warn">
            <span class="icon" aria-hidden="true">
                <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M12 7v6"/><circle cx="12" cy="17" r="0.6"/></svg>
            </span>
            <div>
                <h2>This claim could not be verified</h2>
                <p>The link is not valid. Check that you scanned the code printed on the claim form.</p>
            </div>
        </section>
    @endif

    <footer class="note">This page confirms the existence and status of the claim only. It contains no personal or payment details.</footer>
</main>
</body>
</html>
