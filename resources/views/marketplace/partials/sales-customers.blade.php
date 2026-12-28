<section data-mm-pane id="customers" class="ms-directory ms-customers">
    <div class="ms-title"><h1>Customers</h1><a class="ms-link" href="?tab=orders">View orders</a></div>
    <div class="ms-sheet">
        @include('marketplace.partials.sales-toolbar', [
            'label' => 'customers', 'views' => ['returning' => 'Returning', 'first' => 'One order'],
            'sorts' => ['date-desc' => 'Most recent', 'count-desc' => 'Most orders', 'amount-desc' => 'Most spent', 'name-asc' => 'Email A–Z'],
            'columns' => ['Customer', 'Orders', 'Net sales', 'Last order'],
        ])
        <div class="dashboard-list">
            @forelse($customers as $buyer)
                @php($count = $buyer['purchases']->count())
                <details class="mm-record" data-mm-row data-mm-status="{{ $count > 1 ? 'returning' : 'first' }}" data-mm-detail="buyer-{{ $buyer['id'] }}"
                         data-ms-date="{{ $buyer['last']->timestamp }}" data-ms-count="{{ $count }}" data-ms-amount="{{ $buyer['amount'] }}">
                    <summary>
                        <span class="ms-item">
                            @include('marketplace.partials.sales-image', ['photo'=>$buyer['photo'], 'customerEmail'=>$buyer['email']])
                            <span><strong data-ms-name>{{ $buyer['email'] }}</strong><small>{{ $count > 1 ? $count.' orders · Returning customer' : 'One order' }}</small></span>
                        </span>
                        <span>{{ $count }} <span class="ms-mobile">{{ Str::plural('order', $count) }}</span></span>
                        <span class="ms-money">${{ number_format($buyer['amount'] / 100, 2) }}</span>
                        <span>{{ $buyer['last']->format('M j, Y') }}</span>
                    </summary>
                    <div class="mm-record-body">
                        <h3>{{ $buyer['email'] }} · Order history</h3>
                        @foreach($buyer['purchases'] as $purchase)
                            <div class="ms-option">
                                <span><strong>{{ $purchase['number'] }}</strong>
                                @if($maker->status === 'approved') · <a class="ms-link" href="{{ route('marketplace.public.maker.order-contact', [$purchase['order'],$maker->id]) }}">Order messages</a>@endif · {{ $purchase['date']->format('M j, Y') }}<small>{{ $purchase['items'] }}</small></span>
                                <strong>${{ number_format($purchase['amount'] / 100, 2) }}</strong>
                            </div>
                        @endforeach
                    </div>
                </details>
            @empty
                <div class="ms-message"><strong>No customers yet</strong><p>Customers appear here when your shop receives a paid order.</p></div>
            @endforelse
        </div>
        <footer><span data-mm-count role="status"></span><details class="ms-metric-help"><summary>How sales are counted</summary>Up to 2,000 recent paid orders. Net sales exclude refunded items, shipping and tax. Test and held orders are hidden.</details></footer>
    </div>
</section>
