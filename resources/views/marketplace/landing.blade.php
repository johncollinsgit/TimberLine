@extends('marketplace.layout')
@section('title', 'Find us between Saturdays')
@section('page-class', 'home-entry-page')
@section('hide-footer', true)
@push('head')
    <script>
        // Bookmarked posts predate the separate Stories page. Keep their destination.
        if (/^#(?:feed|post-|community-)/.test(location.hash)) {
            location.replace(@json(route('marketplace.public.stories', [], false)) + location.search + location.hash);
        }
    </script>
@endpush
@section('content')
<div class="home-choices" data-home-choices>
    <header class="home-introduction home-watercolor">
        <div><img class="home-tagline" src="/images/marketplace/between-saturdays.svg" width="1349" height="78" alt="Find us between Saturdays"><h1>Your local market,<br><em>all week long.</em></h1><p>Shop handmade goods from small businesses,<br>watch the makers, and meet them at local markets.</p></div>
    </header>
    <div class="home-choice-heading">
        <h2>What brings you by?</h2>
        @if($identity)
            <nav class="home-personal" aria-label="Your shortcuts">
                <a href="{{ route('marketplace.public.account.orders') }}">My Orders</a>
                <a href="{{ route('marketplace.public.account.favorites') }}">Saved Finds</a>
            </nav>
        @else
            <span class="home-region">Upstate SC &middot; Western NC &middot; North GA</span>
        @endif
    </div>
    <nav class="home-choice-grid" aria-label="Explore Markets and Makers">
        @foreach([
            ['Shop Online', 'Good things, delivered', 'shop', 'shop', 'categories/ceramics.jpg'],
            ['Shop Local', 'Find your next market', 'markets', 'markets', 'welcome/market.webp'],
            ['Real Local Stories', 'Only good news', 'stories', 'stories', 'modern-forestry/founders.webp'],
            ['Watch Videos', 'Stories worth staying for', 'watch', 'watch', 'modern-forestry-podcast/6pvPXzNBQBY.webp'],
            ['Become a Maker', 'Open your shop', 'sell', 'shop', 'modern-forestry/pouring-candles.webp'],
            ['Add Your Market', 'Events, booths & vendors', 'organizer.setup', 'markets', 'studio.jpg'],
        ] as [$label, $description, $destination, $icon, $photo])
            <a class="home-choice{{ $loop->index >= 4 ? ' home-choice-business' : '' }}" href="{{ route('marketplace.public.'.$destination) }}" data-home-path="{{ $destination }}">
                <img src="/images/marketplace/{{ $photo }}" alt="" width="600" height="600" @if($loop->first) fetchpriority="high" @endif>
                <span class="home-choice-icon">@include('marketplace.partials.header-icon', ['icon' => $icon])</span>
                <span class="home-choice-copy"><strong>{{ $label }}</strong><small>{{ $description }}</small></span>
            </a>
        @endforeach
    </nav>
</div>
@endsection
