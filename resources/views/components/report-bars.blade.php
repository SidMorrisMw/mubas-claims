{{--
    Bars for the Reports page and PDF, drawn with plain tables and inline sizes
    only (no JS, no flex, no grid), so dompdf renders them like the browser.
    Every bar starts at zero and is sized against the largest value shown.
    rows: list of ['label' => string, 'value' => float|null, 'text' => string, 'warn' => bool (optional)]
    orientation: 'bars' (horizontal, default) or 'columns' (vertical, for time series).
    A null value draws no bar and shows its text. By default a chart whose values are all
    zero is the empty state; pass :empty-when-zero="false" where zero is a real answer.
--}}
@props(['rows' => [], 'orientation' => 'bars', 'caption' => null, 'height' => 120, 'emptyWhenZero' => true, 'emptyText' => 'No data yet'])
@php
    $rows = collect($rows)->values();
    $max = (float) $rows->max(fn ($r) => $r['value'] === null ? 0 : (float) $r['value']);
    $hasData = $rows->contains(fn ($r) => $r['value'] !== null) && (! $emptyWhenZero || $max > 0);
    $share = fn ($value) => $value === null || $max <= 0 ? 0.0 : round(max(0, (float) $value) / $max * 100, 2);
@endphp
<div class="rb-wrap">
@if ($caption)
    <p class="rb-caption">{{ $caption }}</p>
@endif
@if (! $hasData)
    <p class="note rb-empty">{{ $emptyText }}</p>
@elseif ($orientation === 'columns')
    <table class="rb rb-columns" style="width: {{ min(100, max(30, $rows->count() * 14)) }}%;">
        <tbody>
            <tr>
                @foreach ($rows as $row)
                    <td class="rb-cval">{{ $row['text'] }}</td>
                @endforeach
            </tr>
            <tr>
                @foreach ($rows as $row)
                    <td class="rb-ccell" style="height: {{ $height }}px;"><div class="rb-bar{{ ! empty($row['warn']) ? ' warn' : '' }}" data-share="{{ $share($row['value']) }}" style="height: {{ round($share($row['value']) / 100 * $height, 2) }}px;"></div></td>
                @endforeach
            </tr>
            <tr>
                @foreach ($rows as $row)
                    <td class="rb-clabel">{{ $row['label'] }}</td>
                @endforeach
            </tr>
        </tbody>
    </table>
@else
    <table class="rb rb-bars">
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td class="rb-label">{{ $row['label'] }}</td>
                    <td class="rb-track"><div class="rb-bar{{ ! empty($row['warn']) ? ' warn' : '' }}" data-share="{{ $share($row['value']) }}" style="width: {{ $share($row['value']) }}%;"></div></td>
                    <td class="rb-val">{{ $row['text'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
</div>
