@extends('marketplace.management-layout', ['consoleRole'=>'maker', 'consoleContext'=>$maker->name, 'consoleTab'=>$tab, 'consoleBase'=>'/maker/'.$maker->id])
@section('title', $maker->name.' workspace')
@if(in_array($tab,['products','orders'],true))
@push('head')
<style>
.mh-main #new-product>summary{display:flex;align-items:center;justify-content:space-between;font-weight:600;font-size:16px;min-height:46px;cursor:pointer;list-style:none}
.mh-main #new-product>summary::-webkit-details-marker{display:none}
.mh-main #new-product>summary::after,.listing-entry details>summary::after,.listing-entry details>summary::before{display:none}
.listing-entry details>summary{display:flex;justify-content:space-between;align-items:center;gap:8px}
details[open]>summary>.listing-chevron{transform:rotate(180deg)}
.mh-main #new-product label{font-size:15px}
.listing-saved-photos{display:flex;flex-wrap:wrap;gap:6px}
.listing-saved-photos img{object-fit:cover;border-radius:8px}
.listing-draft-action .button{min-height:44px}
.record-dialog .listing-delivery-link{display:inline-flex;min-height:44px;align-items:center;margin-bottom:8px}
.record-dialog .listing-delivery-link+details{scroll-margin-top:12rem}
.listing-save-actions{display:flex;flex-wrap:wrap;gap:8px}
.listing-save-actions .button{flex:1 1 138px;min-height:44px;text-align:center}
.listing-save-actions .fine-print{flex-basis:100%;margin:0}
</style>
@endpush
@endif
@section('content')
@php($canPlanMarkets = app(\App\Services\Marketplace\MarketplaceAccess::class)->canPlanMarketDates(request(), $maker))
<div class="page-shell" data-maker-section="{{ $tab }}">
    @if($tab === 'home' && !empty($home['unavailable']))
        <section class="panel" role="alert">
            <h1>{{ $maker->name }}</h1>
            <p>We couldn’t load your shop activity.</p>
            <a class="mb-maker-btn" href="{{ route('marketplace.public.maker.dashboard', $maker->id) }}">Try again</a>
        </section>
    @elseif($tab === 'home')
        @include('marketplace.partials.maker-home')
    @elseif($tab === 'more')
        @include('marketplace.partials.maker-more')
    @elseif($tab === 'agreements')
        @include('marketplace.partials.maker-agreement')
    @elseif($tab === 'connection')
<section data-mm-pane id="connection" class="panel">
<h2>{{ $maker->tenant_id ? 'Your Everbranch shop' : 'Connect your Everbranch shop' }}</h2>@if($maker->tenant_id)<p>Choose a collection from your website. Shoppers will see its current products, photos and prices here.</p><a class="button secondary" href="{{ rtrim(config('app.url'),'/') }}/marketplace/workspaces/{{ $maker->id }}#shop-collection">Choose or manage a collection</a>@else<p>Already have an Everbranch website? Connect a workspace you manage, then preview a collection in your maker shop.</p><form method="post" action="/maker/{{ $maker->id }}/connect">@csrf<button class="button secondary">Connect an Everbranch workspace</button></form>@endif
@unless($maker->hasRetailFeeBenefit()) @include('marketplace.partials.everbranch-deal') @endunless
</section>
    @elseif(in_array($tab, ['products', 'orders', 'customers', 'pickups', 'booth-fees'], true))
        @include('marketplace.partials.sales-navigation')
        @if($tab === 'products')
            @include('marketplace.applications.resume')
            @php($rateService=app(\App\Services\Marketplace\MarketplaceRates::class))
            @include('marketplace.partials.sales-products')
        @elseif($tab === 'booth-fees')
            @include('marketplace.partials.sales-fees')
        @elseif(in_array($tab, ['orders', 'pickups'], true))
            @include('marketplace.partials.sales-orders')
        @else
            @include('marketplace.partials.sales-customers')
        @endif
    @elseif($tab === 'earnings')
        @include('marketplace.partials.maker-finances')
    @else
        @include('marketplace.partials.maker-business')
    @endif
</div>
@endsection
