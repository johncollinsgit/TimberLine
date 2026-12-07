@extends('marketplace.layout')
@section('title', 'Shop handmade goods')
@section('content')
<div class="page-shell shop-section">
    <h1>Shop handmade goods</h1>
    <form class="shop-filters" action="{{ route('marketplace.public.shop') }}" method="get">
        <label class="search-field">
            @include('marketplace.partials.icon', ['name' => 'search'])
            <span class="sr-only">Search products and makers</span>
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="What are you looking for?">
        </label>
        <label>
            <span class="sr-only">Category</span>
            <select name="category">
                <option value="">All categories</option>
                @foreach($categories as $category)
                    <option @selected(($filters['category'] ?? '') === $category)>{{ $category }}</option>
                @endforeach
            </select>
        </label>
        <label>
            <span class="sr-only">Delivery</span>
            <select name="delivery">
                <option value="">Pickup or shipping</option>
                <option value="pickup" @selected(($filters['delivery'] ?? '') === 'pickup')>Market pickup</option>
                <option value="shipping" @selected(($filters['delivery'] ?? '') === 'shipping')>Ships to you</option>
            </select>
        </label>
        <label>
            <span class="sr-only">Maker city</span>
            <select name="city">
                <option value="">All Upstate towns</option>
                @foreach($cities as $city)
                    <option @selected(($filters['city'] ?? '') === $city)>{{ $city }}</option>
                @endforeach
            </select>
        </label>
        <button class="button compact">Find goods</button>
    </form>
    <h2 class="sr-only">Products</h2>
    <div class="product-grid">
        @forelse($listings as $listing)
            @include('marketplace.partials.card')
        @empty
            @if($channelVariants->total() === 0)
            <div class="empty-state">
                <span aria-hidden="true">✳</span>
                @if(array_filter($filters))
                    <h3>Nothing here just yet.</h3>
                    <p>Try a different search or explore all the goods.</p>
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
    @if($listings->hasPages())
        <div class="pagination">{{ $listings->links() }}</div>
    @endif
    @include('marketplace.partials.store-products')
</div>
@endsection
