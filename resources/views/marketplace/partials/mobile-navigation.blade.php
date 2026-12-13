@php
    $shorts = request()->is('watch/clips');
    $links = [
        ['Feed', '/', ['/']],
        ['Shop', '/shop', ['shop', 'shop/*', 'products/*', 'cart', 'checkout/*']],
        ['Markets', '/markets', ['markets', 'markets/*']],
        ['Shorts', '/watch/clips', ['watch/clips']],
        ['Watch', '/watch', $shorts || request()->is('watch/live', 'watch/live/*') ? [] : ['watch', 'watch/*']],
        ['Watch Live', '/watch/live', ['watch/live', 'watch/live/*']],
        ['Following', '/?feed=following#feed', []],
        ['Market Feed', '/market-feed', ['market-feed']],
        ['Makers', '/makers', ['makers', 'makers/*']],
        ['Community', '/community/network', ['community', 'community/*']],
        ['Market Mondays', '/mondays', ['mondays']],
        ['Invite a maker', '/invite', ['invite']],
        ['Get the app', '/get-app', ['get-app']],
        ['Your account', '/account', request()->is('account/orders') ? [] : ['account', 'account/*']],
        ['Your orders', '/account/orders', ['account/orders']],
    ];
    if (!($visitor ?? false) && app(\App\Services\Marketplace\MarketplaceAccess::class)->canUseOrganizerApp(request())) {
        $links[] = ['Organizer app', '/organizer/app', ['organizer/app']];
    }
    if (($visitor ?? false) || !session('marketplace_identity')) {
        $links[] = ['Join', '/join', ['join']];
        $links[] = ['Organize a market', '/join?role=market', []];
    } else {
        $links[] = ['Favorites & Top 8', '/account/favorites', []];
    }
@endphp
<nav class="market-phone-nav" aria-label="Mobile navigation">
    <details class="market-phone-menu" data-market-menu @if($theater ?? false) name="watch-menu" @endif>
        <summary aria-label="Menu">
            <svg aria-hidden="true" width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                <path d="M3 6h18M3 12h18M3 18h18"/>
            </svg>
        </summary>
        <div class="market-phone-menu-links">
            @foreach($links as [$label, $path, $patterns])
                <a href="{{ $marketRoot }}{{ $path }}" @if($patterns && request()->is(...$patterns)) aria-current="{{ request()->is(ltrim($path, '/') ?: '/') ? 'page' : 'location' }}" @endif>{{ $label }}</a>
                @if($loop->iteration === 6)
                    <a href="{{ $marketRoot }}/sell" class="menu-start-maker" @if(request()->is('sell', 'seller-fees', 'advertising')) aria-current="{{ request()->is('sell') ? 'page' : 'location' }}" @endif>
                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M11 4h2v7h7v2h-7v7h-2v-7H4v-2h7z"/></svg>
                        Start your maker page
                    </a>
                @endif
            @endforeach
            <details class="mobile-support">
                <summary>Help &amp; more</summary>
                <div>
                    <a href="{{ $marketRoot }}/help">Help &amp; support</a>
                    <a href="{{ $marketRoot }}/policies/shipping">Shipping &amp; pickup</a>
                    <a href="{{ $marketRoot }}/policies/return">Returns</a>
                    <a href="{{ $marketRoot }}/policies/privacy">Privacy</a>
                    <a href="{{ $marketRoot }}/seller-fees">Selling fees</a>
                    <a href="{{ $marketRoot }}/advertising">Advertise</a>
                    <a href="{{ $marketRoot }}/invite/market">Invite an organizer</a>
                    <a href="https://evergrovesoftware.com/">Evergrove Software</a>
                </div>
            </details>
        </div>
    </details>
</nav>
