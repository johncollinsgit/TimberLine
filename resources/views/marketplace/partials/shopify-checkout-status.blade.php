@php
    $selectedForCheckout = config('evergrove_channel.paid_enabled') && !$sandbox
        && in_array($installationId, $liveInstallations, true);
@endphp
<div class="ms-checkout-state">
    <div>
        <strong>Shopify checkout</strong>
        <span>{{ $sandbox ? 'Test only' : ($selectedForCheckout ? 'Launch review' : 'Off') }}</span>
    </div>
    @if($installationId && ! request()->attributes->has('studio_maker'))
        <a class="button compact secondary" href="{{ route('marketplace.public.selected-catalog.checkout', [$maker->id, $installationId]) }}">View checkout status</a>
    @endif
</div>
