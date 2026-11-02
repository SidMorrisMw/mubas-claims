<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>{{ $report->title }}</title>
<style>
    @page { margin: 14mm 12mm; }
    body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 11px; color: #1f2937; margin: 0; }
    .masthead { border-bottom: 2px solid #1c1669; padding-bottom: 6px; margin-bottom: 8px; }
    .masthead .org { font-size: 11px; font-weight: bold; letter-spacing: 1px; color: #1c1669; }
    .masthead h1 { font-size: 17px; margin: 2px 0 4px; }
    .masthead p { margin: 1px 0; color: #374151; }
    .masthead-row { border-collapse: collapse; }
    .masthead-row td { padding: 0; vertical-align: middle; }
    .masthead-crest { width: 64px; }
</style>
</head>
<body>
    @php
        $crestPath = public_path('images/MUBAS new logo-pdf.png');
        $crest = file_exists($crestPath) ? 'data:image/png;base64,'.base64_encode(file_get_contents($crestPath)) : null;
    @endphp
    <div class="masthead">
        <table class="masthead-row"><tr>
            @if ($crest)
                <td class="masthead-crest"><img src="{{ $crest }}" alt="MUBAS crest" width="56" height="56"></td>
            @endif
            <td>
                <div class="org">MUBAS</div>
                <h1>{{ $report->title }}</h1>
            </td>
        </tr></table>
        <p>{{ $report->scope }}</p>
        <p>
            @foreach ($report->filterSummary as $label => $value){{ $label }}: {{ $value }}@if (! $loop->last) | @endif @endforeach
        </p>
        <p>{{ $report->filterSentence }}</p>
        <p>Generated {{ $report->generatedAt->format('j F Y, H:i') }}</p>
    </div>

    @include('reports.partials.content', ['report' => $report])
</body>
</html>
