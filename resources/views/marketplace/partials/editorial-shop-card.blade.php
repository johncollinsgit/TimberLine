@php($detailUrl = route('marketplace.public.shop.good', [$item['maker_slug'], $item['slug']]))
<article class="shop-maker-card" @isset($item['preference_id']) id="shop-good-{{ $item['preference_id'] }}" @endisset>
    <a class="shop-maker-photo" href="{{ $detailUrl }}" aria-label="{{ $item['title'] }} at {{ $item['maker_name'] }}">
        @if($item['photo_url'])<img loading="lazy" src="{{ $item['photo_url'] }}" @if($item['photo_srcset']) srcset="{{ $item['photo_srcset'] }}" sizes="(max-width: 580px) 43vw, (max-width: 780px) 30vw, (max-width: 1400px) 22vw, 320px" @endif alt="{{ $item['title'] }}" width="440" height="380">@else<img class="shop-card-mark" src="/images/marketplace/markets-makers-mark.png?v=tent" alt="" width="76" height="76">@endif
    </a>
    <div class="shop-maker-byline"><a href="{{ route('marketplace.public.maker', $item['maker_slug']) }}">{{ $item['maker_name'] }}</a></div>
    <h3><a href="{{ $detailUrl }}">{{ $item['title'] }}</a></h3>
    @isset($item['price_cents'])<p class="shop-price">{{ !empty($item['price_is_from']) ? 'From ' : '' }}${{ number_format($item['price_cents'] / 100, 2) }}@if(filled($item['variant_label'] ?? null)) <small>· {{ $item['variant_label'] }}</small>@endif</p>@endisset
    @if($item['affiliate'] ?? false)<small>Affiliate link · We may earn a commission.</small>@endif
    @if(($item['purchase_mode'] ?? '') === 'quote')
        <a class="shop-maker-link" href="{{ $item['product_url'] }}" rel="sponsored external">Ask the maker for a quote</a>
    @elseif(($referralSource ?? null) !== 'profile' || !empty($item['checkout_url']))
        <a class="shop-maker-link" href="{{ $item['checkout_url'] ?? $detailUrl }}">{{ isset($item['checkout_url']) ? 'Shop this product' : 'Preview and save' }}</a>
    @endif
    @include('marketplace.partials.save-referral')
</article>
