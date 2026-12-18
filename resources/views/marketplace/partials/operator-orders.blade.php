@php
    $orders->loadMissing('checkout:id,snapshot');
    $reviews = \App\Models\Marketplace\Operation::where('kind', \App\Services\Marketplace\MarketplaceRefundRecovery::KIND)
        ->where('status', 'review')->whereIntegerInRaw('subject_id', $orders->flatMap(fn ($order) => $order->lines->modelKeys()))
        ->get()->groupBy(fn ($case) => $case->payload['order_id']);
    $canResolve = $reviews->isNotEmpty() && app(\App\Services\Marketplace\MarketplaceAccess::class)->canConfirmOrganizer(request()->user());
@endphp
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
                @php($hasReview = $reviews->has($order->id) || $order->review_required)
                <details class="mm-record" data-mm-row data-mm-status="{{ $hasReview ? 'review' : 'clear' }}" data-mm-detail="order-{{ $order->id }}"
                    data-ms-date="{{ $order->created_at->timestamp }}" data-ms-amount="{{ $order->total_cents }}">
                    <summary>
                        <span class="ms-item">
                            @include('marketplace.partials.sales-image', ['photo'=>$order->itemPhoto($order->lines->first())])
                            <span><strong>{{ $order->number }} {{ $order->test_mode ? '· TEST' : '' }}</strong><span class="ms-date"> · {{ $order->created_at->copy()->timezone('America/New_York')->format('M j, Y') }}</span>
                        <small>{{ $order->customer['email'] ?? '' }} · {{ $order->lines->pluck('maker.name')->unique()->join(', ') }}</small></span></span>
                        <span><span class="ms-pill">{{ $hasReview ? 'Review needed' : 'No hold' }}</span></span>
                        <span>{{ $order->group_key === 'shipping' ? 'Shipping' : 'Pickup' }}</span>
                        <span class="ms-money">${{ number_format($order->total_cents/100,2) }}</span>
                    </summary>
                    @if($reviews->has($order->id))
                        @include('marketplace.partials.refund-recovery', ['cases' => $reviews[$order->id]])
                    @endif
                    @include('marketplace.partials.sales-payment')
                </details>
            @empty
                <p class="ms-message">Verified paid orders will appear here.</p>
            @endforelse
        </div>
        <footer><span data-mm-count role="status"></span>Latest 2,000 matching orders at most. The original provider confirms payment. Supplier balances use original fees and exclude sales tax.</footer>
    </div>
</section>
