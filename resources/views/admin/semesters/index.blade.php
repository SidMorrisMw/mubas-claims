<x-app-layout title="Semesters">

    <div class="bg-white rounded-xl p-5 sm:p-6 border border-gray-100">
        <h1 class="text-xl font-bold text-gray-900">Semesters</h1>
        <p class="text-sm text-gray-500 mt-1">The timetable API only gives an academic year (e.g. "2025/2026") — it never says whether that's MUBAS's Semester 1 or Semester 2. Set that mapping here once per semester; everywhere else shows the short "Sem 1" / "Sem 2" label once it's set.</p>
    </div>

    @if (session('success'))
        <div class="bg-green-50 border border-green-100 text-green-800 text-sm rounded-xl px-4 py-3">
            {{ session('success') }}
        </div>
    @endif

    <section class="bg-white rounded-xl border border-gray-100">
        <div class="px-5 sm:px-6 py-4 border-b border-gray-100">
            <h2 class="text-sm font-semibold text-gray-900">All synced semesters</h2>
            <p class="text-sm text-gray-500 mt-0.5">Most recent first.</p>
        </div>

        @if ($semesters->isEmpty())
            <div class="p-6 sm:p-8 text-center">
                <p class="text-sm text-gray-600">No semesters have been synced yet.</p>
            </div>
        @else
            {{-- Below sm: stacked cards --}}
            <div class="sm:hidden divide-y divide-gray-100">
                @foreach ($semesters as $semester)
                    <div class="p-4 space-y-2">
                        <p class="text-sm font-semibold text-gray-900">{{ $semester->cleanName() }}</p>
                        <p class="text-sm text-gray-600"><span class="text-gray-400">Dates:</span> {{ $semester->start_date ?? '—' }} to {{ $semester->end_date ?? '—' }}</p>
                        <p class="text-sm text-gray-600"><span class="text-gray-400">Status:</span> {{ $semester->status ?? '—' }}</p>
                        <form method="POST" action="{{ route('admin.semesters.update', $semester) }}" class="flex items-end gap-2 pt-1">
                            @csrf
                            @method('PATCH')
                            <div class="flex-1 space-y-1">
                                <label for="semester_number_{{ $semester->id }}" class="text-xs text-gray-500 block">Semester number</label>
                                <input type="number" min="1" id="semester_number_{{ $semester->id }}" name="semester_number" value="{{ old('semester_number', $semester->semester_number) }}" placeholder="e.g. 1 or 2"
                                    class="w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3 py-2 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition">
                            </div>
                            <button type="submit" class="min-h-11 px-4 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold rounded-md transition cursor-pointer shrink-0">Save</button>
                        </form>
                    </div>
                @endforeach
            </div>

            {{-- sm and up: table --}}
            <div class="hidden sm:block overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-[#f7f9fd] text-gray-500 text-xs border-b border-gray-100">
                        <tr>
                            <th class="px-5 sm:px-6 py-3 font-medium">Academic year</th>
                            <th class="px-4 py-3 font-medium">Dates</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-5 sm:px-6 py-3 font-medium">Semester number</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($semesters as $semester)
                            <tr>
                                <td class="px-5 sm:px-6 py-3.5 font-medium text-gray-900">{{ $semester->cleanName() }}</td>
                                <td class="px-4 py-3.5 text-gray-600 whitespace-nowrap">{{ $semester->start_date ?? '—' }} to {{ $semester->end_date ?? '—' }}</td>
                                <td class="px-4 py-3.5 text-gray-500">{{ $semester->status ?? '—' }}</td>
                                <td class="px-5 sm:px-6 py-3.5">
                                    <form method="POST" action="{{ route('admin.semesters.update', $semester) }}" class="flex items-center gap-2">
                                        @csrf
                                        @method('PATCH')
                                        <input type="number" min="1" name="semester_number" value="{{ old('semester_number', $semester->semester_number) }}" placeholder="e.g. 1 or 2"
                                            class="w-24 min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3 py-2 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition">
                                        <button type="submit" class="min-h-11 px-4 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold rounded-md transition cursor-pointer shrink-0">Save</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

</x-app-layout>
