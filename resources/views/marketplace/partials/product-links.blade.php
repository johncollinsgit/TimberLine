<nav class="shop-good-links" aria-label="Explore {{ $maker->name }}">
    <a href="{{ route('marketplace.public.maker', ['slug' => $maker->slug, 'section' => 'products']) }}">
        @include('marketplace.partials.icon', ['name' => 'bag']) Maker shop
    </a>
    <a href="{{ route('marketplace.public.community.index', ['maker' => $maker->slug]) }}">
        <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M6 4h12a3 3 0 0 1 3 3v8a3 3 0 0 1-3 3h-8l-6 4v-5a3 3 0 0 1-1-2V7a3 3 0 0 1 3-3ZM8 9h8m-8 4h5"/>
        </svg>
        View posts
    </a>
    <a href="{{ $markets->isEmpty() ? route('marketplace.public.markets') : '#product-market-heading' }}">
        @include('marketplace.partials.icon', ['name' => 'pin']) {{ $markets->isEmpty() ? 'Browse markets' : 'Market dates' }}
    </a>
</nav>
