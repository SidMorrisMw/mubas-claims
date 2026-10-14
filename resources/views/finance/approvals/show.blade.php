@php
    $claim = $data->claim;
    $hoursFmt = fn ($h) => rtrim(rtrim(number_format((float) $h, 1), '0'), '.') ?: '0';
@endphp

<x-app-layout title="Review {{ $claim->reference }}">

    <div class="bg-white rounded-xl p-5 sm:p-6 border border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <p class="text-xs text-gray-500">Form R.2704 &middot; {{ $claim->reference }}</p>
            <h1 class="text-lg font-bold text-gray-900 mt-0.5">{{ $data->lecturer->name }}</h1>
            <p class="text-sm text-gray-500 mt-1">{{ $data->qualificationLabel }} &middot; {{ $data->departmentName }}</p>
        </div>
        <div class="flex gap-2 shrink-0">
            <a href="{{ route('claims.document', $claim) }}" class="min-h-11 inline-flex items-center justify-center bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 rounded-md transition">Download PDF</a>
            <a href="{{ route('finance.approvals') }}" class="min-h-11 inline-flex items-center justify-center bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 rounded-md transition">Back to queue</a>
        </div>
    </div>

    {{-- Verification aid — the first thing to read, turns arithmetic into a glance. --}}
    <div class="bg-[#f7f9fd] border border-gray-100 rounded-xl px-5 py-4">
        <p class="text-sm text-gray-700">
            Timetable shows <strong class="text-gray-900">{{ $hoursFmt($data->scheduledHours) }} hours</strong> scheduled in this period.
            @if ($data->odelSessions->isNotEmpty())
                This claim has <strong class="text-gray-900">{{ $hoursFmt($data->teachingHours) }} teaching hours</strong>,
                <strong class="text-gray-900">{{ $hoursFmt($data->dutyHours) }} duty hours</strong>
                and <strong class="text-gray-900">{{ $hoursFmt($data->odelHours) }} ODeL hours</strong>.
            @else
                This claim has <strong class="text-gray-900">{{ $hoursFmt($data->teachingHours) }} teaching hours</strong>
                and <strong class="text-gray-900">{{ $hoursFmt($data->dutyHours) }} duty hours</strong>.
            @endif
        </p>
    </div>

    {{-- The one thing only Finance sees, and the one thing that must never
         be missed — a mistyped or overlooked account number is
         unrecoverable once payroll has run. Always the claim's frozen
         snapshot, never the lecturer's current bank record. --}}
    <div class="bg-white rounded-xl border-2 border-[#1c1669] p-5 sm:p-6">
        <div class="flex items-center gap-2 mb-3">
            <span class="material-symbols-outlined text-[#1c1669]">account_balance</span>
            <h3 class="text-sm font-semibold text-gray-900">Pay to</h3>
        </div>
        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-3 text-sm">
            <div>
                <dt class="text-xs text-gray-500">Bank</dt>
                <dd class="font-medium text-gray-900 break-words">{{ $claim->bank_name_snapshot ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-500">Branch</dt>
                <dd class="font-medium text-gray-900 break-words">{{ $claim->bank_branch_snapshot ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-500">Account number</dt>
                <dd class="font-mono font-semibold text-gray-900 text-base break-all">{{ $claim->account_number_snapshot ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-500">Account holder</dt>
                <dd class="font-medium text-gray-900 break-words">{{ $claim->account_holder_name_snapshot ?? '—' }}</dd>
            </div>
        </dl>
    </div>

    {{-- Full approval history — HOD's decision and the Dean's countersign. --}}
    @if ($data->decidedApprovals->isNotEmpty())
        <div class="bg-white rounded-xl border border-gray-100 p-5 sm:p-6 space-y-3">
            <h3 class="text-sm font-semibold text-gray-900">Approval history</h3>
            @foreach ($data->decidedApprovals as $approval)
                <x-approval-signature :approval="$approval" />
            @endforeach
        </div>
    @endif

    <x-non-teaching-callout :sessions="$data->overriddenSessions" />

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 items-start">
        <div class="min-w-0 lg:col-span-2 space-y-4">

            <div class="bg-white rounded-xl border border-gray-100 p-5 sm:p-6">
                <p class="text-xs text-gray-500">{{ $claim->period_type === 'semester' ? 'Full semester claim' : 'Monthly claim' }}</p>
                <h2 class="text-base font-bold text-gray-900 mt-0.5 break-words">{{ $claim->period_label ?? ($claim->period_start->format('d M Y').' - '.$claim->period_end->format('d M Y')) }}</h2>
                <p class="text-sm text-gray-500 mt-1">{{ $claim->period_start->format('d M Y') }} &ndash; {{ $claim->period_end->format('d M Y') }} &middot; submitted {{ $claim->submitted_at?->format('d M Y, g:i A') }}</p>
            </div>

            <div class="bg-white rounded-xl border border-gray-100 overflow-hidden">
                <div class="px-5 sm:px-6 py-4 border-b border-gray-100">
                    <h3 class="text-sm font-semibold text-gray-900">Teaching sessions</h3>
                    <p class="text-sm text-gray-500 mt-0.5">
                        {{ $data->allTimetableSessions->where('confirmed', true)->count() }} claimed
                        @php $unclaimedCount = $data->allTimetableSessions->where('confirmed', false)->count(); @endphp
                        @if ($unclaimedCount > 0)
                            &middot; {{ $unclaimedCount }} not claimed
                        @endif
                    </p>
                </div>

                @if ($data->moduleSummaries->isEmpty())
                    <p class="px-5 sm:px-6 py-4 text-sm text-gray-500">No teaching sessions were claimed.</p>
                @else
                    <div class="divide-y divide-gray-100">
                        @foreach ($data->moduleSummaries as $module)
                            <div class="flex items-center justify-between gap-3 px-5 sm:px-6 py-3">
                                <div class="min-w-0">
                                    <p class="text-sm font-medium text-gray-900 break-words">{{ $module['module_name'] ?? $module['module_code'] ?? 'Not set' }}</p>
                                    <p class="text-xs text-gray-500 mt-0.5">{{ $module['session_count'] }} session{{ $module['session_count'] === 1 ? '' : 's' }}</p>
                                </div>
                                <p class="text-sm font-medium text-gray-700 shrink-0 whitespace-nowrap">{{ $hoursFmt($module['hours']) }} hrs</p>
                            </div>
                        @endforeach
                    </div>
                @endif

                {{-- Every scheduled session, claimed or not — unticked ones are
                     evidence of an honest claim, not just absent data. --}}
                <details class="border-t border-gray-100 group">
                    <summary class="px-5 sm:px-6 py-3 text-sm text-[#148bc2] font-semibold cursor-pointer select-none min-h-11 flex items-center">
                        <span class="group-open:hidden">Show all {{ $data->allTimetableSessions->count() }} scheduled sessions</span>
                        <span class="hidden group-open:inline">Hide individual sessions</span>
                    </summary>
                    <div class="divide-y divide-gray-100 border-t border-gray-100">
                        @foreach ($data->allTimetableSessions as $session)
                            <div class="px-5 sm:px-6 py-2.5 text-sm">
                                <div class="flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="{{ $session->confirmed ? 'text-gray-900' : 'text-gray-400 line-through' }}">{{ $session->session_date?->format('D, d M Y') }} <span class="text-gray-400">&middot;</span> {{ $session->time ?? 'Time not set' }}</p>
                                        <p class="{{ $session->confirmed ? 'text-gray-500' : 'text-gray-400' }} text-xs break-words mt-0.5">{{ $session->module_name ?? $session->module_code ?? 'Not set' }} &middot; {{ $session->class_code ?? '—' }}</p>
                                    </div>
                                    <div class="text-right shrink-0">
                                        <p class="{{ $session->confirmed ? 'text-gray-700 font-medium' : 'text-gray-400' }} whitespace-nowrap">{{ $session->hours }} hrs</p>
                                        @unless ($session->confirmed)
                                            <span class="inline-block bg-gray-100 text-gray-500 text-xs font-medium px-2 py-0.5 rounded-full mt-0.5">Not claimed</span>
                                        @endunless
                                        @if ($session->confirmed && filled($session->override_reason))
                                            <span class="inline-block bg-amber-50 text-amber-700 text-xs font-medium px-2 py-0.5 rounded-full mt-0.5">Non-teaching day</span>
                                        @endif
                                    </div>
                                </div>
                                @if (! $session->confirmed && $session->lecturer_note)
                                    <p class="text-xs text-gray-500 italic mt-1">&ldquo;{{ $session->lecturer_note }}&rdquo;</p>
                                @endif
                                @if ($session->confirmed && filled($session->override_reason))
                                    <p class="text-xs text-amber-700 mt-1 break-words">{{ $session->override_period_name }}: &ldquo;{{ $session->override_reason }}&rdquo;</p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </details>
            </div>

            @if ($data->duties->isNotEmpty())
                <div class="bg-white rounded-xl border border-gray-100 overflow-hidden">
                    <div class="px-5 sm:px-6 py-4 border-b border-gray-100">
                        <h3 class="text-sm font-semibold text-gray-900">Extra duties</h3>
                        <p class="text-sm text-gray-500 mt-0.5">{{ $data->duties->count() }} dut{{ $data->duties->count() === 1 ? 'y' : 'ies' }}</p>
                    </div>
                    <div class="divide-y divide-gray-100">
                        @foreach ($data->duties as $duty)
                            <div class="px-5 sm:px-6 py-3">
                                <div class="flex items-start justify-between gap-3">
                                    <p class="text-sm font-medium text-gray-900">{{ $duty->activity_type->label() }}@if ($duty->invigilation_type) <span class="inline-block bg-indigo-50 text-[#1c1669] text-xs font-semibold px-2 py-0.5 rounded-full ml-1">{{ $duty->invigilation_type->label() }}</span>@endif</p>
                                    <p class="text-sm font-medium text-gray-700 shrink-0 whitespace-nowrap">{{ $duty->hours }} hrs</p>
                                </div>
                                @if ($duty->description)
                                    <p class="text-sm text-gray-600 mt-0.5 break-words">{{ $duty->description }}</p>
                                @endif
                                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 mt-1">
                                    @if ($duty->session_date)
                                        <p class="text-xs text-gray-500">{{ $duty->session_date->format('d M Y') }}</p>
                                    @endif
                                    @if ($duty->script_count)
                                        <p class="text-xs text-gray-500">{{ $duty->script_count }} scripts</p>
                                    @endif
                                    @if ($duty->evidence_path)
                                        <a href="{{ \Illuminate\Support\Facades\Storage::disk('local')->url($duty->evidence_path) }}" target="_blank" rel="noopener" class="text-xs text-[#148bc2] font-semibold underline">{{ $duty->evidence_filename ?? 'View evidence' }}</a>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($data->odelSessions->isNotEmpty())
                <div class="bg-white rounded-xl border border-gray-100 overflow-hidden">
                    <div class="px-5 sm:px-6 py-4 border-b border-gray-100">
                        <h3 class="text-sm font-semibold text-gray-900">ODeL sessions</h3>
                        <p class="text-sm text-gray-500 mt-0.5">{{ $data->odelSessions->count() }} session{{ $data->odelSessions->count() === 1 ? '' : 's' }}</p>
                    </div>
                    <div class="divide-y divide-gray-100">
                        @foreach ($data->odelSessions as $odel)
                            <div class="px-5 sm:px-6 py-3">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <span class="inline-block bg-indigo-50 text-[#1c1669] text-xs font-semibold px-2 py-0.5 rounded-full">ODeL</span>
                                        <p class="text-sm font-medium text-gray-900 mt-1 break-words">{{ $odel->module_name ?? $odel->module_code ?? 'Module not set' }}</p>
                                        <p class="text-xs text-gray-500 mt-0.5">{{ $odel->module_code }}{{ $odel->class_code ? ' · '.$odel->class_code : '' }}</p>
                                    </div>
                                    <p class="text-sm font-medium text-gray-700 shrink-0 whitespace-nowrap">{{ $odel->hours }} hrs</p>
                                </div>
                                @if ($odel->description)
                                    <p class="text-sm text-gray-600 mt-1 break-words">{{ $odel->description }}</p>
                                @endif
                                @if ($odel->session_date)
                                    <p class="text-xs text-gray-500 mt-1">{{ $odel->session_date->format('d M Y') }}</p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($data->classSummaries->isNotEmpty())
                <div class="bg-white rounded-xl border border-gray-100 overflow-hidden">
                    <div class="px-5 sm:px-6 py-4 border-b border-gray-100">
                        <h3 class="text-sm font-semibold text-gray-900">Student counts</h3>
                    </div>
                    <div class="divide-y divide-gray-100">
                        @foreach ($data->classSummaries as $class)
                            <div class="flex items-center justify-between gap-3 px-5 sm:px-6 py-3">
                                <div class="min-w-0">
                                    <p class="text-sm text-gray-900 break-words">{{ $class['module_name'] ?? $class['module_code'] }}</p>
                                    <p class="text-xs text-gray-500 mt-0.5">{{ $class['class_code'] }}</p>
                                </div>
                                <p class="text-sm font-medium text-gray-700 shrink-0">{{ $class['student_count'] ?? '—' }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        <aside class="min-w-0 space-y-4 lg:sticky lg:top-6 lg:self-start">
            <div class="bg-white rounded-xl border border-gray-100 p-5 sm:p-6">
                <h3 class="text-sm font-semibold text-gray-900 mb-3">Rate</h3>
                <div class="flex items-center justify-between gap-3 text-sm">
                    <span class="text-gray-500">{{ $data->qualificationLabel }}</span>
                    <span class="font-medium text-gray-900 whitespace-nowrap">MWK {{ number_format((float) $data->ratePerHour, 2) }} / hr</span>
                </div>
            </div>

            <div class="bg-white rounded-xl border border-gray-100 p-5 sm:p-6">
                <p class="text-sm text-gray-500">Total</p>
                <p class="text-3xl font-bold text-[#1c1669] mt-1 break-words">MWK {{ number_format($data->totalAmount, 2) }}</p>
                <p class="text-sm text-gray-500 mt-1">{{ $hoursFmt($data->totalHours) }} hours total</p>
            </div>

            @if ($myDecidedApproval)
                <x-approval-signature :approval="$myDecidedApproval" />
            @elseif ($canDecide)
                @unless (auth()->user()->signature_path)
                    <div class="bg-[#f7f9fd] border border-gray-100 rounded-xl p-4">
                        <p class="text-sm text-gray-600">
                            You haven't uploaded a signature yet. You can still mark claims as paid without one, but you can add one on your
                            <a href="{{ route('profile.edit') }}" class="font-semibold text-[#148bc2] underline">profile</a>.
                        </p>
                    </div>
                @endunless

                <div class="bg-white rounded-xl border border-gray-100 p-5 sm:p-6 space-y-3">
                    <p class="text-sm text-gray-600">Marking this claim as paid records that payment has been made outside this system. Rejecting returns it to the lecturer to fix and resubmit.</p>
                    <button type="button" id="open-approve-modal" class="w-full min-h-11 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold rounded-md transition cursor-pointer">Mark as paid</button>
                    <button type="button" id="open-reject-modal" class="w-full min-h-11 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium rounded-md transition cursor-pointer">Reject</button>
                </div>
            @endif
        </aside>
    </div>

    @if ($canDecide)
        {{-- Mark-as-paid confirmation --}}
        <div id="approve-modal" class="hidden fixed inset-0 z-50 bg-black/40 flex items-end sm:items-center justify-center">
            <div role="dialog" aria-modal="true" aria-labelledby="approve-modal-title" class="bg-white w-full sm:max-w-sm rounded-t-2xl sm:rounded-xl p-5 sm:p-6 space-y-4 max-h-[90vh] overflow-y-auto">
                <h2 id="approve-modal-title" class="text-lg font-bold text-gray-900">Mark this claim as paid?</h2>

                <div class="bg-[#f7f9fd] rounded-lg p-4 space-y-2">
                    <div class="flex justify-between gap-3 text-sm">
                        <span class="text-gray-500">Total</span>
                        <span class="font-semibold text-gray-900">MWK {{ number_format($data->totalAmount, 2) }}</span>
                    </div>
                    <div class="flex justify-between gap-3 text-sm">
                        <span class="text-gray-500">Paid to</span>
                        <span class="font-medium text-gray-900 text-right break-words">{{ $claim->bank_name_snapshot }} &middot; {{ $claim->account_number_snapshot }}</span>
                    </div>
                </div>

                <p class="text-sm text-gray-600">This records that payment has already been made through payroll. It doesn't send money anywhere itself. This is what your record will show:</p>

                <x-approval-signature :approval="$previewApproval" />

                <form method="POST" action="{{ route('finance.approvals.approve', $claim) }}" class="space-y-3">
                    @csrf
                    <div>
                        <label for="approve-payment-reference" class="text-sm text-gray-700 block mb-1.5">Payment transaction ID or voucher number <span class="text-red-500">*</span></label>
                        <input type="text" id="approve-payment-reference" name="payment_reference" value="{{ old('payment_reference') }}" maxlength="100" required class="w-full bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition" placeholder="e.g. PV-2026-0142">
                        @error('payment_reference', 'approve')
                            <p class="text-sm text-red-600 mt-1.5">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label for="approve-comment" class="text-sm text-gray-700 block mb-1.5">Comment <span class="text-gray-400 font-normal">(optional)</span></label>
                        <textarea id="approve-comment" name="comment" rows="2" class="w-full bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition"></textarea>
                    </div>
                    <div class="flex flex-col-reverse sm:flex-row gap-3">
                        <button type="button" id="cancel-approve-modal" class="min-h-11 flex-1 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium rounded-md transition cursor-pointer">Cancel</button>
                        <button type="submit" id="confirm-approve-btn" class="min-h-11 flex-1 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold rounded-md transition cursor-pointer">Mark as paid</button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Reject confirmation --}}
        <div id="reject-modal" class="hidden fixed inset-0 z-50 bg-black/40 flex items-end sm:items-center justify-center">
            <div role="dialog" aria-modal="true" aria-labelledby="reject-modal-title" class="bg-white w-full sm:max-w-sm rounded-t-2xl sm:rounded-xl p-5 sm:p-6 space-y-4 max-h-[90vh] overflow-y-auto">
                <h2 id="reject-modal-title" class="text-lg font-bold text-gray-900">Reject this claim?</h2>
                <p class="text-sm text-gray-600">This returns it to {{ $data->lecturer->name }} to fix and resubmit. Explain what needs to change. It's the only thing they'll see.</p>

                <form method="POST" action="{{ route('finance.approvals.reject', $claim) }}" class="space-y-3">
                    @csrf
                    <div>
                        <label for="reject-comment" class="text-sm text-gray-700 block mb-1.5">Reason <span class="text-red-500">*</span></label>
                        <textarea id="reject-comment" name="comment" rows="3" required class="w-full bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition" placeholder="e.g. The account number on file doesn't match the lecturer's ID records. Please confirm with them."></textarea>
                    </div>
                    <div class="flex flex-col-reverse sm:flex-row gap-3">
                        <button type="button" id="cancel-reject-modal" class="min-h-11 flex-1 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium rounded-md transition cursor-pointer">Cancel</button>
                        <button type="submit" id="confirm-reject-btn" disabled class="min-h-11 flex-1 bg-gray-200 text-gray-500 text-sm font-semibold rounded-md cursor-not-allowed transition">Reject</button>
                    </div>
                </form>
            </div>
        </div>

        <script>
        (function () {
            function wireModal(openBtnId, modalId, cancelBtnId) {
                var openBtn = document.getElementById(openBtnId);
                var modal = document.getElementById(modalId);
                var cancelBtn = document.getElementById(cancelBtnId);
                var lastFocused = null;

                function focusableEls() {
                    return modal.querySelectorAll('button, a[href], textarea, input[type=text]');
                }

                function openModal() {
                    lastFocused = document.activeElement;
                    modal.classList.remove('hidden');
                    var firstField = modal.querySelector('input[type=text], textarea');
                    (firstField || cancelBtn).focus();
                    document.addEventListener('keydown', onKeydown);
                }

                function closeModal() {
                    modal.classList.add('hidden');
                    document.removeEventListener('keydown', onKeydown);
                    if (lastFocused && typeof lastFocused.focus === 'function') lastFocused.focus();
                }

                function onKeydown(e) {
                    if (e.key === 'Escape') {
                        closeModal();
                        return;
                    }
                    if (e.key !== 'Tab') return;

                    var els = Array.prototype.slice.call(focusableEls());
                    if (!els.length) return;

                    var first = els[0];
                    var last = els[els.length - 1];

                    if (e.shiftKey && document.activeElement === first) {
                        e.preventDefault();
                        last.focus();
                    } else if (!e.shiftKey && document.activeElement === last) {
                        e.preventDefault();
                        first.focus();
                    }
                }

                openBtn.addEventListener('click', openModal);
                cancelBtn.addEventListener('click', closeModal);
                modal.addEventListener('click', function (e) {
                    if (e.target === modal) closeModal();
                });

                return modal.querySelector('form');
            }

            var approveForm = wireModal('open-approve-modal', 'approve-modal', 'cancel-approve-modal');
            @if ($errors->approve->any())
                document.getElementById('open-approve-modal').click();
            @endif
            approveForm.addEventListener('submit', function () {
                document.getElementById('confirm-approve-btn').disabled = true;
                document.getElementById('confirm-approve-btn').textContent = 'Recording payment…';
            });

            var rejectForm = wireModal('open-reject-modal', 'reject-modal', 'cancel-reject-modal');
            var rejectComment = document.getElementById('reject-comment');
            var confirmRejectBtn = document.getElementById('confirm-reject-btn');

            function syncRejectButton() {
                var ready = rejectComment.value.trim() !== '';
                confirmRejectBtn.disabled = !ready;
                confirmRejectBtn.classList.toggle('cursor-not-allowed', !ready);
                confirmRejectBtn.classList.toggle('bg-gray-200', !ready);
                confirmRejectBtn.classList.toggle('text-gray-500', !ready);
                confirmRejectBtn.classList.toggle('bg-[#1c1669]', ready);
                confirmRejectBtn.classList.toggle('hover:bg-[#15114f]', ready);
                confirmRejectBtn.classList.toggle('text-white', ready);
                confirmRejectBtn.classList.toggle('cursor-pointer', ready);
            }

            rejectComment.addEventListener('input', syncRejectButton);
            rejectForm.addEventListener('submit', function (e) {
                if (rejectComment.value.trim() === '') {
                    e.preventDefault();
                    return;
                }
                confirmRejectBtn.disabled = true;
                confirmRejectBtn.textContent = 'Rejecting…';
            });
        })();
        </script>
    @endif

</x-app-layout>
