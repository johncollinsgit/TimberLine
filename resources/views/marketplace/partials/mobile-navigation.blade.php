@php
    $desktopMenu = $desktopMenu ?? false;
    $shorts = request()->is('watch/clips');
    $menuGuest = !isset($memberHome);
    $mainLinks = [
        ['Home', $homeHref, $menuGuest ? ['/'] : ($memberHome->role === 'market' ? ['organizer'] : []), 'home'],
        ['Shop Local', '/markets', ['markets', 'markets/*'], 'markets'],
        ['Shop Online', '/shop', ['shop', 'shop/*', 'products/*', 'cart', 'checkout/*'], 'shop'],
        [($basketPreview ?? false) ? 'Community' : 'Real Local Stories', '/stories', ['stories'], 'stories'],
        ['Watch Videos', '/watch', $shorts || request()->is('watch/live', 'watch/live/*') ? [] : ['watch', 'watch/*'], 'watch'],
        ['Clips', '/watch/clips', ['watch/clips'], 'watch.clips'],
        ['Your account', '/account', request()->is('account/orders','account/favorites','account/messages','account/messages/*','account/makers/*/messages') ? [] : ['account', 'account/*'], 'user'],
    ];
    $explore = [
        ['Following', '/stories?feed=following#feed', []],
        ['Market Feed', '/market-feed', ['market-feed']],
        ['Makers', '/makers', ['makers', 'makers/*']],
        [($basketPreview ?? false) ? 'Friends & circles' : 'Community', '/community/network', ['community', 'community/*']],
        ['Market Mondays', '/mondays', ['mondays']],
        ['Watch Live', '/watch/live', ['watch/live', 'watch/live/*']],
    ];
    $business = [
        ['Become a Maker', '/sell', ['sell', 'seller-fees', 'advertising']],
        ['Add Your Market', '/organizer/setup', ['organizer/setup']],
        ['Invite a maker', '/invite', ['invite']],
        ['Invite an organizer', '/invite/market', ['invite/market']],
        ['Selling fees', '/seller-fees', []],
        ['Advertise', '/advertising', []],
    ];
    if ($memberHome?->organizes) {
        array_unshift($business, ['Organizer app', '/organizer/app', ['organizer/app']]);
    }
    if (($memberHome ?? null)?->shops->isNotEmpty()) {
        $business = array_values(array_filter($business, fn ($link) => $link[1] !== '/sell'));
    }
    $accountLinks = [['My Orders', '/account/orders', ['account/orders']]];
    if (!$menuGuest) {
        $accountLinks[] = ['Inbox'.(($noticeCounts->chats ?? 0) ? ' · '.$noticeCounts->chats.' unread' : ''), '/account/messages', ['account/messages', 'account/messages/*', 'account/makers/*/messages']];
        $accountLinks[] = ['Settings', '/account#settings', []];
        $accountLinks[] = ['Saved Finds', '/account/favorites?view=saved', request()->query('view', 'saved') === 'saved' ? ['account/favorites'] : []];
    } elseif (!$desktopMenu) {
        $accountLinks[] = ['Join', '/join', ['join']];
    }
@endphp
<nav class="{{ $desktopMenu ? 'market-more-nav' : 'market-phone-nav' }}" aria-label="{{ $desktopMenu ? 'More pages' : 'Mobile navigation' }}">
    <details class="market-phone-menu" data-market-menu @if($theater ?? false) name="watch-menu" @endif>
        <summary aria-label="{{ $desktopMenu ? 'More pages' : 'Menu' }}" title="{{ $desktopMenu ? 'More pages' : 'Menu' }}">
            <svg aria-hidden="true" width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                <path d="M3 6h18M3 12h18M3 18h18"/>
            </svg>
        </summary>
        <div class="market-phone-menu-links">
            @unless($menuGuest)
                @if($memberHome->shops->isNotEmpty())
                    @php($workspace = $workspaceLink ?? app(\App\Services\Marketplace\MakerWorkspaces::class)->home($memberHome->shops, $memberHome->shop))
                    <a class="menu-destination mm-menu-workspace" href="{{ $workspace }}">
                        @include('marketplace.partials.maker-glyph', ['glyph' => 'markets']) Maker workspace
                    </a>
                @endif
                <div class="market-profile-links">
                    <a href="{{ route('marketplace.public.social.me') }}">My profile</a>
                    @if(config('marketplace.customer_posts'))
                        <a href="{{ route('marketplace.public.social.me', ['compose'=>1]) }}">Create post</a>
                    @endif
                </div>
            @endunless
            @if($desktopMenu && !($homeSearch ?? false))<strong class="menu-heading">More to explore</strong>
            @else
                @foreach($mainLinks as [$label, $path, $patterns, $icon])
                    <a class="menu-destination" href="{{ $icon === 'home' ? $path : $marketRoot.$path }}"
                        @if($icon === 'home') data-member-home @elseif($icon === 'stories') data-home-community @endif
                        @if($patterns && request()->is(...$patterns)) aria-current="{{ $icon === 'home' || request()->is(ltrim($path,'/') ?: '/') ? 'page' : 'location' }}" @endif>
                        @if($icon === 'user') @include('marketplace.partials.icon', ['name' => $icon])
                        @else @include('marketplace.partials.header-icon', ['icon' => $icon]) @endif
                        {{ $label }}
                    </a>
                @endforeach
            @endif
            @foreach($accountLinks as [$label,$path,$patterns])
                <a class="menu-personal" href="{{ $marketRoot }}{{ $path }}" @if($patterns && request()->is(...$patterns)) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
            @foreach(['Explore' => $explore, 'Sell & organize' => $business] as $heading => $items)
                <details class="mobile-support menu-group" name="{{ $desktopMenu ? 'desktop' : 'mobile' }}-sections">
                    <summary>{{ $heading }}</summary>
                    <div>
                        @foreach($items as [$label,$path,$patterns])
                            <a href="{{ $marketRoot }}{{ $path }}" @if(!$desktopMenu && $path === '/sell') class="menu-start-maker" @endif
                                @if($patterns && request()->is(...$patterns)) aria-current="{{ request()->is(ltrim($path, '/') ?: '/') ? 'page' : 'location' }}" @endif>{{ $label }}</a>
                        @endforeach
                    </div>
                </details>
            @endforeach
            <details class="mobile-support menu-help" name="{{ $desktopMenu ? 'desktop' : 'mobile' }}-sections">
                <summary>Help &amp; more</summary>
                <div>
                    @if($showWelcome ?? false)
                        <button hidden type="button" data-show-welcome>Show welcome</button>
                    @endif
                    <a href="{{ $marketRoot }}/get-app">Get the app</a>
                    <a href="{{ $marketRoot }}/help">Help &amp; support</a>
                    <a href="{{ $marketRoot }}/policies/shipping">Shipping &amp; pickup</a>
                    <a href="{{ $marketRoot }}/policies/return">Returns</a>
                    <a href="{{ $marketRoot }}/policies/privacy">Privacy</a>
                    <a href="https://evergrovesoftware.com/">Evergrove Software</a>
                </div>
            </details>
        </div>
    </details>
    @if(!$desktopMenu && !($theater ?? false) && !empty($workspaceLink))
        <a href="{{ $workspaceLink }}" class="mm-phone-workspace" aria-label="Maker workspace" title="Maker workspace">
            @include('marketplace.partials.maker-glyph', ['glyph' => 'markets']) Maker
        </a>
    @endif
</nav>
