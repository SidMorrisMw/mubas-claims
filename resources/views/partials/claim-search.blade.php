{{--
    GET search box for a claim list. Expects $action and $q; $status (all,
    approved, rejected, paid) adds the status select used on history.
--}}
@php
    $filtering = $q !== '' || (($status ?? 'all') !== 'all');
    $field = 'w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition';
@endphp

<form method="GET" action="{{ $action }}" class="bg-white rounded-xl border border-gray-100 p-4 sm:p-5 flex flex-col sm:flex-row gap-3 sm:items-end">
    <div class="flex-1 min-w-0">
        <label for="claim-search" class="text-sm text-gray-700 block mb-1.5">Search</label>
        <input type="search" id="claim-search" name="q" value="{{ $q }}" maxlength="100" placeholder="{{ $placeholder ?? 'Lecturer name, CLM- or APR- reference, or payment reference' }}" class="{{ $field }}">
    </div>

    @isset($status)
        <div class="sm:w-44">
            <label for="claim-status" class="text-sm text-gray-700 block mb-1.5">Status</label>
            <select id="claim-status" name="status" class="{{ $field }}">
                @foreach (($statusOptions ?? ['all' => 'All', 'approved' => 'Approved', 'rejected' => 'Rejected', 'paid' => 'Paid']) as $value => $label)
                    <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
    @endisset

    <div class="flex gap-2">
        <button type="submit" class="min-h-11 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold px-5 rounded-md transition cursor-pointer">Search</button>
        @if ($filtering)
            <a href="{{ $action }}" class="min-h-11 inline-flex items-center justify-center bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 rounded-md transition">Clear</a>
        @endif
    </div>
</form>
