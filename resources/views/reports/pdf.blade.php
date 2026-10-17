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
</style>
</head>
<body>
    <div class="masthead">
        <div class="org">MUBAS</div>
        <h1>{{ $report->title }}</h1>
        <p>{{ $report->scope }}</p>
        <p>
            @foreach ($report->filterSummary as $label => $value){{ $label }}: {{ $value }}@if (! $loop->last) | @endif @endforeach
        </p>
        <p>Generated {{ $report->generatedAt->format('j F Y, H:i') }}</p>
    </div>

    @include('reports.partials.content', ['report' => $report])
</body>
</html>
