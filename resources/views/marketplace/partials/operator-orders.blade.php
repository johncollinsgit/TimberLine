@php($orders->loadMissing('checkout:id,snapshot'))
<section class="ms-directory ms-orders">
    <div class="ms-title">
        <h1>Orders</h1>
        <a class="ms-action" href="{{ route('marketplace.operator.returns') }}">Review returns received by makers</a>
    </div>
    @include('marketplace.partials.report-filters')
    <div class="ms-sheet">
        @include('marketplace.partials.sales-toolbar', [
            'label'=>'orders', 'views'=>['review'=>'Needs review','clear'=>'No review hold'],
            'sorts'=>['date-desc'=>'Newest first','date-asc'=>'Oldest first','amount-desc'=>'Highest total','amount-asc'=>'Lowest total'],
            'columns'=>['Order / customer', 'Review', 'Delivery', 'Total']
        ])
        <div class="dashboard-list">
            @forelse($orders as $order)
                <details class="mm-record" data-mm-row data-mm-status="{{ $order->review_required ? 'review' : 'clear' }}" data-mm-detail="order-{{ $order->id }}"
                    data-ms-date="{{ $order->created_at->timestamp }}" data-ms-amount="{{ $order->total_cents }}">
                    <summary>
                        <span class="ms-item">
                            @include('marketplace.partials.sales-image', ['photo'=>$order->itemPhoto($order->lines->first())])
                            <span><strong>{{ $order->number }} {{ $order->test_mode ? '· TEST' : '' }}</strong><span class="ms-date"> · {{ $order->created_at->copy()->timezone('America/New_York')->format('M j, Y') }}</span>
                        <small>{{ $order->customer['email'] ?? '' }} · {{ $order->lines->pluck('maker.name')->unique()->join(', ') }}</small></span></span>
                        <span><span class="ms-pill">{{ $order->review_required ? 'Review needed' : 'No hold' }}</span></span>
                        <span>{{ $order->group_key === 'shipping' ? 'Shipping' : 'Pickup' }}</span>
                        <span class="ms-money">${{ number_format($order->total_cents/100,2) }}</span>
                    </summary>
                    @include('marketplace.partials.sales-payment')
                </details>
            @empty
                <p class="ms-message">Verified paid orders will appear here.</p>
            @endforelse
        </div>
        <footer><span data-mm-count role="status"></span>Latest 2,000 matching orders at most. The original provider confirms payment. Supplier balances use original fees and exclude sales tax.</footer>
    </div>
</section>
