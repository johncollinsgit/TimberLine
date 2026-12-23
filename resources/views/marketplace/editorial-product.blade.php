@extends('marketplace.layout')
@section('title', $item['title'])
@section('public-share')
    @include('marketplace.partials.share-preview', ['share' => [
        'title' => $item['title'], 'description' => 'From '.$maker->name.'.',
        'url' => route('marketplace.public.shop.good', [$maker->slug, $item['slug']]),
        'images' => [$item['photo_url'] ?? null],
    ]])
@endsection
@section('content')
<article class="market-shop shop-good">
    <nav aria-label="Product navigation" class="shop-good-path">
        <a href="{{ route('marketplace.public.shop') }}" data-shop-origin>Shop</a><span aria-hidden="true">/</span>
        <a href="{{ route('marketplace.public.shop.category', $item['category_slug']) }}">{{ $item['category'] }}</a>
    </nav>
    <div class="shop-good-intro">
        <img class="shop-good-photo" data-product-photo src="{{ $item['photo_url'] }}" @if($item['photo_srcset']) srcset="{{ $item['photo_srcset'] }}" sizes="(max-width: 700px) 100vw, 54vw" @endif alt="{{ $item['title'] }}" width="700" height="650">
        <div class="shop-good-summary">
            <div class="shop-good-maker">
                <a class="shop-good-author" href="{{ route('marketplace.public.maker', $maker->slug) }}">
                    @include('marketplace.partials.craft-avatar')
                    <span><strong>{{ $maker->name }}</strong>@if($maker->city)<small>{{ $maker->city }}</small>@endif</span>
                </a>
                @include('marketplace.partials.save-referral')
            </div>
            <div class="shop-good-title">
                <h1>{{ $item['title'] }}</h1>
                <p class="detail-price">{{ $item['price_is_from'] ? 'From ' : '' }}${{ number_format($item['price_cents'] / 100, 2) }}</p>
            </div>
            @if(filled($item['variant_label'] ?? null))<p>{{ $item['variant_label'] }}</p>@endif
            @include('marketplace.reviews.summary')
            @if($item['affiliate'] ?? false)<p>{{ \App\Services\Marketplace\MarketplaceBrand::name() }} may earn a commission if you buy this barrel.</p>@endif
            @if($item['purchase_mode'] === 'quote')
                <a class="button" rel="sponsored external" href="{{ $item['product_url'] }}">Request a quote from {{ $maker->name }}</a>
                <p class="fine-print">The maker confirms your finish, delivery and final price before payment.</p>
            @elseif(($item['stock_status'] ?? null) === 'sold_out')
                <p>Sold out</p>
            @elseif(($item['stock_status'] ?? null) === 'unknown')
                <p>Stock unavailable. Check back soon.</p>
            @elseif($pickup)
                @include('marketplace.pickup.product', $pickup)
            @elseif($inviteOnly)
                @include('marketplace.partials.pickup-invitation', ['identity' => $shopIdentity])
            @elseif(isset($item['checkout_url']))
                <a class="button" href="{{ $item['checkout_url'] }}">Shop this product</a>
            @elseif(($item['stock_status'] ?? null) === 'available')
                <p class="product-stock">In stock at {{ $maker->name }}. Online orders open soon.</p>
            @else
                <p class="product-stock">Preview this find · Online orders open soon.</p>
            @endif
            @if(!($item['affiliate'] ?? false) && $item['purchase_mode'] !== 'quote')
                @include('marketplace.partials.bring-to-market', ['requestMaker'=>$maker, 'requestShopper'=>$shopIdentity, 'requestItem'=>'good:'.$item['slug']])
            @endif
            @if(!empty($studio))
                @include('marketplace.partials.studio-pickup', ['inlinePickup' => (bool) $pickup])
            @endif
            @if(!($item['affiliate'] ?? false) && $item['purchase_mode'] !== 'quote')
                @include('marketplace.partials.product-question', ['requestMaker'=>$maker, 'requestShopper'=>$shopIdentity, 'requestItem'=>'good:'.$item['slug']])
            @endif
            @include('marketplace.partials.product-links')
        </div>
    </div>
    @include('marketplace.reviews.product', ['signedIn' => !empty($shopIdentity)])
    @include('marketplace.partials.maker-people')
    @include('marketplace.partials.product-market-map')
    @if($related->isNotEmpty())
        <section><h2>More from {{ $maker->name }}</h2><div class="market-product-grid">
            @foreach($related as $item)@include('marketplace.partials.editorial-shop-card')@endforeach
        </div></section>
    @endif
</article>
@endsection
