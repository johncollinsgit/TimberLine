@php
    $forestry = $highlight->slug === 'modern-forestry-nmeiji';
    $makerUrl = route('marketplace.public.maker', $highlight->slug);
    $ad = $placement['ad'] ?? null;
@endphp
<section class="day-feature day-block {{ $ad ? '' : 'shop-profile' }}" aria-label="Featured maker"
    @if($ad) data-local-ad data-issued="{{ $placement['issued'] }}" data-token="{{ $placement['token'] }}"
    data-csrf="{{ csrf_token() }}" data-measure="{{ route('marketplace.public.advertising.measure',$ad->request_id) }}" @endif>
    <div class="day-screen">
        <img loading="lazy" src="{{ $ad?->photo_url ?? ($forestry ? '/images/marketplace/our-story/John-and-Sarah-Modern-Forestry-retouched.webp' : ($highlight->avatarUrl() ?: ($picks->first()['photo'] ?? $marketBrand::mark()))) }}" alt="">
        @if($forestry && !$ad)
            <div class="shop-tree">
                <video data-day-trees aria-label="Modern Forestry" muted playsinline preload="none" poster="{{ $art }}treetop.jpg" data-src="{{ $art }}trees.mp4"></video>
                <button class="day-icon" data-tree-toggle aria-label="Pause tree animation" hidden>Ⅱ</button>
            </div>
        @endif
    </div>
    <div class="day-about">
        <div class="day-kicker">Featured maker @if($ad)<span>· Sponsored</span>@endif</div>
        <a class="day-who" href="{{ $makerUrl }}"><h2>{{ $highlight->name }}</h2></a>
        @if($ad)
            <strong>{{ $ad->headline }}</strong>
            <p>{{ $ad->copy }}</p>
            <a class="day-primary" data-local-ad-link rel="sponsored" href="{{ route('marketplace.public.product', $ad->listing->slug) }}">{{ $ad->listing->title }} · &#36;{{ number_format($ad->listing->price_cents/100,2) }}</a>
            <form hidden method="post" action="{{ route('marketplace.public.advertising.visit', $ad->request_id) }}">@csrf
                <input type="hidden" name="issued" value="{{ $placement['issued'] }}">
                <input type="hidden" name="token" value="{{ $placement['token'] }}">
                <input type="hidden" name="listing_id" value="{{ $ad->listing_id }}">
            </form>
        @else
            <p>{{ $forestry ? 'John and Sarah have been pouring soy candles in Powdersville since 2015.' : Str::limit($highlight->story ?: $highlight->city, 108) }}</p>
            @if(!$picks->contains('price','>',0))<small>{{ $picks->first()['caption'] }}</small>@endif
            <div class="day-actions">
                <a class="day-primary" href="{{ $makerUrl }}?section=products">Visit shop</a>
                @if($forestry)<button class="shop-film" data-day-open="day-film">Watch film</button>@endif
            </div>
        @endif
    </div>
    @unless($ad)
        <div class="shop-pair">
            @foreach($picks->take(2) as $tile)
                <a href="{{ $tile['url'] }}">
                    <img src="{{ $tile['photo'] }}" loading="lazy" alt="">
                    <span>{{ $tile['title'] }}</span>
                    @isset($tile['price'])<b>{{ !empty($tile['from']) ? 'From ' : '' }}&#36;{{ number_format($tile['price']/100,2) }}</b>
                    @else<small>{{ $tile['caption'] }}</small>@endisset
                </a>
            @endforeach
        </div>
    @endunless
</section>
@if($forestry && !$ad)
    <dialog class="day-modal" id="day-film" aria-label="{{ $highlight->name }}">
        <div class="day-heading"><h2>{{ $highlight->name }}</h2><button class="day-icon" aria-label="Close" data-day-close>×</button></div>
        <video controls playsinline preload="none" poster="{{ $art }}treetop.jpg" data-src="{{ $art }}modern-forestry.mp4"></video>
        <a class="day-primary" href="{{ $makerUrl }}?section=products">Shop candles</a>
    </dialog>
@endif
