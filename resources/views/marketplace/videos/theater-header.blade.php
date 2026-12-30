@php
    $memberHome = \App\Services\Marketplace\MemberHome::current();
    $studio = $memberHome?->shop?->status === 'approved' && !request()->attributes->has('studio_maker') ? $memberHome->shop : null;
    $studioLabel = $studio && \App\Models\Marketplace\MakerVideo::invited($studio->id) ? 'Upload' : 'Studio';
    $homeHref = $memberHome?->homeLink ?? route('marketplace.public.home');
@endphp
<header class="cinema-bar">
    @include('marketplace.partials.mobile-navigation', ['marketRoot' => rtrim(route('marketplace.public.home'), '/'), 'theater' => true])
    <div class="cinema-brand">
        @if($backToWatch ?? false)
            <a class="cinema-round" href="{{ $noticeBack ?? route('marketplace.public.watch') }}" aria-label="{{ !empty($noticeBack) ? 'Back to notifications' : 'Back to Watch' }}" @if($basketPreview ?? false) data-watch-back @endif>@include('marketplace.videos.theater-icon', ['icon' => 'back'])</a>
        @endif
        <a href="{{ $homeHref }}" aria-label="{{ $marketBrand::spoken().' home' }}" data-member-home>
            @if($basketPreview ?? false)
                @include('marketplace.partials.basket-wordmark', ['onDark' => true, 'inClips' => false, 'wideWatchLogo' => true])
            @else
            <picture>
                <source type="image/webp" media="(prefers-reduced-motion: no-preference)" srcset="/images/marketplace/tent-opening.webp">
                <img src="/images/marketplace/markets-makers-wordmark.png?v=tent" width="800" height="270" alt="Markets &amp; Makers">
            </picture>
            @endif
        </a>
        @if($backToWatch ?? false)
            <a href="{{ route('marketplace.public.watch') }}" class="cinema-label">Watch</a>
        @endif
    </div>
    @if($basketPreview ?? false)
        <nav class="cinema-primary" aria-label="Main navigation">
            @foreach(['home' => 'Home', 'markets' => 'Markets', 'shop' => 'Shop', 'watch' => 'Watch', 'stories' => 'Community'] as $page => $title)
                <a href="{{ $page === 'home' ? $homeHref : route('marketplace.public.'.$page) }}"
                    @if($page === 'home') data-member-home @elseif($page === 'watch') aria-current="page" @endif>
                    @include('marketplace.partials.header-icon', ['icon' => $page])
                    {{ $title }}
                </a>
            @endforeach
        </nav>
    @endif
    @unless($backToWatch ?? false)
        <nav class="cinema-destinations" aria-label="Video channels">
            @foreach(['watch' => ['watch', 'Watch'], 'watch.clips' => ['shorts', 'Clips'], 'watch.live' => ['broadcast', 'Live']] as $destination => [$symbol, $label])
                <a title="{{ $label }}" href="{{ route('marketplace.public.'.$destination) }}" @if(request()->routeIs('marketplace.public.'.$destination)) aria-current="page" @endif>
                    @include('marketplace.videos.theater-icon', ['icon' => $symbol]) {{ $label }}
                </a>
            @endforeach
            @if($studio)
                <a class="mm-watch-studio" title="Video studio" href="{{ route('marketplace.public.maker.videos', $studio->id) }}">
                    @include('marketplace.partials.maker-glyph', ['glyph' => 'plus'])
                    {{ $studioLabel }}
                </a>
            @endif
        </nav>
    @endunless
    <form action="{{ route('marketplace.public.watch') }}" role="search" class="cinema-search">
        <input type="search" name="q" aria-label="Search videos and makers" placeholder="Search videos and makers" maxlength="120" value="{{ $filters['q'] ?? '' }}">
        <button aria-label="Submit search">@include('marketplace.videos.theater-icon', ['icon' => 'search'])</button>
    </form>
    <nav aria-label="Watch">
        @if(($basketPreview ?? false) && !($backToWatch ?? false) && $studio)
            <a class="cinema-round cinema-upload" aria-label="{{ $studioLabel }}" title="{{ $studioLabel }}" href="{{ route('marketplace.public.maker.videos', $studio->id) }}">
                @include('marketplace.partials.maker-glyph', ['glyph' => 'plus'])
            </a>
        @endif
        <details class="cinema-find" name="watch-menu">
            <summary class="cinema-round" aria-label="Search">@include('marketplace.videos.theater-icon', ['icon' => 'search'])</summary>
            <form action="{{ route('marketplace.public.watch') }}" class="cinema-drawer" role="search">
                <input type="search" name="q" aria-label="Search videos and makers" placeholder="Search videos and makers" maxlength="120" value="{{ $filters['q'] ?? '' }}">
                <button aria-label="Submit search">@include('marketplace.videos.theater-icon', ['icon' => 'search'])</button>
            </form>
        </details>
        <details class="cinema-library" name="watch-menu">
            <summary aria-label="Library">@include('marketplace.videos.theater-icon', ['icon' => 'library']) <span>Library</span><strong data-library-count aria-hidden="true" hidden></strong></summary>
            <div class="cinema-drawer">
                @if(($basketPreview ?? false) && !($backToWatch ?? false))
                    <nav aria-label="Video channels" class="cinema-browse cinema-library-channels">
                        <a href="{{ route('marketplace.public.watch.clips') }}">Clips</a>
                        <a href="{{ route('marketplace.public.watch.live') }}">Watch live</a>
                    </nav>
                @endif
                @include('marketplace.videos.library')
                <nav aria-label="Browse videos" class="cinema-browse">
                    @if($memberHome?->shops->isNotEmpty())
                        <a href="{{ app(\App\Services\Marketplace\MakerWorkspaces::class)->home($memberHome->shops, $memberHome->shop) }}">Maker workspace</a>
                    @endif
                    @if($memberHome?->canSwitch())
                        <a href="{{ route('marketplace.public.account') }}#settings">Settings</a>
                    @endif
                    @if($backToWatch ?? false)<a href="{{ route('marketplace.public.watch') }}">Watch</a>@endif
                    <a href="{{ route('marketplace.public.watch', ['format'=>'long']) }}">Long videos</a>
                    @if($backToWatch ?? false)
                        <a href="{{ route('marketplace.public.watch.clips') }}">Clips</a>
                        <a href="{{ route('marketplace.public.watch.live') }}">Watch live</a>
                    @else
                        <a href="{{ route('marketplace.public.stories') }}">Community</a>
                    @endif
                </nav>
            </div>
        </details>
        <a class="cinema-round" href="{{ route('marketplace.public.account') }}" aria-label="Your account">@include('marketplace.videos.theater-icon', ['icon' => 'account'])</a>
    </nav>
</header>
