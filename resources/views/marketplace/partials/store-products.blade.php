@if($channelVariants->total())
    <section aria-labelledby="store-products">
        <h2 id="store-products">From makers’ stores</h2>
        <div class="product-grid">
            @foreach($channelVariants as $item)
                @php($variant = $item->snapshot)
                <article class="product-card">
                    <div class="product-image">
                        @if($variant['photo'])<img src="{{ $variant['photo'] }}" alt="{{ $item->title }}" loading="lazy" width="600" height="700">@endif
                    </div>
                    <div class="product-meta"><a href="{{ route('marketplace.public.maker', $item->maker->slug) }}">{{ $item->maker->name }}</a></div>
                    <div class="product-title"><h3>{{ $item->title }}</h3><span>${{ number_format($variant['price_cents'] / 100, 2) }}</span></div>
                    <p>{{ $variant['option'] }}</p>
                    @if($variant['available'])
                        @if($variant['stock'] > 0)<p>{{ $variant['stock'] }} available online</p>@endif
                        <a class="text-link" href="{{ route('marketplace.public.selected-catalog.visit', $item->id) }}">Shop at {{ $item->maker->name }} →</a>
                    @else
                        <p>Sold out at the maker’s store</p>
                    @endif
                </article>
            @endforeach
        </div>
        @if($channelVariants->hasPages())<div class="pagination">{{ $channelVariants->fragment('store-products')->links() }}</div>@endif
    </section>
@endif
