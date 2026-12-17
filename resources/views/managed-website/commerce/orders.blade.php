@php
    $orderScope = ['tenant' => $tenant->slug];
    $orderChoices = [
        'payment' => ['pending','paid','failed','partially_refunded','refunded'],
        'fulfillment' => ['unfulfilled','ready_for_pickup','out_for_delivery','packed','partial','fulfilled','cancelled'],
        'shipment' => ['pending','label_purchased','in_transit','delivered','failure','voided'],
        'source' => ['native','staff_draft'],
        'risk' => ['normal','low','medium','high'],
        'review' => ['none','pending','approved','declined'],
        'exception' => ['none','open','resolved'],
    ];
    $activeFilters = count(array_filter(\Illuminate\Support\Arr::only($filters, array_keys($orderChoices)), 'filled'));
    $filtered = $activeFilters || filled($filters['q'] ?? null);
@endphp
<section class="eb-order-list">
    <form method="GET" action="{{ route('managed-website.orders.index') }}" class="eb-order-search">
        <input type="hidden" name="tenant" value="{{ $tenant->slug }}">
        <input type="search" aria-label="Order number" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="64" placeholder="Order number">
        <button type="submit">Search</button>
        <details>
            <summary>Filters @if($activeFilters)({{ $activeFilters }})@endif</summary>
            <div>
                @foreach($orderChoices as $field => $choices)
                    <label>{{ ucfirst($field) }}
                        <select name="{{ $field }}">
                            <option value="">All</option>
                            @foreach($choices as $choice)
                                <option value="{{ $choice }}" @selected(($filters[$field] ?? null) === $choice)>{{ str($choice)->headline() }}</option>
                            @endforeach
                        </select>
                    </label>
                @endforeach
                <button type="submit">Apply filters</button>
            </div>
        </details>
    </form>
    <div class="eb-order-count">
        <strong>{{ number_format($orders->total()) }} {{ $orders->total() === 1 ? 'order' : 'orders' }}</strong>
        @if($filtered)<a class="underline" href="{{ route('managed-website.orders.index', $orderScope) }}">Clear filters</a>@endif
    </div>
    <div class="eb-order-rows">
        @forelse($orders as $order)
            <a class="eb-order-row" href="{{ route('managed-website.orders.show', ['order' => $order] + $orderScope) }}">
                <span class="eb-order-id">
                    <strong>{{ $order->number }}</strong>
                    <time datetime="{{ $order->created_at->toDateString() }}">{{ $order->created_at->format('M j, Y') }}</time>
                </span>
                <strong class="eb-order-price">${{ number_format($order->total_cents / 100, 2) }}</strong>
                <span class="eb-order-who">
                    {{ data_get($order->customer_snapshot, 'name') ?: 'Guest' }}
                    @if($email = data_get($order->customer_snapshot, 'email'))<small>{{ $email }}</small>@endif
                </span>
                <span class="eb-order-state">
                    <x-ui.status-badge :tone="$order->payment_status === 'paid' ? 'success' : 'neutral'">{{ str($order->payment_status)->headline() }}</x-ui.status-badge>
                    <x-ui.status-badge :tone="$order->fulfillment_status === 'fulfilled' ? 'success' : 'warning'">{{ str($order->fulfillment_status)->headline() }}</x-ui.status-badge>
                    {{ str($order->fulfillment_method)->headline() }}
                </span>
                <span class="eb-order-review">
                    {{ str($order->order_status)->headline() }}
                    @unless($order->order_status === 'draft' && $order->source === 'staff_draft')
                        · {{ $order->source === 'native' ? 'Website' : str($order->source)->headline() }}
                    @endunless
                    @if($order->risk_status && $order->risk_status !== 'normal') · {{ str($order->risk_status)->headline() }} risk @endif
                    @if($order->review_status && $order->review_status !== 'none') · {{ str($order->review_status)->headline() }} review @endif
                    @if($order->exception_status && $order->exception_status !== 'none') · {{ str($order->exception_status)->headline() }} exception @endif
                </span>
            </a>
        @empty
            <p class="p-4">{{ $filtered ? 'No orders match your search.' : 'No website orders yet.' }}</p>
        @endforelse
    </div>
    @if($orders->hasPages())<div class="mt-4">{{ $orders->links() }}</div>@endif
</section>
