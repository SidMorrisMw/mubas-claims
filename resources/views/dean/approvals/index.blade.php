@php
    $hoursFmt = fn ($h) => rtrim(rtrim(number_format((float) $h, 1), '0'), '.') ?: '0';
@endphp

<x-app-layout title="Claims to review">

    <div class="bg-white rounded-xl p-5 sm:p-6 border border-gray-100">
        <p class="text-xs text-gray-500">Dean &middot; {{ auth()->user()->school_code ?? '—' }}</p>
        <h1 class="text-xl font-bold text-gray-900 mt-0.5">Claims to review</h1>
        <p class="text-sm text-gray-500 mt-1">Check each Form R.2704 before sending it to Finance.</p>
    </div>

    <div class="flex gap-2">
        <a href="{{ route('dean.approvals') }}" class="min-h-11 inline-flex items-center bg-[#1c1669] text-white text-sm font-medium px-4 rounded-md transition">Claims to review</a>
        <a href="{{ route('dean.approvals.history') }}" class="min-h-11 inline-flex items-center bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 rounded-md transition">History</a>
    </div>

    @if (session('bulk_approval_result'))
        @php $result = session('bulk_approval_result'); @endphp
        @if ($result['succeeded'] > 0)
            <div class="bg-green-50 border border-green-100 text-green-800 text-sm rounded-xl px-4 py-3">
                {{ $result['succeeded'] }} claim{{ $result['succeeded'] === 1 ? '' : 's' }} approved.
            </div>
        @endif
        @if (! empty($result['failed']))
            <div class="bg-amber-50 border border-amber-100 text-amber-800 text-sm rounded-xl px-4 py-3">
                <p class="font-medium">{{ count($result['failed']) }} claim{{ count($result['failed']) === 1 ? '' : 's' }} could not be approved:</p>
                <ul class="list-disc list-inside mt-1 space-y-0.5">
                    @foreach ($result['failed'] as $failure)
                        <li>{{ $failure['reference'] ?? ('Claim #'.$failure['claim_id']) }}: {{ $failure['reason'] }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    @endif

    @include('partials.claim-search', ['action' => route('dean.approvals'), 'q' => $q])

    <section class="bg-white rounded-xl border border-gray-100 overflow-hidden">
        <div class="px-5 sm:px-6 py-4 border-b border-gray-100 flex items-center justify-between gap-3">
            <h2 class="text-sm font-semibold text-gray-900">Waiting for your decision</h2>
            <span class="text-xs text-gray-500 shrink-0">{{ $claims->total() }} claim{{ $claims->total() === 1 ? '' : 's' }}</span>
        </div>

        @if ($claims->isEmpty())
            <div class="p-6 sm:p-8 flex flex-col items-center text-center gap-3">
                <span class="material-symbols-outlined text-4xl text-[#1c1669]">task_alt</span>
                @if ($q !== '')
                    <p class="text-sm text-gray-600 max-w-sm">No claims match "{{ $q }}".</p>
                @else
                    <p class="text-sm text-gray-600 max-w-sm">Nothing is waiting on you right now.</p>
                @endif
            </div>
        @else
            <x-bulk-approval :claims="$claims" :viewed-claim-ids="$viewedClaimIds" :bulk-approve-route="route('dean.approvals.bulkApprove')">
                @foreach ($groups as $group)
                    <details class="border-b border-gray-100" @if ($q !== '' || $groups->count() === 1) open @endif>
                        <summary class="px-5 sm:px-6 py-3 min-h-11 flex flex-wrap items-center justify-between gap-x-4 gap-y-1 cursor-pointer bg-[#f7f9fd]">
                            <span class="text-sm font-semibold text-gray-900 flex items-center gap-1"><span class="material-symbols-outlined text-base text-gray-500">expand_more</span>{{ $group['name'] }}</span>
                            <span class="text-xs text-gray-600">{{ $group['count'] }} claim{{ $group['count'] === 1 ? '' : 's' }} &middot; MWK {{ number_format($group['amount'], 2) }}@if ($group['oldest_days'] !== null) &middot; oldest waiting {{ $group['oldest_days'] }} day{{ $group['oldest_days'] === 1 ? '' : 's' }}@endif</span>
                        </summary>
                {{-- Below sm: stacked cards --}}
                <div class="sm:hidden divide-y divide-gray-100">
                    @foreach ($group['claims'] as $claim)
                        @php $viewed = $viewedClaimIds->contains($claim->id); @endphp
                        <div class="p-4 flex items-start gap-3">
                            <label class="min-h-11 min-w-11 flex items-center justify-center shrink-0 cursor-pointer">
                                @if ($viewed)
                                    <input type="checkbox" x-model="selected" value="{{ $claim->id }}" class="w-5 h-5 accent-[#1c1669] rounded cursor-pointer">
                                @else
                                    <input type="checkbox" disabled class="w-5 h-5 rounded opacity-40 cursor-not-allowed">
                                @endif
                            </label>
                            <a href="{{ route('dean.approvals.show', $claim) }}" class="min-w-0 flex-1 space-y-1.5 hover:bg-gray-50/70 transition min-h-11">
                                <div class="flex items-start justify-between gap-3">
                                    <p class="text-sm font-semibold text-gray-900">{{ $claim->reference }}</p>
                                    <p class="text-sm font-semibold text-[#1c1669] shrink-0">MWK {{ number_format((float) $claim->total_amount, 2) }}</p>
                                </div>
                                <p class="text-sm text-gray-700">{{ $claim->lecturer->name }}</p>
                                <p class="text-xs text-gray-500">{{ $claim->qualification_snapshot?->label() }} &middot; {{ $claim->period_label ?? $claim->period_start->format('d M Y') }}</p>
                                <p class="text-xs text-gray-500">{{ $hoursFmt($claim->total_hours) }} hrs &middot; submitted {{ $claim->submitted_at->diffForHumans() }}</p>
                                @unless ($viewed)
                                    <p class="text-xs text-amber-700">Open this claim before approving</p>
                                @endunless
                            </a>
                        </div>
                    @endforeach
                </div>

                {{-- sm and up: table --}}
                <div class="hidden sm:block overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-[#f7f9fd] text-gray-500 text-xs border-b border-gray-100">
                            <tr>
                                <th class="px-3 sm:px-4 py-3 font-medium">&nbsp;</th>
                                <th class="px-3 py-3 font-medium">Claim and lecturer</th>
                                <th class="px-3 py-3 font-medium">Period and hours</th>
                                <th class="px-3 py-3 font-medium text-right">Amount</th>
                                <th class="px-3 py-3 font-medium">Submitted</th>
                                <th class="px-3 sm:px-4 py-3 font-medium text-right">&nbsp;</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($group['claims'] as $claim)
                                @php $viewed = $viewedClaimIds->contains($claim->id); @endphp
                                <tr class="hover:bg-gray-50/70 transition">
                                    <td class="px-3 sm:px-4 py-3.5 whitespace-nowrap">
                                        <label class="min-h-11 min-w-11 flex items-center justify-center cursor-pointer" title="{{ $viewed ? '' : 'Open this claim before approving' }}">
                                            @if ($viewed)
                                                <input type="checkbox" x-model="selected" value="{{ $claim->id }}" class="w-4 h-4 accent-[#1c1669] rounded cursor-pointer">
                                            @else
                                                <input type="checkbox" disabled class="w-4 h-4 rounded opacity-40 cursor-not-allowed">
                                            @endif
                                        </label>
                                    </td>
                                    <td class="px-3 py-3.5">
                                        <p class="font-semibold text-gray-900 whitespace-nowrap">{{ $claim->reference }}</p>
                                        <p class="font-medium text-gray-900 break-words">{{ $claim->lecturer->name }}</p>
                                        <p class="text-xs text-gray-500">{{ $claim->qualification_snapshot?->label() }}</p>
                                    </td>
                                    <td class="px-3 py-3.5 text-gray-600">
                                        <p>{{ $claim->period_label ?? $claim->period_start->format('d M Y') }}</p>
                                        <p class="text-xs text-gray-500">{{ $hoursFmt($claim->total_hours) }} hrs</p>
                                    </td>
                                    <td class="px-3 py-3.5 text-right font-semibold text-gray-900 whitespace-nowrap">MWK {{ number_format((float) $claim->total_amount, 2) }}</td>
                                    <td class="px-3 py-3.5 text-gray-500">{{ $claim->submitted_at->diffForHumans() }}</td>
                                    <td class="px-3 sm:px-4 py-3.5 text-right whitespace-nowrap">
                                        <a href="{{ route('dean.approvals.show', $claim) }}" class="min-h-11 inline-flex items-center bg-[#1c1669] hover:bg-[#15114f] text-white text-xs font-semibold px-3 rounded-md transition">Review</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                    </details>
                @endforeach
            </x-bulk-approval>
            @include('partials.pager', ['paginator' => $claims])
        @endif
    </section>

</x-app-layout>
