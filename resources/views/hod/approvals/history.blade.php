@php
    $hoursFmt = fn ($h) => rtrim(rtrim(number_format((float) $h, 1), '0'), '.') ?: '0';

    $statusBadge = function ($claim) {
        return match ($claim->status->value) {
            'hod_approved' => ['label' => 'Approved by HOD, awaiting Dean review', 'class' => 'bg-blue-50 text-blue-700'],
            'dean_approved' => ['label' => 'Approved by Dean, awaiting payment', 'class' => 'bg-blue-50 text-blue-700'],
            'paid' => ['label' => 'Paid', 'class' => 'bg-green-50 text-green-700'],
            'rejected' => ['label' => 'Returned for changes', 'class' => 'bg-amber-50 text-amber-700'],
            'submitted' => ['label' => 'Resubmitted, awaiting your decision', 'class' => 'bg-blue-50 text-blue-700'],
            default => ['label' => $claim->status->label(), 'class' => 'bg-gray-100 text-gray-700'],
        };
    };
@endphp

<x-app-layout title="Decision history">

    <div class="bg-white rounded-xl p-5 sm:p-6 border border-gray-100">
        <p class="text-xs text-gray-500">Head of Department &middot; {{ auth()->user()->department_code ?? '—' }}</p>
        <h1 class="text-xl font-bold text-gray-900 mt-0.5">Decision history</h1>
        <p class="text-sm text-gray-500 mt-1">Claims you have approved or rejected, and where each one stands now.</p>
    </div>

    <div class="flex gap-2">
        <a href="{{ route('hod.approvals') }}" class="min-h-11 inline-flex items-center bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 rounded-md transition">Claims to review</a>
        <a href="{{ route('hod.approvals.history') }}" class="min-h-11 inline-flex items-center bg-[#1c1669] text-white text-sm font-medium px-4 rounded-md transition">History</a>
    </div>

    @include('partials.claim-search', ['action' => route('hod.approvals.history'), 'q' => $q, 'status' => $status])

    <section class="bg-white rounded-xl border border-gray-100 overflow-hidden">
        <div class="px-5 sm:px-6 py-4 border-b border-gray-100">
            <h2 class="text-sm font-semibold text-gray-900">Claims you've processed</h2>
        </div>

        @if ($claims->isEmpty())
            <div class="p-6 sm:p-8 flex flex-col items-center text-center gap-3">
                <span class="material-symbols-outlined text-4xl text-[#1c1669]">history</span>
                @if ($q !== '')
                    <p class="text-sm text-gray-600 max-w-sm">No claims match "{{ $q }}".</p>
                @elseif ($status !== 'all')
                    <p class="text-sm text-gray-600 max-w-sm">No {{ $status }} claims in your history.</p>
                @else
                    <p class="text-sm text-gray-600 max-w-sm">You haven't approved or rejected a claim yet. Decisions you make will show up here.</p>
                @endif
            </div>
        @else
            {{-- Below sm: stacked cards --}}
            <div class="sm:hidden divide-y divide-gray-100">
                @foreach ($claims as $claim)
                    @php $decision = $claim->approvals->first(); $badge = $statusBadge($claim); @endphp
                    <a href="{{ route('hod.approvals.show', $claim) }}" class="block p-4 space-y-1.5 hover:bg-gray-50/70 transition min-h-11">
                        <div class="flex items-start justify-between gap-3">
                            <p class="text-sm font-semibold text-gray-900">{{ $claim->reference }}</p>
                            <p class="text-sm font-semibold text-[#1c1669] shrink-0">MWK {{ number_format((float) $claim->total_amount, 2) }}</p>
                        </div>
                        <p class="text-sm text-gray-700">{{ $claim->lecturer->name }}</p>
                        <p class="text-xs text-gray-500">{{ $claim->period_label ?? $claim->period_start->format('d M Y') }} &middot; {{ $hoursFmt($claim->total_hours) }} hrs</p>
                        @if ($decision)
                            <p class="text-xs text-gray-500">
                                You {{ $decision->decision->value === 'approved' ? 'approved' : 'rejected' }} this {{ $decision->decided_at?->diffForHumans() }}
                            </p>
                            @if ($decision->reference)
                                <p class="text-xs text-gray-500">Approval ref {{ $decision->reference }}</p>
                            @endif
                            @if ($decision->comment)
                                <p class="text-xs text-gray-500 italic break-words">&ldquo;{{ $decision->comment }}&rdquo;</p>
                            @endif
                        @endif
                        <span class="inline-block {{ $badge['class'] }} text-xs font-semibold px-2.5 py-1 rounded-full mt-1">{{ $badge['label'] }}</span>
                        @include('partials.paid-note', ['claim' => $claim])
                    </a>
                @endforeach
            </div>

            {{-- sm and up: table --}}
            <div class="hidden sm:block overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-[#f7f9fd] text-gray-500 text-xs border-b border-gray-100">
                        <tr>
                            <th class="px-3 sm:px-4 py-3 font-medium">Claim and lecturer</th>
                            <th class="px-3 py-3 font-medium">Period</th>
                            <th class="px-3 py-3 font-medium text-right">Total</th>
                            <th class="px-3 py-3 font-medium">Your decision</th>
                            <th class="px-3 py-3 font-medium">Comment</th>
                            <th class="px-3 sm:px-4 py-3 font-medium">Status now</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($claims as $claim)
                            @php $decision = $claim->approvals->first(); $badge = $statusBadge($claim); @endphp
                            <tr class="hover:bg-gray-50/70 transition cursor-pointer" onclick="window.location='{{ route('hod.approvals.show', $claim) }}'">
                                <td class="px-3 sm:px-4 py-3.5">
                                    <p class="font-semibold text-gray-900 whitespace-nowrap">{{ $claim->reference }}</p>
                                    <p class="text-gray-900 break-words">{{ $claim->lecturer->name }}</p>
                                </td>
                                <td class="px-3 py-3.5 text-gray-600">{{ $claim->period_label ?? $claim->period_start->format('d M Y') }}</td>
                                <td class="px-3 py-3.5 text-right font-semibold text-gray-900 whitespace-nowrap">MWK {{ number_format((float) $claim->total_amount, 2) }}</td>
                                <td class="px-3 py-3.5">
                                    @if ($decision)
                                        <span class="{{ $decision->decision->value === 'approved' ? 'text-green-700' : 'text-amber-700' }} font-medium">
                                            {{ $decision->decision->value === 'approved' ? 'Approved' : 'Rejected' }}
                                        </span>
                                        <span class="text-gray-500"> &middot; {{ $decision->decided_at?->format('d M Y') }}</span>
                                        @if ($decision->reference)
                                            <p class="text-xs text-gray-500 break-words">Approval ref {{ $decision->reference }}</p>
                                        @endif
                                    @endif
                                </td>
                                <td class="px-3 py-3.5 text-gray-600 max-w-[12rem] break-words whitespace-normal">{{ $decision?->comment ?? '-' }}</td>
                                <td class="px-3 sm:px-4 py-3.5">
                                    <span class="inline-block {{ $badge['class'] }} text-xs font-semibold px-2.5 py-1 rounded-full">{{ $badge['label'] }}</span>
                                    @include('partials.paid-note', ['claim' => $claim])
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @include('partials.pager', ['paginator' => $claims])
        @endif
    </section>

</x-app-layout>
