@php
    $claim = $data->claim;
    $canSubmit = $data->hasBankDetails() && ! $data->rateError && $data->sessionsNeedingReason === 0;
@endphp

<x-app-layout title="Review claim">

    <div class="bg-white rounded-xl p-5 sm:p-6 border border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <p class="text-xs text-gray-500">New claim</p>
            <h1 class="text-lg font-bold text-gray-900 mt-0.5">Review before you submit</h1>
            <p class="text-sm text-gray-500 mt-1">Check every figure below. Once submitted, this claim cannot be edited.</p>
        </div>
        <a href="{{ route('lecturer.claims.sessions', ['period' => $claim->periodKey()]) }}" class="min-h-11 inline-flex items-center justify-center bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium px-4 rounded-md transition shrink-0">Back to edit</a>
    </div>

    @if ($submissionError)
        <div class="bg-red-50 border border-red-100 text-red-800 text-sm rounded-xl px-4 py-3 space-y-2">
            <p>{{ $submissionError }}</p>
            @if (session('submission_error_action'))
                <a href="{{ session('submission_error_action')['url'] }}" class="min-h-11 inline-flex items-center text-sm font-semibold text-red-800 underline">{{ session('submission_error_action')['label'] }}</a>
            @endif
            @if ($conflictingClaim)
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2 pt-1">
                    <a href="{{ route('lecturer.claims.show', $conflictingClaim) }}" class="min-h-11 inline-flex items-center text-sm font-semibold text-red-800 underline">
                        Open {{ $conflictingClaim->reference ?? ($conflictingClaim->period_label ?? 'that claim') }}
                    </a>
                    @if ($conflictingClaim->status->value === 'draft')
                        <form method="POST" action="{{ route('lecturer.claims.destroy', $conflictingClaim) }}" onsubmit="return confirm('Delete your draft for {{ $conflictingClaim->period_label ?? 'this period' }}? All confirmed sessions, student counts, duties and evidence you\'ve entered will be permanently lost.');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="min-h-11 inline-flex items-center text-sm font-semibold text-red-800 underline cursor-pointer">Delete that draft instead</button>
                        </form>
                    @endif
                </div>
            @endif
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 items-start pb-28 lg:pb-0">
        <div class="min-w-0 lg:col-span-2 space-y-4">
            @include('lecturer.claims.partials.claim-overview', ['data' => $data])
        </div>

        <aside class="min-w-0 space-y-4 lg:sticky lg:top-6 lg:self-start">
            @if (! $data->hasBankDetails())
                <div class="bg-amber-50 border border-amber-100 rounded-xl p-5 space-y-2">
                    <p class="text-sm font-medium text-amber-800">Bank details are missing</p>
                    <p class="text-sm text-amber-700">Add your bank details before this claim can be submitted. That's where it'll be paid.</p>
                    <a href="{{ route('profile.edit') }}#bank-details" class="inline-flex items-center min-h-11 text-sm font-semibold text-amber-800 underline">Add bank details</a>
                </div>
            @elseif ($data->sessionsNeedingReason > 0)
                <div class="bg-amber-50 border border-amber-100 rounded-xl p-5 space-y-2">
                    <p class="text-sm font-medium text-amber-800">Some sessions need a reason</p>
                    <p class="text-sm text-amber-700">{{ $data->sessionsNeedingReason }} ticked session{{ $data->sessionsNeedingReason === 1 ? '' : 's' }} fall{{ $data->sessionsNeedingReason === 1 ? 's' : '' }} on a non-teaching day. Add a reason or untick {{ $data->sessionsNeedingReason === 1 ? 'it' : 'them' }}.</p>
                    <a href="{{ route('lecturer.claims.sessions', ['period' => $claim->periodKey()]) }}" class="inline-flex items-center min-h-11 text-sm font-semibold text-amber-800 underline">Go to your sessions</a>
                </div>
            @elseif ($data->rateError)
                <div class="bg-amber-50 border border-amber-100 rounded-xl p-5 space-y-2">
                    <p class="text-sm font-medium text-amber-800">No rate available</p>
                    <p class="text-sm text-amber-700">{{ $data->rateError }}</p>
                </div>
            @endif

            <div class="bg-white rounded-xl border border-gray-100 p-5 sm:p-6 space-y-4">
                <p class="text-sm text-gray-600">Submitting locks this claim. You won't be able to make further changes. A reviewer would need to return it to you first.</p>

                <button
                    type="button"
                    id="open-submit-confirm"
                    @disabled(! $canSubmit)
                    class="w-full min-h-11 text-sm font-semibold rounded-md transition {{ $canSubmit ? 'bg-[#1c1669] hover:bg-[#15114f] text-white cursor-pointer' : 'bg-gray-200 text-gray-500 cursor-not-allowed' }}"
                >Submit claim</button>

                <a href="{{ route('lecturer.claims.sessions', ['period' => $claim->periodKey()]) }}" class="w-full min-h-11 flex items-center justify-center bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium rounded-md transition">Back to edit</a>
            </div>
        </aside>
    </div>

    @if ($canSubmit)
        <div id="submit-confirm-modal" class="hidden fixed inset-0 z-50 bg-black/40 flex items-end sm:items-center justify-center">
            <div role="dialog" aria-modal="true" aria-labelledby="submit-confirm-title" class="bg-white w-full sm:max-w-sm rounded-t-2xl sm:rounded-xl p-5 sm:p-6 space-y-4 max-h-[90vh] overflow-y-auto">
                <h2 id="submit-confirm-title" class="text-lg font-bold text-gray-900">Submit this claim?</h2>

                <div class="bg-[#f7f9fd] rounded-lg p-4 space-y-2">
                    <div class="flex justify-between gap-3 text-sm">
                        <span class="text-gray-500">Total</span>
                        <span class="font-semibold text-gray-900">MWK {{ number_format($data->totalAmount, 2) }}</span>
                    </div>
                    <div class="flex justify-between gap-3 text-sm">
                        <span class="text-gray-500">Paid to</span>
                        <span class="font-medium text-gray-900 text-right break-words">{{ $data->bankName }} &middot; {{ $data->maskedAccountNumber() }}</span>
                    </div>
                </div>

                <p class="text-sm text-gray-600">Once submitted, this claim cannot be edited. It will go to your Head of Department for review.</p>

                <div class="flex flex-col-reverse sm:flex-row gap-3 pt-1">
                    <button type="button" id="cancel-submit-confirm" class="min-h-11 flex-1 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium rounded-md transition cursor-pointer">Cancel</button>
                    <form method="POST" action="{{ route('lecturer.claims.submit', $claim) }}" class="flex-1">
                        @csrf
                        <button type="submit" id="confirm-submit-btn" class="w-full min-h-11 bg-[#1c1669] hover:bg-[#15114f] text-white text-sm font-semibold rounded-md transition cursor-pointer">Submit claim</button>
                    </form>
                </div>
            </div>
        </div>

        <script>
        (function () {
            var openBtn = document.getElementById('open-submit-confirm');
            var modal = document.getElementById('submit-confirm-modal');
            var cancelBtn = document.getElementById('cancel-submit-confirm');
            var confirmBtn = document.getElementById('confirm-submit-btn');
            var lastFocused = null;

            function focusableEls() {
                return modal.querySelectorAll('button, a[href]');
            }

            function openModal() {
                lastFocused = document.activeElement;
                modal.classList.remove('hidden');
                cancelBtn.focus();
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

            // Submitting is final and can be slow (a real transaction) —
            // disable to stop a second tap firing a second submission.
            confirmBtn.closest('form').addEventListener('submit', function () {
                confirmBtn.disabled = true;
                confirmBtn.textContent = 'Submitting…';
            });
        })();
        </script>
    @endif

</x-app-layout>
