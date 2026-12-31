@extends('marketplace.layout')
@section('title', $category['name'] ?? 'Shop handmade goods')
@if($basketPreview ?? false)
    @push('head')
        <link rel="stylesheet" href="/images/marketplace/basket/shop.css">
        <style>
        html[data-basket-preview] .mb-shop .shop-showcase .shop-product-link{grid-template-columns:minmax(0,1fr)}
        html[data-basket-preview] .mb-shop .shop-showcase .shop-price{grid-area:3 / 1;margin-top:4px;font-size:.875rem;font-weight:450}
        </style>
        <link rel="stylesheet" href="/images/marketplace/market-day/pin.css">
        <link rel="stylesheet" href="/images/marketplace/market-day/shop.css">
        <link rel="stylesheet" href="/images/marketplace/market-day/collections.css">
        <script defer src="/images/marketplace/market-day/collections.js"></script>
        @if($day ?? null)
            <script defer src="/images/marketplace/market-day/shop.js?v=collections"></script>
        @endif
    @endpush
@endif
@section('content')
@php
    $basketShop = $basketPreview ?? false;
    $otherFilters = array_filter(Arr::except($filters, 'category'), fn ($value) => filled($value));
    $isBrowsing = ! request()->boolean('all') && ! $category && ! array_filter($filters, fn ($value) => filled($value)) && $listings->currentPage() === 1;
    $shopUrl = $category ? route('marketplace.public.shop.category', $category['slug']) : route('marketplace.public.shop');
    $spotlight = $isBrowsing ? $storeGoods->first(fn ($item) => filled($item['photo_url']) && isset($item['price_cents']) && ($item['purchase_mode'] ?? '') !== 'quote') : null;
    $desktopCategoryCount = 6;
    $hasGoods = $listings->isNotEmpty() || ($listings->currentPage() === 1 && ($storeGoods->isNotEmpty() || $showcases->isNotEmpty()));
@endphp
<div @class(['market-shop', 'shop-browse' => $isBrowsing, 'mb-shop' => $basketShop, 'market-day' => $basketShop])>
    @if($basketShop)
        @include('marketplace.partials.shop-drawer')
    @endif
    @if(isset($day))
        @include('marketplace.partials.market-day', $day)
    @elseif($basketShop)
        <header class="collection-heading">
            <h1>{{ $category['name'] ?? (filled($filters['q'] ?? null) ? 'Search results' : 'All products') }}</h1>
            <a class="day-soft" href="{{ route('marketplace.public.shop') }}">Back to shop</a>
        </header>
    @else
    <header class="market-shop-intro">
        @if($category)<a class="back-link" href="{{ route('marketplace.public.shop', $otherFilters) }}">All goods</a>@endif
        <h1>{{ $category['name'] ?? 'Shop handmade goods' }}</h1>
        <form class="market-shop-search" action="{{ $shopUrl }}" method="get" role="search">
            <label for="goods-query" class="sr-only">Search products and makers</label>
            @include('marketplace.partials.icon', ['name' => 'search'])
            <input id="goods-query" name="q" type="search" placeholder="Search goods or makers" maxlength="100" value="{{ $filters['q'] ?? '' }}">
            @foreach(Arr::only($otherFilters, ['budget', 'city', 'delivery']) as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
            <button type="submit" aria-label="Search"><span>Search</span>@include('marketplace.partials.icon', ['name' => 'search'])</button>
        </form>
    </header>

    @if($spotlight)
        <section class="shop-spotlight" aria-label="Featured product">
            <div class="shop-spotlight-copy">
                <span><a href="{{ route('marketplace.public.maker', $spotlight['maker_slug']) }}">{{ $spotlight['maker_name'] }}</a></span>
                <h2>{{ $spotlight['title'] }}</h2>
                <p>{{ !empty($spotlight['price_is_from']) ? 'From ' : '' }}${{ number_format($spotlight['price_cents'] / 100, 2) }}</p>
                <a class="shop-spotlight-cta" href="{{ route('marketplace.public.shop.good', [$spotlight['maker_slug'], $spotlight['slug']]) }}">View product</a>
            </div>
            <a class="shop-spotlight-photo" href="{{ route('marketplace.public.shop.good', [$spotlight['maker_slug'], $spotlight['slug']]) }}" aria-label="{{ $spotlight['title'] }} at {{ $spotlight['maker_name'] }}">
                <img src="{{ $spotlight['photo_url'] }}" @if($spotlight['photo_srcset']) srcset="{{ $spotlight['photo_srcset'] }}" sizes="(max-width: 580px) 44vw, (max-width: 1400px) 54vw, 780px" @endif width="820" height="430" alt="{{ $spotlight['title'] }}" fetchpriority="high">
            </a>
        </section>
    @endif

    @if($categories->isNotEmpty())
    <nav class="shop-collections {{ $isBrowsing ? '' : 'shop-collections-compact' }}" aria-label="Shop by category">
        @if($isBrowsing)<div class="shop-collection-header"><h2>Shop by category</h2>
            @if($categories->count() > $desktopCategoryCount)
                <details class="shop-more-categories"><summary>All categories</summary>
                    <div>@foreach($categories as $item)<a href="{{ route('marketplace.public.shop.category', $item['slug']) }}">{{ $item['name'] }}</a>@endforeach</div>
                </details>
            @endif
        </div>@endif
        <div class="shop-collection-list">
            @if(! $isBrowsing)<a class="shop-all-goods" href="{{ route('marketplace.public.shop', $otherFilters) }}">All goods</a>@endif
            @foreach($categories as $item)
                <a @class(['shop-collection', 'phone-category' => $isBrowsing && $loop->index >= $desktopCategoryCount]) title="{{ $item['name'] }}" href="{{ route('marketplace.public.shop.category', ['categorySlug' => $item['slug'], ...$otherFilters]) }}" @if(($category['slug'] ?? '') === $item['slug']) aria-current="page" @endif>
                    @if($item['photo'])<img src="{{ $item['photo'] }}" alt="" width="300" height="220" loading="{{ $isBrowsing && $loop->index < 4 ? 'eager' : 'lazy' }}">@endif
                    <span>{{ $item['name'] }}</span>
                </a>
            @endforeach
        </div>
    </nav>
    @endif

    @endif
    <section class="shop-shelves" aria-label="Products" id="all-products">
        <div class="shop-shelf-tools">
            <h2 @if($basketShop && !isset($day)) class="sr-only" @endif>{{ filled($filters['q'] ?? null) ? 'Search results' : 'Products' }}</h2>
            @if($isBrowsing)<a class="shop-price-shortcut" href="{{ route('marketplace.public.shop', ['budget' => 25]) }}">$25 or less</a>@endif
            <details class="shop-refine" @if(filled($filters['delivery'] ?? null) || filled($filters['city'] ?? null) || filled($filters['budget'] ?? null)) open @endif>
                <summary aria-label="Filters" title="Filters">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M3 7h4m5 0h9M3 17h9m5 0h4"/><circle cx="9.5" cy="7" r="2.5"/><circle cx="14.5" cy="17" r="2.5"/></svg>
                    <span>Filters</span>
                </summary>
                <form method="get" action="{{ $shopUrl }}">
                    @if(filled($filters['q'] ?? null))<input type="hidden" name="q" value="{{ $filters['q'] }}">@endif
                    <label>Price<select name="budget"><option value="">Any price</option>@foreach([25,50,100] as $budget)<option value="{{ $budget }}" @selected(($filters['budget'] ?? '') == $budget)>${{ $budget }} or less</option>@endforeach</select></label>
                    <label>Delivery<select name="delivery"><option value="">Any delivery</option><option value="pickup" @selected(($filters['delivery'] ?? '') === 'pickup')>Market pickup</option><option value="shipping" @selected(($filters['delivery'] ?? '') === 'shipping')>Ships to you</option></select></label>
                    <label>Maker town<select name="city"><option value="">All towns</option>@foreach($cities as $city)<option @selected(($filters['city'] ?? '') === $city)>{{ $city }}</option>@endforeach</select></label>
                    <button class="button compact">Apply filters</button>
                </form>
            </details>
        </div>
        @if($otherFilters)
            <div class="shop-active-filters">
                @foreach($otherFilters as $key => $value)
                    @php($remaining = Arr::query(Arr::except($otherFilters, $key)))
                    <a href="{{ $shopUrl.($remaining !== '' ? '?'.$remaining : '') }}" aria-label="Remove {{ $key }} filter">{{ match ($key) { 'budget' => '$'.$value.' or less', 'delivery' => $value === 'pickup' ? 'Market pickup' : 'Ships to you', default => $value } }} ×</a>
                @endforeach
                <a class="shop-clear" href="{{ $shopUrl }}">Clear search filters</a>
            </div>
        @endif
        @if($hasGoods)
            <div class="market-product-grid">
                @foreach($listings as $listing)
                    @include('marketplace.partials.card', ['quickShip' => isset($day) && in_array($listing->id, $day['quickShip'], true)])
                @endforeach
                @if($listings->currentPage() === 1)
                    @foreach($storeGoods as $item)
                        @include('marketplace.partials.editorial-shop-card')
                    @endforeach
                    @foreach($showcases as $card)
                        @include('marketplace.partials.showcase-card')
                    @endforeach
                @endif
            </div>
        @elseif(! $storeProducts->total())
            <div class="shop-no-matches">
                <img src="{{ (($basketPreview ?? false) ? $marketBrand::mark() : '/images/marketplace/markets-makers-mark.png?v=tent') }}" alt="" width="48" height="48">
                <div><h3>{{ $category && ! $otherFilters ? 'No products here yet.' : 'No matching goods today.' }}</h3>
                    @if($otherFilters)<p>Try another search or remove a filter.</p>@endif
                    <a class="text-link" href="{{ route('marketplace.public.shop') }}">Explore all goods</a>
                    <a class="text-link" href="{{ route('marketplace.public.makers') }}">Meet the makers</a>
                </div>
            </div>
        @endif
        @if(! $category && ! $hasGoods && ! $storeProducts->total() && $relatedGoods->isNotEmpty())
            <h2 class="shop-related-heading">More to explore</h2>
            <div class="market-product-grid">
                @foreach($relatedGoods as $item)
                    @include('marketplace.partials.editorial-shop-card')
                @endforeach
            </div>
        @endif
        @if($listings->hasPages())<div class="pagination">{{ $listings->links('marketplace.partials.pagination') }}</div>@endif
        @include('marketplace.partials.store-products')
    </section>
    @if($isBrowsing && $storeProducts->currentPage() === 1 && ! request()->filled('market') && $showcases->contains('maker', \App\Services\Marketplace\StaveRise\Showroom::MAKER_SLUG))
        @include('marketplace.stave-rise.link')
    @endif
    @isset($day)
        <div class="day-foot">
            <button data-day-open="day-tour" class="day-secondary">Market tour</button>
            <button data-day-open="day-welcome" class="day-secondary">Replay welcome</button>
            @if($day['selectedMarket'])<button data-day-open="day-gifts" class="day-secondary">Gift finder</button>@endif
        </div>
    @endisset
</div>
@endsection
