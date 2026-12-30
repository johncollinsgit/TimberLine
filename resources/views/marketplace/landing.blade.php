@extends('marketplace.layout')
@section('title', ($basketPreview ?? false) ? ($term !== '' ? 'Search' : ($identity ? 'Your community' : 'Find us between Saturdays')) : 'Find us between Saturdays')
@section('page-class', 'home-entry-page')
@if(($basketPreview ?? false) && !$identity && $term === '')
    @section('film-home', 'yes')
@endif
@unless($basketPreview ?? false)
@section('hide-footer', true)
@endunless
@push('head')
    @if($basketPreview ?? false)
        <link rel="stylesheet" href="/images/marketplace/basket/landing.css?v=10">
        @if($term === '')
            <link rel="preload" as="image" href="/images/marketplace/{{ $identity ? 'welcome/makers-meadow' : 'films/travelers-rest' }}.webp" fetchpriority="high">
            @unless($identity)
                <link rel="stylesheet" href="/images/marketplace/market-day/pin.css">
                <script src="/images/marketplace/basket/landing.js?v=7" defer></script>
            @endunless
        @endif
    @endif
    <script>
        // Bookmarked posts predate the separate Stories page. Keep their destination.
        if (/^#(?:feed|post-|community-)/.test(location.hash)) {
            location.replace(@json(route('marketplace.public.stories', [], false)) + location.search + location.hash);
        }
    </script>
@endpush
@unless($basketPreview ?? false)
    @section('home-search')
        @include('marketplace.partials.home-search')
    @endsection
@endunless
@section('content')
<div class="home-choices" data-home-choices @if($basketPreview ?? false) data-watch-home @endif>
    @if($basketPreview ?? false)
        @include('marketplace.partials.basket-landing')
    @else
    @if($term === '')
        <header class="home-watercolor">
            <div class="home-frame">
                <img class="home-tagline" src="/images/marketplace/between-saturdays.svg" width="1349" height="78" alt="Find us between Saturdays">
                <h1>Your local market, <em>all week long.</em></h1>
                <p>Shop handmade goods, watch the makers at work, and meet them at local markets.</p>
            </div>
        </header>
    @endif
    <div class="home-frame">
        <div class="home-phone-search">@include('marketplace.partials.home-search', ['phone' => true])</div>
        @if($term === '')
            <div class="home-choice-heading">
                <h2>What brings you by?</h2>
                @if($identity)
                    <nav class="home-personal" aria-label="Your shortcuts">
                        <a href="{{ route('marketplace.public.account.orders') }}">My Orders</a>
                        <a href="{{ route('marketplace.public.account.favorites', ['view' => 'saved']) }}">Saved Finds</a>
                    </nav>
                @else
                    <a class="home-region" href="{{ route('marketplace.public.markets') }}#map">@include('marketplace.partials.icon', ['name'=>'pin']) Upstate SC &middot; Western NC &middot; North GA</a>
                @endif
            </div>
            <nav class="home-choice-grid" aria-label="Explore {{ str_replace('&', 'and', \App\Services\Marketplace\MarketplaceBrand::name()) }}">
                @foreach([
                    ['Shop Online', 'Handmade finds', 'shop', 'retail.jpg'],
                    ['Find a Market', 'Dates and directions', 'markets', 'welcome/market.webp'],
                    ['Real Local Stories', 'Only good news', 'stories', 'modern-forestry/founders.webp'],
                    ['Watch Videos', 'See how it’s made', 'watch', 'modern-forestry-story-cover.webp'],
                    ['Become a Maker', null, 'sell', 'modern-forestry/pouring-candles.webp'],
                    ['Add Your Market', null, 'organizer.setup', 'studio.jpg'],
                ] as [$label, $description, $destination, $photo])
                    <a class="home-choice{{ !$description ? ' home-choice-business' : '' }}" href="{{ route('marketplace.public.'.$destination) }}" data-home-path="{{ $destination }}">
                        <img src="/images/marketplace/{{ $photo }}" alt="" width="600" height="600" @if($loop->first) fetchpriority="high" @endif>
                        @if($description)
                            <span class="home-choice-icon">@include('marketplace.partials.header-icon', ['icon' => $destination])</span>
                        @endif
                        <span class="home-choice-copy"><strong>{{ $label }}</strong>@if($description)<small>{{ $description }}</small>@endif</span>
                    </a>
                @endforeach
            </nav>
        @else
            <div class="home-choice-heading home-results">
                <h1>Results for “{{ $term }}”</h1>
                <a href="{{ route('marketplace.public.home') }}">Clear search</a>
            </div>
        @endif
        @include('marketplace.partials.home-shelves')
    </div>
    @endif
</div>
@endsection
