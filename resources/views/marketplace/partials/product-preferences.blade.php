<div class="shop-tools" aria-label="Product preferences" role="group">
    @if($identity)
        @foreach(['liked' => ['Like product', 'Unlike product'], 'saved' => ['Save product', 'Unsave product']] as $kind => $labels)
            @php($active = $preferences->contains($kind))
            <form data-product-choice method="post" action="{{ route('marketplace.public.product.preference', ['slug' => $listing->slug, 'kind' => $kind]) }}">
                @csrf
                <input type="hidden" name="selected" value="{{ $active ? 0 : 1 }}">
                <button class="button secondary" aria-pressed="{{ $active ? 'true' : 'false' }}" data-off="{{ $labels[0] }}" data-on="{{ $labels[1] }}">{{ $labels[$active ? 1 : 0] }}</button>
                <small role="status"></small>
            </form>
        @endforeach
        <a class="text-link" href="{{ route('marketplace.public.account.favorites') }}">Your favorites</a>
    @else
        <a class="text-link" href="{{ route('marketplace.public.account') }}">Sign in to like or save this product</a>
    @endif
</div>
