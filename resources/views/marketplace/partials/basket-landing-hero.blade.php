@php
    $films = [
        ['travelers-rest', 'Travelers Rest, SC'],
        ['greenville', 'Greenville, SC'],
        ['anderson', 'Anderson, SC'],
        ['saluda', 'Saluda, NC'],
        ['banner-elk', 'Banner Elk, NC'],
    ];
@endphp
<section class="mb-feature" aria-label="Local markets" aria-roledescription="carousel" data-basket-feature>
    @include('marketplace.partials.basket-landing-search')
    @foreach($films as [$film, $place])
        <video class="mb-film" aria-hidden="true" muted playsinline loop preload="none"
            poster="/images/marketplace/films/{{ $film }}.webp" data-film="/images/marketplace/films/{{ $film }}"></video>
        <div class="mb-slide" role="group" aria-roledescription="slide" aria-label="{{ $loop->iteration }} of {{ $loop->count }}, {{ $place }}"
             data-slide="{{ $film }}" @if(!$loop->first) hidden @endif>
            <span class="mb-film-place">
                @include('marketplace.partials.market-pin')
                {{ $place }}
            </span>
        </div>
    @endforeach
    <div class="mb-feature-copy">
        <h1>Find us between<br><em>Saturdays.</em></h1>
        <div class="mb-feature-actions">
            <a href="{{ route('marketplace.public.shop') }}" data-home-path="shop">Shop handmade</a>
            <a href="{{ route('marketplace.public.markets') }}" data-home-path="markets">Find a market</a>
            <a href="{{ route('marketplace.public.join.path', 'maker') }}" class="mb-start-shop">Start a shop</a>
        </div>
    </div>
    <div class="mb-film-controls" role="group" aria-label="Market films" hidden>
        <button type="button" class="mb-film-play" aria-label="Pause slideshow">
            <svg class="mb-film-ring" aria-hidden="true" viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.6">
                <circle cx="16" cy="16" r="14" opacity=".38"/>
                <circle class="mb-film-progress" cx="16" cy="16" r="14" stroke-linecap="round" pathLength="100" stroke-dasharray="100" stroke-dashoffset="100"/>
            </svg>
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="currentColor">
                <path class="mb-pause" d="M5 4h5v16H5zm9 0h5v16h-5z"/>
                <path class="mb-play" d="M6 3v18l15-9z"/>
            </svg>
            <span aria-hidden="true" hidden>Play video</span>
        </button>
        @foreach($films as [$film, $place])
            <button type="button" class="mb-film-dot" aria-label="Show {{ $place }}" aria-current="{{ $loop->first ? 'true' : 'false' }}"></button>
        @endforeach
    </div>
    <span class="sr-only" role="status"></span>
</section>
