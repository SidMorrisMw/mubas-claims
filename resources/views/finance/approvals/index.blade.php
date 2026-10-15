@php
    $hoursFmt = fn ($h) => rtrim(rtrim(number_format((float) $h, 1), '0'), '.') ?: '0';
@endphp

<x-app-layout title="Claims to pay">

    <div class="bg-white rounded-xl p-5 sm:p-6 border border-gray-100">
        <p class="text-xs text-gray-500">Finance</p>
        <h1 class="text-xl font-bold text-gray-900 mt-0.5">Claims to pay</h1>
        <p class="text-sm text-gray-500 mt-1">Approved claims across every school, ready for payment.</p>
    </div>

    <div class="flex gap-2">
        <a href="{{ route('finance.approvals') }}" class="min-h-11 inline-flex items-center bg-[#1c1669] text-white text-sm font-medium px-4 rounded-md transition">Claims to pay</a>
        <a href="{{ route('finance.approvals.history') }}" class="min-h-11 inline-flex items-center bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 rounded-md transition">History</a>
    </div>

    @if (session('bulk_approval_result'))
        @php $result = session('bulk_approval_result'); @endphp
        @if ($result['succeeded'] > 0)
            <div class="bg-green-50 border border-green-100 text-green-800 text-sm rounded-xl px-4 py-3">
                {{ $result['succeeded'] }} claim{{ $result['succeeded'] === 1 ? '' : 's' }} marked as paid.
            </div>
        @endif
        @if (! empty($result['failed']))
            <div class="bg-amber-50 border border-amber-100 text-amber-800 text-sm rounded-xl px-4 py-3">
                <p class="font-medium">{{ count($result['failed']) }} claim{{ count($result['failed']) === 1 ? '' : 's' }} could not be marked as paid:</p>
                <ul class="list-disc list-inside mt-1 space-y-0.5">
                    @foreach ($result['failed'] as $failure)
                        <li>{{ $failure['reference'] ?? ('Claim #'.$failure['claim_id']) }}: {{ $failure['reason'] }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    @endif

    {{-- Finance summary: every department, ignoring the search. --}}
    @php $fin = $dashboard; @endphp
    <section class="bg-white rounded-xl border border-gray-100">
        <div class="px-5 sm:px-6 py-4 border-b border-gray-100">
            <h2 class="text-sm font-semibold text-gray-900">Payments</h2>
        </div>
        <div class="p-5 sm:p-6 space-y-6">
            <dl class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-sm">
                <div class="bg-[#f7f9fd] rounded-lg p-4">
                    <dt class="text-gray-500">Awaiting payment</dt>
                    <dd class="text-lg font-bold text-gray-900 mt-0.5">MWK {{ number_format($fin->awaitingAmount, 2) }}</dd>
                    <dd class="text-gray-600">{{ $fin->awaitingCount }} claim{{ $fin->awaitingCount === 1 ? '' : 's' }}</dd>
                </div>
                <div class="bg-[#f7f9fd] rounded-lg p-4">
                    <dt class="text-gray-500">Paid this month ({{ $fin->paidThisMonth['label'] }})</dt>
                    <dd class="text-lg font-bold text-gray-900 mt-0.5">MWK {{ number_format($fin->paidThisMonth['amount'], 2) }}</dd>
                    <dd class="text-gray-600">{{ $fin->paidThisMonth['count'] }} claim{{ $fin->paidThisMonth['count'] === 1 ? '' : 's' }}</dd>
                </div>
                <div class="bg-[#f7f9fd] rounded-lg p-4">
                    <dt class="text-gray-500">Paid last month ({{ $fin->paidLastMonth['label'] }})</dt>
                    <dd class="text-lg font-bold text-gray-900 mt-0.5">MWK {{ number_format($fin->paidLastMonth['amount'], 2) }}</dd>
                    <dd class="text-gray-600">{{ $fin->paidLastMonth['count'] }} claim{{ $fin->paidLastMonth['count'] === 1 ? '' : 's' }}</dd>
                </div>
            </dl>

            <div>
                <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500">By department</h3>
                @if ($fin->departments->isEmpty())
                    <p class="text-sm text-gray-600 mt-2">Nothing is awaiting payment and nothing has been paid this month.</p>
                @else
                    {{-- Below sm: one card per department --}}
                    <div class="sm:hidden mt-2 divide-y divide-gray-100">
                        @foreach ($fin->departments as $row)
                            <div class="py-3 text-sm">
                                <p class="font-medium text-gray-900">@include('partials.department-label', ['code' => $row['code'] ?? null, 'name' => $row['name']])</p>
                                <p class="text-gray-600">Awaiting {{ $row['awaiting_count'] }} &middot; MWK {{ number_format($row['awaiting_amount'], 2) }}</p>
                                <p class="text-gray-600">Paid this month {{ $row['paid_count'] }} &middot; MWK {{ number_format($row['paid_amount'], 2) }}</p>
                            </div>
                        @endforeach
                    </div>

                    <div class="hidden sm:block mt-2">
                        <table class="w-full text-left text-sm">
                            <thead class="text-gray-500 text-xs border-b border-gray-100">
                                <tr>
                                    <th class="py-2 pr-3 font-medium">Department</th>
                                    <th class="py-2 px-2 font-medium text-right">Awaiting</th>
                                    <th class="py-2 px-2 font-medium text-right">Awaiting amount</th>
                                    <th class="py-2 px-2 font-medium text-right">Paid this month</th>
                                    <th class="py-2 pl-2 font-medium text-right">Paid amount</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($fin->departments as $row)
                                    <tr>
                                        <td class="py-2 pr-3 text-gray-900 break-words">@include('partials.department-label', ['code' => $row['code'] ?? null, 'name' => $row['name']])</td>
                                        <td class="py-2 px-2 text-right">{{ $row['awaiting_count'] }}</td>
                                        <td class="py-2 px-2 text-right whitespace-nowrap">{{ number_format($row['awaiting_amount'], 2) }}</td>
                                        <td class="py-2 px-2 text-right">{{ $row['paid_count'] }}</td>
                                        <td class="py-2 pl-2 text-right whitespace-nowrap">{{ number_format($row['paid_amount'], 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </section>

    {{-- CSV downloads --}}
    <section class="bg-white rounded-xl border border-gray-100 p-5 sm:p-6">
        <h2 class="text-sm font-semibold text-gray-900">Exports</h2>
        <div class="mt-3 grid grid-cols-1 lg:grid-cols-2 gap-5">
            <div>
                <p class="text-sm text-gray-600">Every claim approved by a Dean and not yet paid, with bank details.</p>
                <a href="{{ route('finance.exports.paymentRun') }}" class="mt-2 min-h-11 inline-flex items-center bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 rounded-md transition">Download payment run (CSV)</a>
            </div>
            <form method="GET" action="{{ route('finance.exports.paid') }}" class="space-y-2">
                <p class="text-sm text-gray-600">Claims paid between two dates, inclusive.</p>
                <div class="flex flex-wrap gap-2 items-end">
                    <div>
                        <label for="paid-from" class="text-xs text-gray-500 block mb-1">From</label>
                        <input type="date" id="paid-from" name="from" value="{{ old('from', now('Africa/Blantyre')->startOfMonth()->toDateString()) }}" required class="w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25">
                    </div>
                    <div>
                        <label for="paid-to" class="text-xs text-gray-500 block mb-1">To</label>
                        <input type="date" id="paid-to" name="to" value="{{ old('to', now('Africa/Blantyre')->toDateString()) }}" required class="w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25">
                    </div>
                    <button type="submit" class="min-h-11 whitespace-nowrap bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 rounded-md transition cursor-pointer">Download paid report (CSV)</button>
                </div>
                @error('from')
                    <p class="text-sm text-red-600">{{ $message }}</p>
                @enderror
                @error('to')
                    <p class="text-sm text-red-600">{{ $message }}</p>
                @enderror
            </form>
        </div>
    </section>

    @include('partials.claim-search', ['action' => route('finance.approvals'), 'q' => $q])

    <section class="bg-white rounded-xl border border-gray-100 overflow-hidden">
        <div class="px-5 sm:px-6 py-4 border-b border-gray-100 flex items-center justify-between gap-3">
            <h2 class="text-sm font-semibold text-gray-900">Ready for payment</h2>
            <span class="text-xs text-gray-500 shrink-0">{{ $claims->total() }} claim{{ $claims->total() === 1 ? '' : 's' }}</span>
        </div>

        @if ($claims->isEmpty())
            <div class="p-6 sm:p-8 flex flex-col items-center text-center gap-3">
                <span class="material-symbols-outlined text-4xl text-[#1c1669]">task_alt</span>
                @if ($q !== '')
                    <p class="text-sm text-gray-600 max-w-sm">No claims match "{{ $q }}".</p>
                @else
                    <p class="text-sm text-gray-600 max-w-sm">Nothing is waiting on you right now. Claims will appear here once a Dean approves one.</p>
                @endif
            </div>
        @else
            <x-bulk-approval :claims="$claims" :viewed-claim-ids="$viewedClaimIds" :bulk-approve-route="route('finance.approvals.bulkApprove')" :requires-payment-reference="true">
                {{-- Below sm: stacked cards --}}
                <div class="sm:hidden divide-y divide-gray-100">
                    @foreach ($claims as $claim)
                        @php $viewed = $viewedClaimIds->contains($claim->id); @endphp
                        <div class="p-4 flex items-start gap-3">
                            <label class="min-h-11 min-w-11 flex items-center justify-center shrink-0 cursor-pointer">
                                @if ($viewed)
                                    <input type="checkbox" x-model="selected" value="{{ $claim->id }}" class="w-5 h-5 accent-[#1c1669] rounded cursor-pointer">
                                @else
                                    <input type="checkbox" disabled class="w-5 h-5 rounded opacity-40 cursor-not-allowed">
                                @endif
                            </label>
                            <a href="{{ route('finance.approvals.show', $claim) }}" class="min-w-0 flex-1 space-y-1.5 hover:bg-gray-50/70 transition min-h-11">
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
                            @foreach ($claims as $claim)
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
                                        <a href="{{ route('finance.approvals.show', $claim) }}" class="min-h-11 inline-flex items-center bg-[#1c1669] hover:bg-[#15114f] text-white text-xs font-semibold px-3 rounded-md transition">Review</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-bulk-approval>
            @include('partials.pager', ['paginator' => $claims])
        @endif
    </section>

</x-app-layout>
