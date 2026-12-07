<div class="shop-tools" aria-label="Product preferences" role="group">
    @if($identity)
        @foreach(['liked' => ['Like product', 'Unlike product'], 'saved' => ['Save product', 'Unsave product']] as $kind => $labels)
            <form method="post" action="{{ route('marketplace.public.product.preference', ['slug' => $listing->slug, 'kind' => $kind]) }}">
                @csrf
                <input type="hidden" name="selected" value="{{ $preferences->contains($kind) ? 0 : 1 }}">
                <button class="button secondary">{{ $labels[$preferences->contains($kind) ? 1 : 0] }}</button>
            </form>
        @endforeach
        <a class="text-link" href="{{ route('marketplace.public.account.favorites') }}">Your favorites</a>
    @else
        <a class="text-link" href="{{ route('marketplace.public.account') }}">Sign in to like or save this product</a>
    @endif
</div>
