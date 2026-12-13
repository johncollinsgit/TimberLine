@if($products->isNotEmpty())
    <h3>In this clip</h3>
    @foreach($products as ['tag' => $tag, 'card' => $card])
        @php($listing = $listings->get($card['listing_id'] ?? null))
        <form method="post" action="{{ route('marketplace.public.watch.shop', [$video->id, $tag->id]) }}">
            @csrf
            <button class="clip-shop-row" type="submit">
                @if(!empty($listing?->images[0]))
                    <img src="{{ $listing->images[0] }}" alt="" width="60" height="60" loading="lazy">
                @endif
                <span>
                    <strong>{{ $card['label'] }}</strong>
                    @if(filled($card['variant'] ?? null))<small>{{ $card['variant'] }}</small>@endif
                    <small>@if($listing)${{ number_format($listing->price_cents/100, 2) }} · @endif{{ match($card['lane']) { 'maker_quote' => 'Request a quote', 'marketplace' => 'View product', default => 'Preview product' } }}</small>
                </span>
            </button>
            @if($card['affiliate'] ?? false)
                <small>Markets &amp; Makers may earn a commission. Check for “markets-and-makers” in the referral field on your quote.</small>
            @endif
        </form>
    @endforeach
@endif
@if($markets->isNotEmpty())
    <h3>Meet in person</h3>
    @foreach($markets as $market)
        @php($date = $market->starts_at->timezone($market->timezone))
        <a class="clip-shop-row" href="{{ route('marketplace.public.markets.show', $market->slug) }}">
            <time aria-hidden="true" datetime="{{ $date->toDateString() }}">{{ $date->format('M') }}<b>{{ $date->format('j') }}</b></time>
            <span><strong>{{ $market->name }}</strong><small>{{ $market->dateLabel() }}</small></span>
        </a>
    @endforeach
@endif
