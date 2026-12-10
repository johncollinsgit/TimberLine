<div class="market-product-grid">
    @foreach($products as $card)
        <article class="shop-maker-card">
            @if($card['photo'])
                <a class="shop-maker-photo" href="{{ $card['url'] }}" aria-label="{{ $card['title'] }}">
                    <img src="{{ $card['photo'] }}" alt="{{ $card['alt'] }}" loading="lazy" width="440" height="380">
                </a>
            @endif
            <h3><a href="{{ $card['url'] }}">{{ $card['title'] }}</a></h3>
            @if($card['quote'])<p>Request a quote</p>
            @elseif($card['price'] !== null)<p class="shop-price">{{ $card['from'] ? 'From ' : '' }}${{ number_format($card['price'] / 100, 2) }}</p>@endif
            @if($card['description'])<p>{{ Str::limit($card['description'], 110) }}</p>@endif
            @if(! $card['available'])<p>Currently unavailable</p>@endif
            <a class="shop-maker-link" href="{{ $card['url'] }}">View on maker’s website</a>
        </article>
    @endforeach
</div>
