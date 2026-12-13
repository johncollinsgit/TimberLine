<div class="market-product-grid">
    @foreach($products as $card)
        <article class="shop-maker-card">
            @include('marketplace.partials.shop-product-tile', [
                'tile' => $card, 'slug' => $maker->slug, 'name' => $maker->name, 'avatar' => $maker->avatarUrl(),
            ])
            <div class="shop-product-options">
                @if($card['description'])<p>{{ Str::limit($card['description'], 110) }}</p>@endif
                @if(! $card['available'])<p>Currently unavailable</p>@endif
            </div>
            <a class="shop-maker-link" href="{{ $card['url'] }}">View on maker’s website</a>
        </article>
    @endforeach
</div>
