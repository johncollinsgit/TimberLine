<aside class="stories-shortcuts" aria-label="Explore">
    @if(($basketPreview ?? false) && request()->routeIs('marketplace.public.stories'))
        <nav class="stream-links" aria-label="Community shortcuts">
            @if($identity)
                <a class="stream-profile" href="{{ route('marketplace.public.social.me') }}">
                    @include('marketplace.partials.story-avatar')
                    <span>My profile</span>
                </a>
                <a href="{{ route('marketplace.public.social.hub') }}#connections">@include('marketplace.partials.maker-glyph', ['glyph'=>'customers']) Friends</a>
            @endif
            <a class="stories-find-people" href="{{ route('marketplace.public.community.people') }}">@include('marketplace.partials.icon', ['name'=>'search']) Find people</a>
            <a href="{{ route('marketplace.public.social.hub') }}#circles">@include('marketplace.partials.maker-glyph', ['glyph'=>'audience']) Circles</a>
            @if($identity)
                <a href="{{ route('marketplace.public.account.messages') }}">@include('marketplace.partials.header-icon', ['icon'=>'stories']) Messages</a>
                <a href="{{ route('marketplace.public.account.favorites', ['view' => 'saved']) }}">@include('marketplace.partials.maker-glyph', ['glyph'=>'star']) Saved Finds</a>
                <a href="{{ route('marketplace.public.market-life') }}">@include('marketplace.partials.header-icon', ['icon'=>'markets']) My Markets</a>
            @endif
            <a href="{{ route('marketplace.public.market-feed') }}">@include('marketplace.partials.maker-glyph', ['glyph'=>'bell']) Market updates</a>
            <a href="{{ route('marketplace.public.watch') }}">@include('marketplace.partials.header-icon', ['icon'=>'watch']) Watch Clips</a>
            @if($identity && !$starting && $authors->isNotEmpty())
                <button type="button" hidden data-stream-create aria-haspopup="dialog">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true">
                        <path d="M4 16 17 3l4 4L8 20l-5 1zM14 6l4 4"/>
                    </svg>
                    New post
                </button>
            @endif
            @unless($identity)
                <a href="{{ route('marketplace.public.markets') }}">@include('marketplace.partials.header-icon', ['icon'=>'markets']) Find markets</a>
            @endunless
        </nav>
        @if($identity || $nearbyShoppers?->isNotEmpty())
            @include('marketplace.partials.community-shoppers')
        @endif
    @else
        @include('marketplace.partials.community-shoppers')
        <a href="{{ \App\Services\Marketplace\MemberHome::current()?->homeLink ?? route('marketplace.public.home') }}" data-member-home>@include('marketplace.partials.header-icon', ['icon'=>'home']) Home</a>
        <a class="stories-find-people" href="{{ route('marketplace.public.community.people') }}" @if(request()->routeIs('marketplace.public.community.people')) aria-current="page" @endif>
            @include('marketplace.partials.maker-glyph', ['glyph'=>'customers']) Find people
        </a>
        <a href="{{ route('marketplace.public.shop') }}">@include('marketplace.partials.header-icon', ['icon'=>'shop']) Shop Online</a>
        <a href="{{ route('marketplace.public.markets') }}">@include('marketplace.partials.header-icon', ['icon'=>'markets']) Shop Local</a>
        <a href="{{ route('marketplace.public.watch') }}">@include('marketplace.partials.header-icon', ['icon'=>'watch']) Watch Videos</a>
        @if($basketPreview ?? false)
            <a href="{{ route('marketplace.public.market-feed') }}">@include('marketplace.partials.maker-glyph', ['glyph'=>'bell']) Market updates</a>
        @else
            <a href="{{ route('marketplace.public.social.hub') }}">@include('marketplace.partials.maker-glyph', ['glyph'=>'audience']) Circles &amp; friends</a>
        @endif
        @if($identity)
            <a href="{{ route('marketplace.public.account.orders') }}">@include('marketplace.partials.maker-glyph', ['glyph'=>'orders']) My Orders</a>
            <a href="{{ route('marketplace.public.account.favorites', ['view' => 'saved']) }}">@include('marketplace.partials.maker-glyph', ['glyph'=>'star']) Saved Finds</a>
        @endif
    @endif
</aside>
