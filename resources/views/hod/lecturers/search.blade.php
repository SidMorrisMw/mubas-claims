<x-app-layout title="Part-time lecturers">

    <div class="bg-white rounded-xl p-5 sm:p-6 border border-gray-100">
        <p class="text-xs text-gray-500">Head of Department &middot; {{ auth()->user()->department_code ?? 'None' }}</p>
        <h1 class="text-xl font-bold text-gray-900 mt-0.5">Part-time lecturers</h1>
        <p class="text-sm text-gray-500 mt-1">Find someone in your department's timetable to give them access to this system.</p>
    </div>

    <div class="flex gap-2">
        <a href="{{ route('hod.lecturers') }}" class="min-h-11 inline-flex items-center bg-[#1c1669] text-white text-sm font-medium px-4 rounded-md transition">Search</a>
        <a href="{{ route('hod.lecturers.onboarded') }}" class="min-h-11 inline-flex items-center bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 rounded-md transition">Onboarded</a>
    </div>

    <section class="bg-white rounded-xl border border-gray-100 overflow-hidden">
        <div class="px-5 sm:px-6 py-4 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center gap-3">
            <form method="GET" action="{{ route('hod.lecturers') }}" class="flex gap-2 flex-1">
                <label for="q" class="sr-only">Search by name or username</label>
                <input
                    type="text"
                    id="q"
                    name="q"
                    value="{{ $query }}"
                    placeholder="Search by name or username"
                    class="min-h-11 flex-1 min-w-0 rounded-md border border-gray-200 px-3.5 text-sm text-gray-900 placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/30 focus:border-[#1c1669]"
                >
                <button type="submit" class="min-h-11 inline-flex items-center gap-1.5 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold px-4 rounded-md transition shrink-0">
                    <span class="material-symbols-outlined text-lg">search</span>
                    <span class="hidden sm:inline">Search</span>
                </button>
            </form>
            <a href="{{ route('hod.lecturers.onboard.create') }}" class="min-h-11 inline-flex items-center justify-center bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 rounded-md transition shrink-0 text-center">
                Can't find them? Onboard directly
            </a>
        </div>

        @if ($results->isEmpty())
            <div class="p-6 sm:p-8 flex flex-col items-center text-center gap-3">
                <span class="material-symbols-outlined text-4xl text-[#1c1669]">person_search</span>
                @if ($query !== '')
                    <p class="text-sm text-gray-600 max-w-sm">No one in your department's timetable matches "{{ $query }}".</p>
                @else
                    <p class="text-sm text-gray-600 max-w-sm">No one is listed against your department in the timetable system yet.</p>
                @endif
                <p class="text-sm text-gray-500 max-w-sm">If you've already contracted someone, you can onboard them without waiting for the timetable system to catch up.</p>
            </div>
        @else
            {{-- Below sm: stacked cards --}}
            <div class="sm:hidden divide-y divide-gray-100">
                @foreach ($results as $result)
                    <div class="p-4 space-y-1.5">
                        <div class="flex items-start justify-between gap-3">
                            <p class="text-sm font-semibold text-gray-900 break-words">{{ $result['record']->teacher_name ?? 'Name not set' }}</p>
                            @if ($result['account'])
                                <span class="bg-green-50 text-green-700 text-xs font-semibold px-2.5 py-1 rounded-full shrink-0">Has an account</span>
                            @else
                                <span class="bg-gray-100 text-gray-600 text-xs font-semibold px-2.5 py-1 rounded-full shrink-0">No account yet</span>
                            @endif
                        </div>
                        <p class="text-xs text-gray-500 break-words">{{ $result['record']->username }}</p>
                        <div class="pt-1">
                            @if ($result['account'])
                                <a href="{{ route('hod.lecturers.show', $result['account']) }}" class="min-h-11 inline-flex items-center text-sm font-semibold text-[#148bc2]">View account</a>
                            @else
                                <a href="{{ route('hod.lecturers.onboard.create', $result['record']->username) }}" class="min-h-11 inline-flex items-center px-4 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold rounded-md transition">Onboard</a>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- sm and up: table --}}
            <div class="hidden sm:block overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-[#f7f9fd] text-gray-500 text-xs border-b border-gray-100">
                        <tr>
                            <th class="px-5 sm:px-6 py-3 font-medium">Name</th>
                            <th class="px-4 py-3 font-medium">Username</th>
                            <th class="px-4 py-3 font-medium">System access</th>
                            <th class="px-5 sm:px-6 py-3 font-medium text-right">&nbsp;</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($results as $result)
                            <tr>
                                <td class="px-5 sm:px-6 py-3.5 font-medium text-gray-900 whitespace-nowrap">{{ $result['record']->teacher_name ?? 'Name not set' }}</td>
                                <td class="px-4 py-3.5 text-gray-600 break-all">{{ $result['record']->username }}</td>
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    @if ($result['account'])
                                        <span class="bg-green-50 text-green-700 text-xs font-semibold px-2.5 py-1 rounded-full">Has an account</span>
                                    @else
                                        <span class="bg-gray-100 text-gray-600 text-xs font-semibold px-2.5 py-1 rounded-full">No account yet</span>
                                    @endif
                                </td>
                                <td class="px-5 sm:px-6 py-3.5 text-right whitespace-nowrap">
                                    @if ($result['account'])
                                        <a href="{{ route('hod.lecturers.show', $result['account']) }}" class="min-h-11 inline-flex items-center text-xs font-semibold text-[#148bc2]">View account</a>
                                    @else
                                        <a href="{{ route('hod.lecturers.onboard.create', $result['record']->username) }}" class="min-h-11 inline-flex items-center bg-[#1c1669] hover:bg-[#15114f] text-white text-xs font-semibold px-3 rounded-md transition">Onboard</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

</x-app-layout>
