<header class="cinema-bar">
    @include('marketplace.partials.mobile-navigation', ['marketRoot' => rtrim(route('marketplace.public.home'), '/'), 'theater' => true])
    <div class="cinema-brand">
        @if($backToWatch ?? false)
            <a class="cinema-round" href="{{ $noticeBack ?? route('marketplace.public.watch') }}" aria-label="{{ !empty($noticeBack) ? 'Back to notifications' : 'Back to Watch' }}" @if($basketPreview ?? false) data-watch-back @endif>@include('marketplace.videos.theater-icon', ['icon' => 'back'])</a>
        @endif
        <a href="{{ route('marketplace.public.home') }}" aria-label="{{ ($basketPreview ?? false) ? 'Maker and Basket home' : 'Markets and Makers home' }}">
            @if($basketPreview ?? false)
                @include('marketplace.partials.basket-wordmark', ['onDark' => true, 'inClips' => false])
            @else
            <picture>
                <source type="image/webp" media="(prefers-reduced-motion: no-preference)" srcset="/images/marketplace/tent-opening.webp">
                <img src="/images/marketplace/markets-makers-wordmark.png?v=tent" width="800" height="270" alt="Markets &amp; Makers">
            </picture>
            @endif
        </a>
        <a href="{{ route('marketplace.public.watch') }}" class="cinema-label">Watch</a>
    </div>
    <form action="{{ route('marketplace.public.watch') }}" role="search" class="cinema-search">
        <input type="search" name="q" aria-label="Search videos and makers" placeholder="Search videos and makers" maxlength="120" value="{{ $filters['q'] ?? '' }}">
        <button aria-label="Submit search">@include('marketplace.videos.theater-icon', ['icon' => 'search'])</button>
    </form>
    <nav aria-label="Watch">
        <details class="cinema-find" name="watch-menu">
            <summary class="cinema-round" aria-label="Search">@include('marketplace.videos.theater-icon', ['icon' => 'search'])</summary>
            <form action="{{ route('marketplace.public.watch') }}" class="cinema-drawer" role="search">
                <input type="search" name="q" aria-label="Search videos and makers" placeholder="Search videos and makers" maxlength="120" value="{{ $filters['q'] ?? '' }}">
                <button aria-label="Submit search">@include('marketplace.videos.theater-icon', ['icon' => 'search'])</button>
            </form>
        </details>
        <details class="cinema-library" name="watch-menu">
            <summary>@include('marketplace.videos.theater-icon', ['icon' => 'library']) <span>Library</span></summary>
            <div class="cinema-drawer">
                @include('marketplace.videos.library')
                <nav aria-label="Browse videos" class="cinema-browse">
                    <a href="{{ route('marketplace.public.watch') }}" @if(request()->routeIs('marketplace.public.watch') && !request()->query()) aria-current="page" @endif>Watch</a>
                    <a href="{{ route('marketplace.public.watch', ['format'=>'long']) }}">Long videos</a>
                    <a href="{{ route('marketplace.public.watch.clips') }}">Shorts</a>
                    <a href="{{ route('marketplace.public.watch.live') }}">Watch live</a>
                </nav>
            </div>
        </details>
        <a class="cinema-round" href="{{ route('marketplace.public.account') }}" aria-label="Your account">@include('marketplace.videos.theater-icon', ['icon' => 'account'])</a>
    </nav>
</header>
