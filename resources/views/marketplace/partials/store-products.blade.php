@if($storeProducts->total())
    <section aria-labelledby="store-products">
        <h2 id="store-products">From makers’ stores</h2>
        <div class="market-product-grid">
            @foreach($storeProducts as $product)
                @continue(! $product['selected'])
                @php
                    $available = $product['variants']->filter(fn ($option) => $option->snapshot['available'] ?? false);
                    $requested = $product['selected']->id === request()->integer('store_variant');
                    $cheapest = $available->sortBy(fn ($option) => $option->snapshot['price_cents'])->first();
                    $item = $requested ? $product['selected'] : ($cheapest ?? $product['selected']);
                    $variant = $item->snapshot;
                    $prices = $available->map(fn ($option) => $option->snapshot['price_cents']);
                @endphp
                <article class="shop-maker-card" id="{{ $product['anchor'] }}">
                    @include('marketplace.partials.shop-product-tile', [
                        'tile' => ['url' => $variant['available'] ? route('marketplace.public.selected-catalog.visit', $item->id) : null,
                            'title' => $item->title, 'photo' => $variant['photo'] ?? null, 'price' => $variant['price_cents'],
                            'from' => !$requested && $prices->unique()->count() > 1],
                        'slug' => $item->maker->slug, 'name' => $item->maker->name, 'avatar' => $item->maker->avatarUrl(),
                    ])
                    @unless($variant['available'])<small>Sold out at the maker’s store</small>@endunless
                </article>
            @endforeach
        </div>
        @if($storeProducts->hasPages())<div class="pagination">{{ $storeProducts->fragment('store-products')->links('marketplace.partials.pagination') }}</div>@endif
    </section>
@endif
