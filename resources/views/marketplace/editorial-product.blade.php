@extends('marketplace.layout')
@section('title', $item['title'])
@push('head') @vite('resources/js/marketplace-map.js') @endpush
@section('content')
<article class="market-shop shop-good">
    <nav aria-label="Product navigation" class="shop-good-path">
        <a href="{{ route('marketplace.public.shop') }}">Shop</a><span aria-hidden="true">/</span>
        <a href="{{ route('marketplace.public.shop.category', $item['category_slug']) }}">{{ $item['category'] }}</a>
    </nav>
    <div class="shop-good-intro">
        <img class="shop-good-photo" data-product-photo src="{{ $item['photo_url'] }}" @if($item['photo_srcset']) srcset="{{ $item['photo_srcset'] }}" sizes="(max-width: 700px) 92vw, 54vw" @endif alt="{{ $item['title'] }}" width="700" height="650">
        <div class="shop-good-summary">
            <a class="shop-good-author" href="{{ route('marketplace.public.maker', $maker->slug) }}">
                @include('marketplace.partials.craft-avatar')
                <span><strong>{{ $maker->name }}</strong>@if($maker->city)<small>{{ $maker->city }}</small>@endif</span>
            </a>
            <h1>{{ $item['title'] }}</h1>
            <p class="detail-price">{{ $item['price_is_from'] ? 'From ' : '' }}${{ number_format($item['price_cents'] / 100, 2) }}</p>
            @if(filled($item['variant_label'] ?? null))<p>{{ $item['variant_label'] }}</p>@endif
            @if($item['affiliate'] ?? false)<p>Markets &amp; Makers may earn a commission if you buy this barrel.</p>@endif
            @if($item['purchase_mode'] === 'quote')
                <a class="button" rel="sponsored external" href="{{ $item['product_url'] }}">Request a quote from {{ $maker->name }}</a>
                <p class="fine-print">The maker confirms your finish, delivery and final price before payment.</p>
            @elseif(($item['stock_status'] ?? null) === 'sold_out')
                <p>Sold out</p>
            @elseif(($item['stock_status'] ?? null) === 'unknown')
                <p>Stock unavailable. Check back soon.</p>
            @elseif(isset($item['checkout_url']))
                <a class="button" href="{{ $item['checkout_url'] }}">Shop this product</a>
            @elseif(($item['stock_status'] ?? null) === 'available')
                <p>In stock at {{ $maker->name }}. Marketplace ordering is coming soon.</p>
            @else
                <p>Preview this find and save it to your favorites. Marketplace ordering is coming to this product.</p>
            @endif
            @include('marketplace.partials.save-referral')
            @if(!empty($studio))
                @include('marketplace.partials.studio-pickup')
            @endif
            @if(!($item['affiliate'] ?? false) && $item['purchase_mode'] !== 'quote')
                @include('marketplace.partials.bring-to-market', ['requestMaker'=>$maker, 'requestShopper'=>$shopIdentity, 'requestItem'=>'good:'.$item['slug']])
            @endif
            <div class="shop-good-links">
                <a href="{{ route('marketplace.public.maker', $maker->slug) }}">Meet the maker</a>
                <a href="{{ route('marketplace.public.community.index', ['maker' => $maker->slug]) }}">Maker posts &amp; comments</a>
            </div>
        </div>
    </div>
    @include('marketplace.partials.maker-people')
    @include('marketplace.partials.product-market-map')
    @if($related->isNotEmpty())
        <section><h2>More from {{ $maker->name }}</h2><div class="market-product-grid">
            @foreach($related as $item)@include('marketplace.partials.editorial-shop-card')@endforeach
        </div></section>
    @endif
</article>
@endsection
