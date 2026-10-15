@php
    $field = 'w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition';
    $filtering = $q !== '' || $group !== 'all' || $from !== '' || $to !== '';
@endphp

<x-app-layout title="Audit log">

    <div class="bg-white rounded-xl p-5 sm:p-6 border border-gray-100">
        <h1 class="text-xl font-bold text-gray-900">Audit log</h1>
        <p class="text-sm text-gray-500 mt-1">Changes made by administrators, newest first. Dates and times are Blantyre time.</p>
    </div>

    <form method="GET" action="{{ route('admin.audit.index') }}" class="bg-white rounded-xl border border-gray-100 p-4 sm:p-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 lg:items-end">
        <div class="lg:col-span-2">
            <label for="audit-search" class="text-sm text-gray-700 block mb-1.5">Search</label>
            <input type="search" id="audit-search" name="q" value="{{ $q }}" maxlength="100" placeholder="Person or summary" class="{{ $field }}">
        </div>
        <div>
            <label for="audit-group" class="text-sm text-gray-700 block mb-1.5">Type</label>
            <select id="audit-group" name="group" class="{{ $field }}">
                <option value="all">All changes</option>
                @foreach (\App\Services\AuditLog::GROUPS as $key => [$label])
                    <option value="{{ $key }}" @selected($group === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="audit-from" class="text-sm text-gray-700 block mb-1.5">From</label>
            <input type="date" id="audit-from" name="from" value="{{ $from }}" class="{{ $field }}">
        </div>
        <div>
            <label for="audit-to" class="text-sm text-gray-700 block mb-1.5">To</label>
            <input type="date" id="audit-to" name="to" value="{{ $to }}" class="{{ $field }}">
        </div>
        <div class="flex gap-2 sm:col-span-2 lg:col-span-5">
            <button type="submit" class="min-h-11 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold px-5 rounded-md transition cursor-pointer">Filter</button>
            @if ($filtering)
                <a href="{{ route('admin.audit.index') }}" class="min-h-11 inline-flex items-center justify-center bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 rounded-md transition">Clear</a>
            @endif
        </div>
    </form>

    <section class="bg-white rounded-xl border border-gray-100">
        @if ($entries->isEmpty())
            <div class="p-6 sm:p-8 text-center">
                <p class="text-sm text-gray-600">
                    @if ($q !== '')
                        No entries match "{{ $q }}".
                    @elseif ($filtering)
                        No entries match these filters.
                    @else
                        Nothing has been recorded yet.
                    @endif
                </p>
            </div>
        @else
            <div class="divide-y divide-gray-100">
                @foreach ($entries as $entry)
                    <div class="px-5 sm:px-6 py-4 flex flex-col sm:flex-row sm:items-start sm:justify-between gap-1 sm:gap-6">
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-gray-900 break-words">{{ $entry->summary }}</p>
                            <p class="text-xs text-gray-500 mt-0.5">By {{ $entry->actor?->name ?? 'a removed user' }} <span class="text-gray-300">|</span> {{ $entry->action }}</p>
                        </div>
                        <p class="text-xs text-gray-500 shrink-0">{{ $entry->created_at->timezone(\App\Services\ClaimDay::TIMEZONE)->format('d M Y, H:i') }}</p>
                    </div>
                @endforeach
            </div>

            @include('partials.pager', ['paginator' => $entries])
        @endif
    </section>

</x-app-layout>
