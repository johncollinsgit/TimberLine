@php
    $forestry = $highlight->slug === 'modern-forestry-nmeiji';
    $makerUrl = route('marketplace.public.maker', $highlight->slug);
    $ad = $placement['ad'] ?? null;
@endphp
<section class="day-feature day-block" aria-label="Featured maker"
    @if($ad) data-local-ad data-issued="{{ $placement['issued'] }}" data-token="{{ $placement['token'] }}"
    data-csrf="{{ csrf_token() }}" data-measure="{{ route('marketplace.public.advertising.measure',$ad->request_id) }}" @endif>
    <div class="day-screen">
        @if($forestry && !$ad)
            <video data-day-trees aria-label="Modern Forestry" muted playsinline preload="none" poster="{{ $art }}treetop.jpg" data-src="{{ $art }}trees.mp4"></video>
            <button class="day-icon" data-tree-toggle aria-label="Pause tree animation" hidden>Ⅱ</button>
        @else
            <img loading="lazy" src="{{ $ad?->photo_url ?? ($picks->first()['photo'] ?? $highlight->avatarUrl() ?? $marketBrand::mark()) }}" alt="{{ $highlight->name }}">
        @endif
    </div>
    <div class="day-about">
        <div class="day-kicker">Featured maker @if($ad)<span>· Sponsored</span>@endif</div>
        <a class="day-who" href="{{ $makerUrl }}">
            @if($highlight->avatarUrl())<img loading="lazy" src="{{ $highlight->avatarUrl() }}" alt="">@endif
            <div><h2>{{ $highlight->name }}</h2><small>{{ $highlight->city }}</small></div>
        </a>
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
            <div class="day-picks">
                @foreach($picks as $tile)
                    <a href="{{ $tile['url'] }}">
                        <img src="{{ $tile['photo'] }}" loading="lazy" alt="">
                        <span>{{ $tile['title'] }}</span>
                        @isset($tile['price'])<b>{{ !empty($tile['from']) ? 'From ' : '' }}&#36;{{ number_format($tile['price']/100,2) }}</b>
                        @elseif($picks->contains('price','>',0))<small>{{ $tile['caption'] }}</small>@endisset
                    </a>
                @endforeach
            </div>
            @if(!$picks->contains('price','>',0))<small>{{ $picks->first()['caption'] }}</small>@endif
            <div class="day-actions">
                <a class="day-primary" href="{{ $makerUrl }}?section=products">{{ $forestry ? 'Shop candles' : 'Visit shop' }}</a>
                @if($forestry)<button class="day-secondary" data-day-open="day-film"><span aria-hidden="true">▶</span> Watch film</button>@endif
            </div>
        @endif
    </div>
</section>
@if($forestry && !$ad)
    <dialog class="day-modal" id="day-film" aria-label="{{ $highlight->name }}">
        <div class="day-heading"><h2>{{ $highlight->name }}</h2><button class="day-icon" aria-label="Close" data-day-close>×</button></div>
        <video controls playsinline preload="none" poster="{{ $art }}treetop.jpg" data-src="{{ $art }}modern-forestry.mp4"></video>
        <a class="day-primary" href="{{ $makerUrl }}?section=products">Shop candles</a>
    </dialog>
@endif
