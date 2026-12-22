@extends('marketplace.management-layout', ['consoleRole'=>'maker', 'consoleTab'=>'catalog', 'consoleContext'=>$maker->name, 'consoleBase'=>'/maker/'.$maker->id])
@section('title', 'Shopify checkout')
@section('content')
<div class="ms-catalog ms-checkout-report">
    <header class="ms-heading">
        <h1>Shopify checkout</h1>
        <a class="button compact secondary" href="{{ route('marketplace.public.selected-catalog', $maker->id) }}">Back to Shopify</a>
    </header>
    <section class="ms-connected" aria-label="Store status">
        <h2>{{ $domain }}</h2>
        <dl>
            <div>
                <dt>Catalog</dt>
                <dd>{{ !$connected ? 'Connection needs attention' : trans_choice(':count shared variant|:count shared variants', $variantCount) }}</dd>
            </div>
            <div>
                <dt>App billing</dt>
                <dd>{{ $result ?? match (true) { $test => 'Test store', !$paidEnabled => 'Off', !$canCheck => 'Check unavailable', default => 'Unchecked' } }}</dd>
            </div>
            <div>
                <dt>Live checkout</dt>
                <dd>{{ $test ? 'Test only' : ($selected ? 'Launch review' : 'Off') }}</dd>
            </div>
        </dl>
        @if(!$connected)
            <p>Return to Shopify settings to review your connection.</p>
        @elseif($test)
            <p>Use Seller setup to rehearse checkout with this test store.</p>
        @elseif($result === 'Billing unconfirmed')
            <p>Review this store’s app plan in Shopify, then check again.</p>
        @elseif($result === 'Shopify is unreachable')
            <p>Try the billing check again in a moment.</p>
        @elseif(!$paidEnabled || !$selected)
            <p>Live checkout is closed for this store.</p>
        @else
            <p>Use Seller setup to review commission terms and test checkout.</p>
        @endif
        <div class="ms-store-actions">
            @if($canCheck)
                <form method="post" action="{{ route('marketplace.public.selected-catalog.checkout.check', [$maker->id, $installation]) }}">
                    @csrf
                    <button class="button">{{ $result ? 'Check billing again' : 'Check Shopify billing' }}</button>
                </form>
                @if($result === 'Billing unconfirmed')
                    <a class="button secondary" href="https://admin.shopify.com/store/{{ Str::before($domain, '.') }}/charges/{{ config('evergrove_channel.handle') }}/pricing_plans">Review app plan</a>
                @endif
            @endif
            @if($connected)
                <a class="button secondary" href="{{ route('marketplace.public.maker.setup', $maker->id) }}">Seller setup</a>
            @endif
        </div>
    </section>
</div>
@endsection
