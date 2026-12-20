@php
    $pickups = $tab === 'pickups';
@endphp
<section data-mm-pane id="{{ $tab }}" class="ms-directory ms-orders">
    <div class="ms-title">
        <h1>{{ $pickups ? (request()->boolean('open') ? 'Open pickups' : 'Pickups') : (request()->integer('pack') > 0 ? 'Pickups to pack' : (request()->boolean('open') ? 'Open orders' : 'Orders')) }}</h1>
        <div class="ms-actions">
            @if($maker->status === 'approved')
                <a class="ms-link" href="{{ route('marketplace.public.pickup.maker', $maker->id) }}">{{ $pickups ? 'Offers & arrangements' : 'Market pickup' }}</a>
                <a class="ms-link" href="{{ route('marketplace.public.maker.delivery', $maker->id) }}">Pickup &amp; shipping</a>
                <a class="ms-link" href="{{ route('marketplace.public.purchases.requests', $maker->id) }}">Receipt requests</a>
            @endif
            <a class="ms-link" href="{{ route('marketplace.public.returns.maker', $maker->id) }}">Returns</a>
            @if(request()->integer('pack') > 0 || request()->boolean('open'))
                <a class="ms-action" href="?tab={{ $tab }}">All {{ $tab }}</a>
            @else
                <a class="ms-action" href="?tab={{ $tab }}&amp;open=1">Open {{ $tab }}</a>
            @endif
        </div>
    </div>
    @if(request()->integer('pack') > 0)
        @if($lines->onFirstPage())
            @include('marketplace.pickup.totals')
        @else
            <a class="ms-link" href="{{ $lines->url(1) }}">See event totals</a>
        @endif
    @endif
    <div class="ms-sheet">
        @include('marketplace.partials.sales-toolbar', [
            'label'=>$tab, 'views'=>['unfulfilled'=>'Unfulfilled', 'ready'=>'Ready', 'fulfilled'=>'Fulfilled', 'review'=>'On hold', 'refunded'=>'Refunded'],
            'sorts'=>['date-desc'=>'Newest first','date-asc'=>'Oldest first','amount-desc'=>'Highest sales','amount-asc'=>'Lowest sales'],
            'columns'=>['Order / item', 'Fulfillment', $pickups ? 'Pickup location' : 'Delivery', 'Net sales'],
        ])
        <div class="dashboard-list">
            @forelse($lines as $line)
                @php
                    $order = $line->order;
                    $units = (request()->integer('pack') > 0 || request()->boolean('open')) ? $line->quantity - $line->refunded_quantity : $line->quantity;
                    $state = $order->review_required ? 'review' : ($line->quantity <= $line->refunded_quantity ? 'refunded' : $line->fulfillment_status);
                    $date = $order->created_at->copy()->timezone('America/New_York');
                @endphp
                <details class="mm-record" data-mm-row data-mm-status="{{ $state }}" data-mm-detail="line-{{ $line->id }}"
                    data-ms-date="{{ $date->timestamp }}" data-ms-amount="{{ $line->netMerchandiseCents() }}">
                    <summary>
                        <span class="ms-item">
                            @include('marketplace.partials.sales-image', ['photo'=>$order->itemPhoto($line)])
                            <span><strong>{{ $order->number }} {{ $order->test_mode ? '· TEST' : '' }}</strong><span class="ms-date"> · {{ $date->format('M j, Y') }}</span>
                            <small>{{ $units }} {{ request()->integer('pack') > 0 ? Str::plural('unit', $units).' ·' : '×' }} {{ $line->title }}</small></span>
                        </span>
                        <span><span class="ms-pill">{{ $state === 'review' ? 'Review hold' : ucfirst($state) }}</span></span>
                        <span>{{ $pickups ? ($line->eventPickup?->market?->name ?? $order->pickupDetails()['name'] ?? 'Pickup') : ($order->group_key==='shipping' ? 'Shipping' : 'Pickup') }}</span>
                        <span class="ms-money">${{ number_format($line->netMerchandiseCents()/100,2) }}</span>
                    </summary>
                    @include('marketplace.partials.sales-fulfill')
                </details>
            @empty
                <div class="ms-message"><strong>{{ request()->integer('pack') > 0 ? 'Nothing left to pack for this market.' : ($pickups ? 'No pickups in this view.' : (request()->boolean('open') ? 'No open orders.' : 'Your paid orders will appear here.')) }}</strong></div>
            @endforelse
        </div>
        <footer><span data-mm-count role="status"></span>One row per item. Search and filters cover this page of {{ $lines->total() }} {{ Str::plural('item', $lines->total()) }}. Times are Eastern.</footer>
    </div>
    {{ $lines->fragment($tab)->links('marketplace.partials.pagination') }}
    <nav class="ms-actions" aria-label="Order reports">
        <a class="ms-link" href="{{ route('marketplace.public.channel.statement', $maker->id) }}">Shopify orders &amp; commissions</a>
        <a class="ms-link" href="?tab=earnings">Earnings &amp; statements</a>
        <a class="ms-link" href="?tab=markets">Market dates</a>
    </nav>
</section>
