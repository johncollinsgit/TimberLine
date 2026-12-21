@extends('marketplace.layout')
@section('title','Checkout with Shop Pay')
@push('head')<script src="https://cdn.shopify.com/shopifycloud/shop-js/shop-pay-payment-request.js" defer></script>@endpush
@section('content')<div class="page-shell narrow">@if($basketPreview ?? false)
    <h1>Pay with Shop Pay</h1>
@else
    <span class="eyebrow">MARKETS AND MAKERS · SECURE PAYMENT</span><h1>A good find, a little faster.</h1>
@endif
<section class="panel" data-marketplace-wallet data-event-url="/checkout/{{ $checkout->uuid }}/shop-pay" data-confirmation-url="/checkout/{{ $checkout->uuid }}">
@unless($basketPreview ?? false)<p>Pay with Shop Pay. Your goods, maker earnings, and order stay with Markets and Makers.</p>@endunless
@include('marketplace.pickup.attendance', ['attendanceOrder' => $checkout, 'showVenue' => true])
<div id="marketplace-shop-pay-button"></div><p id="marketplace-wallet-message" role="status" class="help">Shipping and tax are confirmed before payment.</p><script type="application/json" id="marketplace-wallet-config">{!! json_encode(['shopId'=>$shopId,'clientId'=>$clientId,'testMode'=>$testMode,'initial'=>$initial,'group'=>$checkout->group_key],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) !!}</script><form method="post" action="/checkout/{{ $checkout->uuid }}/shop-pay/cancel" class="section-box">@csrf<button class="text-button">Choose another payment method</button></form></section></div>@endsection
@push('scripts')@vite('resources/js/marketplace-wallet.js')@endpush
