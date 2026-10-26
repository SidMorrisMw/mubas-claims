@php
    $claim = $data->claim;
@endphp

<div class="bg-white rounded-xl border border-gray-100 p-5 sm:p-6">
    <p class="text-xs text-gray-500">{{ $claim->period_type === 'semester' ? 'Full semester claim' : 'Monthly claim' }}</p>
    <h2 class="text-lg font-bold text-gray-900 mt-0.5 break-words">{{ $claim->period_label ?? ($claim->period_start->format('d M Y').' - '.$claim->period_end->format('d M Y')) }}</h2>
    <p class="text-sm text-gray-500 mt-1">{{ $claim->period_start->format('d M Y') }} &ndash; {{ $claim->period_end->format('d M Y') }}</p>
</div>

@if ($data->markingElsewhere->isNotEmpty())
    <div class="bg-amber-50 border border-amber-100 text-amber-800 text-sm rounded-xl px-4 py-3" data-marking-elsewhere>
        Marking is already on {{ $data->markingElsewhere->map(fn ($m) => $m['reference'].' ('.$m['scripts'].' scripts)')->implode(', ') }}. Marking is not checked for repeats, so claim only scripts not already claimed there.
    </div>
@endif

<x-non-teaching-callout :sessions="$data->overriddenSessions" />

@if ($data->months)
    @include('partials.semester-months', ['data' => $data])
@else
<div class="bg-white rounded-xl border border-gray-100 overflow-hidden">
    <div class="px-5 sm:px-6 py-4 border-b border-gray-100">
        <h3 class="text-sm font-semibold text-gray-900">Teaching sessions</h3>
        <p class="text-sm text-gray-500 mt-0.5">
            {{ $data->confirmedSessions->count() }} session{{ $data->confirmedSessions->count() === 1 ? '' : 's' }}
            @if ($data->moduleSummaries->isNotEmpty())
                across {{ $data->moduleSummaries->count() }} module{{ $data->moduleSummaries->count() === 1 ? '' : 's' }}
            @endif
        </p>
    </div>

    @if ($data->moduleSummaries->isEmpty())
        <p class="px-5 sm:px-6 py-4 text-sm text-gray-500">No confirmed teaching sessions.</p>
    @else
        <div class="divide-y divide-gray-100">
            @foreach ($data->moduleSummaries as $module)
                <div class="flex items-center justify-between gap-3 px-5 sm:px-6 py-3">
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-gray-900 break-words">{{ $module['module_name'] ?? $module['module_code'] ?? 'Not set' }}</p>
                        <p class="text-xs text-gray-500 mt-0.5">{{ $module['session_count'] }} session{{ $module['session_count'] === 1 ? '' : 's' }}</p>
                    </div>
                    <p class="text-sm font-medium text-gray-700 shrink-0 whitespace-nowrap">{{ rtrim(rtrim(number_format($module['hours'], 1), '0'), '.') ?: '0' }} hrs</p>
                </div>
            @endforeach
        </div>

        <details class="border-t border-gray-100 group">
            <summary class="px-5 sm:px-6 py-3 text-sm text-[#148bc2] font-semibold cursor-pointer select-none min-h-11 flex items-center">
                <span class="group-open:hidden">Show all {{ $data->confirmedSessions->count() }} sessions</span>
                <span class="hidden group-open:inline">Hide individual sessions</span>
            </summary>
            <div class="divide-y divide-gray-100 border-t border-gray-100">
                @foreach ($data->confirmedSessions as $session)
                    <div class="px-5 sm:px-6 py-2.5 text-sm flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-gray-900">{{ $session->session_date?->format('D, d M Y') }} <span class="text-gray-400">&middot;</span> {{ $session->time ?? 'Time not set' }}</p>
                            <p class="text-gray-500 text-xs break-words mt-0.5">{{ $session->module_name ?? $session->module_code ?? 'Not set' }} &middot; {{ $session->class_code ?? '—' }}</p>
                        </div>
                        <div class="text-right shrink-0">
                            <p class="text-gray-700 font-medium whitespace-nowrap">{{ $session->hours }} hrs</p>
                            @if (filled($session->override_reason))
                                <span class="inline-block bg-amber-50 text-amber-700 text-xs font-medium px-2 py-0.5 rounded-full mt-0.5" title="{{ $session->override_period_name }}: {{ $session->override_reason }}">Non-teaching day</span>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </details>
    @endif
</div>

@include('partials.marking-summary', [
    'markingDuties' => $data->markingDuties,
    'markingScripts' => $data->markingScripts,
    'markingHours' => $data->markingHours,
    'scriptsPerHour' => $data->scriptsPerHour,
    'showEvidence' => true,
    'claim' => $claim,
])

@if ($data->duties->isNotEmpty())
    <div class="bg-white rounded-xl border border-gray-100 overflow-hidden">
        <div class="px-5 sm:px-6 py-4 border-b border-gray-100">
            <h3 class="text-sm font-semibold text-gray-900">Extra duties</h3>
            <p class="text-sm text-gray-500 mt-0.5">{{ $data->duties->count() }} dut{{ $data->duties->count() === 1 ? 'y' : 'ies' }}</p>
        </div>
        <div class="divide-y divide-gray-100">
            @foreach ($data->duties as $duty)
                <div class="px-5 sm:px-6 py-3">
                    <div class="flex items-start justify-between gap-3">
                        <p class="text-sm font-medium text-gray-900">{{ $duty->invigilation_type ? $duty->invigilation_type->dutyLabel() : $duty->activity_type->label() }}</p>
                        <p class="text-sm font-medium text-gray-700 shrink-0 whitespace-nowrap">{{ $duty->hours }} hrs</p>
                    </div>
                    @if ($duty->description)
                        <p class="text-sm text-gray-600 mt-0.5 break-words">{{ $duty->description }}</p>
                    @endif
                    @if ($duty->session_date)
                        <p class="text-xs text-gray-500 mt-1">{{ $duty->session_date->format('d M Y') }}</p>
                    @endif
                    @if ($duty->script_count)
                        <p class="text-xs text-gray-500 mt-1">{{ $duty->script_count }} scripts</p>
                    @endif
                    @if ($duty->evidence_path)
                        <a href="{{ route('claims.evidence', [$claim, $duty]) }}" target="_blank" rel="noopener" class="text-xs text-[#148bc2] font-semibold underline">{{ $duty->evidence_filename ?? 'View evidence' }}</a>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
@endif

@if ($data->odelSessions->isNotEmpty())
    <div class="bg-white rounded-xl border border-gray-100 overflow-hidden">
        <div class="px-5 sm:px-6 py-4 border-b border-gray-100">
            <h3 class="text-sm font-semibold text-gray-900">ODeL sessions</h3>
            <p class="text-sm text-gray-500 mt-0.5">{{ $data->odelSessions->count() }} session{{ $data->odelSessions->count() === 1 ? '' : 's' }}</p>
        </div>
        <div class="divide-y divide-gray-100">
            @foreach ($data->odelSessions as $odel)
                <div class="px-5 sm:px-6 py-3">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <span class="inline-block bg-indigo-50 text-[#1c1669] text-xs font-semibold px-2 py-0.5 rounded-full">ODeL</span>
                            <p class="text-sm font-medium text-gray-900 mt-1 break-words">{{ $odel->module_name ?? $odel->module_code ?? 'Module not set' }}</p>
                            <p class="text-xs text-gray-500 mt-0.5">{{ $odel->module_code }}{{ $odel->class_code ? ' · '.$odel->class_code : '' }}</p>
                        </div>
                        <p class="text-sm font-medium text-gray-700 shrink-0 whitespace-nowrap">{{ $odel->hours }} hrs</p>
                    </div>
                    @if ($odel->description)
                        <p class="text-sm text-gray-600 mt-1 break-words">{{ $odel->description }}</p>
                    @endif
                    @if ($odel->session_date)
                        <p class="text-xs text-gray-500 mt-1">{{ $odel->session_date->format('d M Y') }}</p>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
@endif

@endif

@if ($data->classSummaries->isNotEmpty())
    <div class="bg-white rounded-xl border border-gray-100 overflow-hidden">
        <div class="px-5 sm:px-6 py-4 border-b border-gray-100">
            <h3 class="text-sm font-semibold text-gray-900">Student counts</h3>
        </div>
        <div class="divide-y divide-gray-100">
            @foreach ($data->classSummaries as $class)
                <div class="flex items-center justify-between gap-3 px-5 sm:px-6 py-3">
                    <div class="min-w-0">
                        <p class="text-sm text-gray-900 break-words">{{ $class['module_name'] ?? $class['module_code'] }}</p>
                        <p class="text-xs text-gray-500 mt-0.5">{{ $class['class_code'] }}</p>
                    </div>
                    <p class="text-sm font-medium text-gray-700 shrink-0">{{ $class['student_count'] ?? '—' }}</p>
                </div>
            @endforeach
        </div>
    </div>
@endif

<div class="bg-white rounded-xl border border-gray-100 p-5 sm:p-6">
    <h3 class="text-sm font-semibold text-gray-900 mb-3">Rate</h3>
    @if ($data->rateError)
        <p class="text-sm text-amber-700">{{ $data->rateError }}</p>
    @else
        <div class="flex items-center justify-between gap-3 text-sm">
            <span class="text-gray-500">{{ $data->qualificationLabel }}</span>
            <span class="font-medium text-gray-900 whitespace-nowrap">MWK {{ number_format((float) $data->ratePerHour, 2) }} / hr</span>
        </div>
    @endif
</div>

<div class="bg-white rounded-xl border border-gray-100 p-5 sm:p-6">
    <h3 class="text-sm font-semibold text-gray-900 mb-3">Paid to</h3>
    @if ($data->hasBankDetails())
        <dl class="space-y-1.5 text-sm">
            <div class="flex justify-between gap-3"><dt class="text-gray-500">Bank</dt><dd class="text-gray-900 text-right break-words">{{ $data->bankName }}</dd></div>
            <div class="flex justify-between gap-3"><dt class="text-gray-500">Branch</dt><dd class="text-gray-900 text-right break-words">{{ $data->bankBranch }}</dd></div>
            <div class="flex justify-between gap-3"><dt class="text-gray-500">Account number</dt><dd class="text-gray-900 text-right">{{ $data->maskedAccountNumber() }}</dd></div>
            <div class="flex justify-between gap-3"><dt class="text-gray-500">Account holder</dt><dd class="text-gray-900 text-right break-words">{{ $data->accountHolderName }}</dd></div>
        </dl>
    @else
        <p class="text-sm text-amber-700">No bank details on file.</p>
    @endif
</div>

<div class="bg-white rounded-xl border border-gray-100 p-5 sm:p-6">
    <p class="text-sm text-gray-500">Total</p>
    <p class="text-3xl font-bold text-[#1c1669] mt-1 break-words">{{ $data->totalAmount !== null ? 'MWK '.number_format($data->totalAmount, 2) : '—' }}</p>
    <p class="text-sm text-gray-500 mt-1">{{ rtrim(rtrim(number_format($data->totalHours, 1), '0'), '.') ?: '0' }} hours total</p>
</div>
