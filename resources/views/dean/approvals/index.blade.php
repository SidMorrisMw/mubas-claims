@php
    $hoursFmt = fn ($h) => rtrim(rtrim(number_format((float) $h, 1), '0'), '.') ?: '0';
@endphp

<x-app-layout title="Claims to review">

    <div class="bg-white rounded-xl p-5 sm:p-6 border border-gray-100">
        <p class="text-xs text-gray-500">Dean &middot; {{ auth()->user()->school_code ?? '—' }}</p>
        <h1 class="text-xl font-bold text-gray-900 mt-0.5">Claims to review</h1>
        <p class="text-sm text-gray-500 mt-1">Check the HOD's approval and the hours on each Form R.2704 before sending it to Finance.</p>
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

    {{-- School overview: this Dean's own school only, ignoring the search. --}}
    @php $overview = $dashboard; @endphp
    <section class="bg-white rounded-xl border border-gray-100">
        <div class="px-5 sm:px-6 py-4 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <h2 class="text-sm font-semibold text-gray-900">Your school</h2>
            @if ($overview->semesters->isNotEmpty())
                <form method="GET" action="{{ route('dean.approvals') }}" class="flex flex-col sm:flex-row gap-2 sm:items-center w-full sm:w-auto">
                    @if ($q !== '')
                        <input type="hidden" name="q" value="{{ $q }}">
                    @endif
                    <label for="semester" class="sr-only">Semester</label>
                    <select id="semester" name="semester" class="semester-select min-h-11 min-w-0 w-full sm:w-auto sm:min-w-[18rem] flex-1 sm:flex-none bg-[#eef1f8] border border-transparent rounded-md pl-3 pr-10 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25">
                        @foreach ($overview->semesters as $semester)
                            <option value="{{ $semester['id'] }}" @selected($overview->selectedSemester && $overview->selectedSemester['id'] === $semester['id'])>{{ $semester['label'] }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="min-h-11 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 rounded-md transition cursor-pointer">Show</button>
                </form>
            @endif
        </div>

        <div class="p-5 sm:p-6 space-y-6">
            <div>
                <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500">Departments{{ $overview->selectedSemester ? ', '.$overview->selectedSemester['label'] : '' }}</h3>
                @if ($overview->departments->isEmpty())
                    <p class="text-sm text-gray-600 mt-2">No claims have been submitted from your school yet.</p>
                @else
                    {{-- Below sm: one card per department --}}
                    <div class="sm:hidden mt-2 divide-y divide-gray-100">
                        @foreach ($overview->departments as $row)
                            <div class="py-3 text-sm">
                                <p class="font-medium text-gray-900">@include('partials.department-label', ['code' => $row['code'] ?? null, 'name' => $row['name']])</p>
                                <p class="text-gray-600">{{ $row['claims'] }} claims &middot; {{ $hoursFmt($row['hours']) }} hrs &middot; MWK {{ number_format($row['amount'], 2) }}</p>
                                <p class="text-xs text-gray-500">Submitted {{ $row['submitted'] }}, awaiting you {{ $row['awaiting_dean'] }}, approved by Dean {{ $row['dean_approved'] }}, paid {{ $row['paid'] }}, rejected {{ $row['rejected'] }}</p>
                            </div>
                        @endforeach
                        <div class="py-3 text-sm font-medium text-gray-900">All departments: {{ $overview->totals['claims'] }} claims &middot; {{ $hoursFmt($overview->totals['hours']) }} hrs &middot; MWK {{ number_format($overview->totals['amount'], 2) }}</div>
                    </div>

                    <div class="hidden sm:block mt-2">
                        <table class="w-full text-left text-sm">
                            <thead class="text-gray-500 text-xs border-b border-gray-100">
                                <tr>
                                    <th class="py-2 pr-3 font-medium">Department</th>
                                    <th class="py-2 px-2 font-medium text-right">Claims</th>
                                    <th class="py-2 px-2 font-medium text-right">Hours</th>
                                    <th class="py-2 px-2 font-medium text-right">Amount</th>
                                    <th class="py-2 px-2 font-medium text-right">Submitted</th>
                                    <th class="py-2 px-2 font-medium text-right">Awaiting you</th>
                                    <th class="py-2 px-2 font-medium text-right">Approved by Dean</th>
                                    <th class="py-2 px-2 font-medium text-right">Paid</th>
                                    <th class="py-2 pl-2 font-medium text-right">Rejected</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($overview->departments as $row)
                                    <tr>
                                        <td class="py-2 pr-3 text-gray-900 break-words">@include('partials.department-label', ['code' => $row['code'] ?? null, 'name' => $row['name']])</td>
                                        <td class="py-2 px-2 text-right">{{ $row['claims'] }}</td>
                                        <td class="py-2 px-2 text-right">{{ $hoursFmt($row['hours']) }}</td>
                                        <td class="py-2 px-2 text-right whitespace-nowrap">{{ number_format($row['amount'], 2) }}</td>
                                        <td class="py-2 px-2 text-right">{{ $row['submitted'] }}</td>
                                        <td class="py-2 px-2 text-right">{{ $row['awaiting_dean'] }}</td>
                                        <td class="py-2 px-2 text-right">{{ $row['dean_approved'] }}</td>
                                        <td class="py-2 px-2 text-right">{{ $row['paid'] }}</td>
                                        <td class="py-2 pl-2 text-right">{{ $row['rejected'] }}</td>
                                    </tr>
                                @endforeach
                                <tr class="font-medium text-gray-900">
                                    <td class="py-2 pr-3">All departments</td>
                                    <td class="py-2 px-2 text-right">{{ $overview->totals['claims'] }}</td>
                                    <td class="py-2 px-2 text-right">{{ $hoursFmt($overview->totals['hours']) }}</td>
                                    <td class="py-2 px-2 text-right whitespace-nowrap">{{ number_format($overview->totals['amount'], 2) }}</td>
                                    <td class="py-2 px-2 text-right">{{ $overview->departments->sum('submitted') }}</td>
                                    <td class="py-2 px-2 text-right">{{ $overview->departments->sum('awaiting_dean') }}</td>
                                    <td class="py-2 px-2 text-right">{{ $overview->departments->sum('dean_approved') }}</td>
                                    <td class="py-2 px-2 text-right">{{ $overview->departments->sum('paid') }}</td>
                                    <td class="py-2 pl-2 text-right">{{ $overview->departments->sum('rejected') }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div>
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500">Committed spend, approved and not yet paid</h3>
                    @if ($overview->committed->isEmpty())
                        <p class="text-sm text-gray-600 mt-2">Nothing is approved and waiting for payment.</p>
                    @else
                        <ul class="mt-2 divide-y divide-gray-100 text-sm">
                            @foreach ($overview->committed as $row)
                                <li class="flex justify-between gap-3 py-2"><span class="text-gray-900 break-words min-w-0">@include('partials.department-label', ['code' => $row['code'] ?? null, 'name' => $row['name']])</span><span class="shrink-0 text-gray-700">MWK {{ number_format($row['amount'], 2) }}</span></li>
                            @endforeach
                            <li class="flex justify-between gap-3 py-2 font-medium text-gray-900"><span>Total</span><span class="shrink-0">MWK {{ number_format($overview->committedTotal, 2) }}</span></li>
                        </ul>
                    @endif
                </div>

                <div>
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500">Amount paid, last 6 months</h3>
                    @include('partials.monthly-paid-bars', ['months' => $overview->monthlyPaid, 'max' => $overview->maxMonthlyPaid, 'scope' => 'in your school '])
                </div>
            </div>

            <div>
                <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500">Hours by duty type{{ $overview->selectedSemester ? ', '.$overview->selectedSemester['label'] : '' }}</h3>
                @php
                    $typeHours = $overview->hoursByType;
                    $typeTotal = array_sum($typeHours);
                    $typeStyle = ['teaching' => ['Teaching', 'bg-[#1c1669]'], 'marking' => ['Marking', 'bg-[#148bc2]'], 'invigilation' => ['Invigilation', 'bg-green-600'], 'odel' => ['ODeL', 'bg-amber-500'], 'other' => ['Other', 'bg-gray-400']];
                @endphp
                @if ($typeTotal <= 0)
                    <p class="text-sm text-gray-600 mt-2">No hours have been claimed in this semester.</p>
                @else
                    <div class="mt-2 flex h-4 w-full overflow-hidden rounded bg-[#eef1f8]">
                        @foreach ($typeStyle as $key => [$label, $color])
                            @if ($typeHours[$key] > 0)
                                <span class="{{ $color }} h-4" style="width: {{ round($typeHours[$key] / $typeTotal * 100, 1) }}%" title="{{ $label }}: {{ $hoursFmt($typeHours[$key]) }} hrs"></span>
                            @endif
                        @endforeach
                    </div>
                    <ul class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm text-gray-600">
                        @foreach ($typeStyle as $key => [$label, $color])
                            @if ($typeHours[$key] > 0)
                                <li class="flex items-center gap-1.5"><span class="inline-block w-3 h-3 rounded-sm {{ $color }}"></span>{{ $label }} {{ $hoursFmt($typeHours[$key]) }} hrs</li>
                            @endif
                        @endforeach
                    </ul>
                @endif
            </div>

            <div>
                <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500">Waiting for you, by days since HOD approval</h3>
                @if ($overview->ageing->isEmpty())
                    <p class="text-sm text-gray-600 mt-2">No claim is waiting on you.</p>
                @else
                    @php $overdueCount = $overview->ageing->where('overdue', true)->count(); @endphp
                    <details class="mt-1">
                        <summary class="min-h-11 flex items-center gap-1 cursor-pointer text-sm text-gray-900">
                            <span class="material-symbols-outlined text-base text-gray-500">expand_more</span>
                            {{ $overview->ageing->count() }} claim{{ $overview->ageing->count() === 1 ? '' : 's' }} waiting, {{ $overdueCount }} over 7 days
                        </summary>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach ($overview->ageing as $row)
                            <li class="flex items-center justify-between gap-3 py-2">
                                <span class="min-w-0 break-words text-gray-900">{{ $row['reference'] }} <span class="text-gray-500">{{ $row['lecturer'] }}, @include('partials.department-label', ['code' => $row['department_code'] ?? null, 'name' => $row['department']])</span></span>
                                <span class="shrink-0 {{ $row['overdue'] ? 'text-amber-800 bg-amber-50 font-medium px-2 py-0.5 rounded-full' : 'text-gray-600' }}">{{ $row['days'] }} day{{ $row['days'] === 1 ? '' : 's' }}{{ $row['overdue'] ? ', over 7' : '' }}</span>
                            </li>
                        @endforeach
                    </ul>
                    </details>
                @endif
            </div>
        </div>
    </section>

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
                    <p class="text-sm text-gray-600 max-w-sm">Nothing is waiting on you right now. Claims will appear here once a Head of Department in your school approves one.</p>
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
