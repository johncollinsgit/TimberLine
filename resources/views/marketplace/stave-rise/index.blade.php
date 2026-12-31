@extends('marketplace.layout')
@section('title', 'Stave & Rise')
@section('page-class', 'stave-rise-page')

@php
    $art = '/images/marketplace/stave-rise';
    // Each model has its own room artwork. Only show pieces with a matching preview.
    $lifts = [
        'lift-barrel' => 'cocktail',
        'wine-display-lift-barrel' => 'wine',
        'lift-arcade-barrel' => 'arcade',
        'dartboard-lift-barrel' => 'darts',
    ];
    $companions = ['barrel-cocktail-arcade-table' => 'table', 'convertible-lift-barrel-bar' => 'convertible'];
    $pieces = [];
    foreach (array_intersect_key($lifts + $companions, $products) as $slug => $model) {
        $product = $products[$slug];
        $wood = isset($lifts[$slug]) ? ['natural', 'walnut', 'burnt'] : ['standard'];
        $finishes = array_intersect_key($product['finishes'], array_flip($wood));
        $offers = $preview ? [] : array_filter(
            array_intersect_key($product['variants'] ?? [], $finishes),
            static fn ($variant) => is_int($variant['id'] ?? null) && $variant['id'] > 0
                && is_int($variant['price_cents'] ?? null) && $variant['price_cents'] > 0
        );
        $pieces[$slug] = compact('model', 'finishes', 'offers') + $product;
    }
    $featured = array_intersect_key($pieces, $lifts);
    $more = array_intersect_key($pieces, $companions);
    $hasBar = isset($featured['lift-barrel']);
@endphp

@push('head')
    @if($preview)<meta name="robots" content="noindex,nofollow">@endif
    <link rel="stylesheet" href="{{ $art }}/showroom.css">
    <script src="{{ $art }}/showroom.js?v=piece" defer></script>
@endpush

@unless($preview)
    @section('public-share')
        @include('marketplace.partials.share-preview', ['share' => [
            'title' => 'Stave & Rise',
            'description' => 'Explore barrel furniture by Carolina Barrel Company in the Stave & Rise showroom.',
            'images' => $hasBar ? [$art.'/lounge.webp'] : [],
            'imageAlt' => 'Cocktail Bar with the shelves raised in a sunlit lounge illustration',
            'url' => url()->current(),
        ]])
    @endsection
@endunless

@section('content')
<div class="sr-shop" data-showroom="{{ $art }}">
    <header class="sr-hero">
        <picture>
            <source media="(max-width: 720px)" srcset="{{ $art }}/lounge-small.webp">
            <img src="{{ $art }}/lounge.webp" alt="Room illustration of the raised Cocktail Bar beside a sunlit table" width="1536" height="1024" fetchpriority="high">
        </picture>
        <div class="sr-wrap">
            <div class="sr-intro">
                <div class="sr-signature">
                    <svg aria-hidden="true" viewBox="0 0 48 46" width="48" height="46" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M24 1v5M13 3.5l2.5 4.4M35 3.5l-2.5 4.4M5.5 10l4.3 2.4M42.5 10l-4.3 2.4M15 16a9.3 9.3 0 0 1 18 0M2 18h44"/>
                        <path d="M10 18q-4.6 11 0 23 14 5.5 28 0 4.6-12 0-23M8.5 23q15.5 4 31 0M8.5 36q15.5 4.8 31 0M17 26l-.2 9.5M24 27v9M31 26l.2 9.5"/>
                    </svg>
                    The barrel collection
                </div>
                <h1>Stave <span>&amp;</span> Rise</h1>
                @if($hasBar && isset($featured['dartboard-lift-barrel']))
                    <p>A round of drinks or a round of darts? Discover what’s inside a barrel from Carolina Barrel Company.</p>
                @else
                    <p>Explore barrel furniture by Carolina Barrel Company and see how each piece fits your room.</p>
                @endif
                <a class="sr-explore" href="#collection">Explore the collection @include('marketplace.stave-rise.icon', ['icon' => 'down'])</a>
            </div>
        </div>
        @if($hasBar)
            <a href="#lift-barrel" class="sr-try" data-open-piece>
                <span class="sr-point" aria-hidden="true"></span>
                <span>Try the lift @include('marketplace.stave-rise.icon', ['icon' => 'lift'])</span>
            </a>
        @endif
    </header>

    <div id="collection" class="sr-wrap sr-collection">
        @if($featured)
            <section aria-labelledby="sr-featured">
                <div class="sr-heading">
                    <h2 id="sr-featured">{{ count($featured) === 4 ? 'Four ways to gather' : 'The lift barrels' }}</h2>
                    <p>Choose a barrel to try the lift and compare finishes.</p>
                </div>
                <div class="sr-grid">
                    @foreach($featured as $slug => $piece)
                        @include('marketplace.stave-rise.card')
                    @endforeach
                </div>
            </section>
        @endif
        @if($more)
            <section class="sr-more" aria-labelledby="sr-more">
                <div class="sr-heading">
                    <h2 id="sr-more">{{ $featured ? 'More from the collection' : 'Barrel furniture' }}</h2>
                </div>
                <div class="sr-grid">
                    @foreach($more as $slug => $piece)
                        @include('marketplace.stave-rise.card')
                    @endforeach
                </div>
            </section>
        @endif
        @if(!$pieces)
            <p>There are no pieces available to order right now.</p>
        @else
            <p class="sr-note">
                Room scenes and finishes are illustrations. Wood grain varies by barrel.
                @if(!array_filter(array_column($pieces, 'offers'))) These pieces are currently available to view only. @endif
            </p>
        @endif

        {{-- Anchored details and approved forms also work without the interactive viewer. --}}
        <div class="sr-catalog">
            @foreach($pieces as $slug => $piece)
                @include('marketplace.stave-rise.details')
            @endforeach
        </div>
    </div>
    @if($pieces)
        @include('marketplace.stave-rise.showroom')
    @endif
</div>
@endsection
