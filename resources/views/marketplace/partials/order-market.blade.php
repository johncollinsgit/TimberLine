@if($market?->status === 'published' && ! $market->superseded_by_market_id && $market->slug)
    <a class="order-market-link" href="{{ route('marketplace.public.markets.show', $market->slug) }}">{{ $name ?: $market->name }}</a>
@else
    <span>{{ $name ?: 'Market pickup' }}</span>
@endif
