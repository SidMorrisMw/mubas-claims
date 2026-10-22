{{-- A whole-semester claim, month by month: sessions and duties with a subtotal
     per month, and the claim's own grand total underneath. Works with either
     ClaimSummaryData or ClaimReviewData ($data->months, totalHours, totalAmount). --}}
@php
    $fmt = fn ($h) => rtrim(rtrim(number_format((float) $h, 2), '0'), '.') ?: '0';
@endphp

<div class="bg-white rounded-xl border border-gray-100 overflow-hidden" data-semester-months>
    <div class="px-5 sm:px-6 py-4 border-b border-gray-100">
        <h3 class="text-sm font-semibold text-gray-900">Claim by month</h3>
        <p class="text-sm text-gray-500 mt-0.5">One claim for the whole semester, shown month by month.</p>
    </div>

    @forelse ($data->months as $month)
        <div class="border-b border-gray-100" data-month="{{ $month['key'] }}">
            <div class="flex items-center justify-between gap-3 px-5 sm:px-6 py-3 bg-[#f7f9fd]">
                <p class="text-sm font-semibold text-gray-900">{{ $month['label'] }}</p>
                <p class="text-sm font-semibold text-gray-900 whitespace-nowrap">{{ $fmt($month['hours']) }} hrs &middot; MWK {{ number_format($month['amount'], 2) }}</p>
            </div>

            <div class="divide-y divide-gray-100">
                @foreach ($month['sessions']->groupBy(fn ($s) => ($s->module_code ?? '').'|'.($s->module_name ?? '')) as $group)
                    <div class="flex items-center justify-between gap-3 px-5 sm:px-6 py-2.5">
                        <div class="min-w-0">
                            <p class="text-sm text-gray-900 break-words">{{ $group->first()->module_name ?? $group->first()->module_code ?? 'Not set' }}</p>
                            <p class="text-xs text-gray-500 mt-0.5">{{ $group->count() }} session{{ $group->count() === 1 ? '' : 's' }}</p>
                        </div>
                        <p class="text-sm text-gray-700 shrink-0 whitespace-nowrap">{{ $fmt($group->sum('hours')) }} hrs</p>
                    </div>
                @endforeach

                @foreach ($month['duties'] as $duty)
                    <div class="flex items-start justify-between gap-3 px-5 sm:px-6 py-2.5">
                        <div class="min-w-0">
                            <p class="text-sm text-gray-900">{{ $duty->invigilation_type ? $duty->invigilation_type->dutyLabel() : $duty->activity_type->label() }}</p>
                            @if ($duty->description)
                                <p class="text-xs text-gray-500 mt-0.5 break-words">{{ $duty->description }}</p>
                            @endif
                            @if ($duty->session_date)
                                <p class="text-xs text-gray-500 mt-0.5">{{ $duty->session_date->format('d M Y') }}</p>
                            @endif
                        </div>
                        <p class="text-sm text-gray-700 shrink-0 whitespace-nowrap">{{ $fmt($duty->hours) }} hrs</p>
                    </div>
                @endforeach

                @foreach ($month['odelSessions'] as $odel)
                    <div class="flex items-start justify-between gap-3 px-5 sm:px-6 py-2.5">
                        <div class="min-w-0">
                            <p class="text-sm text-gray-900 break-words">ODeL &middot; {{ $odel->module_name ?? $odel->module_code ?? 'Module not set' }}</p>
                            @if ($odel->session_date)
                                <p class="text-xs text-gray-500 mt-0.5">{{ $odel->session_date->format('d M Y') }}</p>
                            @endif
                        </div>
                        <p class="text-sm text-gray-700 shrink-0 whitespace-nowrap">{{ $fmt($odel->hours) }} hrs</p>
                    </div>
                @endforeach

                @if ($month['markingDuties']->isNotEmpty())
                    <div class="flex items-start justify-between gap-3 px-5 sm:px-6 py-2.5">
                        <div class="min-w-0">
                            <p class="text-sm text-gray-900">Marking</p>
                            <p class="text-xs text-gray-500 mt-0.5">{{ $month['marking_scripts'] }} {{ $month['marking_scripts'] === 1 ? 'script' : 'scripts' }}</p>
                        </div>
                        <p class="text-sm text-gray-700 shrink-0 whitespace-nowrap">{{ $fmt($month['marking_hours']) }} hrs</p>
                    </div>
                @endif
            </div>
        </div>
    @empty
        <p class="px-5 sm:px-6 py-4 text-sm text-gray-500">Nothing has been claimed yet.</p>
    @endforelse

    <div class="flex items-center justify-between gap-3 px-5 sm:px-6 py-3.5" data-semester-grand-total>
        <p class="text-sm font-bold text-gray-900">Grand total</p>
        <p class="text-sm font-bold text-gray-900 whitespace-nowrap">{{ $fmt($data->totalHours) }} hrs &middot; MWK {{ number_format((float) $data->totalAmount, 2) }}</p>
    </div>
</div>
