{{-- Paid by month: a column chart with the table under it, kept together. Expects $rows (month, count, amount) and $money. Never disappears when empty. --}}
<div class="{{ $rows->count() <= 12 ? 'keep' : '' }}">
    <h2>{{ $claimedMonth ? 'When these claims were paid' : 'Paid by month' }}</h2>
    @if ($claimedMonth)
        <p class="note" style="margin-bottom: 4px;">Claims claimed for the chosen month, grouped by the month they were paid. This can be a later month.</p>
    @endif
    <x-report-bars
        orientation="columns"
        caption="Amount paid per month, in MWK"
        :rows="$rows->map(fn ($row) => ['label' => $row['month'], 'value' => $row['amount'], 'text' => number_format((float) $row['amount'])])->all()" />
    @if ($rows->isEmpty())
        <p class="note">Nothing has been paid in this selection.</p>
    @else
        <table>
            <thead><tr><th>Month</th><th class="num">Claims</th><th class="num">Amount</th></tr></thead>
            <tbody>
            @foreach ($rows as $row)
                <tr><td>{{ $row['month'] }}</td><td class="num">{{ $row['count'] }}</td><td class="num">{{ $money($row['amount']) }}</td></tr>
            @endforeach
            </tbody>
        </table>
    @endif
</div>
