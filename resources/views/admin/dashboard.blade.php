<x-app-layout title="Admin">

    <div class="bg-white rounded-xl p-5 sm:p-6 border border-gray-100">
        <h1 class="text-xl font-bold text-gray-900">Admin</h1>
        <p class="text-sm text-gray-500 mt-1">A read-only summary of users, claims and system setup.</p>
    </div>

    <div>
        <h2 class="text-base font-semibold text-gray-900 mb-3">Users</h2>
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-5">
            @foreach ($users as $label => $count)
                <div class="bg-white rounded-xl p-5 border border-gray-100">
                    <p class="text-sm text-gray-500">{{ $label }}</p>
                    <p class="text-2xl font-bold text-gray-900 mt-1">{{ number_format($count) }}</p>
                </div>
            @endforeach
            <div class="bg-white rounded-xl p-5 border border-gray-100">
                <p class="text-sm text-gray-500">Invites not accepted</p>
                <p class="text-2xl font-bold text-gray-900 mt-1">{{ number_format($pendingInvites) }}</p>
            </div>
        </div>
    </div>

    <div>
        <h2 class="text-base font-semibold text-gray-900 mb-3">Claims by status</h2>
        <div class="grid grid-cols-2 sm:grid-cols-3 gap-5">
            @foreach ($claims as $label => $count)
                <div class="bg-white rounded-xl p-5 border border-gray-100">
                    <p class="text-sm text-gray-500">{{ $label }}</p>
                    <p class="text-2xl font-bold text-gray-900 mt-1">{{ number_format($count) }}</p>
                </div>
            @endforeach
        </div>
    </div>

    <div>
        <h2 class="text-base font-semibold text-gray-900 mb-3">Setup health</h2>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
            @foreach ($health as $item)
                <a href="{{ route($item['route']) }}" class="bg-white rounded-xl p-5 border border-gray-100 hover:border-[#1c1669]/30 transition-colors block">
                    <p class="text-sm text-gray-500">{{ $item['label'] }}</p>
                    <p class="text-sm font-semibold mt-1 {{ $item['ok'] ? 'text-green-700' : 'text-amber-700' }}">{{ $item['ok'] ? 'OK' : 'Needs attention' }}</p>
                    <p class="text-sm text-gray-600 mt-1 break-words">{{ $item['detail'] }}</p>
                </a>
            @endforeach
        </div>
    </div>

    <div>
        <h2 class="text-base font-semibold text-gray-900 mb-3">Settings</h2>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
            <a href="{{ route('admin.rates.index') }}" class="bg-white rounded-xl p-5 border border-gray-100 hover:border-[#1c1669]/30 transition-colors flex items-center gap-3 min-h-11">
                <span class="material-symbols-outlined text-[#1c1669]">payments</span>
                <span class="text-sm font-semibold text-gray-900">Hourly rates</span>
            </a>
            <a href="{{ route('admin.semesters.index') }}" class="bg-white rounded-xl p-5 border border-gray-100 hover:border-[#1c1669]/30 transition-colors flex items-center gap-3 min-h-11">
                <span class="material-symbols-outlined text-[#1c1669]">calendar_month</span>
                <span class="text-sm font-semibold text-gray-900">Semesters</span>
            </a>
            <a href="{{ route('admin.periods.index') }}" class="bg-white rounded-xl p-5 border border-gray-100 hover:border-[#1c1669]/30 transition-colors flex items-center gap-3 min-h-11">
                <span class="material-symbols-outlined text-[#1c1669]">event_busy</span>
                <span class="text-sm font-semibold text-gray-900">Non-teaching days</span>
            </a>
        </div>
    </div>
</x-app-layout>
