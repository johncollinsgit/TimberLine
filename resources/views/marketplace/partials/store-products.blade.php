@if($storeProducts->total())
    <section aria-labelledby="store-products">
        <h2 id="store-products">From makers’ stores</h2>
        <div class="market-product-grid">
            @foreach($storeProducts as $product)
                @continue(! $product['selected'])
                @php($item = $product['selected'])
                @php($variant = $item->snapshot)
                <article class="product-card" id="{{ $product['anchor'] }}">
                    <div class="product-image">
                        @if(filled($variant['photo'] ?? null))<img src="{{ $variant['photo'] }}" alt="{{ $item->title }}" loading="lazy" width="600" height="700">@endif
                    </div>
                    <div class="product-meta"><a href="{{ route('marketplace.public.maker', $item->maker->slug) }}">{{ $item->maker->name }}</a></div>
                    <div class="product-title"><h3>{{ $item->title }}</h3><span>${{ number_format($variant['price_cents'] / 100, 2) }}</span></div>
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
                            <a class="text-link" href="{{ route('marketplace.public.selected-catalog.visit', $item->id) }}">View product</a>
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
