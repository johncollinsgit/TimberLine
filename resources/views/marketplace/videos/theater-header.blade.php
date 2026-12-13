<header class="cinema-bar">
    <div class="cinema-brand">
        @if($backToWatch ?? false)
            <a class="cinema-round" href="{{ route('marketplace.public.watch') }}" aria-label="Back to Watch">@include('marketplace.videos.theater-icon', ['icon' => 'back'])</a>
        @endif
        <a href="{{ route('marketplace.public.home') }}" aria-label="Markets and Makers home">
            <picture>
                <source type="image/webp" media="(prefers-reduced-motion: no-preference)" srcset="/images/marketplace/tent-opening.webp">
                <img src="/images/marketplace/markets-makers-wordmark.png?v=tent" width="800" height="270" alt="Markets &amp; Makers">
            </picture>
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
            <summary>@include('marketplace.videos.theater-icon', ['icon' => 'library']) Library</summary>
            <div class="cinema-drawer">
                @include('marketplace.videos.library')
                <nav aria-label="Browse videos" class="cinema-browse">
                    <a href="{{ route('marketplace.public.watch') }}" @if(request()->routeIs('marketplace.public.watch') && !request()->query()) aria-current="page" @endif>Watch</a>
                    <a href="{{ route('marketplace.public.watch', ['format'=>'long']) }}">Long videos</a>
                    <a href="{{ route('marketplace.public.watch', ['format'=>'short']) }}">Shorts</a>
                    <a href="{{ route('marketplace.public.watch.clips') }}">Watch clips</a>
                    <a href="{{ route('marketplace.public.watch.live') }}">Watch live</a>
                    @foreach(\App\Models\Marketplace\MakerVideo::THEMES as $key => $label)
                        <a href="{{ route('marketplace.public.watch', ['theme'=>$key]) }}">{{ $label }}</a>
                    @endforeach
                </nav>
            </div>
        </details>
        <a class="cinema-round" href="{{ route('marketplace.public.account') }}" aria-label="Your account">@include('marketplace.videos.theater-icon', ['icon' => 'account'])</a>
    </nav>
</header>
