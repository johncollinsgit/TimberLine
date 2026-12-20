@extends('marketplace.layout')
@section('title', 'Shop '.$market->name)
@push('head')
<style>
.market-shopping {max-width:1120px;margin-inline:auto}
.market-shopping .msc-links,.market-shopping .msc-heading {display:flex;align-items:center;gap:12px;flex-wrap:wrap;justify-content:space-between}
.market-shopping .msc-links {justify-content:flex-start;padding:16px 0;gap:6px}
.market-shopping .msc-links a {display:inline-flex;min-height:44px;align-items:center;flex-wrap:wrap;gap:0 7px;padding:6px 13px;background:white;border:1px solid #dadfd9;border-radius:9px;text-decoration:none;font-weight:600;overflow-wrap:anywhere}
.market-shopping .msc-links a[aria-current] {background:#173e2e;color:white}
.market-shopping .msc-cards {display:grid;grid-template-columns:repeat(auto-fill,minmax(min(200px,100%),1fr));gap:18px;margin-bottom:24px}
.market-shopping .msc-card {display:flex;flex-direction:column;gap:6px;min-width:0;overflow-wrap:anywhere;text-decoration:none}
.market-shopping .msc-card img {width:100%;aspect-ratio:5/4;object-fit:cover;border-radius:12px;background:#f1eee5}
.market-shopping .msc-card small {color:#496556;font-weight:600}
.market-shopping .msc-card strong {font-size:18px}
.market-shopping a.msc-card:hover strong {text-decoration:underline}
.market-shopping .msc-group {margin:24px 0;border-top:1px solid #dedfd7;padding-top:18px}
@media(max-width:580px){
    .market-shopping .msc-cards {grid-template-columns:repeat(2,minmax(0,1fr));gap:18px 12px}
    .market-shopping .msc-heading {gap:6px}
    .market-shopping .msc-heading a {display:inline-flex;align-items:center;min-height:44px;margin:0;font-size:14px}
    .market-shopping .msc-heading .button {padding-inline:14px}
    .market-shopping h1 {font-size:32px;line-height:1.08;margin:16px 0 8px}
    .market-shopping h1+p {margin-bottom:0;line-height:1.4}
    .market-shopping .msc-group {margin-top:8px;padding-top:14px}
    .market-shopping .msc-card:only-child {grid-column:1/-1}
    .market-shopping .msc-card:only-child:has(img) {display:grid;grid-template-columns:36% 1fr;gap:5px 12px;align-content:start}
    .market-shopping .msc-card:only-child img {grid-column:1;grid-row:1/6;aspect-ratio:1;object-fit:cover}
    .market-shopping .msc-card:only-child:has(img)>:not(img) {grid-column:2}
}
</style>
@endpush
@section('content')
<div class="page-shell market-shopping">
    <div class="msc-heading">
        <a class="back-link" href="{{ route('marketplace.public.markets.show',$market->slug) }}">Market details</a>
        <a class="text-link" href="{{ route('marketplace.public.account.orders') }}">Your orders</a>
        <a class="button compact" href="{{ route('marketplace.public.cart') }}">View bag</a>
    </div>
    <h1>Shop {{ $market->name }}</h1>
    <p>{{ $market->dateLabel() }} · {{ $market->address }}</p>
    @if($market->makers->count() > 1)
    <nav class="msc-links" aria-label="Choose a maker">
        <a href="{{ route('marketplace.public.markets.shop',$market->slug) }}" @if(!$maker) aria-current="page" @endif>All makers</a>
        @foreach($market->makers as $vendor)
            <a href="{{ route('marketplace.public.markets.shop', ['slug'=>$market->slug, 'maker'=>$vendor->id]) }}" @if($maker?->is($vendor)) aria-current="page" @endif>{{ $vendor->name }} <small>{{ \App\Services\Marketplace\EventBooths::label($vendor->pivot->booth) }}</small></a>
        @endforeach
    </nav>
    @endif
    @if($offers->isNotEmpty())
        <section class="msc-group">
            <h2>Pick up at this market</h2>
            <p>Collect each item at the maker’s booth.</p>
            <div class="msc-cards">
                @foreach($offers as $offer)
                    <a class="msc-card" href="{{ route('marketplace.public.product', $offer->listing->slug) }}#event-pickup-{{ $offer->id }}">
                        @if($photo = $offer->listing->images[0] ?? null)<img src="{{ $photo }}" alt="" loading="lazy">@endif
                        <small>{{ $offer->maker->name }} · {{ \App\Services\Marketplace\EventBooths::label($offer->maker->pivot->booth) }}</small>
                        <strong>{{ $offer->listing->title }} {{ $offer->listing->variant_label }}</strong>
                        @include('marketplace.pickup.deadline', ['until' => app(\App\Services\Marketplace\EventPickupOffers::class)->offerCutoff($offer)->copy()->timezone($market->timezone)])
                        <span>${{ number_format($offer->listing->price_cents/100,2) }} · {{ $offer->kind === 'resellable' ? 'View pickup terms' : 'Maker approval required' }}</span>
                    </a>
                @endforeach
            </div>
        </section>
    @else
        <p class="notice">No items in this view are available for pickup on this date.</p>
    @endif
    @if($store->total())
        <section class="msc-group">
            <h2>From the makers’ shops</h2>
            <p>Browse and save these finds. A shop listing does not reserve it for this market.</p>
            <div class="msc-cards">
                @foreach($store as $card)
                    @continue(! $card['selected'])
                    @php($tile = \App\Services\Marketplace\StoreProductCards::tile($card))
                    @if($tile['url'])
                        <a class="msc-card" href="{{ $tile['url'] }}">
                    @else
                        <div class="msc-card">
                    @endif
                        @if($tile['photo'])<img src="{{ $tile['photo'] }}" alt="" loading="lazy">@endif
                        <small>{{ $tile['maker']->name }} · {{ \App\Services\Marketplace\EventBooths::label($market->makers->find($tile['maker']->id)->pivot->booth) }}</small>
                        <strong>{{ $tile['title'] }}</strong>
                        <span>{{ $tile['from'] ? 'From ' : '' }}${{ number_format($tile['price']/100,2) }}</span>
                        @unless($tile['url'])<small>Sold out at the maker’s store</small>@endunless
                    @if($tile['url'])
                        </a>
                    @else
                        </div>
                    @endif
                @endforeach
            </div>
            {{ $store->links('marketplace.partials.pagination') }}
        </section>
    @endif
    <section class="msc-group">
        <h2>Meet the makers</h2>
        <div class="msc-cards">
            @forelse($market->makers as $vendor)
                <a class="msc-card" href="{{ route('marketplace.public.maker', ['slug'=>$vendor->slug, 'section'=>'products']) }}">
                    @if($vendor->image_url)<img src="{{ $vendor->image_url }}" alt="" loading="lazy">@endif
                    <strong>{{ $vendor->name }}</strong>
                    <span>{{ \App\Services\Marketplace\EventBooths::label($vendor->pivot->booth) }}</span>
                </a>
            @empty<p>The maker lineup will appear here once confirmed.</p>@endforelse
        </div>
    </section>
</div>
@endsection
