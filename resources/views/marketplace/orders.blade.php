@extends('marketplace.layout')
@section('title', 'Your orders')
@push('head')
    @vite('resources/js/marketplace-buyer-orders.js')
    @if($basketPreview ?? false)
        <link rel="stylesheet" href="/images/marketplace/basket/orders.css">
    @endif
@endpush
@section('content')
<div class="buyer-orders mm-main" id="orders">
    <header>
        <a href="{{ route('marketplace.public.account') }}">Account</a>
        <h1>Your orders</h1>
    </header>
    @if(config('marketplace_alerts.pickup_reminders'))
        <a class="button secondary" href="{{ route('marketplace.public.plus.preferences') }}#pickups">Pickup reminders</a>
    @endif
    @if($orders->count())
    <section class="ms-directory ms-orders" aria-label="Order history">
        <div class="ms-sheet">
            <div class="ms-captions" aria-hidden="true"><span>Order</span><span>Type</span><span>Placed</span><span>Total</span></div>
            @foreach($orders as $order)
                @php
                    $first = collect($order['items'])->first();
                    $owner = $makers->get($first['maker_id'] ?? null);
                    $thumbnail = $first['photo'] ?? ($owner?->status === 'approved' ? $owner->avatarUrl() : null);
                    $more = count($order['items']) - 1;
                    $collected = ($basketPreview ?? false) && ($order['collected'] ?? false);
                    $readyItems = collect($order['items'])->where('ready', true);
                    $ready = $readyItems->isNotEmpty();
                @endphp
                <details class="mm-record" data-mm-detail="purchase-{{ $loop->iteration }}" data-mm-status="{{ $ready ? 'ready':'clear' }}">
                    <summary>
                        <span class="ms-item">
                            @include('marketplace.partials.sales-image', ['photo'=>$thumbnail])
                            <span><strong>{{ $order['number'] ?? $first['title'] ?? $order['source'] }}</strong>
                                <small>{{ $first['title'] ?? $order['source'] }}{{ $more > 0 ? ' +'.$more : '' }}</small>
                            </span>
                        </span>
                        <span><span class="ms-pill">{{ match (true) {
                            $ready => 'Ready',
                            $order['fully_refunded'] ?? false => 'Refunded',
                            $collected => 'Collected',
                            default => Str::before($order['source'], ' · '),
                        } }}</span></span>
                        <span>{{ $order['date']->format('M j, Y') }}</span>
                        <span class="ms-money">{{ isset($order['total']) ? '$'.number_format($order['total']/100,2) : '—' }}</span>
                    </summary>
                    <div class="mm-record-body buyer-receipt">
                        <header>
                            <span>{{ $order['source'] }} · {{ $order['date']->format('M j, Y') }}</span>
                            @if(isset($order['total']))<strong>{{ '$'.number_format($order['total']/100,2) }}</strong>@endif
                        </header>
                        @foreach(collect($order['items'])->groupBy('maker_id') as $sellerId => $items)
                            @php
                                $seller = $makers->get($sellerId);
                                $contactable = ($order['messages'] ?? false) && $seller?->status === 'approved';
                            @endphp
                            <div class="od-card" @if($contactable) data-with-contact @endif>
                                <div class="od-work">
                                    @foreach($items as $item)
                                        @php
                                            $maker = $makers->get($item['maker_id']);
                                            $market = $markets->get($item['market_id'] ?? null);
                                            $photo = $item['photo'] ?? ($maker?->status === 'approved' ? $maker->avatarUrl() : null);
                                        @endphp
                                        <div class="buyer-item">
                                            <img width="88" height="88" loading="lazy" referrerpolicy="no-referrer" src="{{ $photo ?: (($basketPreview ?? false) ? $marketBrand::mark() : '/images/marketplace/markets-makers-mark.png?v=tent') }}" alt="">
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
                                                            @if(isset($item['line'], $booths[$item['line']]))<strong>{{ $booths[$item['line']] }}</strong>@endif
                                                        @else
                                                            <span>Pickup at {{ $item['location'] }}</span>
                                                        @endif
                                                    </div>
                                                @endif
                                                @if(!empty($item['fully_refunded']))
                                                    <span>Refunded</span>
                                                @elseif(!empty($item['refunded']))
                                                    <span>{{ $item['refunded'] }} refunded</span>
                                                @elseif(!empty($item['manual_handoff']))
                                                    <span>Handoff reported by maker</span>
                                                @elseif($collected)
                                                    <span>Collected</span>
                                                @elseif(empty($item['tracking']) && !empty($item['status']))
                                                    <span>{{ str($item['status'])->replace('_', ' ')->ucfirst() }}</span>
                                                @endif
                                                @if(!empty($item['ready']))
                                                    <a class="button compact buyer-reveal" href="{{ $order['receipt'] }}#pickup-code-{{ $item['line'] }}" data-reveal-code>Show pickup code</a>
                                                    <div class="buyer-secret" hidden></div>
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                                @if($contactable)
                                    @include('marketplace.partials.buyer-chat', ['seller'=>$seller, 'purchaseId'=>$order['id']])
                                @endif
                            </div>
                        @endforeach
                        @if(!empty($order['receipt']))
                            <a class="buyer-details" href="{{ $order['receipt'] }}">
                                @if(!empty($order['refund']))<span>{{ '$'.number_format($order['refund'] / 100, 2) }} refunded</span>@endif
                                {{ ($basketPreview ?? false) ? 'View full order' : 'Order details' }}
                            </a>
                        @endif
                    </div>
                </details>
                @if($ready)
                    @php($pickup = $readyItems->first())
                    <div class="buyer-quick-pickup">
                        <span>{{ $readyItems->count() > 1 ? $readyItems->count().' items ready' : ($pickup['market_name'] ?? $pickup['location'] ?? $pickup['title']) }}</span>
                        <a class="button compact" href="{{ \App\Services\Marketplace\CustomerOrders::pickupUrl($order['id'], $pickup['line']) }}">
                            {{ $readyItems->count() === 1 ? 'Show pickup code' : 'Show pickup codes' }}<span class="sr-only"> for order {{ $order['number'] }}</span>
                        </a>
                    </div>
                @endif
            @endforeach
        </div>
    </section>
    @else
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
    @endif
    @if($orders->hasPages() && $orders->isNotEmpty())
        <nav class="buyer-pages" aria-label="Order history">
            @if($orders->previousPageUrl())<a rel="prev" href="{{ $orders->previousPageUrl() }}">Newer orders</a>@endif
            @if($orders->nextPageUrl())<a rel="next" href="{{ $orders->nextPageUrl() }}">Older orders</a>@endif
        </nav>
    @endif
    <nav class="buyer-more" aria-label="More purchases">
        <a href="{{ route('marketplace.public.purchases') }}">Makers I’ve bought from</a>
        <a href="{{ route('marketplace.public.channel.receipts') }}">Shopify receipts</a>
        <a href="{{ route('marketplace.public.purchases') }}#add-receipt">Add a receipt</a>
    </nav>
</div>
@endsection
