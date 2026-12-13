@php($fulfillment = app(\App\Services\Marketplace\MarketplaceFulfillment::class))
@if($line->eventPickup && $line->quantity > $line->refunded_quantity)
    @php($qr = $fulfillment->pickupQr($line))
    @if($qr)
        <img data-pickup-qr width="174" height="174" style="max-width:100%;height:auto"
             src="{{ $qr }}" alt="Pickup QR code for {{ $line->title }}">
    @endif
@endif
<p>Your pickup code: <strong>{{ $fulfillment->pickupCode($line) }}</strong></p>
