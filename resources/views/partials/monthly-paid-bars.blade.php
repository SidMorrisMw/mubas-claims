{{-- Amount paid per month as a Tailwind bar list. Expects $months (label, amount) and $max; $scope is optional wording such as "from your department ". --}}
@if ($max <= 0)
    <p class="text-sm text-gray-600 mt-2">Nothing has been paid {{ $scope ?? '' }}in the last 6 months.</p>
@else
    <ul class="mt-2 space-y-2">
        @foreach ($months as $month)
            <li class="flex items-center gap-3 text-sm">
                <span class="w-20 shrink-0 whitespace-nowrap text-gray-600">{{ $month['label'] }}</span>
                <span class="flex-1 min-w-0 h-3 bg-[#eef1f8] rounded">
                    <span class="block h-3 bg-[#1c1669] rounded" style="width: {{ round($month['amount'] / $max * 100) }}%"></span>
                </span>
                <span class="shrink-0 text-right text-gray-900 font-medium">{{ number_format($month['amount'], 0) }}</span>
            </li>
        @endforeach
    </ul>
@endif
