<x-app-layout title="New claim">

    <div class="bg-white rounded-xl p-5 sm:p-6 border border-gray-100">
        <h1 class="text-xl font-bold text-gray-900">New claim</h1>
        <p class="text-sm text-gray-500 mt-1">Choose the period you're claiming for. We'll pull in your scheduled sessions for you to confirm.</p>
    </div>

    @if ($notLinked)
        <div class="bg-white rounded-xl border border-gray-100 p-8 sm:p-10 flex flex-col items-center text-center gap-3 max-w-lg mx-auto">
            <span class="material-symbols-outlined text-4xl text-[#1c1669]">link_off</span>
            <h2 class="text-lg font-bold text-gray-900">Your account isn't linked to the timetable system yet</h2>
            <p class="text-sm text-gray-600">Contact your Head of Department so they can link your account before starting a claim.</p>
        </div>
    @elseif ($allTaken)
        <div class="bg-white rounded-xl border border-gray-100 p-8 sm:p-10 flex flex-col items-center text-center gap-3 max-w-lg mx-auto">
            <span class="material-symbols-outlined text-4xl text-[#1c1669]">event_available</span>
            <h2 class="text-lg font-bold text-gray-900">You already have a claim for every period</h2>
            <p class="text-sm text-gray-600">There is no period left to start a new claim for. Open My claims to follow or continue the ones you have.</p>
            <a href="{{ route('lecturer.dashboard') }}" class="min-h-11 inline-flex items-center justify-center bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold px-5 rounded-md transition mt-2">My claims</a>
        </div>
    @elseif ($periods->isEmpty())
        <div class="bg-white rounded-xl border border-gray-100 p-8 sm:p-10 flex flex-col items-center text-center gap-3 max-w-lg mx-auto">
            <span class="material-symbols-outlined text-4xl text-[#1c1669]">event_busy</span>
            <h2 class="text-lg font-bold text-gray-900">No claimable periods found</h2>
            <p class="text-sm text-gray-600">We couldn't find any semester you're scheduled to teach in. Try again after the next timetable sync, or contact your Head of Department.</p>
        </div>
    @else
        @php
            $months = $periods->where('type', 'monthly');
            $semesters = $periods->where('type', 'semester');
        @endphp

        <div class="bg-white rounded-xl border border-gray-100 max-w-xl">
            <div class="px-5 sm:px-6 py-4 border-b border-gray-100">
                <h2 class="text-sm font-semibold text-gray-900">Claim period</h2>
                <p class="text-sm text-gray-500 mt-0.5">Pick a specific month, or claim a whole semester at once.</p>
            </div>

            <form method="GET" action="{{ route('lecturer.claims.sessions') }}" id="period-form" class="p-5 sm:p-6 space-y-4">
                <div class="space-y-1.5">
                    <label for="period" class="text-sm text-gray-700 block">Period</label>
                    <select id="period" name="period" required
                        class="w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 focus:border-[#1c1669]/40 transition">
                        <option value="" disabled selected>Choose a period&hellip;</option>
                        @if ($months->isNotEmpty())
                            <optgroup label="Specific month">
                                @foreach ($months as $option)
                                    <option value="{{ $option['key'] }}">{{ $option['label'] }}</option>
                                @endforeach
                            </optgroup>
                        @endif
                        @if ($semesters->isNotEmpty() || ($pendingSemesters ?? collect())->isNotEmpty())
                            <optgroup label="Whole semester">
                                @foreach ($semesters as $option)
                                    <option value="{{ $option['key'] }}">{{ $option['label'] }}</option>
                                @endforeach
                                {{-- Not open until the semester's end date has passed. --}}
                                @foreach (($pendingSemesters ?? collect()) as $pending)
                                    <option value="" disabled>{{ $pending['label'] }} (opens {{ $pending['opens'] }})</option>
                                @endforeach
                            </optgroup>
                        @endif
                    </select>
                </div>

                <button type="submit" class="w-full min-h-11 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold rounded-md transition cursor-pointer">Continue</button>
            </form>

            @if ($someTaken)
                <p class="px-5 sm:px-6 pb-5 text-xs text-gray-500">Periods you already have a claim for are not listed. See <a href="{{ route('lecturer.dashboard') }}" class="font-semibold text-[#148bc2]">My claims</a>.</p>
            @endif
        </div>

        <div id="period-loading-overlay" class="hidden fixed inset-0 z-50 bg-white/90 flex flex-col items-center justify-center gap-3">
            <span class="material-symbols-outlined text-4xl text-[#1c1669] animate-spin">progress_activity</span>
            <p class="text-sm text-gray-600">Fetching your latest timetable&hellip;</p>
        </div>

        <script>
            document.getElementById('period-form')?.addEventListener('submit', function () {
                document.getElementById('period-loading-overlay').classList.remove('hidden');
            });
        </script>
    @endif

</x-app-layout>
