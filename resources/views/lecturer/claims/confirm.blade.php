<x-app-layout title="Confirm sessions">

    <div class="bg-white rounded-xl p-5 sm:p-6 border border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <p class="text-xs text-gray-500">New claim &middot; Form R.2704</p>
            <h1 class="text-lg font-bold text-gray-900 mt-0.5">{{ $periodLabel }}</h1>
            <p class="text-sm text-gray-500 mt-1">Confirm the sessions you actually taught. Untick anything that didn't run.</p>
        </div>
        <a href="{{ route('lecturer.claims.create') }}" class="min-h-11 inline-flex items-center justify-center bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 rounded-md transition shrink-0">Change period</a>
    </div>

    @if ($rateError)
        <div class="bg-white rounded-xl border border-gray-100 p-8 sm:p-10 flex flex-col items-center text-center gap-3 max-w-lg mx-auto">
            <span class="material-symbols-outlined text-4xl text-amber-500">error</span>
            <h2 class="text-lg font-bold text-gray-900">We can't work out a total yet</h2>
            <p class="text-sm text-gray-600">{{ $rateError }}</p>
        </div>
    @elseif ($sessions->isEmpty())
        <div class="bg-white rounded-xl border border-gray-100 p-8 sm:p-10 flex flex-col items-center text-center gap-3 max-w-lg mx-auto">
            <span class="material-symbols-outlined text-4xl text-[#1c1669]">event_busy</span>
            <h2 class="text-lg font-bold text-gray-900">No sessions found for this period</h2>
            <p class="text-sm text-gray-600">You have no scheduled sessions in this date range. Try a different period, or contact your Head of Department if this looks wrong.</p>
        </div>
    @else
        @php
            // A full-semester claim can easily be 8-10+ weeks. Past ~6 weeks,
            // collapse by default so the page is scannable on a phone instead
            // of a 60-row wall — each header still shows date range, session
            // count and confirmed hours without expanding.
            $manyWeeks = $sessionsByWeek->count() > 6;
        @endphp

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 items-start pb-28 lg:pb-0">

            <div class="min-w-0 lg:col-span-2 space-y-4">
                @foreach ($sessionsByWeek as $week)
                    @php $weekIndex = $loop->index; $weekHours = collect($week['sessions'])->sum('hours'); $weekSessionCount = count($week['sessions']); @endphp
                    <section class="bg-white rounded-xl border border-gray-100 overflow-hidden" data-week-block>
                        <button type="button" class="w-full flex items-center justify-between gap-3 px-5 sm:px-6 py-4 border-b border-gray-100 text-left cursor-pointer min-h-11" data-week-toggle>
                            <div>
                                <h2 class="text-sm font-semibold text-gray-900">{{ $week['start']->format('d M') }} &ndash; {{ $week['end']->format('d M Y') }}</h2>
                                <p class="text-sm text-gray-500 mt-0.5">{{ $weekSessionCount }} session{{ $weekSessionCount === 1 ? '' : 's' }} &middot; <span class="week-subtotal">{{ rtrim(rtrim(number_format($weekHours, 1), '0'), '.') ?: '0' }}</span> hrs confirmed</p>
                            </div>
                            <span class="material-symbols-outlined text-gray-400 shrink-0" data-week-chevron>{{ $manyWeeks ? 'expand_more' : 'expand_less' }}</span>
                        </button>

                        <div data-week-body class="{{ $manyWeeks ? 'hidden' : '' }}">
                            <div class="px-5 sm:px-6 py-2.5 bg-[#f7f9fd] flex items-center justify-end gap-4 text-xs">
                                <button type="button" class="text-[#148bc2] font-semibold cursor-pointer min-h-11 px-1" data-week-tick-all>Tick all</button>
                                <button type="button" class="text-[#148bc2] font-semibold cursor-pointer min-h-11 px-1" data-week-untick-all>Untick all</button>
                            </div>

                            <div class="divide-y divide-gray-100">
                                @foreach ($week['sessions'] as $i => $session)
                                    @php
                                        $sessionKey = "w{$weekIndex}-s{$i}";
                                        $mobileId = "session-{$sessionKey}";
                                        $tableId = "session-{$sessionKey}-table";
                                        // Badge shows the short form ("Sem 2"); full detail is a
                                        // hover tooltip via title, so the badge never wraps.
                                        $semesterFullLabel = $session['semester_name'] ?? ('Semester '.$session['semester_id']);
                                        $semesterShortLabel = $session['semester_short'] ?? $semesterFullLabel;
                                    @endphp

                                    {{-- Below lg: stacked card. Date/time as heading, everything else labelled. Unchanged. --}}
                                    <div class="lg:hidden p-4 space-y-2">
                                        <div class="flex items-start justify-between gap-3">
                                            <label for="{{ $mobileId }}" class="flex items-start gap-3 cursor-pointer">
                                                <input type="checkbox" id="{{ $mobileId }}" class="session-checkbox mt-0.5 w-5 h-5 accent-[#1c1669] rounded shrink-0" data-session-key="{{ $sessionKey }}" data-hours="{{ $session['hours'] }}" checked>
                                                <span>
                                                    <span class="block text-sm font-semibold text-gray-900">{{ $session['session_date']->format('D, d M') }}</span>
                                                    <span class="block text-sm text-gray-500">{{ $session['time'] ?? 'Time not set' }}</span>
                                                </span>
                                            </label>
                                            <span class="inline-block bg-blue-50 text-blue-700 text-xs font-semibold px-2.5 py-1 rounded-full shrink-0" title="{{ $semesterFullLabel }}">{{ $semesterShortLabel }}</span>
                                        </div>
                                        <p class="text-sm text-gray-600 break-words"><span class="text-gray-400">Module:</span> {{ $session['module_name'] ?? $session['module_code'] ?? 'Not set' }}</p>
                                        <p class="text-sm text-gray-600"><span class="text-gray-400">Class:</span> {{ $session['class_code'] ?? '—' }}</p>
                                        <p class="text-sm text-gray-600"><span class="text-gray-400">Room:</span> {{ $session['room'] ?? '—' }}</p>
                                        <p class="text-sm text-gray-600"><span class="text-gray-400">Hours:</span> <span class="font-semibold text-gray-900">{{ $session['hours'] }}</span></p>
                                        <div class="session-note hidden" data-note-for="{{ $sessionKey }}">
                                            <input type="text" placeholder="Why didn't this run? e.g. public holiday" class="w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3 py-2 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition">
                                        </div>
                                    </div>

                                    {{--
                                        lg and up: a CSS-grid "table" row, not a flex row of fixed
                                        widths. Checkbox and hours are a fixed pixel size;
                                        date/time/class/room/semester badge all size to their own
                                        (short, predictable) content via auto — none of them is an
                                        fr track, so none of them competes with module for space.
                                        Module is the ONLY minmax(0, 1fr) column: it gets all the
                                        remaining width, since it's the longest, most important
                                        content in the row. It still can't force the row wider than
                                        the column has room for — line-clamp-2 + title is the
                                        fallback for a name too long even for that.
                                    --}}
                                    <div class="hidden lg:block min-w-0">
                                        <div class="grid grid-cols-[20px_auto_auto_minmax(0,1fr)_auto_auto_auto_44px] items-center gap-x-3 gap-y-1 px-5 lg:px-6 py-3 text-sm min-w-0">
                                            <input type="checkbox" id="{{ $tableId }}" class="session-checkbox w-5 h-5 accent-[#1c1669] rounded" data-session-key="{{ $sessionKey }}" data-hours="{{ $session['hours'] }}" checked>
                                            <label for="{{ $tableId }}" class="font-medium text-gray-900 cursor-pointer whitespace-nowrap">{{ $session['session_date']->format('D, d M') }}</label>
                                            <span class="text-gray-600 whitespace-nowrap">{{ $session['time'] ?? 'Not set' }}</span>
                                            <span class="text-gray-700 line-clamp-2 min-w-0" title="{{ $session['module_name'] ?? $session['module_code'] ?? 'Not set' }}">{{ $session['module_name'] ?? $session['module_code'] ?? 'Not set' }}</span>
                                            <span class="text-gray-500 whitespace-nowrap">{{ $session['class_code'] ?? '—' }}</span>
                                            <span class="text-gray-500 whitespace-nowrap">{{ $session['room'] ?? '—' }}</span>
                                            <span class="min-w-0"><span class="inline-block bg-blue-50 text-blue-700 text-xs font-semibold px-2.5 py-1 rounded-full" title="{{ $semesterFullLabel }}">{{ $semesterShortLabel }}</span></span>
                                            <span class="text-right font-medium text-gray-900">{{ $session['hours'] }}</span>
                                        </div>
                                        <div class="session-note hidden px-5 lg:px-6 pb-3" data-note-for="{{ $sessionKey }}">
                                            <input type="text" placeholder="Why didn't this run? e.g. public holiday" class="w-full max-w-md min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3 py-2 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition">
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </section>
                @endforeach
            </div>

            {{--
                One panel, one Continue button. Positioning is fixed-bottom-bar
                below lg and sticky-in-column at lg+ — the inset/bottom offsets
                are explicitly cancelled at lg+ so the two modes never both
                apply at once (they previously did, alongside a contradictory
                static+sticky pair, which is what produced two visible
                Continue buttons).
            --}}
            <aside id="claim-summary" class="min-w-0 fixed inset-x-0 bottom-0 z-40 bg-white border-t border-gray-200 shadow-lg lg:sticky lg:top-6 lg:inset-x-auto lg:bottom-auto lg:z-auto lg:self-start lg:border lg:border-gray-100 lg:rounded-xl lg:shadow-none">
                {{-- Mobile: fixed bottom bar. Total is the hero here too, not squeezed beside the hours. --}}
                <div class="lg:hidden flex items-center justify-between gap-3 p-3 sm:p-4">
                    <div class="min-w-0">
                        <p id="summary-total-mobile" class="text-xl font-bold text-[#1c1669] whitespace-nowrap">MWK 0</p>
                        <p class="text-xs text-gray-500 whitespace-nowrap"><span id="summary-hours-mobile">0</span> hrs &middot; MWK {{ number_format((float) $ratePerHour, 2) }}/hr</p>
                    </div>
                    <button type="button" disabled class="min-h-11 px-5 bg-gray-200 text-gray-500 text-sm font-semibold rounded-md cursor-not-allowed shrink-0">Continue</button>
                </div>

                {{-- Desktop: sticky card, total as the hero number --}}
                <div class="hidden lg:block p-6 space-y-5">
                    <div>
                        <p class="text-sm text-gray-500">Total claim amount</p>
                        <p id="summary-total" class="text-3xl font-bold text-[#1c1669] whitespace-nowrap mt-1">MWK 0</p>
                    </div>
                    <div class="space-y-1.5 text-sm text-gray-500 border-t border-gray-100 pt-4">
                        <div class="flex justify-between"><span>Confirmed hours</span><span id="summary-hours" class="font-medium text-gray-700">0</span></div>
                        <div class="flex justify-between"><span>Rate per hour</span><span class="font-medium text-gray-700">MWK {{ number_format((float) $ratePerHour, 2) }}</span></div>
                    </div>
                    <button type="button" disabled class="w-full min-h-11 bg-gray-200 text-gray-500 text-sm font-semibold rounded-md cursor-not-allowed">Continue</button>
                    <p class="text-xs text-gray-500 text-center">Submitting claims is coming soon.</p>
                </div>
            </aside>
        </div>

        <script>
        (function () {
            var ratePerHour = {{ (float) $ratePerHour }};

            function formatNumber(n, decimals) {
                return n.toLocaleString('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
            }

            function isVisible(el) {
                return el.offsetParent !== null;
            }

            // Each session has TWO checkboxes in the DOM (mobile card + desktop
            // row) so neither layout needs horizontal scrolling. They're kept in
            // sync on every change and only the currently-visible one is summed,
            // so totals are correct regardless of viewport and never double-count.
            function sumConfirmedHours(container) {
                var total = 0;
                var seen = {};
                container.querySelectorAll('.session-checkbox').forEach(function (cb) {
                    if (!isVisible(cb)) return;
                    var key = cb.dataset.sessionKey;
                    if (seen[key]) return;
                    seen[key] = true;
                    if (cb.checked) total += parseFloat(cb.dataset.hours || '0');
                });
                return total;
            }

            function toggleNote(checkbox) {
                var key = checkbox.dataset.sessionKey;
                document.querySelectorAll('[data-note-for="' + key + '"]').forEach(function (note) {
                    note.classList.toggle('hidden', checkbox.checked);
                });
            }

            function syncSiblings(checkbox) {
                var key = checkbox.dataset.sessionKey;
                document.querySelectorAll('.session-checkbox[data-session-key="' + key + '"]').forEach(function (sibling) {
                    if (sibling !== checkbox) sibling.checked = checkbox.checked;
                });
            }

            function recalc() {
                var totalHours = sumConfirmedHours(document);
                var totalAmount = totalHours * ratePerHour;

                document.getElementById('summary-hours').textContent = formatNumber(totalHours, 1);
                document.getElementById('summary-hours-mobile').textContent = formatNumber(totalHours, 1);
                document.getElementById('summary-total').textContent = 'MWK ' + formatNumber(totalAmount, 2);
                document.getElementById('summary-total-mobile').textContent = 'MWK ' + formatNumber(totalAmount, 0);

                document.querySelectorAll('[data-week-block]').forEach(function (block) {
                    var weekHours = sumConfirmedHours(block);
                    var subtotalEl = block.querySelector('.week-subtotal');
                    if (subtotalEl) subtotalEl.textContent = formatNumber(weekHours, 1);
                });
            }

            document.querySelectorAll('.session-checkbox').forEach(function (cb) {
                cb.addEventListener('change', function () {
                    syncSiblings(cb);
                    toggleNote(cb);
                    recalc();
                });
            });

            document.querySelectorAll('[data-week-tick-all]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var block = btn.closest('[data-week-block]');
                    block.querySelectorAll('.session-checkbox').forEach(function (cb) {
                        cb.checked = true;
                        toggleNote(cb);
                    });
                    recalc();
                });
            });

            document.querySelectorAll('[data-week-untick-all]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var block = btn.closest('[data-week-block]');
                    block.querySelectorAll('.session-checkbox').forEach(function (cb) {
                        cb.checked = false;
                        toggleNote(cb);
                    });
                    recalc();
                });
            });

            document.querySelectorAll('[data-week-toggle]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var block = btn.closest('[data-week-block]');
                    var body = block.querySelector('[data-week-body]');
                    var chevron = block.querySelector('[data-week-chevron]');
                    body.classList.toggle('hidden');
                    chevron.textContent = body.classList.contains('hidden') ? 'expand_more' : 'expand_less';
                });
            });

            recalc();
        })();
        </script>
    @endif

</x-app-layout>
