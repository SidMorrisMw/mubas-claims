{{-- Average days per stage, as one chart (the days are the whole story, so no table). Expects $b with stage_days and stage_days_claims. --}}
<div class="keep">
    <h2>Average days per stage</h2>
    <p class="note">Counts completed stages only: a claim is included in a stage once that stage has finished, so claims still waiting are not in these averages.</p>
    <x-report-bars
        caption="Average days per completed stage"
        :empty-when-zero="false"
        :rows="collect($b['stage_days'])->map(fn ($value, $label) => [
            'label' => $label,
            'value' => $value,
            'text' => $value === null
                ? '- (no completed claims)'
                : rtrim(rtrim(number_format((float) $value, 2), '0'), '.').' days, based on '.$b['stage_days_claims'][$label].' '.($b['stage_days_claims'][$label] === 1 ? 'claim' : 'claims'),
        ])->values()->all()" />
</div>
