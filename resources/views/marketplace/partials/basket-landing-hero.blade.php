@php
    $films = [
        ['discover', 'travelers-rest', 'Travelers Rest, SC', 'Local shops', 'Shop local.', 'All week.', 'Order from Markets & Makers. Pick up locally or choose shipping when available.', 'shop', 'Shop handmade'],
        ['saturdays', 'greenville', 'Greenville, SC', 'Your feed', 'Find us between', 'Saturdays.', 'Follow makers to see their latest work and ask questions.', 'makers', 'Meet the makers'],
        ['markets', 'anderson', 'Anderson, SC', 'Market calendar', 'Plan your next', 'market day.', 'See who’s selling nearby, save the date and get a reminder.', 'markets', 'Find a market'],
        ['clips', 'saluda', 'Saluda, NC', 'Clips', 'Take a walk', 'through town.', 'Watch a market day unfold in short videos from the people there.', 'watch.clips', 'Watch Clips'],
        ['community', 'banner-elk', 'Banner Elk, NC', 'Community', 'Social media,', 'made neighborly.', 'Start a Circle, share photos and vote in polls.', 'stories', 'Explore Community'],
    ];
@endphp
<section class="mb-feature" aria-label="Shop and discover" aria-roledescription="carousel" data-basket-feature>
    @include('marketplace.partials.basket-landing-search')
    @foreach($films as [$id, $film, $place, $topic, $title, $accent, $caption, $route, $action])
        <video class="mb-film mb-film-{{ $film }}" aria-hidden="true" muted playsinline loop preload="none"
            poster="/images/marketplace/films/{{ $film }}.webp" data-film="/images/marketplace/films/{{ $film }}"></video>
        <div class="mb-slide" role="group" aria-roledescription="slide" aria-label="{{ $loop->iteration }} of {{ $loop->count }}, {{ $place }}"
             data-slide="{{ $id }}" @if(!$loop->first) hidden @endif>
            <span class="mb-film-place">
                @include('marketplace.partials.maker-glyph', ['glyph' => 'pin'])
                {{ $place }}
            </span>
            <div class="mb-feature-copy">
                <h1>{{ $title }}<br><em>{{ $accent }}</em></h1>
                <p>{{ $caption }}</p>
                <div class="mb-feature-actions">
                    <a href="{{ route('marketplace.public.'.$route) }}">{{ $action }}</a>
                </div>
            </div>
        </div>
    @endforeach
    <div class="mb-film-controls" hidden>
        <button type="button" class="mb-film-play" aria-label="Pause slideshow">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="currentColor">
                <path class="mb-pause" d="M5 4h5v16H5zm9 0h5v16h-5z"/>
                <path class="mb-play" d="M6 3v18l15-9z"/>
            </svg>
            <span aria-hidden="true" hidden>Play video</span>
        </button>
        <button type="button" class="mb-prev-slide" aria-label="Previous slide">
            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="m15 5-7 7 7 7"/></svg>
        </button>
        @foreach($films as [$id, $film, $place, $topic])
            <button type="button" class="mb-film-dot" aria-label="Show {{ $topic }} in {{ $place }}" aria-current="{{ $loop->first ? 'true' : 'false' }}"></button>
        @endforeach
        <button type="button" class="mb-next-slide" aria-label="Next slide">
            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="m9 5 7 7-7 7"/></svg>
        </button>
    </div>
    <span class="sr-only" role="status"></span>
</section>
