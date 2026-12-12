<!doctype html>
<html lang="en" class="market-public-site">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="Meet independent makers, follow their work, shop handmade goods and find craft shows in Upstate South Carolina.">
    <title>@yield('title', 'The maker market') — Markets & Makers</title>
    <link rel="icon" type="image/png" href="/images/marketplace/markets-makers-mark.png?v=tent">
    <link rel="apple-touch-icon" href="/images/marketplace/markets-makers-mark.png?v=tent">
    @vite(['resources/css/marketplace.css', 'resources/js/marketplace-mobile-menu.js'])
    @stack('head')
</head>
@php($marketRoot = app(\App\Services\Marketplace\MarketplaceAccess::class)->publicHost(request()->getHost()) ? '' : rtrim(route('marketplace.public.home'),'/'))
@php($guestAccount = request()->routeIs('marketplace.public.account', 'marketplace.public.join') && !isset($identity))
<body class="{{ $guestAccount ? 'market-guest-account' : '' }} {{ request()->routeIs('marketplace.operator.*', 'marketplace.workspace.*', 'marketplace.public.maker.*') ? 'workspace-screen' : '' }}">
<a class="skip-link" href="#main">Skip to content</a>
@if(config('marketplace.demo') && app()->environment('local'))<div class="demo-notice">Local preview · Example makers, products, and markets · Checkout is off</div>@endif
<div class="market-masthead{{ request()->routeIs('marketplace.public.sell') ? ' market-masthead-sell' : '' }}">
<header class="site-header">
    <a class="wordmark" href="{{ $marketRoot }}/" aria-label="Markets and Makers home">
        <picture>
            <source type="image/webp" media="(prefers-reduced-motion: no-preference)" srcset="/images/marketplace/tent-opening.webp">
            <img class="market-wordmark" src="/images/marketplace/markets-makers-wordmark.png?v=tent" width="800" height="270" alt="Markets &amp; Makers">
        </picture>
    </a>
    <nav aria-label="Main navigation">
        <a href="{{ $marketRoot }}/market-feed" @if(request()->routeIs('marketplace.public.market-feed')) aria-current="page" @endif>Market Feed</a>
        <a href="{{ $marketRoot }}/" @if(request()->routeIs('marketplace.public.home')) aria-current="page" @endif>Maker Feed</a>
        <a href="{{ $marketRoot }}/markets" @if(request()->routeIs('marketplace.public.markets')) aria-current="page" @elseif(request()->routeIs('marketplace.public.markets.*')) aria-current="location" @endif>Markets</a>
        <a href="{{ $marketRoot }}/makers" @if(request()->routeIs('marketplace.public.makers')) aria-current="page" @endif>Makers</a>
        <a href="{{ $marketRoot }}/watch" @if(request()->routeIs('marketplace.public.watch')) aria-current="page" @endif>Watch</a>
        <a href="{{ $marketRoot }}/watch/live" @if(request()->routeIs('marketplace.public.watch.live')) aria-current="page" @endif>Watch Live</a>
        <a href="{{ $marketRoot }}/sell" @if(request()->routeIs('marketplace.public.sell')) aria-current="page" @endif>Sell</a>
    </nav>
    <div class="header-actions"><a href="{{ $marketRoot }}/shop" @if(request()->routeIs('marketplace.public.shop', 'marketplace.public.shop.category')) aria-current="page" @endif>Shop</a>@unless(session('marketplace_identity'))<a class="join-market" href="{{ $marketRoot }}/join">Join</a>@endunless@include('marketplace.partials.notification-bell')<a href="{{ $marketRoot }}/account" aria-label="Your account">@include('marketplace.partials.icon', ['name'=>'user'])<span>Account</span></a><a href="{{ $marketRoot }}/cart" class="bag-link" aria-label="Shopping bag">@include('marketplace.partials.icon', ['name'=>'bag'])<span class="bag-count">{{ array_sum(array_column(session('marketplace_cart', []), 'quantity')) }}</span></a></div>
</header>
@include('marketplace.partials.mobile-navigation')
@yield('masthead')
</div>
<main id="main" @hasSection('masthead-title') aria-labelledby="@yield('masthead-title')" @endif>
    @if(session('status'))<div class="notice" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="notice error" role="alert"><strong>Please check these details.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @yield('content')
</main>
@unless($guestAccount)
<footer class="site-footer"><div><a class="footer-brand" href="{{ $marketRoot }}/"><img class="market-wordmark" src="/images/marketplace/markets-makers-wordmark.png?v=tent" width="800" height="270" alt="Markets &amp; Makers"></a><a class="market-credit" href="https://evergrovesoftware.com/">by Evergrove Software</a><p>Independent makers and craft shows in Upstate South Carolina.</p></div><nav aria-label="Footer"><a href="{{ $marketRoot }}/makers">Meet the makers</a><a href="{{ $marketRoot }}/sell">Sell with us</a><a href="{{ $marketRoot }}/seller-fees">Selling fees</a><a href="{{ $marketRoot }}/advertising">Advertise</a><a href="{{ $marketRoot }}/policies/shipping">Shipping & pickup</a><a href="{{ $marketRoot }}/policies/return">Returns</a><a href="{{ $marketRoot }}/policies/privacy">Privacy</a><a href="{{ $marketRoot }}/account">Your orders</a><a href="{{ $marketRoot }}/help">Help &amp; Support</a></nav><div class="footer-bottom"><span>© {{ date('Y') }} Markets and Makers</span><span>Made with care. Connected by Everbranch.</span></div></footer>
@endunless
@stack('scripts')
@if(request()->routeIs('marketplace.public.home', 'marketplace.public.market-feed', 'marketplace.public.markets', 'marketplace.public.makers', 'marketplace.public.shop', 'marketplace.public.watch', 'marketplace.public.watch.live')
    && ! request()->query() && ! session('marketplace_identity') && ! session('marketplace_cart') && ! session('marketplace_challenge'))
    @include('marketplace.partials.welcome')
@endif
</body></html>
