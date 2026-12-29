<aside class="stories-shortcuts" aria-label="Explore">
    @if(($basketPreview ?? false) && request()->routeIs('marketplace.public.stories'))
        @if($identity || $nearbyShoppers?->isNotEmpty())
            @include('marketplace.partials.community-shoppers')
        @endif
        <a href="{{ route('marketplace.public.stories') }}" aria-current="page">@include('marketplace.partials.header-icon', ['icon'=>'stories']) Community</a>
    @else
        @include('marketplace.partials.community-shoppers')
    @endif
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
</aside>
