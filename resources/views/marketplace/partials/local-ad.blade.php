@php($ad = $placement['ad'])
<article class="panel feed-local-ad" data-local-ad
    data-issued="{{ $placement['issued'] }}" data-token="{{ $placement['token'] }}"
    data-csrf="{{ csrf_token() }}" data-measure="{{ route('marketplace.public.advertising.measure', $ad->request_id) }}"
    aria-label="Local Ad from {{ $ad->maker->name }}">
    <div class="local-ad-credit"><strong>Local Ad</strong><span>{{ $ad->maker->name }}</span></div>
    <a href="{{ route('marketplace.public.product', $ad->listing->slug) }}" data-local-ad-link rel="sponsored">
        @if($ad->photo_url)<img src="{{ $ad->photo_url }}" alt="" width="250" height="250" loading="lazy">@endif
        <div><h2>{{ $ad->headline }}</h2><p>{{ $ad->copy }}</p><span class="button">View {{ $ad->listing->title }} · &#36;{{ number_format($ad->listing->price_cents / 100, 2) }}</span></div>
    </a>
    <form hidden method="post" action="{{ route('marketplace.public.advertising.visit', $ad->request_id) }}">@csrf
        <input type="hidden" name="issued" value="{{ $placement['issued'] }}">
        <input type="hidden" name="token" value="{{ $placement['token'] }}">
        <input type="hidden" name="listing_id" value="{{ $ad->listing_id }}">
    </form>
</article>
