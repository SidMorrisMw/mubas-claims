@php
    $statusClasses = [
        'Paid' => 'bg-green-50 text-green-700',
        'With HOD' => 'bg-amber-50 text-amber-700',
    ];
@endphp

<x-app-layout title="Payment Claims">
    <div class="bg-white rounded-xl p-5 sm:p-6 border border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <p class="text-xs text-gray-500">September 2025 claim cycle</p>
            <h1 class="text-xl font-bold text-gray-900 mt-0.5">Welcome back, {{ explode(' ', auth()->user()->name)[0] }}</h1>
            <p class="text-sm text-gray-500 mt-1">Check your timetable hours, submit a claim, and follow it through approval.</p>
        </div>
        <a href="{{ route('lecturer.claims.create') }}" class="bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold px-4 py-2.5 rounded-md transition shrink-0 text-center">Start a new claim</a>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
        <div class="bg-white rounded-xl p-5 border border-gray-100">
            <p class="text-xs text-gray-500">Hours this cycle</p>
            <p class="text-2xl font-bold text-gray-900 mt-1">{{ $stats['hours_this_cycle'] }}</p>
            <p class="text-xs text-gray-400 mt-1">{{ $stats['hours_breakdown'] }}</p>
        </div>
        <div class="bg-white rounded-xl p-5 border border-gray-100">
            <p class="text-xs text-gray-500">Claim value pending</p>
            <p class="text-2xl font-bold text-gray-900 mt-1">{{ $stats['pending_value'] }}</p>
            <p class="text-xs text-gray-400 mt-1">Locked at submission</p>
        </div>
        <div class="bg-white rounded-xl p-5 border border-gray-100">
            <p class="text-xs text-gray-500">Paid this year</p>
            <p class="text-2xl font-bold text-gray-900 mt-1">{{ $stats['paid_this_year'] }}</p>
            <p class="text-xs text-gray-400 mt-1">Across {{ $stats['paid_claims_count'] }} claims</p>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 items-start">

        <div class="lg:col-span-2 space-y-5">

            <section class="bg-white rounded-xl border border-gray-100 overflow-hidden">
                <div class="flex items-center justify-between px-5 sm:px-6 py-4 border-b border-gray-100">
                    <h2 class="text-sm font-semibold text-gray-900">Your claims</h2>
                    <a href="{{ route('lecturer.claims.create') }}" class="text-sm text-[#148bc2] hover:underline font-medium">New claim</a>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm whitespace-nowrap">
                        <thead class="bg-[#f7f9fd] text-gray-500 text-xs border-b border-gray-100">
                            <tr>
                                <th class="px-5 sm:px-6 py-3 font-medium">Claim</th>
                                <th class="px-4 py-3 font-medium">Period</th>
                                <th class="px-4 py-3 font-medium text-right">Amount</th>
                                <th class="px-4 py-3 font-medium">Status</th>
                                <th class="px-5 sm:px-6 py-3 font-medium text-right">&nbsp;</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($claims as $claim)
                                <tr class="hover:bg-gray-50/70 transition">
                                    <td class="px-5 sm:px-6 py-3.5 font-semibold text-gray-900">{{ $claim['id'] }}</td>
                                    <td class="px-4 py-3.5 text-gray-600">{{ $claim['period'] }}</td>
                                    <td class="px-4 py-3.5 text-right font-semibold text-gray-900">{{ $claim['amount'] }}</td>
                                    <td class="px-4 py-3.5"><span class="{{ $statusClasses[$claim['status']] ?? 'bg-gray-100 text-gray-700' }} text-xs font-medium px-2.5 py-1 rounded-full">{{ $claim['status'] }}</span></td>
                                    <td class="px-5 sm:px-6 py-3.5 text-right"><a href="{{ route('lecturer.claims.track') }}" class="text-[#148bc2] hover:underline font-medium">{{ $claim['status'] === 'Paid' ? 'View' : 'Track' }}</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="bg-white rounded-xl p-5 sm:p-6 border border-gray-100">
                <h2 class="text-sm font-semibold text-gray-900">How a claim moves</h2>
                <p class="text-sm text-gray-500 mt-1 mb-5">Every claim follows the same route. You can see where yours sits at any time.</p>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-sm">
                    <div class="border border-gray-100 rounded-lg p-4">
                        <span class="material-symbols-outlined text-[#1c1669] text-xl">sync</span>
                        <h4 class="font-semibold text-gray-900 mt-2">Hours come from the timetable</h4>
                        <p class="text-gray-500 text-xs mt-1 leading-relaxed">Your scheduled sessions are already listed, so you only confirm what you taught.</p>
                    </div>
                    <div class="border border-gray-100 rounded-lg p-4">
                        <span class="material-symbols-outlined text-[#1c1669] text-xl">assignment_turn_in</span>
                        <h4 class="font-semibold text-gray-900 mt-2">Add extra duties</h4>
                        <p class="text-gray-500 text-xs mt-1 leading-relaxed">Marking, invigilation and consultations are added with their own rates.</p>
                    </div>
                    <div class="border border-gray-100 rounded-lg p-4">
                        <span class="material-symbols-outlined text-[#1c1669] text-xl">lock</span>
                        <h4 class="font-semibold text-gray-900 mt-2">Totals lock on submission</h4>
                        <p class="text-gray-500 text-xs mt-1 leading-relaxed">Later rate changes never alter a claim you have already sent.</p>
                    </div>
                </div>
            </section>

        </div>

        <aside class="bg-white rounded-xl border border-gray-100">
            <div class="px-5 py-4 border-b border-gray-100">
                <h2 class="text-sm font-semibold text-gray-900">Your details</h2>
            </div>
            <div class="p-5 space-y-4 text-sm">
                <div>
                    <p class="text-xs text-gray-500">Department</p>
                    <p class="font-medium text-gray-900">{{ auth()->user()->department_code ?? '—' }}</p>
                </div>
                <div>
                    <p class="text-xs text-gray-500">Qualification tier</p>
                    <p class="font-medium text-gray-900">{{ auth()->user()->qualification ?? '—' }}</p>
                </div>
                <div>
                    <p class="text-xs text-gray-500">Lecturing rate</p>
                    <p class="font-medium text-gray-900">MWK 25,000 per hour</p>
                </div>
                <div class="pt-4 border-t border-gray-100">
                    <p class="text-xs text-gray-500 mb-2">Modules assigned</p>
                    <div class="space-y-2">
                        @foreach ($modules as $module)
                            <div class="bg-[#f7f9fd] rounded-md p-3">
                                <p class="font-medium text-gray-900">{{ $module['code'] }} &middot; {{ $module['name'] }}</p>
                                <p class="text-xs text-gray-500 mt-0.5">{{ $module['group'] }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </aside>

    </div>
</x-app-layout>
