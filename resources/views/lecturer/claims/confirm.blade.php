<x-app-layout title="Confirm sessions">

    <div class="bg-white rounded-xl p-5 sm:p-6 border border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <p class="text-xs text-gray-500">New claim</p>
            <h1 class="text-lg font-bold text-gray-900 mt-0.5">{{ $periodLabel }}</h1>
            <p class="text-sm text-gray-500 mt-1">
                @if ($claim !== null && $sessionsByWeek->isEmpty())
                    Add your marking, invigilation or other duties below.
                @else
                    Confirm the sessions you actually taught.
                @endif
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <a href="{{ route('lecturer.claims.create') }}" class="min-h-11 inline-flex items-center justify-center bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 rounded-md transition">Change period</a>
            @if (isset($claim) && $claim->status->value === 'draft')
                <form method="POST" action="{{ route('lecturer.claims.destroy', $claim) }}" onsubmit="return confirm('Delete this draft? All confirmed sessions, student counts, duties and evidence you have entered will be permanently lost.');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="min-h-11 inline-flex items-center justify-center bg-white border border-red-200 hover:bg-red-50 text-red-700 text-sm font-medium px-4 rounded-md transition cursor-pointer">Delete draft</button>
                </form>
            @endif
        </div>
    </div>

    @if (session('timetable_notice'))
        <div class="bg-amber-50 border border-amber-100 text-amber-800 text-sm rounded-xl px-4 py-3">
            {{ session('timetable_notice') }}
        </div>
    @endif

    @if (session('timetable_success'))
        <div class="bg-green-50 border border-green-100 text-green-800 text-sm rounded-xl px-4 py-3">
            {{ session('timetable_success') }}
        </div>
    @endif

    @if ($rateError)
        <div class="bg-white rounded-xl border border-gray-100 p-8 sm:p-10 flex flex-col items-center text-center gap-3 max-w-lg mx-auto">
            <span class="material-symbols-outlined text-4xl text-amber-500">error</span>
            <h2 class="text-lg font-bold text-gray-900">We can't work out a total yet</h2>
            <p class="text-sm text-gray-600">{{ $rateError }}</p>
        </div>
    @else

        @if (($rejectionApproval ?? null) && $claim->status->value === 'rejected')
            <div class="bg-amber-50 border border-amber-100 rounded-xl px-4 sm:px-5 py-3.5 space-y-1" data-returned-banner>
                <p class="text-sm font-semibold text-amber-900">Returned by {{ $rejectionApproval->approver?->name ?? 'A reviewer' }}, {{ $rejectionApproval->stage->label() }}@if ($rejectionApproval->decided_at) <span class="font-normal text-amber-800">on {{ $rejectionApproval->decided_at->format('d M Y') }}</span>@endif</p>
                @if ($rejectionApproval->comment)
                    <p class="text-sm text-amber-800 break-words">{{ $rejectionApproval->comment }}</p>
                @endif
            </div>
        @endif

        @if ($driftNotice)
            <div class="bg-amber-50 border border-amber-100 rounded-xl px-4 sm:px-5 py-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="flex items-start gap-2.5">
                    <span class="material-symbols-outlined text-amber-600 text-xl shrink-0">sync_problem</span>
                    <p class="text-sm text-amber-800">Your timetable has changed. Refresh to see new or removed sessions.</p>
                </div>
                <form method="POST" action="{{ route('lecturer.claims.refreshSessions', $claim) }}" class="shrink-0">
                    @csrf
                    <button type="submit" class="min-h-11 inline-flex items-center px-4 bg-white border border-amber-200 hover:bg-amber-100 text-amber-800 text-sm font-semibold rounded-md transition cursor-pointer">Refresh sessions</button>
                </form>
            </div>
        @endif

        @if (($markingElsewhere ?? collect())->isNotEmpty())
            <div class="bg-amber-50 border border-amber-100 text-amber-800 text-sm rounded-xl px-4 py-3" data-marking-elsewhere>
                Marking is already on {{ $markingElsewhere->map(fn ($m) => $m['reference'].' ('.$m['scripts'].' scripts)')->implode(', ') }}. Marking is not checked for repeats, so claim only scripts not already claimed there.
            </div>
        @endif

        @php
            // A full-semester claim can easily be 8-10+ weeks. Past ~6 weeks,
            // collapse by default so the page is scannable on a phone instead
            // of a 60-row wall — each header still shows date range, session
            // count and confirmed hours without expanding.
            $manyWeeks = $sessionsByWeek->count() > 6;
        @endphp

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 items-start pb-28 lg:pb-0">

            <div class="min-w-0 lg:col-span-2 space-y-4">
                @if ($fallbackUsed ?? false)
                    <div class="bg-amber-50 border border-amber-100 text-amber-800 text-sm rounded-xl px-4 py-3" data-timetable-fallback>
                        @if ($fallbackSyncedAt)
                            Timetable service unavailable. Showing sessions last synced on {{ $fallbackSyncedAt->format('j M Y, H:i') }}.
                        @else
                            Timetable service unavailable. Showing the last synced sessions.
                        @endif
                    </div>
                @endif
                @if ($fetchFailed)
                    <div class="bg-amber-50 border border-amber-100 text-amber-800 text-sm rounded-xl px-4 py-3">
                        We couldn't reach the timetable system just now, so your sessions could not be updated. Anything already on this claim is kept, and you can still add your duties.
                    </div>
                @endif

                @if ($sessionsByWeek->isEmpty())
                    <div class="bg-white rounded-xl border border-gray-100 px-5 sm:px-6 py-4">
                        <p class="text-sm text-gray-600">No timetable sessions in this period.</p>
                    </div>
                @endif

                @foreach ($sessionsByWeek as $week)
                    @php $weekIndex = $loop->index; $weekHours = collect($week['sessions'])->filter(fn ($s) => $s['confirmed'])->sum('hours'); $weekSessionCount = count($week['sessions']); @endphp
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
                                        $sessionId = $session['id'];
                                        $sessionKey = "w{$weekIndex}-s{$i}";
                                        $mobileId = "session-{$sessionKey}";
                                        $tableId = "session-{$sessionKey}-table";
                                        // Badge shows the short form ("Sem 2"); full detail is a
                                        // hover tooltip via title, so the badge never wraps.
                                        $semesterLabel = $session['semester_name'] ?? null;
                                        // In a non-teaching period: disabled until the lecturer says
                                        // they taught it and gives a reason. A session already ticked
                                        // with no reason stays ticked, flagged, so nothing is silently
                                        // unticked.
                                        $period = $session['period'];
                                        $periodLocked = $period && ! $session['confirmed'];
                                        $periodNeedsReason = $period && $session['confirmed'] && blank($session['override_reason']);
                                    @endphp

                                    {{-- Below lg: stacked card. Date/time as heading, everything else labelled. --}}
                                    <div class="lg:hidden p-4 space-y-2" data-session-row="{{ $sessionId }}">
                                        <div class="flex items-start justify-between gap-3">
                                            <label for="{{ $mobileId }}" class="flex items-start gap-3 cursor-pointer">
                                                <input type="checkbox" id="{{ $mobileId }}" class="session-checkbox mt-0.5 w-5 h-5 accent-[#1c1669] rounded shrink-0" data-session-id="{{ $sessionId }}" data-hours="{{ $session['hours'] }}" data-class-key="{{ $session['class_code'] }}|{{ $session['module_code'] }}" data-session-date="{{ $session['session_date']->toDateString() }}" @if ($period) data-period="{{ $period }}" @endif {{ $session['confirmed'] ? 'checked' : '' }} {{ $periodLocked ? 'disabled' : '' }}>
                                                <span>
                                                    <span class="block text-sm font-semibold text-gray-900">{{ $session['session_date']->format('D, d M') }}</span>
                                                    <span class="block text-sm text-gray-500">{{ $session['time'] ?? 'Time not set' }}</span>
                                                </span>
                                            </label>
                                            @if ($semesterLabel)<span class="inline-block bg-blue-50 text-blue-700 text-xs font-semibold px-2.5 py-1 rounded-full shrink-0">{{ $semesterLabel }}</span>@endif
                                        </div>
                                        <p class="text-sm text-gray-600 break-words"><span class="text-gray-400">Module:</span> {{ $session['module_name'] ?? $session['module_code'] ?? 'Not set' }}</p>
                                        <p class="text-sm text-gray-600"><span class="text-gray-400">Class:</span> {{ $session['class_code'] ?? '—' }}</p>
                                        <p class="text-sm text-gray-600"><span class="text-gray-400">Room:</span> {{ $session['room'] ?? '—' }}</p>
                                        <p class="text-sm text-gray-600"><span class="text-gray-400">Hours:</span> <span class="font-semibold text-gray-900">{{ $session['hours'] }}</span></p>
                                        @if ($period)
                                            <div class="space-y-1" data-period-block="{{ $sessionId }}">
                                                <p class="text-xs text-amber-700">Non-teaching day: {{ $period }}. Not counted unless you taught it.</p>
                                                <button type="button" class="period-open min-h-11 text-xs font-semibold text-[#148bc2] hover:underline cursor-pointer {{ $session['confirmed'] ? 'hidden' : '' }}" data-period-open="{{ $sessionId }}">I taught this session</button>
                                                <div class="period-reason {{ $session['confirmed'] ? '' : 'hidden' }}" data-reason-for="{{ $sessionId }}">
                                                    <input type="text" maxlength="255" value="{{ $session['override_reason'] }}" placeholder="Why did you teach on this day?" class="w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3 py-2 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition">
                                                    <p class="period-reason-error text-xs text-red-600 mt-1 {{ $periodNeedsReason ? '' : 'hidden' }}">Needs a reason or untick</p>
                                                </div>
                                            </div>
                                        @endif
                                        @unless ($period)
                                        <div class="session-note {{ $session['confirmed'] ? 'hidden' : '' }}" data-note-for="{{ $sessionId }}">
                                            <input type="text" value="{{ $session['lecturer_note'] }}" placeholder="Why didn't this run? e.g. public holiday" class="w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3 py-2 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition">
                                        </div>
                                        @endunless
                                        @if ($session['stale'])
                                            <div class="stale-notice bg-amber-50 border border-amber-100 rounded-md px-3 py-2 mt-1.5 flex items-center justify-between gap-2" data-stale-for="{{ $sessionId }}">
                                                <p class="text-xs text-amber-800">No longer on your timetable</p>
                                                <button type="button" class="stale-remove text-xs font-semibold text-amber-800 hover:text-amber-900 underline cursor-pointer min-h-11 px-1" data-session-id="{{ $sessionId }}">Remove</button>
                                            </div>
                                        @endif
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
                                    <div class="hidden lg:block min-w-0" data-session-row="{{ $sessionId }}">
                                        <div class="grid grid-cols-[20px_auto_auto_minmax(0,1fr)_auto_auto_auto_44px] items-center gap-x-3 gap-y-1 px-5 lg:px-6 py-3 text-sm min-w-0">
                                            <input type="checkbox" id="{{ $tableId }}" class="session-checkbox w-5 h-5 accent-[#1c1669] rounded" data-session-id="{{ $sessionId }}" data-hours="{{ $session['hours'] }}" data-class-key="{{ $session['class_code'] }}|{{ $session['module_code'] }}" data-session-date="{{ $session['session_date']->toDateString() }}" @if ($period) data-period="{{ $period }}" @endif {{ $session['confirmed'] ? 'checked' : '' }} {{ $periodLocked ? 'disabled' : '' }}>
                                            <label for="{{ $tableId }}" class="font-medium text-gray-900 cursor-pointer whitespace-nowrap">{{ $session['session_date']->format('D, d M') }}</label>
                                            <span class="text-gray-600 whitespace-nowrap">{{ $session['time'] ?? 'Not set' }}</span>
                                            <span class="text-gray-700 line-clamp-2 min-w-0" title="{{ $session['module_name'] ?? $session['module_code'] ?? 'Not set' }}">{{ $session['module_name'] ?? $session['module_code'] ?? 'Not set' }}</span>
                                            <span class="text-gray-500 whitespace-nowrap">{{ $session['class_code'] ?? '—' }}</span>
                                            <span class="text-gray-500 whitespace-nowrap">{{ $session['room'] ?? '—' }}</span>
                                            <span class="min-w-0">@if ($semesterLabel)<span class="inline-block bg-blue-50 text-blue-700 text-xs font-semibold px-2.5 py-1 rounded-full">{{ $semesterLabel }}</span>@endif</span>
                                            <span class="text-right font-medium text-gray-900">{{ $session['hours'] }}</span>
                                        </div>
                                        @if ($period)
                                            <div class="px-5 lg:px-6 pb-3 space-y-1" data-period-block="{{ $sessionId }}">
                                                <p class="text-xs text-amber-700">Non-teaching day: {{ $period }}. Not counted unless you taught it.</p>
                                                <button type="button" class="period-open min-h-11 text-xs font-semibold text-[#148bc2] hover:underline cursor-pointer {{ $session['confirmed'] ? 'hidden' : '' }}" data-period-open="{{ $sessionId }}">I taught this session</button>
                                                <div class="period-reason {{ $session['confirmed'] ? '' : 'hidden' }}" data-reason-for="{{ $sessionId }}">
                                                    <input type="text" maxlength="255" value="{{ $session['override_reason'] }}" placeholder="Why did you teach on this day?" class="w-full max-w-md min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3 py-2 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition">
                                                    <p class="period-reason-error text-xs text-red-600 mt-1 {{ $periodNeedsReason ? '' : 'hidden' }}">Needs a reason or untick</p>
                                                </div>
                                            </div>
                                        @endif
                                        @unless ($period)
                                        <div class="session-note {{ $session['confirmed'] ? 'hidden' : '' }} px-5 lg:px-6 pb-3" data-note-for="{{ $sessionId }}">
                                            <input type="text" value="{{ $session['lecturer_note'] }}" placeholder="Why didn't this run? e.g. public holiday" class="w-full max-w-md min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3 py-2 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition">
                                        </div>
                                        @endunless
                                        @if ($session['stale'])
                                            <div class="stale-notice bg-amber-50 border border-amber-100 rounded-md mx-5 lg:mx-6 mb-3 px-3 py-2 flex items-center justify-between gap-2" data-stale-for="{{ $sessionId }}">
                                                <p class="text-xs text-amber-800">No longer on your timetable</p>
                                                <button type="button" class="stale-remove text-xs font-semibold text-amber-800 hover:text-amber-900 underline cursor-pointer min-h-11 px-1" data-session-id="{{ $sessionId }}">Remove</button>
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </section>
                @endforeach

                {{-- Section 2: Your classes. Student counts are for the HOD's
                     verification only — never part of the payment calculation. --}}
                <section class="bg-white rounded-xl border border-gray-100 {{ $classes->isEmpty() ? 'hidden' : '' }}">
                    <div class="px-5 sm:px-6 py-4 border-b border-gray-100">
                        <h2 class="text-sm font-semibold text-gray-900">Your classes</h2>
                        <p class="text-sm text-gray-500 mt-0.5">Students per class, for your Head of Department to verify. It doesn't change your total.</p>
                    </div>

                    <div class="p-5 sm:p-6 space-y-5">
                        <div class="border border-dashed border-gray-200 rounded-lg p-4">
                            <div class="flex items-center justify-between gap-3 flex-wrap">
                                <div>
                                    <p class="text-sm font-medium text-gray-900">Import from a spreadsheet</p>
                                    <p class="text-sm text-gray-500 mt-0.5">Upload a class roster (CSV) exported from the school system.</p>
                                </div>
                                <label class="min-h-11 inline-flex items-center px-4 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium rounded-md cursor-pointer transition shrink-0">
                                    <span id="roster-upload-label">Choose file</span>
                                    <input type="file" id="roster-file-input" accept=".csv,text/csv" class="hidden">
                                </label>
                            </div>
                            <div id="roster-preview" class="hidden mt-4"></div>
                        </div>

                        <div id="class-rows" class="space-y-4">
                            @foreach ($classes as $class)
                                @php $classKey = $class['class_code'].'|'.$class['module_code']; @endphp
                                <div class="flex flex-col sm:flex-row sm:items-center gap-2 sm:gap-4" data-class-row data-class-key="{{ $classKey }}" data-class-code="{{ $class['class_code'] }}">
                                    <div class="flex-1 min-w-0">
                                        <p class="text-sm font-medium text-gray-900 break-words">{{ $class['module_name'] ?? $class['module_code'] }}</p>
                                        <p class="text-sm text-gray-500">{{ $class['class_code'] }} &middot; {{ $class['module_code'] }}</p>
                                    </div>
                                    <div class="sm:w-44 shrink-0">
                                        <label for="student-count-{{ $loop->index }}" class="sr-only">Number of students in {{ $class['class_code'] }}</label>
                                        <input type="number" min="0" step="1" inputmode="numeric" id="student-count-{{ $loop->index }}" value="{{ $studentCounts[$classKey] ?? '' }}" class="class-student-count w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition" data-class-key="{{ $classKey }}" placeholder="Number of students">
                                        <p class="class-count-error hidden text-sm text-red-600 mt-1">Enter a student count</p>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </section>

                {{-- Section 3: Extra duties. Paid at the same rate as teaching. --}}
                <section class="bg-white rounded-xl border border-gray-100">
                    <div class="px-5 sm:px-6 py-4 border-b border-gray-100 flex items-center justify-between gap-3">
                        <div>
                            <h2 class="text-sm font-semibold text-gray-900">Extra duties</h2>
                        </div>
                        <button type="button" id="add-duty-btn" class="min-h-11 inline-flex items-center gap-1.5 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold px-4 rounded-md transition shrink-0 cursor-pointer">
                            <span class="material-symbols-outlined text-base">add</span> Add duty
                        </button>
                    </div>

                    <p id="duty-feedback" class="hidden px-5 sm:px-6 py-2 text-sm font-medium text-green-700 bg-green-50 border-b border-green-100" role="status" aria-live="polite"></p>

                    <div id="duty-rows" class="divide-y divide-gray-100">
                        <div id="duty-empty-state" class="p-6 sm:p-8 text-center {{ $duties->isNotEmpty() ? 'hidden' : '' }}">
                            <p class="text-sm text-gray-500">No extra duties added yet.</p>
                        </div>

                        @foreach ($duties as $duty)
                            <div class="duty-row p-4 sm:p-5 space-y-3" data-duty-row data-duty-id="{{ $duty->id }}" data-client-id="server-{{ $duty->id }}" data-evidence-path="{{ $duty->evidence_path }}" data-evidence-filename="{{ $duty->evidence_filename }}" data-legacy-hours="{{ $duty->activity_type->value === 'marking' && (float) $duty->hours > 0 && ! $duty->script_count ? '1' : '' }}">
                                <div class="flex items-start justify-between gap-3">
                                    <span class="text-sm font-semibold text-gray-900">Duty <span class="duty-number"></span></span>
                                    <button type="button" class="duty-remove min-h-11 min-w-11 flex items-center justify-center text-gray-400 hover:text-red-600 transition cursor-pointer" aria-label="Remove duty">
                                        <span class="material-symbols-outlined text-xl">delete</span>
                                    </button>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div class="space-y-1.5">
                                        <label class="text-sm text-gray-700 block">Type</label>
                                        <select class="duty-type w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition">
                                            <option value="marking" {{ $duty->activity_type->value === 'marking' ? 'selected' : '' }}>Marking</option>
                                            <option value="invigilation" {{ $duty->activity_type->value === 'invigilation' ? 'selected' : '' }}>Invigilation</option>
                                            <option value="consultation" {{ $duty->activity_type->value === 'consultation' ? 'selected' : '' }}>Consultation</option>
                                            <option value="other" {{ $duty->activity_type->value === 'other' ? 'selected' : '' }}>Other</option>
                                        </select>
                                    </div>

                                    <div class="duty-hours-field space-y-1.5 {{ $duty->activity_type->value === 'marking' ? 'hidden' : '' }}">
                                        <label class="text-sm text-gray-700 block">Hours</label>
                                        <input type="number" min="0.5" step="0.5" inputmode="decimal" value="{{ rtrim(rtrim((string) $duty->hours, '0'), '.') ?: '0' }}" class="duty-hours w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition" placeholder="e.g. 4">
                                        <p class="duty-hours-error hidden text-sm text-red-600 mt-1">Enter the hours worked</p>
                                    </div>
                                </div>

                                <div class="duty-invigilation-field space-y-1.5 {{ $duty->activity_type->value !== 'invigilation' ? 'hidden' : '' }}">
                                    <label class="text-sm text-gray-700 block">Type of invigilation</label>
                                    <select class="duty-invigilation-type w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition">
                                        <option value="">Choose type</option>
                                        <option value="exam" {{ ($duty->invigilation_type?->value) === 'exam' ? 'selected' : '' }}>Exam</option>
                                        <option value="deferred" {{ ($duty->invigilation_type?->value) === 'deferred' ? 'selected' : '' }}>Deferred</option>
                                        <option value="supplementary" {{ ($duty->invigilation_type?->value) === 'supplementary' ? 'selected' : '' }}>Supplementary</option>
                                    </select>
                                    <p class="duty-invigilation-error hidden text-sm text-red-600 mt-1">Choose the type of invigilation</p>
                                </div>

                                <div class="duty-description-field space-y-1.5 {{ $duty->activity_type->value === 'invigilation' ? 'hidden' : '' }}">
                                    <label class="duty-description-label text-sm text-gray-700 block">Description</label>
                                    <input type="text" value="{{ $duty->description }}" class="duty-description w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition" placeholder="e.g. End of semester exam marking, CIS-CCS-121">
                                    <p class="duty-description-error hidden text-sm text-red-600 mt-1">Add a short description</p>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div class="duty-date-field space-y-1.5 {{ $duty->activity_type->value === 'marking' ? 'hidden' : '' }}">
                                        <label class="text-sm text-gray-700 block">Date <span class="duty-date-optional text-gray-400 font-normal">(optional, helps your HOD verify)</span></label>
                                        <input type="date" value="{{ optional($duty->session_date)->toDateString() }}" class="duty-date w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition">
                                        <p class="duty-date-error hidden text-sm text-red-600 mt-1">Enter the date you invigilated</p>
                                        <p class="duty-overlap-warning hidden text-sm text-amber-700 bg-amber-50 rounded-md px-3 py-2 mt-1.5">You have a class scheduled at this time.</p>
                                    </div>

                                    <div class="duty-scripts-field space-y-1.5 {{ $duty->activity_type->value !== 'marking' ? 'hidden' : '' }}">
                                        <label class="text-sm text-gray-700 block">Number of scripts</label>
                                        <input type="number" min="0" step="1" inputmode="numeric" value="{{ $duty->script_count }}" class="duty-scripts w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition" placeholder="e.g. 65">
                                        <p class="duty-scripts-error hidden text-sm text-red-600 mt-1">Enter the number of scripts marked</p>
                                    </div>
                                </div>

                                <div class="space-y-1.5">
                                    <label class="text-sm text-gray-700 block">Evidence <span class="text-gray-400 font-normal">(optional: PDF, JPG or PNG, max 5MB)</span></label>
                                    <input type="file" accept=".pdf,.jpg,.jpeg,.png" class="duty-evidence w-full text-sm text-gray-600 file:min-h-11 file:mr-3 file:px-4 file:rounded-md file:border-0 file:bg-[#eef1f8] file:text-gray-700 file:text-sm file:font-medium file:cursor-pointer">
                                    <p class="duty-evidence-status text-sm text-gray-500 {{ $duty->evidence_path ? '' : 'hidden' }}">@if ($duty->evidence_path)Uploaded: <a href="{{ route('claims.evidence', [$claim, $duty]) }}" target="_blank" rel="noopener" class="text-[#148bc2] font-semibold underline">{{ $duty->evidence_filename ?? 'evidence file' }}</a>@endif</p>
                                    <p class="duty-evidence-error hidden text-sm text-red-600"></p>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div id="duty-marking-summary" class="border-t border-gray-100 px-5 sm:px-6 py-3 text-sm text-gray-700 {{ $totals['marking_scripts'] > 0 ? '' : 'hidden' }}">
                        <span class="text-gray-500">Marking:</span>
                        <span id="duty-marking-text" class="font-medium">{{ $totals['marking_scripts'] }} scripts / {{ $scriptsPerHour }} per hour = {{ $totals['marking_hours'] }} {{ $totals['marking_hours'] == 1 ? 'hour' : 'hours' }}</span>
                    </div>
                </section>

                @if ($teachesOdel)
                    {{-- ODeL sessions: block-scheduled on specific dates, not a
                    recurring weekly pattern, so these are entered manually like
                    extra duties rather than fit into the week-grouped timetable
                    structure above. Only rendered for a lecturer the HOD has
                    flagged as teaching ODeL.

                    One row per session, laid out as a compact table on desktop
                    (a shared header names each column, so the per-field labels
                    below are only needed on mobile where there's no header to
                    read them from) and stacked fields on mobile. Same input
                    elements at every width, just repositioned by the grid, so
                    there's no separate mobile/desktop copy to keep in sync. --}}
                    <section class="bg-white rounded-xl border border-gray-100">
                        <div class="px-5 sm:px-6 py-4 border-b border-gray-100 flex items-center justify-between gap-3">
                            <div>
                                <h2 class="text-sm font-semibold text-gray-900">ODeL sessions</h2>
                                <p class="text-sm text-gray-500 mt-0.5">Block-scheduled ODeL contact sessions, paid at the teaching rate.</p>
                            </div>
                            <button type="button" id="add-odel-btn" class="min-h-11 inline-flex items-center gap-1.5 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold px-4 rounded-md transition shrink-0 cursor-pointer">
                                <span class="material-symbols-outlined text-base">add</span> Add ODeL session
                            </button>
                        </div>

                        <p id="odel-feedback" class="hidden px-5 sm:px-6 py-2 text-sm font-medium text-green-700 bg-green-50 border-b border-green-100" role="status" aria-live="polite"></p>

                        <div class="hidden lg:grid lg:grid-cols-[1.4fr_0.6fr_1.6fr_1.2fr_36px] lg:gap-2 px-5 sm:px-6 pt-4 text-xs font-semibold text-gray-500 uppercase tracking-wide">
                            <span>Date</span>
                            <span>Hours</span>
                            <span>Module code</span>
                            <span>Class</span>
                            <span></span>
                        </div>

                        <div id="odel-rows" class="divide-y divide-gray-100">
                            <div id="odel-empty-state" class="p-6 sm:p-8 text-center {{ $odelSessions->isNotEmpty() ? 'hidden' : '' }}">
                                <p class="text-sm text-gray-500">No ODeL sessions added yet.</p>
                            </div>

                            @foreach ($odelSessions as $odel)
                                <div class="odel-row p-4 sm:p-5 lg:py-3 space-y-3 lg:space-y-2" data-odel-row data-odel-id="{{ $odel->id }}" data-client-id="odel-server-{{ $odel->id }}">
                                    <div class="flex flex-col gap-3 lg:grid lg:grid-cols-[1.4fr_0.6fr_1.6fr_1.2fr_36px] lg:gap-2 lg:items-start">
                                        <div>
                                            <label class="text-sm text-gray-700 block mb-1 lg:sr-only">Date</label>
                                            <input type="date" value="{{ optional($odel->session_date)->toDateString() }}" class="odel-date w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition">
                                            <p class="odel-date-error hidden text-sm text-red-600 mt-1">Enter the session date</p>
                                        </div>

                                        <div>
                                            <label class="text-sm text-gray-700 block mb-1 lg:sr-only">Hours</label>
                                            <input type="number" min="0.5" step="0.5" inputmode="decimal" value="{{ rtrim(rtrim((string) $odel->hours, '0'), '.') ?: '0' }}" class="odel-hours w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-2 lg:px-2 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition" placeholder="3">
                                            <p class="odel-hours-error hidden text-sm text-red-600 mt-1">Enter the hours worked</p>
                                        </div>

                                        <div>
                                            <label class="text-sm text-gray-700 block mb-1 lg:sr-only">Module code</label>
                                            <input type="text" value="{{ $odel->module_code }}" list="odel-module-list" autocomplete="off" class="odel-module-code w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-2.5 lg:px-2 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition" placeholder="Type to search, e.g. CIS-DMS">
                                            <p class="odel-module-code-error hidden text-sm text-red-600 mt-1">Enter the module code</p>
                                        </div>

                                        <div>
                                            <label class="text-sm text-gray-700 block mb-1 lg:sr-only">Class or programme</label>
                                            <input type="text" value="{{ $odel->class_code }}" list="odel-class-list" autocomplete="off" class="odel-class-code w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-2.5 lg:px-2 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition" placeholder="e.g. BIS2O">
                                            <p class="odel-class-code-error hidden text-sm text-red-600 mt-1">Enter the class or programme</p>
                                        </div>

                                        <div class="flex justify-end lg:justify-center lg:pt-1 order-first lg:order-none">
                                            <button type="button" class="odel-remove min-h-11 min-w-11 flex items-center justify-center text-gray-400 hover:text-red-600 transition cursor-pointer" aria-label="Remove ODeL session">
                                                <span class="material-symbols-outlined text-xl">delete</span>
                                            </button>
                                        </div>
                                    </div>

                                    <div>
                                        <label class="text-sm text-gray-700 block mb-1">Module name</label>
                                        <input type="text" value="{{ $odel->module_name }}" class="odel-module-name w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition" placeholder="e.g. Database Management Systems">
                                        <p class="odel-module-name-error hidden text-sm text-red-600 mt-1">Enter the module name</p>
                                    </div>

                                    <div>
                                        <label class="text-sm text-gray-700 block mb-1">Description <span class="text-gray-400 font-normal">(optional)</span></label>
                                        <input type="text" value="{{ $odel->description }}" class="odel-description w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition" placeholder="e.g. Weekend block session, Blantyre centre">
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endif

                {{-- Section 4: overall note for the HOD reviewing this claim. --}}
                <section class="bg-white rounded-xl border border-gray-100">
                    <div class="px-5 sm:px-6 py-4 border-b border-gray-100">
                        <h2 class="text-sm font-semibold text-gray-900">Note for your Head of Department</h2>
                        <p class="text-sm text-gray-500 mt-0.5">Optional note for the reviewer.</p>
                    </div>
                    <div class="p-5 sm:p-6">
                        <label for="lecturer-note" class="sr-only">Note for your Head of Department</label>
                        <textarea id="lecturer-note" rows="3" class="w-full bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition" placeholder="e.g. I was on approved leave for two of these sessions.">{{ $claim->lecturer_note }}</textarea>
                    </div>
                </section>

                <template id="duty-row-template">
                    <div class="duty-row p-4 sm:p-5 space-y-3" data-duty-row>
                        <div class="flex items-start justify-between gap-3">
                            <span class="text-sm font-semibold text-gray-900">Duty <span class="duty-number"></span></span>
                            <button type="button" class="duty-remove min-h-11 min-w-11 flex items-center justify-center text-gray-400 hover:text-red-600 transition cursor-pointer" aria-label="Remove duty">
                                <span class="material-symbols-outlined text-xl">delete</span>
                            </button>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div class="space-y-1.5">
                                <label class="text-sm text-gray-700 block">Type</label>
                                <select class="duty-type w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition">
                                    <option value="marking">Marking</option>
                                    <option value="invigilation">Invigilation</option>
                                    <option value="consultation">Consultation</option>
                                    <option value="other">Other</option>
                                </select>
                            </div>

                            <div class="duty-hours-field space-y-1.5">
                                <label class="text-sm text-gray-700 block">Hours</label>
                                <input type="number" min="0.5" step="0.5" inputmode="decimal" class="duty-hours w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition" placeholder="e.g. 4">
                                <p class="duty-hours-error hidden text-sm text-red-600 mt-1">Enter the hours worked</p>
                            </div>
                        </div>

                        <div class="duty-invigilation-field space-y-1.5 hidden">
                            <label class="text-sm text-gray-700 block">Type of invigilation</label>
                            <select class="duty-invigilation-type w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition">
                                <option value="">Choose type</option>
                                <option value="exam">Exam</option>
                                <option value="deferred">Deferred</option>
                                <option value="supplementary">Supplementary</option>
                            </select>
                            <p class="duty-invigilation-error hidden text-sm text-red-600 mt-1">Choose the type of invigilation</p>
                        </div>

                        <div class="duty-description-field space-y-1.5">
                            <label class="duty-description-label text-sm text-gray-700 block">Description</label>
                            <input type="text" class="duty-description w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition" placeholder="e.g. End of semester exam marking, CIS-CCS-121">
                            <p class="duty-description-error hidden text-sm text-red-600 mt-1">Add a short description</p>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div class="duty-date-field space-y-1.5">
                                <label class="text-sm text-gray-700 block">Date <span class="duty-date-optional text-gray-400 font-normal">(optional, helps your HOD verify)</span></label>
                                <input type="date" class="duty-date w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition">
                                <p class="duty-date-error hidden text-sm text-red-600 mt-1">Enter the date you invigilated</p>
                                <p class="duty-overlap-warning hidden text-sm text-amber-700 bg-amber-50 rounded-md px-3 py-2 mt-1.5">You have a class scheduled at this time.</p>
                            </div>

                            <div class="duty-scripts-field space-y-1.5">
                                <label class="text-sm text-gray-700 block">Number of scripts</label>
                                <input type="number" min="0" step="1" inputmode="numeric" class="duty-scripts w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition" placeholder="e.g. 65">
                                <p class="duty-scripts-error hidden text-sm text-red-600 mt-1">Enter the number of scripts marked</p>
                            </div>
                        </div>

                        <div class="space-y-1.5">
                            <label class="text-sm text-gray-700 block">Evidence <span class="text-gray-400 font-normal">(optional: PDF, JPG or PNG, max 5MB)</span></label>
                            <input type="file" accept=".pdf,.jpg,.jpeg,.png" class="duty-evidence w-full text-sm text-gray-600 file:min-h-11 file:mr-3 file:px-4 file:rounded-md file:border-0 file:bg-[#eef1f8] file:text-gray-700 file:text-sm file:font-medium file:cursor-pointer">
                            <p class="duty-evidence-status hidden text-sm text-gray-500"></p>
                            <p class="duty-evidence-error hidden text-sm text-red-600"></p>
                        </div>
                    </div>
                </template>

                @if ($teachesOdel)
                    {{-- Suggestions from the synced timetable master data, the lecturer's
                    own department first. Typing a code that isn't listed still works. --}}
                    <datalist id="odel-module-list">
                        @foreach ($odelModules as $module)
                            <option value="{{ $module->code }}">{{ $module->name }}</option>
                        @endforeach
                    </datalist>
                    <datalist id="odel-class-list">
                        @foreach ($odelClasses as $class)
                            <option value="{{ $class }}"></option>
                        @endforeach
                    </datalist>

                    <template id="odel-row-template">
                        <div class="odel-row p-4 sm:p-5 lg:py-3 space-y-3 lg:space-y-2" data-odel-row>
                            <div class="flex flex-col gap-3 lg:grid lg:grid-cols-[1.4fr_0.6fr_1.6fr_1.2fr_36px] lg:gap-2 lg:items-start">
                                <div>
                                    <label class="text-sm text-gray-700 block mb-1 lg:sr-only">Date</label>
                                    <input type="date" class="odel-date w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition">
                                    <p class="odel-date-error hidden text-sm text-red-600 mt-1">Enter the session date</p>
                                </div>

                                <div>
                                    <label class="text-sm text-gray-700 block mb-1 lg:sr-only">Hours</label>
                                    <input type="number" min="0.5" step="0.5" inputmode="decimal" class="odel-hours w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-2 lg:px-2 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition" placeholder="3">
                                    <p class="odel-hours-error hidden text-sm text-red-600 mt-1">Enter the hours worked</p>
                                </div>

                                <div>
                                    <label class="text-sm text-gray-700 block mb-1 lg:sr-only">Module code</label>
                                    <input type="text" list="odel-module-list" autocomplete="off" class="odel-module-code w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-2.5 lg:px-2 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition" placeholder="Type to search, e.g. CIS-DMS">
                                    <p class="odel-module-code-error hidden text-sm text-red-600 mt-1">Enter the module code</p>
                                </div>

                                <div>
                                    <label class="text-sm text-gray-700 block mb-1 lg:sr-only">Class or programme</label>
                                    <input type="text" list="odel-class-list" autocomplete="off" class="odel-class-code w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-2.5 lg:px-2 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition" placeholder="e.g. BIS2O">
                                    <p class="odel-class-code-error hidden text-sm text-red-600 mt-1">Enter the class or programme</p>
                                </div>

                                <div class="flex justify-end lg:justify-center lg:pt-1 order-first lg:order-none">
                                    <button type="button" class="odel-remove min-h-11 min-w-11 flex items-center justify-center text-gray-400 hover:text-red-600 transition cursor-pointer" aria-label="Remove ODeL session">
                                        <span class="material-symbols-outlined text-xl">delete</span>
                                    </button>
                                </div>
                            </div>

                            <div>
                                <label class="text-sm text-gray-700 block mb-1">Module name</label>
                                <input type="text" class="odel-module-name w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition" placeholder="e.g. Database Management Systems">
                                <p class="odel-module-name-error hidden text-sm text-red-600 mt-1">Enter the module name</p>
                            </div>

                            <div>
                                <label class="text-sm text-gray-700 block mb-1">Description <span class="text-gray-400 font-normal">(optional)</span></label>
                                <input type="text" class="odel-description w-full min-h-11 bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition" placeholder="e.g. Weekend block session, Blantyre centre">
                            </div>
                        </div>
                    </template>
                @endif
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
                        <p id="summary-total-mobile" class="text-xl font-bold text-[#1c1669] whitespace-nowrap">MWK {{ number_format($totals['total_amount'], 0) }}</p>
                        <p class="text-xs text-gray-500 whitespace-nowrap"><span id="summary-total-hours-mobile">{{ rtrim(rtrim(number_format($totals['total_hours'], 1), '0'), '.') ?: '0' }}</span> hrs &middot; MWK {{ number_format((float) $ratePerHour, 2) }}/hr</p>
                        <p data-save-status class="text-xs text-gray-500 whitespace-nowrap min-h-[1rem]">Saved {{ $claim->updated_at->format('g:i A') }}</p>
                    </div>
                    <button type="button" class="continue-btn min-h-11 px-5 bg-gray-200 text-gray-500 text-sm font-semibold rounded-md cursor-not-allowed shrink-0 transition">Continue</button>
                </div>

                {{-- Desktop: sticky card, total as the hero number --}}
                <div class="hidden lg:block p-6 space-y-5">
                    <div>
                        <p class="text-sm text-gray-500">Total claim amount</p>
                        <p id="summary-total" class="text-3xl font-bold text-[#1c1669] whitespace-nowrap mt-1">MWK {{ number_format($totals['total_amount'], 2) }}</p>
                        <p data-save-status class="text-xs text-gray-500 mt-1 min-h-[1rem]">Saved {{ $claim->updated_at->format('g:i A') }}</p>
                    </div>
                    <div class="space-y-1.5 text-sm text-gray-500 border-t border-gray-100 pt-4">
                        <div class="flex justify-between"><span>Teaching hours</span><span id="summary-teaching-hours" class="font-medium text-gray-700">{{ rtrim(rtrim(number_format($totals['teaching_hours'], 1), '0'), '.') ?: '0' }}</span></div>
                        <div class="flex justify-between"><span>Extra duty hours</span><span id="summary-duty-hours" class="font-medium text-gray-700">{{ rtrim(rtrim(number_format($totals['duty_hours'], 1), '0'), '.') ?: '0' }}</span></div>
                        <div class="flex justify-between"><span>Marking hours</span><span id="summary-marking-hours" class="font-medium text-gray-700">{{ rtrim(rtrim(number_format($totals['marking_hours'], 1), '0'), '.') ?: '0' }}</span></div>
                        @if ($teachesOdel)
                            <div class="flex justify-between"><span>ODeL hours</span><span id="summary-odel-hours" class="font-medium text-gray-700">{{ rtrim(rtrim(number_format($totals['odel_hours'], 1), '0'), '.') ?: '0' }}</span></div>
                        @endif
                        <div class="flex justify-between"><span>Total hours</span><span id="summary-total-hours" class="font-medium text-gray-700">{{ rtrim(rtrim(number_format($totals['total_hours'], 1), '0'), '.') ?: '0' }}</span></div>
                        <div class="flex justify-between"><span>Rate per hour</span><span class="font-medium text-gray-700">MWK {{ number_format((float) $ratePerHour, 2) }}</span></div>
                    </div>
                    <button type="button" class="continue-btn w-full min-h-11 bg-gray-200 text-gray-500 text-sm font-semibold rounded-md cursor-not-allowed transition">Continue</button>
                    <p class="text-xs text-gray-500 text-center">You'll review everything on the next screen before submitting.</p>
                </div>
            </aside>
        </div>

        <script>
        (function () {
            var ratePerHour = {{ (float) $ratePerHour }};
            var scriptsPerHour = {{ (int) $scriptsPerHour }};
            var csrfToken = document.querySelector('meta[name="csrf-token"]').content;
            var rosterImportUrl = @json(route('lecturer.claims.rosterImport'));
            var evidenceUploadUrl = @json(route('lecturer.claims.uploadEvidence'));
            var autosaveUrl = @json(route('lecturer.claims.autosave', $claim));
            var removeSessionUrlTemplate = @json(route('lecturer.claims.destroySession', [$claim->id, '__SESSION__']));
            var summaryUrl = @json(route('lecturer.claims.summary', $claim));
            var dutyClientCounter = 0;
            var odelClientCounter = 0;
            @if ($teachesOdel)
            // An ODeL session must fall inside the claim period and can't be in
            // the future. The server re-checks this on submission.
            var odelMinDate = @json($claim->period_start->toDateString());
            var odelMaxDate = @json(min($claim->period_end->toDateString(), App\Services\ClaimDay::today()->toDateString()));
            var odelPeriodText = @json($claim->period_start->format('d M').' - '.$claim->period_end->format('d M Y'));
            var odelBaseClasses = @json($odelBaseClasses->values());
            var odelModuleNames = @json($odelModules->mapWithKeys(fn ($module) => [strtoupper($module->code) => $module->name]));
            @else
            var odelMinDate = '', odelMaxDate = '', odelPeriodText = '', odelModuleNames = {}, odelBaseClasses = [];
            @endif

            // ---- autosave state -------------------------------------------------
            var saveTimer = null;
            var retryTimer = null;
            var isSaving = false;
            var pendingResave = false;
            var dirty = false;
            var consecutiveFailures = 0;

            function formatNumber(n, decimals) {
                return n.toLocaleString('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
            }

            function isVisible(el) {
                return el.offsetParent !== null;
            }

            // Each session has TWO checkboxes in the DOM (mobile card + desktop
            // row) so neither layout needs horizontal scrolling. They're kept in
            // sync on every change and one per session is summed, so totals never
            // double-count. Visibility must not matter: a week collapsed by
            // default (long semester) hides its checkboxes but still counts.
            function sumConfirmedHours(container) {
                var total = 0;
                var seen = {};
                container.querySelectorAll('.session-checkbox').forEach(function (cb) {
                    var key = cb.dataset.sessionId;
                    if (seen[key]) return;
                    seen[key] = true;
                    if (cb.checked) total += parseFloat(cb.dataset.hours || '0');
                });
                return total;
            }

            function sumDutyHours() {
                var total = 0;
                document.querySelectorAll('.duty-hours').forEach(function (input) {
                    // Marking rows carry no hours of their own.
                    if (input.closest('[data-duty-row]').querySelector('.duty-type').value === 'marking') return;
                    var v = parseFloat(input.value);
                    if (!isNaN(v) && v > 0) total += v;
                });
                return total;
            }

            function sumMarkingScripts() {
                var total = 0;
                document.querySelectorAll('[data-duty-row]').forEach(function (row) {
                    if (row.querySelector('.duty-type').value !== 'marking') return;
                    var v = parseInt(row.querySelector('.duty-scripts').value, 10);
                    if (!isNaN(v) && v > 0) total += v;
                });
                return total;
            }

            // The same rule as App\Services\MarkingHours: the claim's total
            // scripts over scripts per hour, rounded once, half up.
            function markingHoursFor(scripts) {
                if (scripts <= 0) return 0;
                return Math.floor((2 * scripts + scriptsPerHour) / (2 * scriptsPerHour));
            }

            function sumOdelHours() {
                var total = 0;
                document.querySelectorAll('.odel-hours').forEach(function (input) {
                    var v = parseFloat(input.value);
                    if (!isNaN(v) && v > 0) total += v;
                });
                return total;
            }

            function toggleNote(checkbox) {
                var key = checkbox.dataset.sessionId;
                document.querySelectorAll('[data-note-for="' + key + '"]').forEach(function (note) {
                    note.classList.toggle('hidden', checkbox.checked);
                });
            }

            function syncSiblings(checkbox) {
                var key = checkbox.dataset.sessionId;
                document.querySelectorAll('.session-checkbox[data-session-id="' + key + '"]').forEach(function (sibling) {
                    if (sibling !== checkbox) sibling.checked = checkbox.checked;
                });
            }

            // A session in a non-teaching period is locked until the lecturer
            // gives a reason. Typing a reason ticks it (and it counts at once);
            // clearing the reason, or unticking, clears the override and locks
            // it again. A session ticked without a reason stays ticked and is
            // flagged, never silently unticked.
            function periodReasonInputs(id) {
                return document.querySelectorAll('[data-reason-for="' + id + '"] input');
            }

            function setPeriodState(id) {
                var boxes = document.querySelectorAll('.session-checkbox[data-session-id="' + id + '"]');
                if (!boxes.length || !boxes[0].dataset.period) return;
                var checked = boxes[0].checked;
                var first = periodReasonInputs(id)[0];
                var reason = first ? first.value.trim() : '';

                boxes.forEach(function (box) { box.disabled = !checked; });

                document.querySelectorAll('[data-reason-for="' + id + '"]').forEach(function (wrap) {
                    wrap.classList.toggle('hidden', !checked);
                    var error = wrap.querySelector('.period-reason-error');
                    if (error) error.classList.toggle('hidden', !(checked && reason === ''));
                });
                document.querySelectorAll('[data-period-open="' + id + '"]').forEach(function (btn) {
                    btn.classList.toggle('hidden', checked);
                });

                if (!checked) {
                    periodReasonInputs(id).forEach(function (input) { input.value = ''; });
                }
            }

            function allPeriodIds() {
                var ids = {};
                document.querySelectorAll('.session-checkbox[data-period]').forEach(function (cb) {
                    ids[cb.dataset.sessionId] = true;
                });
                return Object.keys(ids);
            }

            function syncNoteSiblings(input) {
                var key = input.closest('[data-note-for]').dataset.noteFor;
                document.querySelectorAll('[data-note-for="' + key + '"] input').forEach(function (sibling) {
                    if (sibling !== input) sibling.value = input.value;
                });
            }

            // A class row stays visible as long as at least one of its
            // sessions is still confirmed; untick every session for a class
            // and it drops out of "Your classes" entirely.
            function refreshClassRows() {
                document.querySelectorAll('[data-class-row]').forEach(function (row) {
                    var key = row.dataset.classKey;
                    var anyChecked = false;
                    document.querySelectorAll('.session-checkbox[data-class-key="' + key + '"]').forEach(function (cb) {
                        if (cb.checked) anyChecked = true;
                    });
                    row.classList.toggle('hidden', !anyChecked);
                });
            }

            function recalc() {
                var teachingHours = sumConfirmedHours(document);
                var dutyHours = sumDutyHours();
                var markingScripts = sumMarkingScripts();
                var markingHours = markingHoursFor(markingScripts);
                var odelHours = sumOdelHours();
                var totalHours = teachingHours + dutyHours + markingHours + odelHours;
                var totalAmount = totalHours * ratePerHour;

                document.getElementById('summary-marking-hours').textContent = formatNumber(markingHours, 0);
                document.getElementById('duty-marking-summary').classList.toggle('hidden', markingScripts === 0);
                document.getElementById('duty-marking-text').textContent = markingScripts + ' scripts / ' + scriptsPerHour
                    + ' per hour = ' + markingHours + (markingHours === 1 ? ' hour' : ' hours');

                document.getElementById('summary-teaching-hours').textContent = formatNumber(teachingHours, 1);
                document.getElementById('summary-duty-hours').textContent = formatNumber(dutyHours, 1);
                var odelSummaryEl = document.getElementById('summary-odel-hours');
                if (odelSummaryEl) odelSummaryEl.textContent = formatNumber(odelHours, 1);
                document.getElementById('summary-total-hours').textContent = formatNumber(totalHours, 1);
                document.getElementById('summary-total-hours-mobile').textContent = formatNumber(totalHours, 1);
                document.getElementById('summary-total').textContent = 'MWK ' + formatNumber(totalAmount, 2);
                document.getElementById('summary-total-mobile').textContent = 'MWK ' + formatNumber(totalAmount, 0);

                document.querySelectorAll('[data-week-block]').forEach(function (block) {
                    var weekHours = sumConfirmedHours(block);
                    var subtotalEl = block.querySelector('.week-subtotal');
                    if (subtotalEl) subtotalEl.textContent = formatNumber(weekHours, 1);
                });
            }

            // Mirrors ClaimReadinessChecker::missingRequirements() so the
            // Continue button and the inline messages agree with the
            // server-side rule that D2c will re-check at submission.
            function validateForm() {
                var seen = {};
                var anyConfirmedSession = false;
                document.querySelectorAll('.session-checkbox').forEach(function (cb) {
                    var key = cb.dataset.sessionId;
                    if (seen[key]) return;
                    seen[key] = true;
                    if (cb.checked) anyConfirmedSession = true;
                });

                var dutyRows = document.querySelectorAll('[data-duty-row]');
                var anyDuty = dutyRows.length > 0;

                var missingClassCount = false;
                document.querySelectorAll('[data-class-row]:not(.hidden)').forEach(function (row) {
                    var input = row.querySelector('.class-student-count');
                    var errorEl = row.querySelector('.class-count-error');
                    var invalid = input.value.trim() === '';
                    errorEl.classList.toggle('hidden', !invalid);
                    if (invalid) missingClassCount = true;
                });

                var dutyInvalid = false;
                dutyRows.forEach(function (row) {
                    var hoursInput = row.querySelector('.duty-hours');
                    var descInput = row.querySelector('.duty-description');
                    var hoursError = row.querySelector('.duty-hours-error');
                    var descError = row.querySelector('.duty-description-error');

                    var dutyType = row.querySelector('.duty-type').value;
                    var isInvigilation = dutyType === 'invigilation';
                    var isMarking = dutyType === 'marking';
                    var dateError = row.querySelector('.duty-date-error');
                    var typeError = row.querySelector('.duty-invigilation-error');
                    var scriptsError = row.querySelector('.duty-scripts-error');

                    // Marking is scripts and an optional note: no hours, no date.
                    var scriptsValue = parseInt(row.querySelector('.duty-scripts').value, 10);
                    var scriptsInvalid = isMarking && !(scriptsValue > 0);
                    var legacy = isMarking && row.dataset.legacyHours === '1' && scriptsInvalid;
                    scriptsError.textContent = legacy
                        ? 'Re-enter this marking as a number of scripts'
                        : 'Enter the number of scripts marked';
                    scriptsError.classList.toggle('hidden', !scriptsInvalid);

                    var hoursInvalid = !isMarking && !(parseFloat(hoursInput.value) > 0);
                    // Invigilation has no note: it needs a date and a type instead.
                    var descInvalid = !isInvigilation && !isMarking && descInput.value.trim() === '';
                    var dateInvalid = isInvigilation && row.querySelector('.duty-date').value.trim() === '';
                    var typeInvalid = isInvigilation && row.querySelector('.duty-invigilation-type').value === '';

                    hoursError.classList.toggle('hidden', !hoursInvalid);
                    descError.classList.toggle('hidden', !descInvalid);
                    dateError.classList.toggle('hidden', !dateInvalid);
                    typeError.classList.toggle('hidden', !typeInvalid);

                    if (hoursInvalid || descInvalid || dateInvalid || typeInvalid || scriptsInvalid) dutyInvalid = true;
                });

                var odelRows = document.querySelectorAll('[data-odel-row]');
                var anyOdel = odelRows.length > 0;

                var odelInvalid = false;
                odelRows.forEach(function (row) {
                    var hoursInput = row.querySelector('.odel-hours');
                    var dateInput = row.querySelector('.odel-date');
                    var moduleCodeInput = row.querySelector('.odel-module-code');
                    var moduleNameInput = row.querySelector('.odel-module-name');
                    var classCodeInput = row.querySelector('.odel-class-code');
                    var hoursError = row.querySelector('.odel-hours-error');
                    var dateError = row.querySelector('.odel-date-error');
                    var moduleCodeError = row.querySelector('.odel-module-code-error');
                    var moduleNameError = row.querySelector('.odel-module-name-error');
                    var classCodeError = row.querySelector('.odel-class-code-error');

                    var hoursInvalid = !(parseFloat(hoursInput.value) > 0);
                    var dateValue = dateInput.value.trim();
                    var dateInvalid = dateValue === '' || dateValue < odelMinDate || dateValue > odelMaxDate;
                    var moduleCodeInvalid = moduleCodeInput.value.trim() === '';
                    var moduleNameInvalid = moduleNameInput.value.trim() === '';
                    var classCodeInvalid = classCodeInput.value.trim() === '';

                    hoursError.classList.toggle('hidden', !hoursInvalid);
                    dateError.textContent = dateValue === ''
                        ? 'Enter the session date'
                        : 'The date must fall within ' + odelPeriodText + ' and not be in the future';
                    dateError.classList.toggle('hidden', !dateInvalid);
                    moduleCodeError.classList.toggle('hidden', !moduleCodeInvalid);
                    moduleNameError.classList.toggle('hidden', !moduleNameInvalid);
                    classCodeError.classList.toggle('hidden', !classCodeInvalid);

                    if (hoursInvalid || dateInvalid || moduleCodeInvalid || moduleNameInvalid || classCodeInvalid) odelInvalid = true;
                });

                var periodInvalid = false;
                allPeriodIds().forEach(function (id) {
                    var box = document.querySelector('.session-checkbox[data-session-id="' + id + '"]');
                    var input = periodReasonInputs(id)[0];
                    if (box && box.checked && (!input || input.value.trim() === '')) periodInvalid = true;
                });

                var canContinue = (anyConfirmedSession || anyDuty || anyOdel) && !missingClassCount && !dutyInvalid && !odelInvalid && !periodInvalid;

                document.querySelectorAll('.continue-btn').forEach(function (btn) {
                    btn.disabled = !canContinue;
                    btn.classList.toggle('cursor-not-allowed', !canContinue);
                    btn.classList.toggle('bg-gray-200', !canContinue);
                    btn.classList.toggle('text-gray-500', !canContinue);
                    btn.classList.toggle('bg-[#1c1669]', canContinue);
                    btn.classList.toggle('hover:bg-[#15114f]', canContinue);
                    btn.classList.toggle('text-white', canContinue);
                    btn.classList.toggle('cursor-pointer', canContinue);
                });

                return canContinue;
            }

            function renumberDuties() {
                document.querySelectorAll('[data-duty-row]').forEach(function (row, index) {
                    row.querySelector('.duty-number').textContent = index + 1;
                });
            }

            function toggleDutyEmptyState() {
                var any = document.querySelectorAll('[data-duty-row]').length > 0;
                document.getElementById('duty-empty-state').classList.toggle('hidden', any);
            }

            function toggleOdelEmptyState() {
                var emptyEl = document.getElementById('odel-empty-state');
                if (!emptyEl) return;
                var any = document.querySelectorAll('[data-odel-row]').length > 0;
                emptyEl.classList.toggle('hidden', any);
            }

            function fillOdelModuleName(row) {
                var code = row.querySelector('.odel-module-code').value.trim().toUpperCase();
                var name = odelModuleNames[code];
                if (name) row.querySelector('.odel-module-name').value = name;
            }

            // ODeL classes are the regular class with an O added: BIS2 becomes BIS2O.
            function normalizeOdelClass(row) {
                var input = row.querySelector('.odel-class-code');
                var code = input.value.trim().toUpperCase();
                if (odelBaseClasses.indexOf(code) !== -1) code += 'O';
                input.value = code;
            }

            function wireOdelRow(row) {
                var dateInput = row.querySelector('.odel-date');
                dateInput.min = odelMinDate;
                dateInput.max = odelMaxDate;
                row.querySelector('.odel-date').addEventListener('change', function () {
                    validateForm();
                    markDirty();
                });
                row.querySelector('.odel-hours').addEventListener('input', function () {
                    recalc();
                    validateForm();
                    markDirty();
                });
                row.querySelector('.odel-module-code').addEventListener('input', function () {
                    fillOdelModuleName(row);
                    validateForm();
                    markDirty();
                });
                row.querySelector('.odel-module-name').addEventListener('input', function () {
                    validateForm();
                    markDirty();
                });
                row.querySelector('.odel-class-code').addEventListener('change', function () {
                    normalizeOdelClass(row);
                    validateForm();
                    markDirty();
                });
                row.querySelector('.odel-class-code').addEventListener('input', function () {
                    validateForm();
                    markDirty();
                });
                row.querySelector('.odel-description').addEventListener('input', markDirty);
                row.querySelector('.odel-remove').addEventListener('click', function () {
                    row.remove();
                    toggleOdelEmptyState();
                    recalc();
                    validateForm();
                    markDirty();
                    flashFeedback('odel-feedback', 'ODeL session removed');
                });
            }

            function addOdelRow() {
                odelClientCounter++;
                var template = document.getElementById('odel-row-template');
                var fragment = template.content.cloneNode(true);
                var row = fragment.querySelector('[data-odel-row]');
                row.dataset.clientId = 'oc' + odelClientCounter;

                wireOdelRow(row);

                document.getElementById('odel-rows').appendChild(fragment);
                toggleOdelEmptyState();
                recalc();
                validateForm();

                return row;
            }

            function checkDutyOverlap(row, dateValue) {
                var warning = row.querySelector('.duty-overlap-warning');
                if (!dateValue) {
                    warning.classList.add('hidden');
                    return;
                }
                var sessionDates = {};
                document.querySelectorAll('.session-checkbox:checked').forEach(function (cb) {
                    if (cb.dataset.sessionDate) sessionDates[cb.dataset.sessionDate] = true;
                });
                warning.classList.toggle('hidden', !sessionDates[dateValue]);
            }

            function uploadEvidence(row, file) {
                if (!file) return;
                var statusEl = row.querySelector('.duty-evidence-status');
                var errorEl = row.querySelector('.duty-evidence-error');
                errorEl.classList.add('hidden');
                errorEl.textContent = '';
                statusEl.classList.remove('hidden');
                statusEl.textContent = 'Uploading…';

                var formData = new FormData();
                formData.append('evidence', file);

                fetch(evidenceUploadUrl, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                    body: formData,
                })
                .then(function (res) {
                    return res.json().then(function (data) { return { ok: res.ok, data: data }; });
                })
                .then(function (result) {
                    if (!result.ok) {
                        statusEl.classList.add('hidden');
                        errorEl.textContent = (result.data && result.data.message) || 'Could not upload this file.';
                        errorEl.classList.remove('hidden');
                        return;
                    }
                    row.dataset.evidencePath = result.data.path;
                    row.dataset.evidenceFilename = result.data.filename;
                    statusEl.textContent = 'Uploaded: ' + result.data.filename;
                    // The file is already on disk — attach it to the draft
                    // straight away rather than waiting on further typing.
                    markDirty();
                })
                .catch(function () {
                    statusEl.classList.add('hidden');
                    errorEl.textContent = 'Could not upload this file. Check your connection and try again.';
                    errorEl.classList.remove('hidden');
                });
            }

            function wireDutyRow(row) {
                var typeSelect = row.querySelector('.duty-type');
                var scriptsField = row.querySelector('.duty-scripts-field');
                var invigilationField = row.querySelector('.duty-invigilation-field');
                var descriptionField = row.querySelector('.duty-description-field');
                var dateOptional = row.querySelector('.duty-date-optional');
                // Each activity type shows only the inputs that belong to it:
                // scripts for marking, a sitting type (and no note) for
                // invigilation, whose date is required.
                function syncTypeFields() {
                    var isInvigilation = typeSelect.value === 'invigilation';
                    var isMarking = typeSelect.value === 'marking';
                    scriptsField.classList.toggle('hidden', !isMarking);
                    invigilationField.classList.toggle('hidden', !isInvigilation);
                    // Marking: a note, no hours and no date. Invigilation: no note.
                    descriptionField.classList.toggle('hidden', isInvigilation);
                    row.querySelector('.duty-description-label').textContent = isMarking ? 'Note (optional)' : 'Description';
                    row.querySelector('.duty-hours-field').classList.toggle('hidden', isMarking);
                    row.querySelector('.duty-date-field').classList.toggle('hidden', isMarking);
                    dateOptional.classList.toggle('hidden', isInvigilation);
                }
                syncTypeFields();
                typeSelect.addEventListener('change', function () {
                    syncTypeFields();
                    recalc();
                    validateForm();
                    markDirty();
                });
                row.querySelector('.duty-invigilation-type').addEventListener('change', function () {
                    validateForm();
                    markDirty();
                });

                row.querySelector('.duty-hours').addEventListener('input', function () {
                    recalc();
                    validateForm();
                    markDirty();
                });
                row.querySelector('.duty-description').addEventListener('input', function () {
                    validateForm();
                    markDirty();
                });
                row.querySelector('.duty-date').addEventListener('change', function (e) {
                    checkDutyOverlap(row, e.target.value);
                    validateForm();
                    markDirty();
                });
                row.querySelector('.duty-scripts').addEventListener('input', function () {
                    recalc();
                    validateForm();
                    markDirty();
                });
                row.querySelector('.duty-evidence').addEventListener('change', function (e) {
                    uploadEvidence(row, e.target.files[0]);
                });
                row.querySelector('.duty-remove').addEventListener('click', function () {
                    row.remove();
                    renumberDuties();
                    toggleDutyEmptyState();
                    recalc();
                    validateForm();
                    markDirty();
                    flashFeedback('duty-feedback', 'Duty removed');
                });

                checkDutyOverlap(row, row.querySelector('.duty-date').value);
            }

            function addDutyRow() {
                dutyClientCounter++;
                var template = document.getElementById('duty-row-template');
                var fragment = template.content.cloneNode(true);
                var row = fragment.querySelector('[data-duty-row]');
                row.dataset.clientId = 'c' + dutyClientCounter;

                wireDutyRow(row);

                document.getElementById('duty-rows').appendChild(fragment);
                renumberDuties();
                toggleDutyEmptyState();
                recalc();
                validateForm();

                return row;
            }

            // Feedback for add and remove: a short confirmation near the
            // action, a scroll to the new item with a brief highlight, focus
            // in its first field, and the button held for a moment so a
            // double click cannot add twice.
            function flashFeedback(id, text) {
                var el = document.getElementById(id);
                if (!el) return;
                el.textContent = text;
                el.classList.remove('hidden');
                clearTimeout(el._hideTimer);
                el._hideTimer = setTimeout(function () { el.classList.add('hidden'); }, 3500);
            }

            function revealRow(row, focusSelector) {
                row.scrollIntoView({ behavior: 'smooth', block: 'center' });
                row.style.transition = 'background-color 0.3s';
                row.style.backgroundColor = '#fef9c3';
                setTimeout(function () {
                    row.style.transition = 'background-color 1.7s';
                    row.style.backgroundColor = '';
                }, 300);
                var field = row.querySelector(focusSelector);
                if (field) field.focus({ preventScroll: true });
            }

            function guardedAdd(button, action) {
                button.addEventListener('click', function () {
                    if (button.disabled) return;
                    var original = button.innerHTML;
                    button.disabled = true;
                    button.textContent = 'Adding...';
                    try {
                        action();
                    } finally {
                        setTimeout(function () {
                            button.innerHTML = original;
                            button.disabled = false;
                        }, 700);
                    }
                });
            }

            guardedAdd(document.getElementById('add-duty-btn'), function () {
                var row = addDutyRow();
                flashFeedback('duty-feedback', 'Duty ' + document.querySelectorAll('[data-duty-row]').length + ' added');
                revealRow(row, '.duty-type');
            });

            document.querySelectorAll('[data-duty-row]').forEach(wireDutyRow);
            renumberDuties();

            var addOdelBtn = document.getElementById('add-odel-btn');
            if (addOdelBtn) {
                guardedAdd(addOdelBtn, function () {
                    var row = addOdelRow();
                    flashFeedback('odel-feedback', 'ODeL session ' + document.querySelectorAll('[data-odel-row]').length + ' added');
                    revealRow(row, 'input, select');
                });
            }

            document.querySelectorAll('[data-odel-row]').forEach(wireOdelRow);

            document.querySelectorAll('.session-checkbox').forEach(function (cb) {
                cb.addEventListener('change', function () {
                    syncSiblings(cb);
                    toggleNote(cb);
                    setPeriodState(cb.dataset.sessionId);
                    refreshClassRows();
                    recalc();
                    validateForm();
                    markDirty();
                });
            });

            document.querySelectorAll('[data-note-for] input').forEach(function (input) {
                input.addEventListener('input', function () {
                    syncNoteSiblings(input);
                    markDirty();
                });
            });

            document.querySelectorAll('[data-period-open]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var id = btn.dataset.periodOpen;
                    document.querySelectorAll('[data-reason-for="' + id + '"]').forEach(function (wrap) {
                        wrap.classList.remove('hidden');
                    });
                    document.querySelectorAll('[data-period-open="' + id + '"]').forEach(function (b) {
                        b.classList.add('hidden');
                    });
                    var visibleInput = Array.prototype.find.call(periodReasonInputs(id), isVisible);
                    if (visibleInput) visibleInput.focus();
                });
            });

            // Typing a reason ticks the session and it counts at once.
            // Clearing it unticks the session and clears the override.
            document.querySelectorAll('[data-reason-for] input').forEach(function (input) {
                input.addEventListener('input', function () {
                    var id = input.closest('[data-reason-for]').dataset.reasonFor;
                    periodReasonInputs(id).forEach(function (sibling) {
                        if (sibling !== input) sibling.value = input.value;
                    });
                    var hasReason = input.value.trim() !== '';
                    var boxes = document.querySelectorAll('.session-checkbox[data-session-id="' + id + '"]');
                    boxes.forEach(function (box) {
                        box.disabled = false;
                        box.checked = hasReason;
                    });
                    if (hasReason) {
                        document.querySelectorAll('[data-reason-for="' + id + '"] .period-reason-error').forEach(function (e) {
                            e.classList.add('hidden');
                        });
                    } else {
                        setPeriodState(id);
                    }
                    refreshClassRows();
                    recalc();
                    validateForm();
                    markDirty();
                });
            });

            document.querySelectorAll('[data-week-tick-all]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var block = btn.closest('[data-week-block]');
                    block.querySelectorAll('.session-checkbox').forEach(function (cb) {
                        if (cb.disabled) return;
                        cb.checked = true;
                        toggleNote(cb);
                    });
                    refreshClassRows();
                    recalc();
                    validateForm();
                    markDirty();
                });
            });

            document.querySelectorAll('[data-week-untick-all]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var block = btn.closest('[data-week-block]');
                    block.querySelectorAll('.session-checkbox').forEach(function (cb) {
                        cb.checked = false;
                        toggleNote(cb);
                        setPeriodState(cb.dataset.sessionId);
                    });
                    refreshClassRows();
                    recalc();
                    validateForm();
                    markDirty();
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

            document.querySelectorAll('.class-student-count').forEach(function (input) {
                input.addEventListener('input', function () {
                    validateForm();
                    markDirty();
                });
            });

            document.querySelectorAll('.stale-remove').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    if (!confirm("Remove this session? It no longer appears on your timetable.")) return;
                    var id = btn.dataset.sessionId;
                    fetch(removeSessionUrlTemplate.replace('__SESSION__', id), {
                        method: 'DELETE',
                        headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                    }).then(function (res) {
                        if (!res.ok) return;
                        document.querySelectorAll('[data-session-row="' + id + '"]').forEach(function (el) { el.remove(); });
                        refreshClassRows();
                        recalc();
                        validateForm();
                    });
                });
            });

            var lecturerNoteInput = document.getElementById('lecturer-note');
            if (lecturerNoteInput) {
                lecturerNoteInput.addEventListener('input', markDirty);
            }

            // CSV import: parse + preview only. Nothing is applied to the
            // number inputs until the lecturer explicitly accepts it.
            var rosterFileInput = document.getElementById('roster-file-input');
            var rosterUploadLabel = document.getElementById('roster-upload-label');
            var rosterPreview = document.getElementById('roster-preview');

            function resetRosterInput() {
                rosterFileInput.value = '';
                rosterUploadLabel.textContent = 'Choose file';
                rosterPreview.classList.add('hidden');
                rosterPreview.innerHTML = '';
            }

            function applyRosterCounts(matched) {
                matched.forEach(function (m) {
                    document.querySelectorAll('.class-student-count[data-class-key^="' + m.class_code + '|"]').forEach(function (input) {
                        input.value = m.student_count;
                    });
                });
                resetRosterInput();
                validateForm();
                markDirty();
            }

            function renderRosterPreview(result) {
                rosterPreview.classList.remove('hidden');
                rosterPreview.innerHTML = '';

                if (!result.matched || !result.matched.length) {
                    var none = document.createElement('p');
                    none.className = 'text-sm text-gray-600';
                    none.textContent = 'No matching classes were found in that file. You can still enter counts manually.';
                    rosterPreview.appendChild(none);
                    return;
                }

                var list = document.createElement('div');
                list.className = 'space-y-1';
                result.matched.forEach(function (m) {
                    var line = document.createElement('p');
                    line.className = 'text-sm text-gray-700';
                    line.textContent = m.class_code + ': ' + m.student_count + ' students';
                    list.appendChild(line);
                });
                rosterPreview.appendChild(list);

                if (result.unmatched && result.unmatched.length) {
                    var note = document.createElement('p');
                    note.className = 'text-sm text-gray-500 mt-2';
                    note.textContent = 'Not part of this claim, so ignored: ' + result.unmatched.join(', ');
                    rosterPreview.appendChild(note);
                }

                var actions = document.createElement('div');
                actions.className = 'flex items-center gap-3 mt-3';

                var applyBtn = document.createElement('button');
                applyBtn.type = 'button';
                applyBtn.className = 'min-h-11 px-4 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold rounded-md transition cursor-pointer';
                applyBtn.textContent = 'Use these counts';
                applyBtn.addEventListener('click', function () { applyRosterCounts(result.matched); });

                var discardBtn = document.createElement('button');
                discardBtn.type = 'button';
                discardBtn.className = 'min-h-11 px-4 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium rounded-md transition cursor-pointer';
                discardBtn.textContent = 'Discard';
                discardBtn.addEventListener('click', resetRosterInput);

                actions.appendChild(applyBtn);
                actions.appendChild(discardBtn);
                rosterPreview.appendChild(actions);
            }

            rosterFileInput.addEventListener('change', function (e) {
                var file = e.target.files[0];
                if (!file) return;
                rosterUploadLabel.textContent = file.name;

                var classCodes = Array.from(new Set(Array.from(document.querySelectorAll('[data-class-row]')).map(function (r) {
                    return r.dataset.classCode;
                })));

                var formData = new FormData();
                formData.append('file', file);
                formData.append('classes', JSON.stringify(classCodes));

                fetch(rosterImportUrl, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                    body: formData,
                })
                .then(function (res) { return res.json(); })
                .then(renderRosterPreview)
                .catch(function () {
                    rosterPreview.classList.remove('hidden');
                    rosterPreview.innerHTML = '<p class="text-sm text-red-600">Could not read that file. Try exporting it again, or enter counts manually.</p>';
                });
            });

            // ---- autosave ---------------------------------------------------

            function collectPayload() {
                var sessions = [];
                var seenSessions = {};
                document.querySelectorAll('.session-checkbox').forEach(function (cb) {
                    var id = cb.dataset.sessionId;
                    if (seenSessions[id]) return;
                    seenSessions[id] = true;
                    var noteInput = document.querySelector('[data-note-for="' + id + '"] input');
                    var reasonInput = periodReasonInputs(id)[0];
                    sessions.push({
                        id: parseInt(id, 10),
                        confirmed: cb.checked,
                        note: noteInput ? noteInput.value : '',
                        override_reason: reasonInput ? reasonInput.value : null,
                    });
                });

                var studentCounts = {};
                document.querySelectorAll('.class-student-count').forEach(function (input) {
                    studentCounts[input.dataset.classKey] = input.value === '' ? null : input.value;
                });

                var duties = [];
                document.querySelectorAll('[data-duty-row]').forEach(function (row) {
                    duties.push({
                        client_id: row.dataset.clientId || null,
                        id: row.dataset.dutyId ? parseInt(row.dataset.dutyId, 10) : null,
                        type: row.querySelector('.duty-type').value || null,
                        invigilation_type: row.querySelector('.duty-type').value === 'invigilation'
                            ? (row.querySelector('.duty-invigilation-type').value || null)
                            : null,
                        hours: row.querySelector('.duty-type').value === 'marking' ? null : (row.querySelector('.duty-hours').value || null),
                        description: row.querySelector('.duty-description').value,
                        date: row.querySelector('.duty-type').value === 'marking' ? null : (row.querySelector('.duty-date').value || null),
                        script_count: row.querySelector('.duty-scripts').value || null,
                        evidence_path: row.dataset.evidencePath || null,
                        evidence_filename: row.dataset.evidenceFilename || null,
                    });
                });

                var odelSessions = [];
                document.querySelectorAll('[data-odel-row]').forEach(function (row) {
                    odelSessions.push({
                        client_id: row.dataset.clientId || null,
                        id: row.dataset.odelId ? parseInt(row.dataset.odelId, 10) : null,
                        date: row.querySelector('.odel-date').value || null,
                        hours: row.querySelector('.odel-hours').value || null,
                        module_code: row.querySelector('.odel-module-code').value || null,
                        module_name: row.querySelector('.odel-module-name').value || null,
                        class_code: row.querySelector('.odel-class-code').value || null,
                        description: row.querySelector('.odel-description').value,
                    });
                });

                return {
                    sessions: sessions,
                    student_counts: studentCounts,
                    duties: duties,
                    odel_sessions: odelSessions,
                    lecturer_note: lecturerNoteInput ? lecturerNoteInput.value : null,
                };
            }

            function applyDutyAssignments(assignments) {
                if (!assignments) return;
                assignments.forEach(function (a) {
                    if (!a.client_id) return;
                    var row = document.querySelector('[data-duty-row][data-client-id="' + a.client_id + '"]');
                    if (row) row.dataset.dutyId = a.id;
                });
            }

            function applyOdelAssignments(assignments) {
                if (!assignments) return;
                assignments.forEach(function (a) {
                    if (!a.client_id) return;
                    var row = document.querySelector('[data-odel-row][data-client-id="' + a.client_id + '"]');
                    if (row) row.dataset.odelId = a.id;
                });
            }

            function formatSavedTime(date) {
                return date.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
            }

            function setSaveStatus(state, when) {
                document.querySelectorAll('[data-save-status]').forEach(function (el) {
                    if (state === 'saving') {
                        el.textContent = 'Saving…';
                        el.classList.remove('text-red-600');
                        el.classList.add('text-gray-500');
                    } else if (state === 'saved') {
                        el.textContent = 'Saved ' + when;
                        el.classList.remove('text-red-600');
                        el.classList.add('text-gray-500');
                    } else {
                        el.textContent = consecutiveFailures >= 3
                            ? "Couldn't save for a while. Check your connection. We'll keep trying."
                            : "Couldn't save just now. Retrying…";
                        el.classList.remove('text-gray-500');
                        el.classList.add('text-red-600');
                    }
                });
            }

            function markDirty() {
                dirty = true;
                clearTimeout(saveTimer);
                saveTimer = setTimeout(performSave, 1500);
            }

            function performSave() {
                if (isSaving) {
                    pendingResave = true;
                    return;
                }

                clearTimeout(retryTimer);
                isSaving = true;
                setSaveStatus('saving');

                fetch(autosaveUrl, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                    body: JSON.stringify(collectPayload()),
                })
                .then(function (res) {
                    if (res.status === 422) {
                        // The server refused a tick (no reason on a non-teaching
                        // day). Say why and reload the saved state, rather than
                        // retrying the same payload forever.
                        return res.json().then(function (body) {
                            dirty = false;
                            window.alert(body.message || 'That change could not be saved.');
                            window.location.reload();
                            throw new Error('Rejected');
                        });
                    }
                    if (!res.ok) throw new Error('Save failed');
                    return res.json();
                })
                .then(function (data) {
                    isSaving = false;
                    dirty = false;
                    consecutiveFailures = 0;
                    applyDutyAssignments(data.duties);
                    applyOdelAssignments(data.odel_sessions);
                    setSaveStatus('saved', formatSavedTime(new Date()));
                    if (pendingResave) {
                        pendingResave = false;
                        scheduleSave();
                    }
                })
                .catch(function () {
                    isSaving = false;
                    consecutiveFailures++;
                    setSaveStatus('failing');
                    // Never give up silently — back off, but keep retrying.
                    var delay = Math.min(5000 * consecutiveFailures, 30000);
                    retryTimer = setTimeout(performSave, delay);
                });
            }

            function scheduleSave() {
                clearTimeout(saveTimer);
                saveTimer = setTimeout(performSave, 1500);
            }

            window.addEventListener('beforeunload', function (e) {
                if (!dirty) return;
                e.preventDefault();
                e.returnValue = '';
            });

            // Continue flushes any pending edit before leaving the page, so
            // the summary a lecturer reviews next is never a beat behind
            // what they just typed. If saving is stuck (offline, server
            // error), give up waiting after 10s rather than trapping them
            // on a page that looks frozen.
            function goToSummary() {
                var buttons = document.querySelectorAll('.continue-btn');
                buttons.forEach(function (b) { b.disabled = true; b.textContent = 'Continuing…'; });

                if (!dirty) {
                    window.location.href = summaryUrl;
                    return;
                }

                clearTimeout(saveTimer);
                performSave();

                var waited = 0;
                var check = setInterval(function () {
                    waited += 150;
                    if (!dirty && !isSaving) {
                        clearInterval(check);
                        window.location.href = summaryUrl;
                        return;
                    }
                    if (waited >= 10000) {
                        clearInterval(check);
                        buttons.forEach(function (b) { b.disabled = false; b.textContent = 'Continue'; });
                    }
                }, 150);
            }

            document.querySelectorAll('.continue-btn').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    if (btn.disabled) return;
                    goToSummary();
                });
            });

            // Keep the fixed mobile bar pinned above an open on-screen
            // keyboard rather than potentially sitting underneath it.
            if (window.visualViewport) {
                var summaryBar = document.getElementById('claim-summary');
                var adjustForKeyboard = function () {
                    if (window.innerWidth >= 1024) {
                        summaryBar.style.bottom = '';
                        return;
                    }
                    var offset = window.innerHeight - window.visualViewport.height - window.visualViewport.offsetTop;
                    summaryBar.style.bottom = Math.max(0, offset) + 'px';
                };
                window.visualViewport.addEventListener('resize', adjustForKeyboard);
                window.visualViewport.addEventListener('scroll', adjustForKeyboard);
            }

            recalc();
            validateForm();
        })();
        </script>
    @endif

</x-app-layout>
