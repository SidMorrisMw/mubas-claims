<x-app-layout title="Non-teaching days">

    <div class="bg-white rounded-xl p-5 sm:p-6 border border-gray-100">
        <h1 class="text-xl font-bold text-gray-900">Non-teaching days</h1>
        <p class="text-sm text-gray-500 mt-1">Public holidays, breaks and study weeks. A timetable session on one of these dates is shown disabled in the claim builder. The lecturer can still claim it by giving a reason.</p>
    </div>

    @if (session('success'))
        <div class="bg-green-50 border border-green-100 text-green-800 text-sm rounded-xl px-4 py-3">
            {{ session('success') }}
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 items-start">

        <section class="bg-white rounded-xl border border-gray-100 lg:col-span-1">
            <div class="px-5 sm:px-6 py-4 border-b border-gray-100">
                <h2 class="text-sm font-semibold text-gray-900">Add non-teaching days</h2>
                <p class="text-sm text-gray-500 mt-0.5">Leave the end date empty for a single day.</p>
            </div>

            <form method="POST" action="{{ route('admin.periods.store') }}" class="p-5 sm:p-6 space-y-4">
                @csrf

                <div class="space-y-1.5">
                    <label for="name" class="text-sm text-gray-700 block">Name</label>
                    <input type="text" id="name" name="name" value="{{ old('name') }}" required
                        class="w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 focus:border-[#1c1669]/40 transition"
                        placeholder="e.g. Midsemester Break">
                    @error('name')
                        <p class="text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="space-y-1.5">
                    <label for="start_date" class="text-sm text-gray-700 block">Start date</label>
                    <input type="date" id="start_date" name="start_date" value="{{ old('start_date') }}" required
                        class="w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 focus:border-[#1c1669]/40 transition">
                    @error('start_date')
                        <p class="text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="space-y-1.5">
                    <label for="end_date" class="text-sm text-gray-700 block">End date</label>
                    <input type="date" id="end_date" name="end_date" value="{{ old('end_date') }}"
                        class="w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 focus:border-[#1c1669]/40 transition">
                    @error('end_date')
                        <p class="text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <button type="submit" class="w-full min-h-11 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold rounded-md transition cursor-pointer">Add</button>
            </form>
        </section>

        <section class="bg-white rounded-xl border border-gray-100 lg:col-span-2">
            <div class="px-5 sm:px-6 py-4 border-b border-gray-100">
                <h2 class="text-sm font-semibold text-gray-900">Current list</h2>
                <p class="text-sm text-gray-500 mt-0.5">{{ $periods->count() }} entr{{ $periods->count() === 1 ? 'y' : 'ies' }}.</p>
            </div>

            @if ($periods->isEmpty())
                <div class="p-5 sm:p-6">
                    <p class="text-sm text-gray-500">None added yet. Sessions will not be flagged until you add one here.</p>
                </div>
            @else
                <div class="divide-y divide-gray-100">
                    @foreach ($periods as $period)
                        <div class="flex items-center justify-between gap-3 px-5 sm:px-6 py-3">
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-gray-900 break-words">{{ $period->name }}</p>
                                <p class="text-xs text-gray-500 mt-0.5">
                                    @if ($period->isSingleDay())
                                        {{ $period->start_date->format('D, d M Y') }}
                                    @else
                                        {{ $period->start_date->format('d M Y') }} to {{ $period->end_date->format('d M Y') }}
                                    @endif
                                </p>
                            </div>
                            <form method="POST" action="{{ route('admin.periods.destroy', $period) }}" onsubmit="return confirm('Remove {{ e($period->name) }}?');" class="shrink-0">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="min-h-11 inline-flex items-center px-2 text-red-600 hover:text-red-700 text-sm font-semibold transition cursor-pointer">Remove</button>
                            </form>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

    </div>

</x-app-layout>
