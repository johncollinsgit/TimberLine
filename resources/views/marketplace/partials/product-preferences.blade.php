<div id="product-actions" data-item="{{ $listing->id }}" class="shop-tools" aria-label="Product preferences" role="group">
    @if($identity)
        @foreach(['liked' => ['Like product', 'Unlike product'], 'saved' => ['Save product', 'Unsave product']] as $kind => $labels)
            @php($active = $preferences->contains($kind))
            <form data-product-choice method="post" action="{{ route('marketplace.public.product.preference', ['slug' => $listing->slug, 'kind' => $kind]) }}"
                data-choice-login="{{ route('marketplace.public.account', ['role' => 'customer', 'return_item' => $listing->id]) }}">
                @csrf
                <input type="hidden" name="selected" value="{{ $active ? 0 : 1 }}">
                <button class="button secondary" aria-pressed="{{ $active ? 'true' : 'false' }}" data-off="{{ $labels[0] }}" data-on="{{ $labels[1] }}">{{ $labels[$active ? 1 : 0] }}</button>
                <small role="status"></small>
            </form>
        @endforeach
        <a class="text-link" href="{{ route('marketplace.public.account.favorites') }}">Your favorites</a>
    @else
        <a class="button secondary" data-item-login href="{{ route('marketplace.public.account', ['role' => 'customer', 'return_item' => $listing->id]) }}">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M6 4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v17l-6-4-6 4z"/></svg>
            Sign in to like or save
        </a>
    @endif
</div>
