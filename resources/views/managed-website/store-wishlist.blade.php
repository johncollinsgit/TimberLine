@php($wishlistState = app(\App\Services\ManagedWebsite\WebsiteWishlist::class)->productState(request(), $site, $product))
@if($wishlistState)
    <div id="wishlist" style="margin-top:12px;scroll-margin-top:120px">
        @if(session('wishlist_status'))<p role="status" style="margin:0 0 8px">{{ session('wishlist_status') }}</p>@endif
        @if($wishlistState === 'sign_in')
            <a href="{{ route('managed-website.store.account', ['product' => $product->id]) }}" style="display:inline-flex;align-items:center;min-height:44px;text-decoration:underline">Sign in to save to wishlist</a>
        @else
            @php($saved = $wishlistState === 'saved')
            <form method="POST" action="{{ route($saved ? 'managed-website.store.wishlist.remove' : 'managed-website.store.wishlist.save', ['product' => $product->id]) }}" style="display:flex;align-items:center;gap:8px 20px;flex-wrap:wrap">
                @csrf
                @if($saved) @method('DELETE') @endif
                @if(isset($selectedVariant['id']))<input name="variant" type="hidden" value="{{ $selectedVariant['id'] }}">@endif
                <button type="submit" style="background:none;color:inherit;border:1px solid currentColor;border-radius:8px;min-height:44px;padding:8px 16px;font:inherit;cursor:pointer">{{ $saved ? 'Remove from wishlist' : 'Save to wishlist' }}</button>
                @if($saved)<a style="display:inline-flex;align-items:center;min-height:44px;text-decoration:underline" href="{{ route('managed-website.store.account') }}#wishlist">View wishlist</a>@endif
            </form>
        @endif
    </div>
@endif
