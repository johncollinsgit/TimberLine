@php
    $feedCurrent = request()->is('/');
    $shortsCurrent = request()->is('watch/clips');
    $shopCurrent = request()->is('shop', 'shop/*', 'products/*', 'cart', 'checkout/*');
    $marketsCurrent = request()->is('markets', 'markets/*');
    $moreLinks = [
        ['Following', '/?feed=following#feed', []],
        ['Market Feed', '/market-feed', ['market-feed']],
        ['Makers', '/makers', ['makers', 'makers/*']],
        ['Community', '/community/network', ['community', 'community/*']],
        ['Watch', '/watch', $shortsCurrent || request()->is('watch/live', 'watch/live/*') ? [] : ['watch', 'watch/*']],
        ['Watch Live', '/watch/live', ['watch/live', 'watch/live/*']],
        ['Get the app', '/get-app', ['get-app']],
        ['Organizer app', '/organizer/app', ['organizer/app']],
        ['Market Mondays', '/mondays', ['mondays']],
        ['Invite a maker', '/invite', ['invite']],
        ['Your account', '/account', ['account', 'account/*']],
    ];
    if ($guestAccount ?? false) {
        $moreLinks = [
            ['Maker Feed', '/', ['/']], ['Shorts', '/watch/clips', ['watch/clips']], ['Shop', '/shop', ['shop', 'shop/*']],
            ['Markets', '/markets', ['markets', 'markets/*']], ...$moreLinks,
        ];
    }
    if (!session('marketplace_identity')) {
        $moreLinks[] = ['Join', '/join', ['join']];
        if ($feedCurrent) {
            $moreLinks[] = ['Organize a market', '/join?role=market', []];
        }
    } elseif ($feedCurrent) {
        $moreLinks[] = ['Favorites & Top 8', '/account/favorites', ['account/favorites']];
    }
    $sellCurrent = request()->is('sell', 'seller-fees', 'advertising');
    $inMenu = $sellCurrent || collect($moreLinks)->contains(fn ($link) => $link[2] && request()->is(...$link[2]));
@endphp
<nav class="market-phone-nav" aria-label="Mobile navigation">
    <a href="{{ $marketRoot }}/" @if($feedCurrent) aria-current="page" @endif>
        <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M3 5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5Zm4 2v5h5V7H7Zm7 0v2h3V7h-3Zm0 4v2h3v-2h-3Zm-7 4v2h10v-2H7Z" fill-rule="evenodd"/></svg>
        <span>Feed</span>
    </a>
    <a href="{{ $marketRoot }}/shop" @if($shopCurrent) aria-current="{{ request()->is('shop') ? 'page' : 'location' }}" @endif>
        <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M7 7V6a5 5 0 0 1 10 0v1h3l1 14H3L4 7h3Zm2 0h6V6a3 3 0 0 0-6 0v1Zm0 3h-2v3h2v-3Zm8 0h-2v3h2v-3Z" fill-rule="evenodd"/></svg>
        <span>Shop</span>
    </a>
    <a href="{{ $marketRoot }}/markets" @if($marketsCurrent) aria-current="{{ request()->is('markets') ? 'page' : 'location' }}" @endif>
        <svg aria-hidden="true" viewBox="0 0 24 24"><path d="m3 3-2 6v2a3 3 0 0 0 2 2.8V21h18v-7.2a3 3 0 0 0 2-2.8V9l-2-6H3Zm3 11c1 0 2-.5 2.6-1.3a4 4 0 0 0 6.8 0A3.4 3.4 0 0 0 18 14v4h-5v-3H9v3H6v-4Z" fill-rule="evenodd"/></svg>
        <span>Markets</span>
    </a>
    <a href="{{ $marketRoot }}/watch/clips" @if($shortsCurrent) aria-current="page" @endif>
        <svg aria-hidden="true" viewBox="0 0 24 24"><rect x="5" y="2" width="14" height="20" rx="4" fill="none" stroke="currentColor" stroke-width="2"/><path d="M10 8v8l6-4z"/></svg>
        <span>Shorts</span>
    </a>
    <details class="market-phone-menu" data-market-menu>
        <summary @class(['section-current' => $inMenu])>
            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M3 4h18v3H3zm0 6.5h18v3H3zM3 17h18v3H3z"/></svg><span>Menu</span>
        </summary>
        <div class="market-phone-menu-links">
            <a href="{{ $marketRoot }}/sell" class="menu-start-maker" @if($sellCurrent) aria-current="{{ request()->is('sell') ? 'page' : 'location' }}" @endif>
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24"><path d="M11 4h2v7h7v2h-7v7h-2v-7H4v-2h7z"/></svg>
                Start your maker page
            </a>
            @foreach($moreLinks as [$label, $path, $patterns])
                <a href="{{ $marketRoot }}{{ $path }}" @if($patterns && request()->is(...$patterns)) aria-current="{{ request()->is(ltrim($path, '/') ?: '/') ? 'page' : 'location' }}" @endif>{{ $label }}</a>
            @endforeach
        </div>
    </details>
</nav>
