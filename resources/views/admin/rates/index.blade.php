<x-app-layout title="Hourly rates">

    <div class="bg-white rounded-xl p-5 sm:p-6 border border-gray-100">
        <h1 class="text-xl font-bold text-gray-900">Hourly rates</h1>
        <p class="text-sm text-gray-500 mt-1">Every activity is paid at the lecturer's qualification rate.</p>
    </div>

    @if (session('success'))
        <div class="bg-green-50 border border-green-100 text-green-800 text-sm rounded-xl px-4 py-3">
            {{ session('success') }}
        </div>
    @endif

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
        @foreach ($qualifications as $qualification)
            @php $rate = $current->get($qualification->value); @endphp
            <div class="bg-white rounded-xl p-5 border border-gray-100">
                <p class="text-sm text-gray-500">{{ $qualification->label() }}</p>
                @if ($rate)
                    <p class="text-2xl font-bold text-gray-900 mt-1">MWK {{ number_format((float) $rate->rate_per_hour, 2) }}</p>
                    <p class="text-sm text-gray-500 mt-1">per hour, effective {{ $rate->effective_from->format('d M Y') }}</p>
                    <p class="text-sm text-gray-500 mt-1">Set by {{ $rate->creator?->name ?? 'Unknown' }}</p>
                @else
                    <p class="text-lg font-semibold text-gray-900 mt-1">Not set</p>
                    <p class="text-sm text-gray-500 mt-1">No rate applies yet. Claims for this qualification will fail to calculate.</p>
                @endif
            </div>
        @endforeach
    </div>

    <section class="bg-white rounded-xl border border-gray-100 p-5 sm:p-6">
        <h2 class="text-sm font-semibold text-gray-900">Marking</h2>
        <p class="text-sm text-gray-500 mt-0.5">Marking hours are total scripts divided by this number, rounded to the nearest hour. Submitted claims keep their value.</p>

        <form method="POST" action="{{ route('admin.rates.scriptsPerHour.update') }}" class="mt-4 flex flex-col sm:flex-row sm:items-end gap-3">
            @csrf
            @method('PATCH')
            <div class="space-y-1.5 sm:w-56">
                <label for="scripts_per_hour" class="text-sm text-gray-700 block">Scripts per hour</label>
                <input type="number" step="1" min="1" max="500" id="scripts_per_hour" name="scripts_per_hour" value="{{ old('scripts_per_hour', $scriptsPerHour) }}" required
                    class="w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 focus:border-[#1c1669]/40 transition">
                @error('scripts_per_hour')
                    <p class="text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>
            <button type="submit" class="min-h-11 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold px-5 rounded-md transition cursor-pointer">Save</button>
        </form>

        <p class="text-sm text-gray-500 mt-6">Claim forms should reach the Registrar by this day of the month (1 to 28). Lecturers with an unsubmitted claim for last month are reminded before it.</p>

        <form method="POST" action="{{ route('admin.rates.claimDeadlineDay.update') }}" class="mt-4 flex flex-col sm:flex-row sm:items-end gap-3">
            @csrf
            @method('PATCH')
            <div class="space-y-1.5 sm:w-56">
                <label for="claim_deadline_day" class="text-sm text-gray-700 block">Claim deadline (day of month)</label>
                <input type="number" step="1" min="1" max="28" id="claim_deadline_day" name="claim_deadline_day" value="{{ old('claim_deadline_day', $claimDeadlineDay) }}" required
                    class="w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 focus:border-[#1c1669]/40 transition">
                @error('claim_deadline_day')
                    <p class="text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>
            <button type="submit" class="min-h-11 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold px-5 rounded-md transition cursor-pointer">Save</button>
        </form>
    </section>

    <section class="bg-white rounded-xl border border-gray-100 p-5 sm:p-6">
        <h2 class="text-sm font-semibold text-gray-900">Reminders</h2>
        <p class="text-sm text-gray-500 mt-0.5">Remind after this many days at one stage, then every this many days.</p>

        <form method="POST" action="{{ route('admin.rates.remindAfter.update') }}" class="mt-4 flex flex-col sm:flex-row sm:items-end gap-3">
            @csrf
            @method('PATCH')
            <div class="space-y-1.5 sm:w-56">
                <label for="remind_after_days" class="text-sm text-gray-700 block">Remind after (days)</label>
                <input type="number" step="1" min="1" max="90" id="remind_after_days" name="remind_after_days" value="{{ old('remind_after_days', $remindAfterDays) }}" required
                    class="w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 focus:border-[#1c1669]/40 transition">
                @error('remind_after_days')
                    <p class="text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>
            <button type="submit" class="min-h-11 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold px-5 rounded-md transition cursor-pointer">Save</button>
        </form>
    </section>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 items-start">

        <section class="bg-white rounded-xl border border-gray-100 lg:col-span-1">
            <div class="px-5 sm:px-6 py-4 border-b border-gray-100">
                <h2 class="text-sm font-semibold text-gray-900">Add a new rate</h2>
                <p class="text-sm text-gray-500 mt-0.5">Existing rates are never edited, so past claims stay explainable.</p>
            </div>

            <form method="POST" action="{{ route('admin.rates.store') }}" class="p-5 sm:p-6 space-y-4">
                @csrf

                <div class="space-y-1.5">
                    <label for="qualification" class="text-sm text-gray-700 block">Qualification</label>
                    <select id="qualification" name="qualification" required class="w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 focus:border-[#1c1669]/40 transition">
                        @foreach ($qualifications as $qualification)
                            <option value="{{ $qualification->value }}" @selected(old('qualification') === $qualification->value)>{{ $qualification->label() }}</option>
                        @endforeach
                    </select>
                    @error('qualification')
                        <p class="text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="space-y-1.5">
                    <label for="rate_per_hour" class="text-sm text-gray-700 block">Rate per hour (MWK)</label>
                    <input type="number" step="0.01" min="0.01" id="rate_per_hour" name="rate_per_hour" value="{{ old('rate_per_hour') }}" required
                        class="w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 focus:border-[#1c1669]/40 transition"
                        placeholder="e.g. 24000">
                    @error('rate_per_hour')
                        <p class="text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="space-y-1.5">
                    <label for="effective_from" class="text-sm text-gray-700 block">Effective from</label>
                    <input type="date" id="effective_from" name="effective_from" value="{{ old('effective_from') }}" required
                        class="w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 focus:border-[#1c1669]/40 transition">
                    @error('effective_from')
                        <p class="text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <label class="flex items-start gap-2.5 cursor-pointer">
                    <input type="checkbox" name="confirm_past_date" value="1" @checked(old('confirm_past_date')) class="mt-0.5 w-4 h-4 accent-[#1c1669] rounded shrink-0">
                    <span class="text-sm text-gray-600">This date is in the past and I mean to backdate this rate.</span>
                </label>

                <button type="submit" class="w-full min-h-11 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold rounded-md transition cursor-pointer">Add rate</button>
            </form>
        </section>

        <section class="bg-white rounded-xl border border-gray-100 lg:col-span-2">
            <div class="px-5 sm:px-6 py-4 border-b border-gray-100">
                <h2 class="text-sm font-semibold text-gray-900">Rate history</h2>
                <p class="text-sm text-gray-500 mt-0.5">Most recent first, per qualification.</p>
            </div>

            <div class="divide-y divide-gray-100">
                @foreach ($qualifications as $qualification)
                    @php $rows = $history->get($qualification->value, collect()); @endphp
                    <div>
                        <div class="px-5 sm:px-6 py-2.5 bg-[#f7f9fd] text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $qualification->label() }}</div>

                        @if ($rows->isEmpty())
                            <div class="p-4 sm:px-6">
                                <p class="text-sm text-gray-500">No rate has ever been set for this qualification.</p>
                            </div>
                        @else
                            {{-- Below sm: stacked cards, no horizontal scrolling --}}
                            <div class="sm:hidden divide-y divide-gray-100">
                                @foreach ($rows as $rate)
                                    <div class="p-4 space-y-1">
                                        <p class="text-sm font-semibold text-gray-900">MWK {{ number_format((float) $rate->rate_per_hour, 2) }} / hr</p>
                                        <p class="text-sm text-gray-600"><span class="text-gray-400">Effective from:</span> {{ $rate->effective_from->format('d M Y') }}</p>
                                        <p class="text-sm text-gray-600"><span class="text-gray-400">Set by:</span> {{ $rate->creator?->name ?? 'Unknown' }}</p>
                                        <p class="text-sm text-gray-600"><span class="text-gray-400">Recorded:</span> {{ $rate->created_at->format('d M Y') }}</p>
                                    </div>
                                @endforeach
                            </div>

                            {{-- sm and up: table --}}
                            <div class="hidden sm:block overflow-x-auto">
                                <table class="w-full text-left text-sm">
                                    <thead class="text-gray-500 text-xs">
                                        <tr>
                                            <th class="px-5 sm:px-6 py-2 font-medium">Rate per hour</th>
                                            <th class="px-4 py-2 font-medium">Effective from</th>
                                            <th class="px-4 py-2 font-medium">Set by</th>
                                            <th class="px-5 sm:px-6 py-2 font-medium">Recorded</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-100">
                                        @foreach ($rows as $rate)
                                            <tr>
                                                <td class="px-5 sm:px-6 py-3 font-medium text-gray-900 whitespace-nowrap">MWK {{ number_format((float) $rate->rate_per_hour, 2) }}</td>
                                                <td class="px-4 py-3 text-gray-700 whitespace-nowrap">{{ $rate->effective_from->format('d M Y') }}</td>
                                                <td class="px-4 py-3 text-gray-500 break-words">{{ $rate->creator?->name ?? 'Unknown' }}</td>
                                                <td class="px-5 sm:px-6 py-3 text-gray-500 whitespace-nowrap">{{ $rate->created_at->format('d M Y') }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>

    </div>

</x-app-layout>
