@php
    $statusCopy = fn ($claim) => match ($claim->status->value) {
        'submitted' => ['label' => 'Submitted — awaiting HOD review', 'class' => 'bg-blue-50 text-blue-700'],
        'hod_approved' => ['label' => 'Approved by HOD — awaiting Dean review', 'class' => 'bg-blue-50 text-blue-700'],
        'dean_approved' => ['label' => 'Approved by Dean — awaiting payment', 'class' => 'bg-blue-50 text-blue-700'],
        'paid' => ['label' => 'Paid', 'class' => 'bg-green-50 text-green-700'],
        'rejected' => ['label' => 'Returned for changes', 'class' => 'bg-amber-50 text-amber-700'],
        default => ['label' => $claim->status->label(), 'class' => 'bg-gray-100 text-gray-700'],
    };
@endphp

<x-app-layout title="Track a claim">

    <div class="bg-white rounded-xl p-5 sm:p-6 border border-gray-100">
        <h1 class="text-lg font-bold text-gray-900">Track a claim</h1>
        <p class="text-sm text-gray-500 mt-1">
            @if ($claims->isNotEmpty())
                You have more than one claim — choose which one to follow.
            @else
                Follow a claim's progress through Head of Department, Dean and Finance review.
            @endif
        </p>
    </div>

    @if ($claims->isEmpty())
        <div class="bg-white rounded-xl border border-gray-100 p-10 flex flex-col items-center text-center gap-3">
            <span class="material-symbols-outlined text-4xl text-[#1c1669]">timeline</span>
            <h2 class="text-base font-semibold text-gray-900">You don't have a claim to track yet</h2>
            <p class="text-sm text-gray-500 max-w-sm">Once you submit a claim, you'll be able to follow it through Head of Department, Dean and Finance review here.</p>
            <a href="{{ route('lecturer.claims.create') }}" class="min-h-11 inline-flex items-center justify-center bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold px-5 rounded-md transition mt-2">New claim</a>
        </div>
    @else
        <div class="bg-white rounded-xl border border-gray-100 divide-y divide-gray-100 overflow-hidden">
            @foreach ($claims as $claim)
                @php $badge = $statusCopy($claim); @endphp
                <a href="{{ route('lecturer.claims.show', $claim) }}" class="flex items-center justify-between gap-3 px-5 sm:px-6 py-4 min-h-11 hover:bg-gray-50/70 transition">
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-gray-900">{{ $claim->reference ?? 'Claim #'.$claim->id }}</p>
                        <p class="text-xs text-gray-500 mt-0.5">{{ $claim->period_label ?? $claim->period_start->format('d M Y') }}</p>
                    </div>
                    <span class="inline-block {{ $badge['class'] }} text-xs font-semibold px-2.5 py-1 rounded-full shrink-0 text-right">{{ $badge['label'] }}</span>
                </a>
            @endforeach
        </div>
    @endif

</x-app-layout>
