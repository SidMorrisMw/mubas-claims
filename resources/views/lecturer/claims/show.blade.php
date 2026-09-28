@php
    $claim = $data->claim;

    $statusCopy = match ($claim->status->value) {
        'submitted' => ['label' => 'Submitted, awaiting HOD review', 'class' => 'bg-blue-50 text-blue-700'],
        'hod_approved' => ['label' => 'Approved by HOD, awaiting Dean review', 'class' => 'bg-blue-50 text-blue-700'],
        'dean_approved' => ['label' => 'Approved by Dean, awaiting payment', 'class' => 'bg-blue-50 text-blue-700'],
        'paid' => ['label' => 'Paid', 'class' => 'bg-green-50 text-green-700'],
        'rejected' => ['label' => 'Returned for changes', 'class' => 'bg-amber-50 text-amber-700'],
        default => ['label' => $claim->status->label(), 'class' => 'bg-gray-100 text-gray-700'],
    };
@endphp

<x-app-layout title="Claim {{ $claim->reference ?? '' }}">

    <div class="bg-white rounded-xl p-5 sm:p-6 border border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-lg font-bold text-gray-900">{{ $claim->reference ?? 'Claim #'.$claim->id }}</h1>
            <span class="inline-block {{ $statusCopy['class'] }} text-xs font-semibold px-2.5 py-1 rounded-full mt-1.5">{{ $statusCopy['label'] }}</span>
            @if ($claim->status->value === 'paid' && $claim->paid_at)
                <p class="text-xs text-gray-500 mt-1.5">Paid on {{ $claim->paid_at->format('d M Y') }}</p>
            @endif
        </div>
        <div class="flex gap-2 shrink-0">
            <a href="{{ route('claims.document', $claim) }}" class="min-h-11 inline-flex items-center justify-center bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 rounded-md transition">Download PDF</a>
            <a href="{{ route('lecturer.dashboard') }}" class="min-h-11 inline-flex items-center justify-center bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 rounded-md transition">Back to dashboard</a>
        </div>
    </div>

    @if ($claim->status->value === 'rejected')
        <div class="bg-amber-50 border border-amber-100 rounded-xl p-5 space-y-3">
            <div>
                <p class="text-sm font-semibold text-amber-800">This claim was returned to you for changes</p>
                <p class="text-sm text-amber-700 mt-1">Revise it below, then resubmit. It keeps the same reference throughout.</p>
            </div>
            @if ($rejectionApproval)
                <x-approval-signature :approval="$rejectionApproval" class="border border-amber-100 rounded-lg p-4 bg-white" />
            @endif
            <a href="{{ route('lecturer.claims.sessions', ['period' => $claim->periodKey()]) }}" class="min-h-11 inline-flex items-center justify-center bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold px-5 rounded-md transition">Revise and resubmit</a>
        </div>
    @elseif ($claim->status->value !== 'paid')
        <div class="bg-[#f7f9fd] border border-gray-100 text-gray-700 text-sm rounded-xl px-4 py-3">
            This claim is locked while it is under review. If something needs to change, your Head of Department can return it to you with a reason.
        </div>
    @endif

    {{-- Once paid, the approval process and claim breakdown are settled —
    the PDF (already offered above) is the durable record from here on. --}}
    @if ($claim->status->value !== 'paid')
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 items-start">
            <div class="min-w-0 lg:col-span-2 space-y-4">
                @include('lecturer.claims.partials.claim-timeline', ['timeline' => $timeline])
                @include('lecturer.claims.partials.claim-overview', ['data' => $data])
            </div>
        </div>
    @endif

</x-app-layout>
