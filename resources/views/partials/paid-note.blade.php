{{--
    The paid date and payment reference under a "Paid" badge. Expects $claim
    with paymentApproval loaded. Shows nothing for a claim that is not paid,
    and leaves out whichever of the two a legacy claim does not have.
--}}
@if ($claim->status->value === 'paid')
    @php $paymentReference = $claim->paymentReference(); @endphp
    @if ($claim->paid_at)
        <p class="text-xs text-gray-500 mt-1">Paid on {{ $claim->paid_at->copy()->timezone('Africa/Blantyre')->format('d M Y') }}</p>
    @endif
    @if ($paymentReference)
        <p class="text-xs text-gray-500 break-words">Payment ref {{ $paymentReference }}</p>
    @endif
@endif
