@php
    $firstName = explode(' ', trim($data->user->name))[0] ?? $data->user->name;
    $weeklyHoursDisplay = rtrim(rtrim(number_format($data->weeklyHours, 1), '0'), '.') ?: '0';
    $submittedClaim = session('claim_submitted') ? $data->claims->firstWhere('id', session('claim_submitted')) : null;

    $claimStatusBadge = function ($claim) {
        return match ($claim->status->value) {
            'draft' => ['label' => 'Draft', 'class' => 'bg-amber-50 text-amber-700'],
            'submitted' => ['label' => 'Submitted, awaiting HOD review', 'class' => 'bg-blue-50 text-blue-700'],
            'hod_approved' => ['label' => 'Approved by HOD, awaiting Dean review', 'class' => 'bg-blue-50 text-blue-700'],
            'dean_approved' => ['label' => 'Approved by Dean, awaiting payment', 'class' => 'bg-blue-50 text-blue-700'],
            'paid' => ['label' => 'Paid', 'class' => 'bg-green-50 text-green-700'],
            'rejected' => ['label' => 'Returned for changes', 'class' => 'bg-amber-50 text-amber-700'],
            default => ['label' => $claim->status->label(), 'class' => 'bg-gray-100 text-gray-700'],
        };
    };
@endphp

<x-app-layout title="Payment Claims">
<style>
    /* Arriving from "N drafts" or "N returned": the list scrolls into view and flashes once. */
    html { scroll-behavior: smooth; }
    .claims-list:target { animation: claims-list-flash 2s ease-out; scroll-margin-top: 16px; }
    @keyframes claims-list-flash { 0% { box-shadow: 0 0 0 4px #fde68a; } 100% { box-shadow: 0 0 0 4px transparent; } }
</style>


    @unless (auth()->user()->hasBankDetails())
        <div class="bg-amber-50 border border-amber-100 rounded-xl px-4 py-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <p class="text-sm text-amber-800">Add your bank details so you can submit claims and get paid.</p>
            <a href="{{ route('profile.edit') }}#bank-details" class="inline-flex items-center justify-center min-h-11 px-4 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold rounded-md transition-colors">Add bank details</a>
        </div>
    @endunless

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

    @if ($data->notLinked)
        <div class="bg-white rounded-xl border border-gray-100 p-8 sm:p-10 flex flex-col items-center text-center gap-3 max-w-lg mx-auto">
            <span class="material-symbols-outlined text-4xl text-[#1c1669]">link_off</span>
            <h1 class="text-lg font-bold text-gray-900">Your account isn't linked to the timetable system yet</h1>
            <p class="text-sm text-gray-600">Contact your Head of Department so they can link your account. Once that's done, your weekly timetable and claim details will appear here automatically.</p>
        </div>
    @elseif ($data->noLocalRecord)
        <div class="bg-white rounded-xl border border-gray-100 p-8 sm:p-10 flex flex-col items-center text-center gap-3 max-w-lg mx-auto">
            <span class="material-symbols-outlined text-4xl text-[#1c1669]">sync_problem</span>
            <h1 class="text-lg font-bold text-gray-900">We can't find your timetable record yet</h1>
            <p class="text-sm text-gray-600">This usually clears up after the next system sync. Check back shortly, and if it's still like this tomorrow, contact your Head of Department.</p>
        </div>
    @else

        @if ($data->refreshFailed && ! session('timetable_notice'))
            <div class="bg-amber-50 border border-amber-100 text-amber-800 text-sm rounded-xl px-4 py-3">
                We couldn't reach the timetable system just now. You're seeing the last known version.
            </div>
        @endif

        @if ($submittedClaim)
            <div class="bg-white rounded-xl border border-gray-100 p-5 sm:p-6">
                <div class="flex items-start gap-3">
                    <span class="material-symbols-outlined text-2xl text-green-600 shrink-0">check_circle</span>
                    <div class="min-w-0">
                        <h2 class="text-base font-bold text-gray-900">Claim submitted</h2>
                        <p class="text-sm text-gray-600 mt-1 break-words">
                            {{ $submittedClaim->reference }} &middot;
                            {{ $submittedClaim->period_label ?? $submittedClaim->period_start->format('d M Y') }} &middot;
                            MWK {{ number_format((float) $submittedClaim->total_amount, 2) }}
                        </p>
                        <p class="text-sm text-gray-600 mt-2">Your Head of Department has been notified and will review this claim.</p>
                        <a href="{{ route('lecturer.claims.show', $submittedClaim) }}" class="inline-flex items-center min-h-11 text-sm font-semibold text-[#1c1669] mt-1">View claim</a>
                    </div>
                </div>
            </div>
        @endif

        <div class="bg-white rounded-xl p-5 sm:p-6 border border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <p class="text-xs text-gray-500">{{ now()->format('F Y') }} claim cycle</p>
                <h1 class="text-xl font-bold text-gray-900 mt-0.5">Welcome back, {{ $firstName }}</h1>
                <p class="text-sm text-gray-500 mt-1">Check your timetable hours, submit a claim, and follow it through approval.</p>
            </div>
            <a href="{{ route('lecturer.claims.create') }}" class="min-h-11 inline-flex items-center justify-center bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold px-4 rounded-md transition shrink-0 text-center">Start a new claim</a>
        </div>

        <div class="grid grid-cols-1 gap-5">
            <div class="bg-white rounded-xl p-5 border border-gray-100">
                <p class="text-sm text-gray-500">Hours scheduled this week</p>
                <p class="text-2xl font-bold text-gray-900 mt-1">{{ $weeklyHoursDisplay }}</p>
                <p class="text-sm text-gray-500 mt-1">From your weekly timetable below</p>
            </div>
        </div>

        {{-- My claims summary: this lecturer's own claims, ignoring the search below. --}}
        @php
            $ov = $overview;
            $strip = ['draft' => 'Draft', 'with_hod' => 'With HOD', 'with_dean' => 'With Dean', 'with_finance' => 'With Finance', 'paid' => 'Paid', 'rejected' => 'Rejected'];
        @endphp
        <section class="bg-white rounded-xl border border-gray-100">
            <div class="px-5 sm:px-6 py-4 border-b border-gray-100">
                <h2 class="text-sm font-semibold text-gray-900">My claims</h2>
            </div>

            <div class="p-5 sm:p-6 space-y-6">
                <dl class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 text-sm">
                    <div class="bg-[#f7f9fd] rounded-lg p-4">
                        <dt class="text-gray-500">Paid this semester</dt>
                        @if ($ov->semester)
                            <dd class="text-xs text-gray-500">{{ $ov->semester['label'] }}</dd>
                        @endif
                        <dd class="text-lg font-bold text-gray-900 mt-0.5">MWK {{ number_format($ov->paidThisSemester, 2) }}</dd>
                        <dd class="text-gray-600">{{ $ov->paidThisSemesterCount }} claim{{ $ov->paidThisSemesterCount === 1 ? '' : 's' }}</dd>
                    </div>
                    <div class="bg-[#f7f9fd] rounded-lg p-4">
                        <dt class="text-gray-500">Waiting for payment</dt>
                        <dd class="text-lg font-bold text-gray-900 mt-0.5">MWK {{ number_format($ov->waitingAmount, 2) }}</dd>
                        <dd class="text-gray-600">{{ $ov->waitingCount }} claim{{ $ov->waitingCount === 1 ? '' : 's' }} submitted or approved</dd>
                    </div>
                    <div class="bg-[#f7f9fd] rounded-lg p-4">
                        <dt class="text-gray-500">Needing your action</dt>
                        @if ($ov->rejectedCount + $ov->draftCount === 0)
                            <dd class="text-gray-600 mt-0.5">Nothing needs your action.</dd>
                        @else
                            @if ($ov->rejectedCount > 0)
                                <dd class="mt-0.5"><a href="{{ route('lecturer.dashboard', ['status' => 'rejected']) }}#claims-list" class="text-lg font-bold text-amber-700 underline">{{ $ov->rejectedCount }} returned</a></dd>
                            @endif
                            @if ($ov->draftCount > 0)
                                @if ($ov->draftUrl)
                                    {{-- One draft: straight to its own page to continue it. --}}
                                    <dd class="mt-0.5"><a href="{{ $ov->draftUrl }}" class="text-lg font-bold text-[#1c1669] underline">Continue your draft</a></dd>
                                @else
                                    <dd class="mt-0.5"><a href="{{ route('lecturer.dashboard', ['status' => 'draft']) }}#claims-list" class="text-lg font-bold text-[#1c1669] underline">{{ $ov->draftCount }} drafts</a></dd>
                                @endif
                            @endif
                        @endif
                    </div>
                    <div class="bg-[#f7f9fd] rounded-lg p-4">
                        <dt class="text-gray-500">Last payment</dt>
                        @if ($ov->lastPayment)
                            <dd class="text-lg font-bold text-gray-900 mt-0.5">MWK {{ number_format($ov->lastPayment['amount'], 2) }}</dd>
                            <dd class="text-gray-600">Paid on {{ $ov->lastPayment['paid_on'] }}</dd>
                            @if ($ov->lastPayment['reference'])
                                <dd class="text-gray-600 break-words">Payment reference {{ $ov->lastPayment['reference'] }}</dd>
                            @endif
                        @else
                            <dd class="text-gray-600 mt-0.5">No payments yet.</dd>
                        @endif
                    </div>
                </dl>

                @if ($ov->rejected->isNotEmpty())
                    <div class="space-y-3">
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500">Returned to you</h3>
                        @foreach ($ov->rejected as $item)
                            <div class="bg-amber-50 border border-amber-100 rounded-lg p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-amber-900 break-words">{{ $item['period'] }}@if ($item['reference']) <span class="font-normal text-amber-800">{{ $item['reference'] }}</span>@endif</p>
                                    <p class="text-sm text-amber-800 mt-0.5">Returned by {{ $item['by'] }}</p>
                                    @if (filled($item['reason']))
                                        <p class="text-sm text-amber-900 mt-1 break-words">&ldquo;{{ $item['reason'] }}&rdquo;</p>
                                    @endif
                                </div>
                                <a href="{{ $item['fix_url'] }}" class="min-h-11 inline-flex items-center justify-center bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold px-4 rounded-md transition shrink-0">Fix and resubmit</a>
                            </div>
                        @endforeach
                    </div>
                @endif

                <div>
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500">Claims by status</h3>
                    @if (array_sum($ov->statusCounts) === 0)
                        <p class="text-sm text-gray-600 mt-2">You haven't started any claims yet.</p>
                    @else
                        <ul class="mt-2 flex flex-wrap gap-2 text-sm">
                            @foreach ($strip as $key => $label)
                                <li class="bg-[#eef1f8] rounded-full px-3 py-1 text-gray-700">{{ $label }} <span class="font-semibold text-gray-900">{{ $ov->statusCounts[$key] }}</span></li>
                            @endforeach
                        </ul>
                    @endif
                </div>

                <div>
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500">Amount paid to you, last 6 months</h3>
                    @include('partials.monthly-paid-bars', ['months' => $ov->monthlyPaid, 'max' => $ov->maxMonthlyPaid, 'scope' => 'to you '])
                </div>
            </div>
        </section>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 items-start">

            <div class="lg:col-span-2 space-y-5">

                @include('partials.claim-search', ['action' => route('lecturer.dashboard'), 'q' => $q, 'status' => $status, 'placeholder' => 'Claim reference or period, e.g. CLM-2026-10 or October', 'statusOptions' => ['all' => 'All', 'draft' => 'Draft', 'submitted' => 'Submitted', 'in_approval' => 'In approval', 'paid' => 'Paid', 'rejected' => 'Rejected']])

                <section id="claims-list" class="claims-list bg-white rounded-xl border border-gray-100 overflow-hidden">
                    <div class="px-5 sm:px-6 py-4 border-b border-gray-100">
                        <h2 class="text-sm font-semibold text-gray-900">Your claims</h2>
                    </div>

                    @if ($data->claims->isEmpty())
                        <div class="p-6 sm:p-8 flex flex-col items-center text-center gap-3">
                            <span class="material-symbols-outlined text-4xl text-[#1c1669]">receipt_long</span>
                            @if ($q !== '')
                                <p class="text-sm text-gray-600 max-w-sm">No claims match "{{ $q }}".</p>
                            @elseif ($status !== 'all')
                                <p class="text-sm text-gray-600 max-w-sm">You have no claims with this status.</p>
                            @else
                                <p class="text-sm text-gray-600 max-w-sm">You haven't started any claims yet. Once you start one, it will show up here so you can follow it through approval.</p>
                                <a href="{{ route('lecturer.claims.create') }}" class="min-h-11 inline-flex items-center justify-center bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold px-5 rounded-md transition">Start a new claim</a>
                            @endif
                        </div>
                    @else
                        {{-- Below xl: stacked cards. The table needs six-plus columns of room
                             to read well and the sidebar + 2/3-width content column squeeze
                             its real estate all the way through 1024/1280px (same reasoning
                             as the weekly timetable below), so cards carry up to xl. Amount,
                             rejection reason and who rejected it are left off — those belong
                             on the claim detail page, next to the hours/rate that explain the
                             figure; a bare number here doesn't. --}}
                        <div class="xl:hidden divide-y divide-gray-100">
                            @foreach ($data->claims as $claim)
                                @php $badge = $claimStatusBadge($claim); @endphp
                                <div class="p-4 space-y-3">
                                    <div>
                                        <h3 class="text-sm font-semibold text-gray-900 break-words">{{ $claim->period_label ?? $claim->period_start->format('d M Y') }}</h3>
                                        @if ($claim->reference)
                                            <p class="text-xs text-gray-500 mt-0.5">{{ $claim->reference }}</p>
                                        @endif
                                    </div>
                                    <span class="inline-block {{ $badge['class'] }} text-xs font-semibold px-2.5 py-1 rounded-full break-words">{{ $badge['label'] }}</span>
                                    <p class="text-xs text-gray-500">Last worked on {{ $claim->updated_at->diffForHumans() }}</p>
                                    @if ($claim->status->value === 'draft')
                                        <div class="space-y-2 pt-1">
                                            <a href="{{ route('lecturer.claims.sessions', ['period' => $claim->periodKey()]) }}" class="w-full min-h-11 flex items-center justify-center bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold rounded-md transition">Continue</a>
                                            <form method="POST" action="{{ route('lecturer.claims.destroy', $claim) }}" data-delete-draft-form data-period-label="{{ $claim->period_label ?? 'this draft' }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="w-full min-h-11 flex items-center justify-center text-red-600 hover:text-red-700 text-sm font-semibold transition cursor-pointer">Delete</button>
                                            </form>
                                        </div>
                                    @elseif ($claim->status->value === 'rejected')
                                        <div class="pt-1 space-y-2">
                                            <a href="{{ route('lecturer.claims.sessions', ['period' => $claim->periodKey()]) }}" class="w-full min-h-11 flex items-center justify-center bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold rounded-md transition">Revise and resubmit</a>
                                            <form method="POST" action="{{ route('lecturer.claims.archive', $claim) }}" onsubmit="return confirm('Remove this returned claim from your list? Your Head of Department and Finance still keep their record of it.');">
                                                @csrf
                                                <button type="submit" class="w-full min-h-11 flex items-center justify-center text-gray-500 hover:text-gray-700 text-sm font-semibold transition cursor-pointer">Remove from my list</button>
                                            </form>
                                        </div>
                                    @else
                                        <div class="pt-1">
                                            <a href="{{ route('lecturer.claims.show', $claim) }}" class="w-full min-h-11 flex items-center justify-center border border-gray-200 hover:bg-gray-50 text-[#148bc2] text-sm font-semibold rounded-md transition">View claim</a>
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>

                        {{-- xl and up: table-fixed with percentage columns. An auto-layout
                             (content-sized) table left the browser free to hand any leftover
                             width to whichever column it liked whenever the container was
                             wider than the row's natural content (e.g. at 1440px, or with a
                             right-aligned Action column) — that's what produced the dead gap
                             before the action button. Fixed percentages make each column's
                             width deterministic regardless of container width, and the action
                             content is left-aligned so it sits right after "Last worked on"
                             with normal cell padding, not floated to the far right edge.
                             Only period, status, last-worked-on and the action are shown here
                             — amount and rejection history are read on the claim detail page
                             that "View claim" / "Revise" already link to. --}}
                        <div class="hidden xl:block">
                            <table class="w-full table-fixed text-left text-sm">
                                <thead class="text-gray-500 text-xs">
                                    <tr>
                                        <th class="w-[26%] min-w-0 px-5 sm:px-6 py-3 font-medium break-words">Period</th>
                                        <th class="w-[27%] min-w-0 px-2 py-3 font-medium break-words">Status</th>
                                        <th class="w-[22%] min-w-0 px-2 py-3 font-medium break-words">Last worked on</th>
                                        <th class="w-[25%] min-w-0 px-5 sm:px-6 py-3 font-medium break-words">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    @foreach ($data->claims as $claim)
                                        @php $badge = $claimStatusBadge($claim); @endphp
                                        <tr>
                                            <td class="min-w-0 px-5 sm:px-6 py-4 break-words">
                                                <p class="font-medium text-gray-900 break-words">{{ $claim->period_label ?? $claim->period_start->format('d M Y') }}</p>
                                                @if ($claim->reference)
                                                    <p class="text-xs text-gray-500 mt-0.5 break-words">{{ $claim->reference }}</p>
                                                @endif
                                            </td>
                                            <td class="min-w-0 px-2 py-4 break-words">
                                                <span class="inline-block max-w-full {{ $badge['class'] }} text-xs font-semibold px-2.5 py-1 rounded-full break-words">{{ $badge['label'] }}</span>
                                            </td>
                                            <td class="min-w-0 px-2 py-4 text-gray-500 break-words">{{ $claim->updated_at->diffForHumans() }}</td>
                                            <td class="min-w-0 px-5 sm:px-6 py-4 break-words">
                                                @if ($claim->status->value === 'draft')
                                                    <div class="inline-flex flex-wrap items-center gap-2">
                                                        <a href="{{ route('lecturer.claims.sessions', ['period' => $claim->periodKey()]) }}" class="min-h-11 inline-flex items-center px-4 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold rounded-md transition">Continue</a>
                                                        <form method="POST" action="{{ route('lecturer.claims.destroy', $claim) }}" data-delete-draft-form data-period-label="{{ $claim->period_label ?? 'this draft' }}">
                                                            @csrf
                                                            @method('DELETE')
                                                            <button type="submit" class="min-h-11 inline-flex items-center px-2 text-red-600 hover:text-red-700 text-sm font-semibold transition cursor-pointer">Delete</button>
                                                        </form>
                                                    </div>
                                                @elseif ($claim->status->value === 'rejected')
                                                    <div class="inline-flex flex-wrap items-center gap-2">
                                                        <a href="{{ route('lecturer.claims.sessions', ['period' => $claim->periodKey()]) }}" class="min-h-11 inline-flex items-center px-3 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold rounded-md transition">Revise</a>
                                                        <form method="POST" action="{{ route('lecturer.claims.archive', $claim) }}" onsubmit="return confirm('Remove this returned claim from your list? Your Head of Department and Finance still keep their record of it.');">
                                                            @csrf
                                                            <button type="submit" class="min-h-11 inline-flex items-center px-2 text-gray-500 hover:text-gray-700 text-sm font-semibold transition cursor-pointer">Remove</button>
                                                        </form>
                                                    </div>
                                                @else
                                                    <a href="{{ route('lecturer.claims.show', $claim) }}" class="min-h-11 inline-flex items-center px-3 text-[#148bc2] text-sm font-semibold">View claim</a>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @include('partials.pager', ['paginator' => $data->claims])
                    @endif
                </section>

                <section class="bg-white rounded-xl border border-gray-100 overflow-hidden">
                    <div class="px-5 sm:px-6 py-4 border-b border-gray-100 flex flex-col sm:flex-row sm:items-start sm:items-center justify-between gap-3">
                        <div>
                            <h2 class="text-sm font-semibold text-gray-900">Your weekly timetable</h2>
                            <p class="text-sm text-gray-500 mt-0.5">
                                {{ $data->sessions->count() }} session{{ $data->sessions->count() === 1 ? '' : 's' }}
                                &middot; {{ $weeklyHoursDisplay }} hrs/week total
                            </p>
                        </div>
                        <div class="flex items-center gap-3 shrink-0">
                            <span class="text-xs text-gray-500">
                                @if ($data->lastFetchedAt)
                                    Last updated {{ $data->lastFetchedAt->diffForHumans() }}
                                @else
                                    Not synced yet
                                @endif
                            </span>
                            <form method="POST" action="{{ route('lecturer.timetable.refresh') }}" id="refresh-form">
                                @csrf
                                <button type="submit" id="refresh-btn" class="min-h-11 inline-flex items-center gap-1.5 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 rounded-md transition cursor-pointer">
                                    <span class="material-symbols-outlined text-base" id="refresh-icon">refresh</span>
                                    <span id="refresh-label">Refresh</span>
                                </button>
                            </form>
                        </div>
                    </div>

                    @if ($data->sessions->isEmpty())
                        <div class="p-6 sm:p-8 flex flex-col items-center text-center gap-2">
                            <span class="material-symbols-outlined text-3xl text-[#1c1669]">event_available</span>
                            <p class="text-sm font-medium text-gray-900">You're set up correctly</p>
                            <p class="text-sm text-gray-500 max-w-sm">Your timetable hasn't been assigned yet. That's normal for a newly contracted lecturer, and it'll appear here automatically once it has been.</p>
                        </div>
                    @else
                        @foreach ($data->sessionsByDay as $day => $daySessions)
                            <div class="border-b border-gray-100 last:border-b-0">
                                <div class="px-5 sm:px-6 py-2.5 bg-[#f7f9fd] text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $day }}</div>

                                {{-- Below xl: stacked cards, no horizontal scrolling. The table's real
                                     available width is squeezed by the sidebar nav plus the 2/3-width
                                     content column (lg:col-span-2) the dashboard grid switches to at lg,
                                     so a 6-column table doesn't have room to read well until xl. --}}
                                <div class="xl:hidden divide-y divide-gray-100">
                                    @foreach ($daySessions as $session)
                                        <div class="p-4 space-y-1.5">
                                            <h4 class="text-sm font-semibold text-gray-900">{{ $session['time'] ?? 'Time not set' }}</h4>
                                            <p class="text-sm text-gray-600 break-words"><span class="text-gray-400">Module:</span> {{ $session['module_name'] ?? $session['module_code'] ?? 'Not set' }}</p>
                                            <p class="text-sm text-gray-600"><span class="text-gray-400">Class:</span> {{ $session['class_code'] ?? '—' }}</p>
                                            <p class="text-sm text-gray-600"><span class="text-gray-400">Room:</span> {{ $session['room'] ?? '—' }}</p>
                                            <p class="text-sm text-gray-600"><span class="text-gray-400">Hours:</span> {{ $session['hours'] }}</p>
                                            @if (filled($session['semester_name'] ?? null))<span class="inline-block bg-blue-50 text-blue-700 text-xs font-semibold px-2.5 py-1 rounded-full mt-1 break-words">{{ $session['semester_name'] }}</span>@endif
                                        </div>
                                    @endforeach
                                </div>

                                {{-- xl and up: table. table-fixed with percentage columns (rather than
                                     content-driven auto widths) so long cell text wraps within its own
                                     column instead of forcing the table wider than its container. --}}
                                <div class="hidden xl:block">
                                    <table class="w-full table-fixed text-left text-sm">
                                        <thead class="text-gray-500 text-xs">
                                            <tr>
                                                <th class="w-[17%] min-w-0 px-5 sm:px-6 py-2 font-medium break-words">Time</th>
                                                <th class="w-[25%] min-w-0 px-4 py-2 font-medium break-words">Module</th>
                                                <th class="w-[11%] min-w-0 px-4 py-2 font-medium break-words">Class</th>
                                                <th class="w-[13%] min-w-0 px-4 py-2 font-medium break-words">Room</th>
                                                <th class="w-[11%] min-w-0 px-4 py-2 font-medium text-right break-words">Hours</th>
                                                <th class="w-[23%] min-w-0 px-5 sm:px-6 py-2 font-medium break-words">Semester</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-gray-100">
                                            @foreach ($daySessions as $session)
                                                <tr>
                                                    <td class="min-w-0 px-5 sm:px-6 py-3 font-medium text-gray-900 break-words">{{ $session['time'] ?? 'Not set' }}</td>
                                                    <td class="min-w-0 px-4 py-3 text-gray-700 break-words">{{ $session['module_name'] ?? $session['module_code'] ?? 'Not set' }}</td>
                                                    <td class="min-w-0 px-4 py-3 text-gray-500 break-words">{{ $session['class_code'] ?? '—' }}</td>
                                                    <td class="min-w-0 px-4 py-3 text-gray-500 break-words">{{ $session['room'] ?? '—' }}</td>
                                                    <td class="min-w-0 px-4 py-3 text-right text-gray-700 break-words">{{ $session['hours'] }}</td>
                                                    <td class="min-w-0 px-5 sm:px-6 py-3">
                                                        @if (filled($session['semester_name'] ?? null))<span class="inline-block max-w-full bg-blue-50 text-blue-700 text-xs font-semibold px-2.5 py-1 rounded-full break-words">{{ $session['semester_name'] }}</span>@endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @endforeach
                    @endif
                </section>

            </div>

            <aside class="bg-white rounded-xl border border-gray-100">
                <div class="px-5 py-4 border-b border-gray-100">
                    <h2 class="text-sm font-semibold text-gray-900">Your details</h2>
                </div>
                <div class="p-5 space-y-4 text-sm">
                    <div>
                        <p class="text-xs text-gray-500">Department</p>
                        <p class="font-medium text-gray-900 break-words">{{ $data->departmentName ?? 'Not set yet' }}</p>
                    </div>
                    <div>
                        <p class="text-xs text-gray-500">School</p>
                        <p class="font-medium text-gray-900 break-words">{{ $data->schoolName ?? 'Not set yet' }}</p>
                    </div>
                    <div>
                        <p class="text-xs text-gray-500">Qualification tier</p>
                        <p class="font-medium text-gray-900">{{ $data->qualificationLabel ?? 'Not set yet' }}</p>
                    </div>
                    <div>
                        <p class="text-xs text-gray-500">Lecturing rate</p>
                        <p class="font-medium text-gray-900">{{ $data->ratePerHour ? 'MWK '.number_format((float) $data->ratePerHour, 2).' per hour' : 'Not set yet' }}</p>
                    </div>
                    <div class="pt-4 border-t border-gray-100">
                        <p class="text-xs text-gray-500 mb-2">Modules assigned</p>
                        @if ($data->modulesAssigned->isEmpty())
                            <p class="text-sm text-gray-500">No modules assigned yet.</p>
                        @else
                            <div class="space-y-2">
                                @foreach ($data->modulesAssigned as $module)
                                    <div class="bg-[#f7f9fd] rounded-md p-3">
                                        <p class="font-medium text-gray-900 break-words">{{ $module['code'] }} @if ($module['name']) &middot; {{ $module['name'] }} @endif</p>
                                        @if ($module['class_code'])
                                            <p class="text-xs text-gray-500 mt-0.5">Class group {{ $module['class_code'] }}</p>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            </aside>

        </div>

        <script>
            document.getElementById('refresh-form')?.addEventListener('submit', function () {
                var btn = document.getElementById('refresh-btn');
                btn.disabled = true;
                btn.classList.add('opacity-60', 'cursor-not-allowed');
                document.getElementById('refresh-icon').classList.add('animate-spin');
                document.getElementById('refresh-label').textContent = 'Refreshing…';
            });

            document.querySelectorAll('[data-delete-draft-form]').forEach(function (form) {
                form.addEventListener('submit', function (e) {
                    var label = form.dataset.periodLabel;
                    var confirmed = confirm(
                        'Delete your draft for ' + label + '? ' +
                        'All confirmed sessions, student counts, duties and evidence you\'ve entered will be permanently lost.'
                    );
                    if (!confirmed) e.preventDefault();
                });
            });
        </script>
    @endif

</x-app-layout>
