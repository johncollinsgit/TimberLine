@php($detailUrl = route('marketplace.public.shop.good', [$item['maker_slug'], $item['slug']]))
<article class="shop-maker-card" @isset($item['preference_id']) id="shop-good-{{ $item['preference_id'] }}" @endisset>
    @include('marketplace.partials.shop-product-tile', [
        'tile' => ['url' => $detailUrl, 'title' => $item['title'], 'photo' => $item['photo_url'], 'srcset' => $item['photo_srcset'],
            'price' => $item['price_cents'] ?? null, 'from' => $item['price_is_from'] ?? false],
        'slug' => $item['maker_slug'], 'name' => $item['maker_name'], 'avatar' => $item['maker_avatar'],
    ])
    @if($item['affiliate'] ?? false)<small>Affiliate link · We may earn a commission.</small>@endif
    @if(($item['purchase_mode'] ?? '') === 'quote')
        <a class="shop-maker-link" href="{{ $item['product_url'] }}" rel="sponsored external">Ask the maker for a quote</a>
    @elseif(!empty($item['checkout_url']))
        <a class="shop-maker-link" href="{{ $item['checkout_url'] }}">Shop this product</a>
    @endif
    @include('marketplace.partials.save-referral')
</article>
