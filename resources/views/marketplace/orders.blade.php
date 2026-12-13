@extends('marketplace.layout')
@section('title', 'Your orders')
@section('content')
<div class="buyer-orders" id="orders">
    <header>
        <a href="{{ route('marketplace.public.account') }}">← Account</a>
        <h1>Your orders</h1>
        <a href="{{ route('marketplace.public.purchases') }}#add-receipt">Add a receipt</a>
    </header>
    @forelse($orders as $order)
        <article class="buyer-receipt">
            <header>
                <div>
                    <time datetime="{{ $order['date']->toDateString() }}">{{ $order['date']->format('M j, Y') }}</time>
                    <span>{{ $order['source'] }}@if(filled($order['number'] ?? null)) · {{ $order['number'] }}@endif</span>
                </div>
                @if(isset($order['total']))
                    <strong>{{ '$'.number_format($order['total'] / 100, 2) }}</strong>
                @endif
            </header>
            @foreach($order['items'] as $item)
                @php
                    $maker = $makers->get($item['maker_id']);
                    $market = $markets->get($item['market_id'] ?? null);
                    $photo = $item['photo'] ?? ($maker?->status === 'approved' ? $maker->avatarUrl() : null);
                @endphp
                <div class="buyer-item">
                    <img width="88" height="88" loading="lazy" referrerpolicy="no-referrer" src="{{ $photo ?: '/images/marketplace/markets-makers-mark.png?v=tent' }}" alt="">
                    <div>
                        <h2>
                            @if(!empty($item['url']))
                                <a href="{{ $item['url'] }}">{{ $item['title'] }}</a>
                            @else
                                {{ $item['title'] }}
                            @endif
                            @if(($item['quantity'] ?? 0) > 1)<small>× {{ $item['quantity'] }}</small>@endif
                        </h2>
                        @if(filled($item['option'] ?? null) && $item['option'] !== 'Default Title')<span>{{ $item['option'] }}</span>@endif
                        <div class="buyer-maker">@include('marketplace.partials.order-maker', ['maker' => $maker])</div>
                        @foreach($item['tracking'] ?? [] as $package)
                            <span>{{ \App\Services\Marketplace\MarketplaceLabels::trackingLabel($package['status'] ?? null) }}</span>
                            <a class="text-link" href="{{ $package['url'] }}" rel="noreferrer">Track FedEx {{ $package['number'] }}</a>
                        @endforeach
                        @if($market || !empty($item['market_name']) || !empty($item['location']))
                            <div class="buyer-place">
                                <svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.6"/></svg>
                                @if($market || !empty($item['market_name']))
                                    @include('marketplace.partials.order-market', ['market' => $market, 'name' => $item['market_name'] ?? null])
                                @else
                                    <span>Pickup at {{ $item['location'] }}</span>
                                @endif
                            </div>
                        @endif
                        @if(!empty($item['refunded']))
                            <span>{{ $item['refunded'] }} refunded</span>
                        @elseif(!empty($item['manual_handoff']))
                            <span>Handoff reported by maker</span>
                        @elseif(empty($item['tracking']) && !empty($item['status']))
                            <span>{{ str($item['status'])->replace('_', ' ')->ucfirst() }}</span>
                        @endif
                    </div>
                </div>
            @endforeach
            @if(!empty($order['receipt']))
                <a class="buyer-details" href="{{ $order['receipt'] }}">
                    @if(!empty($order['refund']))<span>{{ '$'.number_format($order['refund'] / 100, 2) }} refunded</span>@endif
                    Order details <span aria-hidden="true">→</span>
                </a>
            @endif
        </article>
    @empty
        <div class="buyer-empty">
            <img src="/images/marketplace/welcome/market.webp" width="360" height="150" alt="">
            <h2>{{ $orders->total() ? 'No more orders' : 'No orders yet' }}</h2>
            @if($orders->total())
                <a class="button compact" href="{{ route('marketplace.public.account.orders') }}">Latest orders</a>
            @else
                <p>Bought something at a booth? Add the receipt so you can find that maker again.</p>
                <a class="button compact" href="{{ route('marketplace.public.shop') }}">Explore the shop</a>
            @endif
        </div>
    @endforelse
    @if($orders->hasPages() && $orders->isNotEmpty())
        <nav class="buyer-pages" aria-label="Order history">
            @if($orders->previousPageUrl())<a rel="prev" href="{{ $orders->previousPageUrl() }}">← Newer orders</a>@endif
            @if($orders->nextPageUrl())<a rel="next" href="{{ $orders->nextPageUrl() }}">Older orders →</a>@endif
        </nav>
    @endif
    <nav class="buyer-more" aria-label="More purchases">
        <a href="{{ route('marketplace.public.purchases') }}">Makers I’ve bought from</a>
        <a href="{{ route('marketplace.public.channel.receipts') }}">Shopify receipts</a>
    </nav>
</div>
@endsection
