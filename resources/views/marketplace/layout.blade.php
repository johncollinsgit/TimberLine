@php
    $publicMarket = app(\App\Services\Marketplace\MarketplaceAccess::class)->publicHost(request()->getHost());
    $memberHome = $publicMarket && !($visitor ?? false) ? ($memberHome ?? \App\Services\Marketplace\MemberHome::current()) : null;
    $showOpening = $publicMarket && !session('marketplace_identity') && !auth()->check()
        && !View::hasSection('body-mode')
        && request()->routeIs('marketplace.public.home', 'marketplace.public.markets', 'marketplace.public.makers', 'marketplace.public.shop', 'marketplace.public.shop.category', 'marketplace.public.stories', 'marketplace.public.our-story')
        && app(\App\Services\Marketplace\OpeningAnnouncement::class)->visible();
    $marketRoot = $publicMarket ? '' : rtrim(route('marketplace.public.home'), '/');
    $homeHref = $memberHome?->homeLink ?? $marketRoot.'/';
    $workspaceLink = $memberHome?->shops->isNotEmpty()
        ? app(\App\Services\Marketplace\MakerWorkspaces::class)->home($memberHome->shops, $memberHome->shop)
        : null;
    $guestAccount = request()->routeIs('marketplace.public.account', 'marketplace.public.join*', 'marketplace.public.facebook.email', 'marketplace.public.password.setup') && !isset($identity);
@endphp
<!doctype html>
<html lang="en" class="market-public-site"@if($basketPreview ?? false) data-basket-preview @if($marketBrand::tent()) data-market-tent @endif @endif>
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if($publicMarket && ($sample = rescue(fn () => \App\Services\Marketplace\NightWatchPages::endpoint(request()))))
        <script src="/images/marketplace/night/engagement.js?v=1" defer data-engagement="{{ $sample }}"></script>
    @endif
    @if($publicMarket && View::hasSection('public-share'))
        @yield('public-share')
    @else
        <meta name="description" content="{{ ($basketPreview ?? false) ? 'Find markets. Discover makers. Shop small.' : 'Meet independent makers, watch them work and shop at markets across Upstate South Carolina, western North Carolina and north Georgia.' }}">
    @endif
    @if($basketPreview ?? false)
        <title>@yield('title', 'Shop small') — {{ $marketBrand::name() }}</title>
    @else
        <title>@yield('title', 'The maker market') — Markets & Makers</title>
    @endif
    @unless($basketPreview ?? false)
        <link rel="icon" type="image/png" href="/images/marketplace/markets-makers-mark.png?v=tent">
    @endunless
    @if($publicMarket && (! ($basketPreview ?? false) || \App\Services\Marketplace\MarketplaceBrand::live()))
        @include('marketplace.partials.app-head')
        @if(request()->routeIs('marketplace.public.home', 'marketplace.public.join*', 'marketplace.public.sell'))
            @include('marketplace.partials.share-preview', ['audience' => request()->routeIs('marketplace.public.sell') ? 'maker' : ($role ?? null), 'share' => request()->routeIs('marketplace.public.home') ? ['url' => route('marketplace.public.home')] : []])
        @endif
    @endif
    @if($publicMarket && session('marketplace_identity'))
        @include('marketplace.partials.welcome-scope')
    @endif
    @vite(['resources/css/marketplace.css', 'resources/js/marketplace-mobile-menu.js'])
    @stack('head')
    @if($basketPreview ?? false)
        @include('marketplace.partials.basket-head')
    @endif
    @if($memberHome || ($noticeCounts ?? null))
        <link rel="stylesheet" href="/images/marketplace/account-center.css">
        <script src="/images/marketplace/account-center.js" defer></script>
    @endif
    @if($showOpening || request()->routeIs('marketplace.public.opening'))
        <link rel="stylesheet" href="/images/marketplace/opening.css?v=2">
        <script src="/images/marketplace/opening.js?v=2" defer></script>
    @endif
</head>
<body class="@yield('page-class'){{ View::hasSection('film-home') ? ' mm-film-home' : '' }} @yield('body-mode'){{ $guestAccount ? 'market-guest-account' : '' }} {{ request()->routeIs('marketplace.operator.*', 'marketplace.workspace.*', 'marketplace.public.maker.*') ? 'workspace-screen' : '' }}">
<a class="skip-link" href="#main">Skip to content</a>
@if(config('marketplace.demo') && app()->environment('local'))<div class="demo-notice">Local preview · Example makers, products, and markets · Checkout is off</div>@endif
@sectionMissing('body-mode')
@php
    $homeSearch = View::hasSection('home-search');
    $homeActive = (!$memberHome && request()->routeIs('marketplace.public.home'))
        || ($memberHome?->role === 'market' && request()->routeIs('marketplace.public.organizer.dashboard'));
    $noticeCounts = ($visitor ?? false) ? null : app(\App\Services\Marketplace\MarketplaceNotifications::class)->badges(request());
    $showJoin = !$memberHome;
    $bagCount = ($visitor ?? false) ? 0 : array_sum(array_column(session('marketplace_cart', []), 'quantity'))
        + collect(session('marketplace_shop_bag', []))->sum(fn ($group) => array_sum($group['items']));
    $primaryPages = [
        ['Home', $homeHref, 'home', []],
        ['Markets', '/markets', 'markets', ['marketplace.public.markets.*']],
        ['Shop', '/shop', 'shop', ['marketplace.public.shop.*', 'marketplace.public.product', 'marketplace.public.cart', 'marketplace.public.checkout.*']],
        ['Watch', '/watch', 'watch', ['marketplace.public.watch.show', 'marketplace.public.watch.live']],
        [($basketPreview ?? false) ? 'Community' : 'Stories', '/stories', 'stories', ['marketplace.public.market-feed', 'marketplace.public.community.*', 'marketplace.public.social.*']],
    ];
    $socialHome = ($basketPreview ?? false) && View::getSection('page-class') === 'home-entry-page';
    if ($socialHome) {
        $primaryPages = [
            ['Markets', '/markets', 'markets', []],
            ['Makers', '/makers', 'makers', []],
            ['Shop', '/shop', 'shop', []],
            ['Community', '/stories', 'stories', []],
            ['Watch', '/watch', 'watch', []],
        ];
    }
@endphp
<div class="market-masthead{{ request()->routeIs('marketplace.public.sell') ? ' market-masthead-sell' : '' }}">
<header class="site-header">
    @include('marketplace.partials.mobile-navigation')
    @yield('community-search')
    <a class="wordmark" href="{{ $homeHref }}" aria-label="{{ $marketBrand::spoken().' home' }}" data-member-home>
        @if($basketPreview ?? false)
            @include('marketplace.partials.basket-wordmark', ['compactLogo' => $socialHome, 'onDark' => View::hasSection('film-home')])
        @else
        <picture>
            <source type="image/webp" media="(prefers-reduced-motion: no-preference)" srcset="/images/marketplace/tent-opening.webp">
            <img class="market-wordmark" src="/images/marketplace/markets-makers-wordmark.png?v=tent" width="800" height="270" alt="Markets &amp; Makers">
        </picture>
        @endif
    </a>
    @if($homeSearch)
        <div class="home-desktop-search">@yield('home-search')</div>
    @else
    <nav class="market-tabs" aria-label="Main navigation">
        @foreach($primaryPages as [$label, $path, $route, $children])
            <a href="{{ $route === 'home' ? $path : $marketRoot.$path }}" @if($route === 'shop') class="market-shop-tab" @endif
                @if($route === 'home') data-member-home @elseif($route === 'stories') data-home-community @endif
                @if($route === 'home' ? $homeActive : request()->routeIs('marketplace.public.'.$route)) aria-current="page" @elseif($children && request()->routeIs(...$children)) aria-current="location" @endif>
                @unless($socialHome)@include('marketplace.partials.header-icon', ['icon' => $route])@endunless
                {{ $label }}
            </a>
        @endforeach
    </nav>
    @endif
    <div class="header-actions">
        @if($workspaceLink)
            <a href="{{ $workspaceLink }}" class="mm-workspace-jump" aria-label="Maker workspace" title="Maker workspace">
                @include('marketplace.partials.maker-glyph', ['glyph' => 'markets'])
                <span>Maker workspace</span>
            </a>
        @endif
        @if($homeSearch)
            <a href="{{ $marketRoot }}/account/favorites?view=saved" class="home-bookmark" aria-label="Saved finds" title="Saved finds">
                <svg aria-hidden="true" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-linejoin="round" stroke-width="1.7"><path d="M5 3h14v18l-7-4-7 4z"/></svg>
            </a>
        @endif
        @if($showJoin)
            <a class="join-market" href="{{ $marketRoot }}/join" @if(request()->routeIs('marketplace.public.join*')) aria-current="page" @endif>Join</a>
        @endif
        @unless($visitor ?? false)
            @include('marketplace.partials.notification-bell')
        @endunless
        @yield('community-inbox')
        <a @class(['guest-person' => $showJoin]) href="{{ $showJoin && request()->routeIs('marketplace.public.join*') ? route('marketplace.public.account', array_filter(['role' => $role ?? null, ...request()->only(['claim_market','market','maker','follow'])])) : $marketRoot.'/account' }}" aria-label="{{ $showJoin ? 'Sign in' : 'Your account' }}" title="{{ $showJoin ? 'Sign in' : 'Your account' }}" @if(request()->routeIs('marketplace.public.account')) aria-current="page" @endif>
            @include('marketplace.partials.icon', ['name' => 'user'])
        </a>
        <a href="{{ $marketRoot }}/cart" class="bag-link" aria-label="Shopping bag" title="Shopping bag" @if(request()->routeIs('marketplace.public.cart')) aria-current="page" @endif>
            @include('marketplace.partials.icon', ['name' => 'bag'])
            @if($bagCount)<span class="bag-count">{{ $bagCount }}</span>@endif
        </a>
        @include('marketplace.partials.mobile-navigation', ['desktopMenu' => true])
    </div>
</header>
@if($memberHome?->needsChoice && request()->routeIs('marketplace.public.home') && !request()->query())
    <span data-first-home hidden></span>
@endif
@yield('masthead')
</div>
@endif
@if($showOpening && !request()->routeIs('marketplace.public.markets'))
    @include('marketplace.partials.opening-bar')
@endif
<main id="main" @hasSection('masthead-title') aria-labelledby="@yield('masthead-title')" @endif>
    @unless($visitor ?? false)
    @if(session('status'))<div class="notice" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="notice error" role="alert"><strong>Please check these details.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @endunless
    @yield('content')
</main>
@if($showOpening && request()->routeIs('marketplace.public.markets'))
    @include('marketplace.partials.opening-bar')
@endif
@unless($guestAccount)
    @sectionMissing('hide-footer')
        @include('marketplace.partials.footer')
    @endif
@endunless
@stack('scripts')
@if(app(\App\Services\Marketplace\SignupAttribution::class)->shouldAsk(request()))
    @include('marketplace.partials.signup-source')
@endif
</body></html>
