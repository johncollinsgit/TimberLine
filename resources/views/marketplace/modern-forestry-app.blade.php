<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
    <title>Modern Forestry · {{ $marketBrand::name() }}</title>
    <meta name="description" content="Find Modern Forestry at the market, watch candle pours and browse hand-poured soy candles.">
    <link rel="icon" type="image/webp" href="/images/marketplace/channels/modern-forestry-nmeiji-avatar.webp">
    @include('marketplace.partials.app-head')
    @vite('resources/js/marketplace-install.js')
    <style>
        body { background:#fcfaf2; color:#193c2e }
        main.forestry { grid-template-rows:minmax(clamp(245px,38svh,460px),1fr) auto }
        .cover { isolation:isolate; position:relative; display:flex; flex-direction:column; justify-content:space-between; gap:40px; background:#443221; color:#fffdf6; padding:calc(18px + env(safe-area-inset-top)) 5vw 23px }
        .cover-photo, .cover::before { position:absolute; inset:0; height:100%; width:100%; object-fit:cover; object-position:55% 55%; z-index:-2 }
        .cover::before { content:""; z-index:-1; background:linear-gradient(180deg,#211b1544,transparent 34%,transparent 45%,#191c14e8) }
        .toolbar, .identity, .launch, .booth { display:flex; align-items:center; gap:12px }
        .toolbar { justify-content:space-between }
        .toolbar img { display:block; width:min(34vw,143px); height:auto }
        .booth { padding:0 14px; min-height:44px; background:#fffdf3; color:#163f31; border-radius:24px; box-shadow:0 2px 8px #201b1922; font-size:16px; gap:7px }
        .identity img { border:2px solid #fffdf3; border-radius:50%; width:clamp(58px,17vw,86px); height:auto }
        h1 { font-size:clamp(25px,7.9vw,43px); text-shadow:0 1px 10px #18181188; text-wrap:balance }
        .identity p { font-size:16px; font-weight:600; margin-top:4px }
        .tools { width:min(100%,510px); padding:24px 5vw calc(16px + env(safe-area-inset-bottom)); margin:auto }
        .forestry svg { flex-shrink:0; width:22px; height:22px; fill:none; stroke:currentColor; stroke-linecap:round; stroke-linejoin:round; stroke-width:1.75 }
        .launch { justify-content:space-between; min-height:54px; padding:14px 18px; border-radius:14px; background:#153f31; color:white; font-size:18px }
        .signin-link, .owner summary { border:1px solid #bac7b7; background:transparent; color:#153f31 }
        .forestry nav { margin:0; display:grid; gap:0 }
        .shop { grid-template-columns:repeat(4,minmax(0,1fr)); padding:14px 0 20px }
        .shop a { font-size:15px; min-height:74px; justify-content:center; flex-direction:column; gap:8px; border-radius:12px }
        .shop svg { width:25px; height:25px }
        .workspace { grid-template-columns:repeat(2,minmax(0,1fr)); padding-top:10px }
        .workspace a { min-height:59px; gap:10px; border-bottom:1px solid #dedfd2; padding:10px 4px; font-size:16px }
        .workspace svg { color:#8b4a24 }
        .workspace a:nth-child(even) { padding-left:13px }
        .account { display:flex; align-items:center; flex-wrap:wrap; justify-content:space-between; gap:0 8px; margin:5px 4px 0 }
        .account a { min-height:44px; display:flex; align-items:center; font-size:15px; color:#4e624f; text-decoration:underline; text-underline-offset:3px }
        .forestry nav a:hover, .signin-link:hover, .owner summary:hover { background:#edf0e6; text-decoration:none }
        .forestry a:active, .forestry summary:active { opacity:.74 }
        .forestry #install:not([hidden]) { margin-bottom:0 }
        .forestry #install-status:not(:empty) { margin:10px 0 0; text-align:center }
        .forestry :focus-visible { outline:3px solid #c66b25; outline-offset:3px }
        .cover :focus-visible { outline-color:#fff }
        @media (max-width:365px) {
            .workspace a { gap:6px; font-size:15px }
            .workspace a:nth-child(even) { padding-left:6px }
            .tools { padding-inline:4vw }
        }
        @media (min-width:860px) {
            main.forestry { grid-template-rows:auto; grid-template-columns:minmax(0,1fr) clamp(440px,43vw,650px) }
            .cover { padding:38px clamp(24px,4vw,70px) 58px }
            .tools { padding:42px 35px }
            .identity { gap:18px }
            .identity p { font-size:19px }
            h1 { font-size:clamp(31px,3.7vw,64px) }
            .shop { padding:28px 0 }
        }
        @media (orientation:landscape) and (max-height:500px) {
            main.forestry { grid-template-rows:auto; grid-template-columns:minmax(0,1fr) minmax(320px,50vw) }
            .cover { padding:14px 14px 20px max(14px,env(safe-area-inset-left)) }
            .toolbar img { width:min(18vw,120px) }
            .tools { padding:14px max(14px,env(safe-area-inset-right)) 14px 14px }
            h1 { font-size:26px }
            .identity img { width:54px }
        }
    </style>
</head>
<body>
<main @class(['forestry', 'owner' => $owner])>
    <header class="cover">
        <img class="cover-photo" src="/images/marketplace/modern-forestry-story-cover.webp" alt="Pouring a soy candle in the studio" fetchpriority="high">
        <div class="toolbar">
            <a href="{{ \App\Services\Marketplace\MemberHome::current()?->homeLink ?? route('marketplace.public.home') }}" data-member-home>
                @if($basketPreview ?? false)
                    @include('marketplace.partials.basket-wordmark', ['onDark' => true])
                @else
                    <img src="/images/marketplace/markets-makers-wordmark.png" width="144" height="49" alt="Markets &amp; Makers">
                @endif
            </a>
            <a class="booth" href="{{ route('marketplace.public.booth', $maker->id) }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h3v3h4m-7 3v1m7-7v.1M18 21h3"/></svg>
                Booth QR
            </a>
        </div>
        <div class="identity">
            <img src="/images/marketplace/channels/modern-forestry-nmeiji-avatar.webp" width="80" height="80" alt="">
            <div><h1>{{ $maker->name }}</h1><p>Hand-poured soy candles</p></div>
        </div>
    </header>
    <div class="tools">
        @if($owner)
            @php($dashboard = route('marketplace.public.maker.dashboard', $maker->id))
            <a class="launch" href="{{ $dashboard }}">Maker dashboard <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12h16m-7-7 7 7-7 7"/></svg></a>
            <nav class="workspace" aria-label="Modern Forestry workspace">
                <a href="{{ route('marketplace.public.pickup.maker', $maker->id) }}">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3 7 9-5 9 5v10l-9 5-9-5zM3 7l9 5 9-5m-9 5v10M7.5 4.5l9 5"/></svg>Event pickup
                </a>
                <a href="{{ $dashboard }}?tab=orders">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3h14v18l-3.5-2-3.5 2-3.5-2L5 21zM9 8h6m-6 4h4"/></svg>Orders
                </a>
                <a href="{{ route('marketplace.public.plus.workspace', $maker->id) }}">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M7 3v4m10-4v4M3 10h18m-12 5 2 2 4-4"/></svg>Upcoming markets
                </a>
                <a href="{{ route('marketplace.public.maker.videos', $maker->id) }}">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="5" width="13" height="14" rx="3"/><path d="m15 10 7-4v12l-7-4"/></svg>Video studio
                </a>
                <a href="{{ route('marketplace.public.maker.stats', $maker->id) }}">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20h16M6 16V9m6 7V4m6 12v-4"/></svg>Shop stats
                </a>
                <a href="{{ route('marketplace.public.maker.closeout', $maker->id) }}">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="3"/><circle cx="12" cy="12" r="3"/><path d="M6 12h.1m11.8 0h.1"/></svg>Cash box
                </a>
            </nav>
        @else
            @include('marketplace.partials.install-action')
        @endif
        <nav class="shop" aria-label="Explore Modern Forestry">
            <a href="{{ route('marketplace.public.maker', $maker->slug) }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 7 0 0 1 16 0"/></svg>Profile
            </a>
            <a href="{{ route('marketplace.public.maker', ['slug' => $maker->slug, 'section' => 'products']) }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 8h14l1 13H4zM9 10V6a3 3 0 0 1 6 0v4"/></svg>Shop
            </a>
            <a href="{{ route('marketplace.public.maker', ['slug' => $maker->slug, 'section' => 'markets']) }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12v9h16v-9M5 4h14l3 6a3 3 0 0 1-5 2 3.2 3.2 0 0 1-5 0 3.2 3.2 0 0 1-5 0 3 3 0 0 1-5-2zM9 21v-5h6v5"/></svg>Markets
            </a>
            <a href="{{ route('marketplace.public.watch', ['format' => 'short', 'maker' => $maker->slug]) }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="2" width="14" height="20" rx="4"/><path d="m10 8 6 4-6 4z" fill="currentColor" stroke="none"/></svg>Clips
            </a>
        </nav>
        @if($owner)
            @include('marketplace.partials.install-action')
        @elseif($signedIn)
            <a class="launch signin-link" href="{{ route('marketplace.public.account') }}">My account <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12h16m-7-7 7 7-7 7"/></svg></a>
        @else
            @php($makerIntent = ['role' => 'maker', 'maker' => $maker->slug])
            <a class="launch signin-link" href="{{ route('marketplace.public.account', $makerIntent) }}">Maker sign in <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12h16m-7-7 7 7-7 7"/></svg></a>
            <div class="account">
                <a href="{{ route('marketplace.public.account', ['access' => 'email', ...$makerIntent]) }}">Email me a sign-in link</a>
                <a href="{{ route('marketplace.public.account', ['access' => 'reset', ...$makerIntent]) }}">Reset password</a>
            </div>
        @endif
    </div>
</main>
</body>
</html>
