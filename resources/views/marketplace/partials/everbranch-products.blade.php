<div class="market-product-grid">
    @foreach($products as $card)
        <article class="shop-maker-card">
            <a class="shop-maker-photo" href="{{ $card['url'] }}" aria-label="{{ $card['title'] }}">
                @if($card['photo'])
                    <img src="{{ $card['photo'] }}" alt="{{ $card['alt'] }}" loading="lazy" width="440" height="380">
                @else
                    <img class="shop-card-mark" src="/images/marketplace/markets-makers-mark.png?v=tent" alt="" width="76" height="76">
                @endif
            </a>
            <h3><a href="{{ $card['url'] }}">{{ $card['title'] }}</a></h3>
            @if($card['quote'])<p class="shop-price">Request a quote</p>
            @elseif($card['price'] !== null)<p class="shop-price">{{ $card['from'] ? 'From ' : '' }}${{ number_format($card['price'] / 100, 2) }}</p>@endif
            <div class="shop-product-options">
                @if($card['description'])<p>{{ Str::limit($card['description'], 110) }}</p>@endif
                @if(! $card['available'])<p>Currently unavailable</p>@endif
            </div>
            <a class="shop-maker-link" href="{{ $card['url'] }}">View on maker’s website</a>
        </article>
    @endforeach
</div>
