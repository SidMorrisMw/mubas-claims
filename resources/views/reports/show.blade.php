<x-app-layout title="Reports">

    <div class="bg-white rounded-xl p-5 sm:p-6 border border-gray-100 flex flex-col sm:flex-row sm:items-start justify-between gap-4">
        <div class="flex items-center gap-4">
            <img src="{{ asset('images/MUBAS new logo-pdf.png') }}" alt="MUBAS crest" width="60" height="60" class="h-[60px] w-[60px] shrink-0 object-contain">
            <div>
                <p class="text-xs text-gray-500">{{ $report->scope }}</p>
                <h1 class="text-xl font-bold text-gray-900 mt-0.5">{{ $report->title }}</h1>
                <p class="text-sm text-gray-500 mt-1">Generated {{ $report->generatedAt->format('j F Y, H:i') }}</p>
            </div>
        </div>
        <a href="{{ route('reports.pdf', $filters->toQuery()) }}" class="min-h-11 inline-flex items-center justify-center gap-2 bg-[#1c1669] text-white text-sm font-medium px-4 rounded-md transition">
            <span class="material-symbols-outlined text-lg">picture_as_pdf</span> Download PDF
        </a>
    </div>

    <form method="GET" action="{{ route('reports.show') }}" class="bg-white rounded-xl p-5 sm:p-6 border border-gray-100 grid gap-3 sm:grid-cols-2 lg:grid-cols-4 items-end">
        @php $field = 'min-h-11 w-full bg-[#eef1f8] border border-transparent rounded-md px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25'; @endphp

        <div>
            <label for="semester" class="block text-xs font-medium text-gray-500 mb-1">Semester</label>
            <select id="semester" name="semester" class="{{ $field }}">
                <option value="">All semesters</option>
                @foreach ($options['semesters'] as $semester)
                    <option value="{{ $semester['id'] }}" @selected($filters->semester === $semester['id'])>{{ $semester['label'] }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="month" class="block text-xs font-medium text-gray-500 mb-1">Month</label>
            <input id="month" type="month" name="month" value="{{ $filters->month }}" class="{{ $field }}">
        </div>

        <div>
            <label for="basis" class="block text-xs font-medium text-gray-500 mb-1">Filter by</label>
            <select id="basis" name="basis" class="{{ $field }}">
                <option value="claimed" @selected(! $filters->paidBasis())>Month claimed for</option>
                <option value="paid" @selected($filters->paidBasis())>Month paid</option>
            </select>
        </div>

        @if ($options['hasDepartment'])
            <div>
                <label for="department" class="block text-xs font-medium text-gray-500 mb-1">Department</label>
                <select id="department" name="department" class="{{ $field }}">
                    <option value="">All departments</option>
                    @foreach ($options['departments'] as $code => $label)
                        <option value="{{ $code }}" @selected($filters->department === $code)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        @endif

        <div class="flex gap-2">
            <button type="submit" class="min-h-11 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 rounded-md transition cursor-pointer">Show</button>
            <a href="{{ route('reports.show') }}" class="min-h-11 inline-flex items-center text-sm text-gray-500 px-2">Clear</a>
        </div>
    </form>
    <p class="text-xs text-gray-500 -mt-2 px-1">A claim for August paid in October shows under August with "Month claimed for" and under October with "Month paid".</p>

    <div class="bg-white rounded-xl p-5 sm:p-6 border border-gray-100 overflow-x-auto">
        <p class="text-sm font-medium text-gray-800 mb-3">{{ $report->filterSentence }}</p>
        @include('reports.partials.content', ['report' => $report])
    </div>

</x-app-layout>
