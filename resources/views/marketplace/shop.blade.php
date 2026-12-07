@extends('marketplace.layout')
@section('title', $category['name'] ?? 'Shop handmade goods')
@section('content')
@php($otherFilters = array_filter(Arr::except($filters, 'category'), fn ($value) => filled($value)))
<div class="page-shell shop-section shop-catalog">
    <header class="shop-heading">
        @if($category)<a class="back-link" href="{{ route('marketplace.public.shop', $otherFilters) }}">← All goods</a>@endif
        <h1>{{ $category['name'] ?? 'Shop handmade goods' }}</h1>
        <form class="shop-search" method="get" action="{{ $category ? route('marketplace.public.shop.category', $category['slug']) : route('marketplace.public.shop') }}">
            <label class="shop-query">
                @include('marketplace.partials.icon', ['name' => 'search'])
                <span class="sr-only">Search products and makers</span>
                <input type="search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}" placeholder="Search products and makers">
            </label>
            <div class="shop-search-filters">
                <label><span class="sr-only">Delivery</span>
                    <select name="delivery">
                        <option value="">Pickup or shipping</option>
                        <option value="pickup" @selected(($filters['delivery'] ?? '') === 'pickup')>Market pickup</option>
                        <option value="shipping" @selected(($filters['delivery'] ?? '') === 'shipping')>Ships to you</option>
                    </select>
                </label>
                <label><span class="sr-only">Maker city</span>
                    <select name="city">
                        <option value="">All towns</option>
                        @foreach($cities as $city)
                            <option @selected(($filters['city'] ?? '') === $city)>{{ $city }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="button" type="submit">Find goods</button>
            </div>
        </form>
    </header>
    <nav class="{{ $category ? 'category-switcher' : 'category-gallery' }}" aria-label="Shop by category">
        @if($category)<a href="{{ route('marketplace.public.shop', $otherFilters) }}">All goods</a>@endif
        @foreach($categories as $item)
            <a class="category-choice" href="{{ route('marketplace.public.shop.category', ['categorySlug' => $item['slug'], ...$otherFilters]) }}"
                @if(($category['slug'] ?? null) === $item['slug']) aria-current="page" @endif>
                @if(!$category && $item['photo'])<img src="{{ $item['photo'] }}" alt="" width="620" height="520" loading="lazy">@endif
                <span>{{ $item['name'] }}</span>
            </a>
        @endforeach
    </nav>
    <div class="board-heading shop-results"><h2>{{ $category ? 'Products' : 'All products' }}</h2>
        @if($otherFilters)
            <a class="text-link" href="{{ $category ? route('marketplace.public.shop.category', $category['slug']) : route('marketplace.public.shop') }}">Clear search filters</a>
        @endif
    </div>
    <div class="product-grid">
        @forelse($listings as $listing)
            @include('marketplace.partials.card')
        @empty
            @if($channelVariants->total() === 0)
            <div class="empty-state">
                @if(array_filter($filters))
                    <h3>No products here yet.</h3>
                    <p>{{ $otherFilters ? 'Try a different search or choose another category.' : 'Explore the other categories to see what makers have available.' }}</p>
                    <a class="text-link" href="{{ route('marketplace.public.shop') }}">Explore all goods →</a>
                @else
                    <h3>The good things are on their way.</h3>
                    <p>We’re gathering our first group of local makers. Make something wonderful? We’d love to meet you.</p>
                    <a class="text-link" href="{{ route('marketplace.public.sell') }}">Become a founding maker →</a>
                @endif
            </div>
            @endif
        @endforelse
    </div>
    @if($listings->hasPages())<div class="pagination">{{ $listings->links() }}</div>@endif
    @include('marketplace.partials.store-products')
</div>
@endsection
