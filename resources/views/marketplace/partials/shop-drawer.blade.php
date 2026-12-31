<div class="day-tools shop-toolbar">
    <button type="button" aria-haspopup="dialog" aria-controls="shop-categories" aria-expanded="false" class="shop-menu-button">
        <svg aria-hidden="true" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z"/></svg>
        Categories
    </button>
    <form class="day-search" action="{{ $shopUrl }}" method="get" role="search">
        <input id="goods-query" name="q" type="search" placeholder="Search goods or makers" aria-label="Search goods or makers" maxlength="100" value="{{ $filters['q'] ?? '' }}">
        @foreach(Arr::only($otherFilters, ['budget', 'city', 'delivery']) as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
        <button aria-label="Search">@include('marketplace.partials.icon', ['name'=>'search'])</button>
    </form>
    <a class="day-place" href="{{ route('marketplace.public.markets') }}" @if(isset($day) && $day['dates']->isNotEmpty()) data-day-open="day-dates" @endif>
        @include('marketplace.partials.market-pin')<span>{{ !empty($day['selectedMarket']) ? $day['place'] : (isset($day) && $day['dates']->isNotEmpty() ? $day['regions'][$day['area']] : 'Markets') }}</span>
    </a>
</div>
<dialog id="shop-categories" aria-labelledby="drawer-label">
    <div class="drawer-title"><h2 id="drawer-label">Categories</h2><button type="button" aria-label="Close categories" autofocus>×</button></div>
    <nav aria-label="Shop by category">
        <a href="{{ route('marketplace.public.shop', ['all'=>1]) }}" @if(request()->boolean('all')) aria-current="page" @endif>
            @include('marketplace.partials.icon', ['name'=>'bag']) All products
        </a>
        @foreach($categories as $item)
            <a href="{{ route('marketplace.public.shop.category', ['categorySlug'=>$item['slug'], ...$otherFilters]) }}" @if(($category['slug'] ?? '') === $item['slug']) aria-current="page" @endif>
                <img src="{{ $item['photo'] ?: $marketBrand::mark() }}" alt="" loading="lazy">{{ $item['name'] }}
            </a>
        @endforeach
    </nav>
    @if($shopMakers->isNotEmpty())
        <div class="drawer-title"><h3>Makers</h3><a href="{{ route('marketplace.public.makers') }}">All makers</a></div>
        <nav aria-label="Shop by maker">
            @foreach($shopMakers as $vendor)
                <a href="{{ route('marketplace.public.maker',$vendor->slug) }}">
                    <img src="{{ $vendor->avatarUrl() ?: $marketBrand::mark() }}" alt="" loading="lazy">{{ $vendor->name }}
                </a>
            @endforeach
        </nav>
    @endif
</dialog>
<noscript>
    <nav aria-label="Browse categories">
        @foreach($categories as $item)
            <a class="day-soft" href="{{ route('marketplace.public.shop.category', $item['slug']) }}">{{ $item['name'] }}</a>
        @endforeach
    </nav>
</noscript>
