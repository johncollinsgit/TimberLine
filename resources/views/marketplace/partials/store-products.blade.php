@if($storeProducts->total())
    <section aria-labelledby="store-products">
        <h2 id="store-products" @class(['sr-only' => $profileOnly ?? false])>{{ isset($profileOnly) ? 'From the maker’s store' : 'From makers’ stores' }}</h2>
        <div class="market-product-grid">
            @foreach($storeProducts as $product)
                @continue(! $product['selected'])
                @php($tile = \App\Services\Marketplace\StoreProductCards::tile($product, request()->integer('store_variant')))
                <article class="shop-maker-card" id="{{ $product['anchor'] }}">
                    @include('marketplace.partials.shop-product-tile', [
                        'tile' => $tile, 'slug' => $tile['maker']->slug, 'name' => $tile['maker']->name, 'avatar' => $tile['maker']->avatarUrl(),
                    ])
                    @unless($tile['url'])<small>Sold out at the maker’s store</small>@endunless
                </article>
            @endforeach
        </div>
        @if($storeProducts->hasPages())<div class="pagination">{{ $storeProducts->fragment('store-products')->links('marketplace.partials.pagination') }}</div>@endif
    </section>
@endif
