<article class="shop-maker-card shop-showcase">
    @include('marketplace.partials.shop-product-tile', [
        'tile' => $card['item'], 'slug' => $card['maker'],
        'name' => $card['item']['name'], 'avatar' => $card['item']['avatar'],
    ])
</article>
