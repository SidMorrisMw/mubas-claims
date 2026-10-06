@props(['claims', 'viewedClaimIds', 'bulkApproveRoute', 'requiresPaymentReference' => false])

@php
    $eligibleIds = $claims->filter(fn ($c) => $viewedClaimIds->contains($c->id))->pluck('id')->map(fn ($id) => (string) $id)->values();
    $claimsPayload = $claims->map(fn ($c) => [
        'id' => (string) $c->id,
        'reference' => $c->reference,
        'lecturer' => $c->lecturer->name,
        'amount' => (float) $c->total_amount,
    ])->values();
@endphp

<div x-data="bulkApproval({ eligible: {{ json_encode($eligibleIds) }}, claims: {{ json_encode($claimsPayload) }}, requiresPaymentReference: {{ $requiresPaymentReference ? 'true' : 'false' }} })">

    <div class="px-5 sm:px-6 py-3 border-b border-gray-100 bg-[#f7f9fd] flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <label class="inline-flex items-center gap-2 min-h-11 cursor-pointer w-fit">
            <input
                type="checkbox"
                :checked="eligible.length > 0 && selected.length === eligible.length"
                @change="selected = ($event.target.checked ? [...eligible] : [])"
                :disabled="eligible.length === 0"
                class="w-4 h-4 accent-[#1c1669] rounded disabled:opacity-40"
            >
            <span class="text-sm text-gray-700">Select all eligible</span>
        </label>

        <div class="flex items-center gap-3 flex-wrap">
            <span class="text-sm text-gray-600" x-show="selected.length > 0" x-cloak>
                <strong x-text="selected.length"></strong> selected &middot; MWK <strong x-text="formattedTotal"></strong>
            </span>
            <button
                type="button"
                @click="confirming = true"
                :disabled="selected.length === 0"
                class="min-h-11 inline-flex items-center bg-[#1c1669] hover:bg-[#15114f] disabled:bg-gray-300 disabled:cursor-not-allowed text-white text-sm font-semibold px-4 rounded-md transition"
            >
                {{ $requiresPaymentReference ? 'Mark selected as paid' : 'Approve selected' }}
            </button>
        </div>
    </div>

    <form method="POST" action="{{ $bulkApproveRoute }}" id="bulk-approval-form" x-ref="bulkForm">
        @csrf
        <template x-for="id in selected" :key="id">
            <input type="hidden" name="claim_ids[]" :value="id">
        </template>

        {{ $slot }}
    </form>

    <div
        x-show="confirming"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40"
        @keydown.escape.window="confirming = false"
    >
        <div
            @click.outside="confirming = false"
            class="bg-white rounded-xl shadow-xl w-full max-w-lg max-h-[85vh] flex flex-col"
        >
            <div class="px-5 sm:px-6 py-4 border-b border-gray-100 shrink-0">
                <h3 class="text-base font-bold text-gray-900">
                    {{ $requiresPaymentReference ? 'Mark' : 'Approve' }} <span x-text="selected.length"></span> claim<span x-show="selected.length !== 1">s</span>{{ $requiresPaymentReference ? ' as paid' : '' }}?
                </h3>
                <p class="text-sm text-gray-500 mt-1">
                    Combined total: <strong class="text-gray-900">MWK <span x-text="formattedTotal"></span></strong>
                </p>
            </div>

            <div class="overflow-y-auto px-5 sm:px-6 py-2 divide-y divide-gray-100 flex-1">
                <template x-for="claim in selectedClaims" :key="claim.id">
                    <div class="py-2.5 flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-gray-900" x-text="claim.reference"></p>
                            <p class="text-xs text-gray-500 truncate" x-text="claim.lecturer"></p>
                        </div>
                        <p class="text-sm font-medium text-gray-900 shrink-0" x-text="'MWK ' + formatAmount(claim.amount)"></p>
                    </div>
                </template>
            </div>

            @if ($requiresPaymentReference)
                <div class="px-5 sm:px-6 py-3 border-t border-gray-100 shrink-0">
                    <label for="bulk-payment-reference" class="text-sm text-gray-700 block mb-1.5">Payment transaction ID or voucher number <span class="text-red-500">*</span></label>
                    <input
                        type="text"
                        id="bulk-payment-reference"
                        name="payment_reference"
                        form="bulk-approval-form"
                        maxlength="100"
                        x-model="paymentReference"
                        class="w-full bg-[#eef1f8] border border-transparent rounded-md px-3.5 py-2.5 text-sm placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-[#1c1669]/25 transition"
                        placeholder="e.g. PV-2026-0142"
                    >
                    <p class="text-xs text-gray-500 mt-1.5">Recorded against every claim in this batch.</p>
                </div>
            @endif

            <div class="px-5 sm:px-6 py-4 border-t border-gray-100 flex gap-3 shrink-0">
                <button type="button" @click="confirming = false" class="min-h-11 flex-1 inline-flex items-center justify-center bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-medium rounded-md transition">Cancel</button>
                <button type="button" @click="confirming = false; $refs.bulkForm.submit()" :disabled="requiresPaymentReference && paymentReference.trim() === ''" class="min-h-11 flex-1 inline-flex items-center justify-center bg-[#1c1669] hover:bg-[#15114f] disabled:bg-gray-300 disabled:cursor-not-allowed text-white text-sm font-semibold rounded-md transition" x-text="(requiresPaymentReference ? 'Mark paid ' : 'Approve ') + selected.length"></button>
            </div>
        </div>
    </div>

</div>

@once
    <script>
        function bulkApproval({ eligible, claims, requiresPaymentReference = false }) {
            return {
                eligible,
                claimsById: Object.fromEntries(claims.map(c => [c.id, c])),
                selected: [],
                confirming: false,
                requiresPaymentReference,
                paymentReference: '',
                get selectedClaims() {
                    return this.selected.map(id => this.claimsById[id]).filter(Boolean);
                },
                get selectedTotal() {
                    return this.selectedClaims.reduce((sum, c) => sum + c.amount, 0);
                },
                get formattedTotal() {
                    return this.formatAmount(this.selectedTotal);
                },
                formatAmount(value) {
                    return value.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                },
            };
        }
    </script>
@endonce
