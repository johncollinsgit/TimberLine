@php
    // Feature availability alone cannot establish a variant's terms, billing or stock.
    $billingAvailable = config('evergrove_channel.paid_enabled') && !$sandbox;
    $selectedForCheckout = $billingAvailable && $installationId && in_array($installationId, $liveInstallations, true);
@endphp
<div class="ms-checkout-state">
    <div>
        <strong>Shopify checkout</strong>
        <span>{{ $sandbox ? 'Test only' : ($selectedForCheckout ? 'Check eligibility' : 'Off') }}</span>
    </div>
    @if($billingAvailable)
        <a class="button compact secondary" href="https://admin.shopify.com/store/{{ Str::before($shopDomain, '.') }}/charges/{{ config('evergrove_channel.handle') }}/pricing_plans">Review Shopify billing</a>
    @else
        <small>{{ $sandbox ? 'No live payments in this store.' : 'Marketplace billing is off for this channel.' }}</small>
    @endif
    <a class="button compact secondary" href="{{ route('marketplace.public.maker.setup', $maker->id) }}">Check setup</a>
</div>
