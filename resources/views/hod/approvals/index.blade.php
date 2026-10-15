@php
    $hoursFmt = fn ($h) => rtrim(rtrim(number_format((float) $h, 1), '0'), '.') ?: '0';
@endphp

<x-app-layout title="Claims to review">

    <div class="bg-white rounded-xl p-5 sm:p-6 border border-gray-100">
        <p class="text-xs text-gray-500">Head of Department &middot; {{ auth()->user()->department_code ?? '—' }}</p>
        <h1 class="text-xl font-bold text-gray-900 mt-0.5">Claims to review</h1>
        <p class="text-sm text-gray-500 mt-1">Check the hours and duties on each Form R.2704 before sending it to the Dean.</p>
    </div>

    <div class="flex gap-2">
        <a href="{{ route('hod.approvals') }}" class="min-h-11 inline-flex items-center bg-[#1c1669] text-white text-sm font-medium px-4 rounded-md transition">Claims to review</a>
        <a href="{{ route('hod.approvals.history') }}" class="min-h-11 inline-flex items-center bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 rounded-md transition">History</a>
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

    {{-- Department analytics: this HOD's own department only. --}}
    @php
        $dash = $dashboard;
        $statusLabels = ['submitted' => 'Submitted', 'hod_approved' => 'Approved by HOD', 'dean_approved' => 'Approved by Dean', 'paid' => 'Paid', 'rejected' => 'Rejected'];
    @endphp
    <section class="bg-white rounded-xl border border-gray-100">
        <div class="px-5 sm:px-6 py-4 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <h2 class="text-sm font-semibold text-gray-900">Your department</h2>
            @if ($dash->semesters->isNotEmpty())
                <form method="GET" action="{{ route('hod.approvals') }}" class="flex gap-2 items-center w-full sm:w-auto">
                    @if ($q !== '')
                        <input type="hidden" name="q" value="{{ $q }}">
                    @endif
                    <label for="semester" class="sr-only">Semester</label>
                    <select id="semester" name="semester" class="min-h-11 min-w-0 flex-1 sm:flex-none bg-[#eef1f8] border border-transparent rounded-md px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25">
                        @foreach ($dash->semesters as $semester)
                            <option value="{{ $semester['id'] }}" @selected($dash->selectedSemester && $dash->selectedSemester['id'] === $semester['id'])>{{ $semester['label'] }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="min-h-11 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 rounded-md transition cursor-pointer">Show</button>
                </form>
            @endif
        </div>

        <div class="p-5 sm:p-6 grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div>
                <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500">Claims by status{{ $dash->selectedSemester ? ', '.$dash->selectedSemester['label'] : '' }}</h3>
                @if ($dash->selectedSemester === null)
                    <p class="text-sm text-gray-600 mt-2">No claims have been submitted from your department yet.</p>
                @else
                    <dl class="mt-2 divide-y divide-gray-100 text-sm">
                        @foreach ($statusLabels as $key => $label)
                            <div class="flex justify-between py-2"><dt class="text-gray-600">{{ $label }}</dt><dd class="font-medium text-gray-900">{{ $dash->statusCounts[$key] }}</dd></div>
                        @endforeach
                    </dl>
                    <p class="text-sm text-gray-600 mt-3">
                        @if ($dash->averageDaysToPaid === null)
                            No paid claims yet.
                        @else
                            Paid claims take <span class="font-medium text-gray-900">{{ rtrim(rtrim(number_format($dash->averageDaysToPaid, 1), '0'), '.') }} days</span> on average from submission to payment.
                        @endif
                    </p>
                @endif
            </div>

            <div>
                <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500">Amount paid, last 6 months</h3>
                @if ($dash->maxMonthlyPaid <= 0)
                    <p class="text-sm text-gray-600 mt-2">Nothing has been paid from your department in the last 6 months.</p>
                @else
                    <ul class="mt-2 space-y-2">
                        @foreach ($dash->monthlyPaid as $month)
                            <li class="flex items-center gap-3 text-sm">
                                <span class="w-20 shrink-0 whitespace-nowrap text-gray-600">{{ $month['label'] }}</span>
                                <span class="flex-1 min-w-0 h-3 bg-[#eef1f8] rounded">
                                    <span class="block h-3 bg-[#1c1669] rounded" style="width: {{ round($month['amount'] / $dash->maxMonthlyPaid * 100) }}%"></span>
                                </span>
                                <span class="shrink-0 text-right text-gray-900 font-medium">{{ number_format($month['amount'], 0) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            <div class="lg:col-span-2">
                <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500">Waiting for your decision, by lecturer</h3>
                @if ($dash->waitingByLecturer->isEmpty())
                    <p class="text-sm text-gray-600 mt-2">No lecturer has a claim waiting on you.</p>
                @else
                    <ul class="mt-2 divide-y divide-gray-100 text-sm">
                        @foreach ($dash->waitingByLecturer as $row)
                            <li class="flex items-center justify-between gap-3 py-2">
                                <span class="text-gray-900 break-words min-w-0">{{ $row['name'] }}</span>
                                <span class="text-gray-600 shrink-0 text-right">{{ $row['count'] }} claim{{ $row['count'] === 1 ? '' : 's' }}, oldest {{ $row['oldest_days'] }} day{{ $row['oldest_days'] === 1 ? '' : 's' }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </section>

    @include('partials.claim-search', ['action' => route('hod.approvals'), 'q' => $q])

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
                    <p class="text-sm text-gray-600 max-w-sm">Nothing is waiting on you right now. Claims will appear here once a lecturer in your department submits one.</p>
                @endif
            </div>
        @else
            <x-bulk-approval :claims="$claims" :viewed-claim-ids="$viewedClaimIds" :bulk-approve-route="route('hod.approvals.bulkApprove')">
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
                            <a href="{{ route('hod.approvals.show', $claim) }}" class="min-w-0 flex-1 space-y-1.5 hover:bg-gray-50/70 transition min-h-11">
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
                                <th class="px-5 sm:px-6 py-3 font-medium">&nbsp;</th>
                                <th class="px-4 py-3 font-medium">Claim</th>
                                <th class="px-4 py-3 font-medium">Lecturer</th>
                                <th class="px-4 py-3 font-medium">Period</th>
                                <th class="px-4 py-3 font-medium text-right">Hours</th>
                                <th class="px-4 py-3 font-medium text-right">Amount</th>
                                <th class="px-4 py-3 font-medium">Submitted</th>
                                <th class="px-5 sm:px-6 py-3 font-medium text-right">&nbsp;</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($claims as $claim)
                                @php $viewed = $viewedClaimIds->contains($claim->id); @endphp
                                <tr class="hover:bg-gray-50/70 transition">
                                    <td class="px-5 sm:px-6 py-3.5 whitespace-nowrap">
                                        <label class="min-h-11 min-w-11 flex items-center justify-center cursor-pointer" title="{{ $viewed ? '' : 'Open this claim before approving' }}">
                                            @if ($viewed)
                                                <input type="checkbox" x-model="selected" value="{{ $claim->id }}" class="w-4 h-4 accent-[#1c1669] rounded cursor-pointer">
                                            @else
                                                <input type="checkbox" disabled class="w-4 h-4 rounded opacity-40 cursor-not-allowed">
                                            @endif
                                        </label>
                                    </td>
                                    <td class="px-4 py-3.5 font-semibold text-gray-900 whitespace-nowrap">{{ $claim->reference }}</td>
                                    <td class="px-4 py-3.5">
                                        <p class="font-medium text-gray-900 whitespace-nowrap">{{ $claim->lecturer->name }}</p>
                                        <p class="text-xs text-gray-500 whitespace-nowrap">{{ $claim->qualification_snapshot?->label() }}</p>
                                    </td>
                                    <td class="px-4 py-3.5 text-gray-600 whitespace-nowrap">{{ $claim->period_label ?? $claim->period_start->format('d M Y') }}</td>
                                    <td class="px-4 py-3.5 text-right text-gray-900 whitespace-nowrap">{{ $hoursFmt($claim->total_hours) }}</td>
                                    <td class="px-4 py-3.5 text-right font-semibold text-gray-900 whitespace-nowrap">MWK {{ number_format((float) $claim->total_amount, 2) }}</td>
                                    <td class="px-4 py-3.5 text-gray-500 whitespace-nowrap">{{ $claim->submitted_at->diffForHumans() }}</td>
                                    <td class="px-5 sm:px-6 py-3.5 text-right whitespace-nowrap">
                                        <a href="{{ route('hod.approvals.show', $claim) }}" class="min-h-11 inline-flex items-center bg-[#1c1669] hover:bg-[#15114f] text-white text-xs font-semibold px-3 rounded-md transition">Review</a>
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
