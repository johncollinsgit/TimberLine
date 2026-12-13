@if($storeProducts->total())
    <section aria-labelledby="store-products">
        <h2 id="store-products">From makers’ stores</h2>
        <div class="market-product-grid">
            @foreach($storeProducts as $product)
                @continue(! $product['selected'])
                @php($item = $product['selected'])
                @php($variant = $item->snapshot)
                <article class="shop-maker-card" id="{{ $product['anchor'] }}">
                    @include('marketplace.partials.shop-product-tile', [
                        'tile' => ['url' => $variant['available'] ? route('marketplace.public.selected-catalog.visit', $item->id) : null,
                            'title' => $item->title, 'photo' => $variant['photo'] ?? null, 'price' => $variant['price_cents']],
                        'slug' => $item->maker->slug, 'name' => $item->maker->name, 'avatar' => $item->maker->avatarUrl(),
                    ])
                    <div class="shop-product-options">
                        @if($product['variants']->count() > 1)
                            <fieldset class="store-product-options">
                                <legend>Choose an option</legend>
                                <div>
                                    @foreach($product['variants'] as $option)
                                        <a href="{{ request()->fullUrlWithQuery(['store_variant' => $option->id]).'#'.$product['anchor'] }}"
                                           @if($option->is($item)) aria-current="true" @endif>{{ $option->snapshot['option'] ?? 'Variant '.$option->variant_id }}{{ $option->snapshot['available'] ? '' : ' · Sold out' }}</a>
                                    @endforeach
                                </div>
                            </fieldset>
                        @elseif(filled($variant['option'] ?? null) && $variant['option'] !== 'Default Title')
                            <p>{{ $variant['option'] }}</p>
                        @endif
                        @if($variant['available'])
                            @if(($variant['stock'] ?? 0) > 0)<p>{{ $variant['stock'] }} available online</p>@endif
                        @else
                            <p>Sold out at the maker’s store</p>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
        @if($storeProducts->hasPages())<div class="pagination">{{ $storeProducts->fragment('store-products')->links('marketplace.partials.pagination') }}</div>@endif
    </section>
@endif
