<article class="shop-maker-card" @isset($day) id="shop-listing-{{ $listing->id }}" @endisset>
    @include('marketplace.partials.shop-product-tile', [
        'tile' => ['url' => route('marketplace.public.product', $listing->slug), 'title' => $cardTitle ?? $listing->title,
            'photo' => $listing->images[0] ?? null, 'price' => $listing->price_cents],
        'slug' => $listing->maker->slug, 'name' => $listing->maker->name, 'avatar' => $listing->maker->avatarUrl(),
    ])
    @isset($day)
        @if($shopIdentity)
            @php($selected = $day['savedListings']->contains($listing->id))
            <form class="shop-save-form" action="{{ route('marketplace.public.product.preference', [$listing->slug, 'saved']) }}" method="post">
                @csrf
                <input type="hidden" name="from" value="shop">
                <input type="hidden" name="market" value="{{ $day['selectedMarket']?->slug }}">
                <input type="hidden" name="selected" value="{{ $selected ? 0 : 1 }}">
                <button class="shop-save-action" aria-pressed="{{ $selected ? 'true' : 'false' }}" aria-label="Save {{ $listing->title }}">{{ $selected ? 'Saved · Remove' : 'Save' }}</button>
            </form>
        @else
            <a class="shop-save-action" href="{{ route('marketplace.public.account') }}" aria-label="Sign in to save {{ $listing->title }}">Sign in to save</a>
        @endif
    @endisset
    @if($quickShip ?? false)
        <form class="day-add" method="post" action="{{ route('marketplace.public.cart.add') }}" data-add-to-bag>
            @csrf
            <input type="hidden" name="addition" value="{{ (string) Str::uuid() }}">
            <input type="hidden" name="listing_id" value="{{ $listing->id }}">
            <input type="hidden" name="group" value="shipping">
            <input type="hidden" name="quantity" value="1">
            <button class="day-secondary" aria-label="Add {{ $listing->title }} for shipping">Add for shipping</button>
        </form>
    @endif
</article>
