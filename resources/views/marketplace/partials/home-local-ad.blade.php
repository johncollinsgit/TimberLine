@php($ad = $placement['ad'])
<article class="shop-maker-card home-local-ad" data-local-ad
    data-issued="{{ $placement['issued'] }}" data-token="{{ $placement['token'] }}"
    data-csrf="{{ csrf_token() }}" data-measure="{{ route('marketplace.public.advertising.measure', $ad->request_id) }}"
    aria-label="Local Ad from {{ $ad->maker->name }}">
    <a class="shop-product-link" href="{{ route('marketplace.public.product', $ad->listing->slug) }}" data-local-ad-link rel="sponsored">
        <div class="shop-maker-photo">
            @if($ad->photo_url)
                <img src="{{ $ad->photo_url }}" alt="{{ $ad->listing->title }}" width="440" height="440" loading="lazy">
            @else
                <img class="shop-card-mark" src="{{ ($basketPreview ?? false) ? $marketBrand::mark() : '/images/marketplace/markets-makers-mark.png?v=tent' }}" alt="" width="76" height="76">
            @endif
            <span class="home-ad-label">Local Ad</span>
        </div>
        <h3>{{ $ad->headline }}</h3>
        <p class="shop-price">${{ number_format($ad->listing->price_cents / 100, 2) }}</p>
    </a>
    <details class="shop-product-options home-ad-details">
        <summary>{{ $ad->maker->name }}</summary>
        <p>{{ $ad->copy }}</p>
    </details>
    <form hidden method="post" action="{{ route('marketplace.public.advertising.visit', $ad->request_id) }}">@csrf
        <input type="hidden" name="issued" value="{{ $placement['issued'] }}">
        <input type="hidden" name="token" value="{{ $placement['token'] }}">
        <input type="hidden" name="listing_id" value="{{ $ad->listing_id }}">
    </form>
</article>
