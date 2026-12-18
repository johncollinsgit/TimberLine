<section class="ms-directory ms-customers">
    <div class="ms-title"><h1>Customers</h1></div>
    @include('marketplace.partials.report-filters')
    <div class="ms-sheet">
        @include('marketplace.partials.sales-toolbar', [
            'label'=>'customers', 'views'=>['returning'=>'Returning', 'first'=>'One order'],
            'sorts'=>['date-desc'=>'Most recent','count-desc'=>'Most orders','amount-desc'=>'Most spent','name-asc'=>'Email A–Z'],
            'columns'=>['Customer', 'Orders', 'Order value paid', 'Last order']
        ])
        <div class="dashboard-list">
            @forelse($customers as $customer)
                <details class="mm-record" data-mm-detail="customer-{{ $customer['last_order']->id }}" data-mm-row data-mm-status="{{ $customer['orders'] > 1 ? 'returning' : 'first' }}" data-ms-count="{{ $customer['orders'] }}"
                    data-ms-date="{{ $customer['last_order']->created_at->timestamp }}" data-ms-amount="{{ $customer['paid_cents'] }}"
                    ><summary>
                    <span class="ms-item">
                        @include('marketplace.partials.sales-image', ['photo'=>$customer['last_order']->itemPhoto($customer['last_order']->lines->first()), 'customerEmail'=>$customer['email']])
                        <span><strong data-ms-name>{{ $customer['email'] }}</strong><small>{{ $customer['maker_count'] }} {{ Str::plural('maker',$customer['maker_count']) }}</small></span>
                    </span>
                    <span>{{ $customer['orders'] }} <span class="ms-mobile">{{ Str::plural('order', $customer['orders']) }}</span></span>
                    <span class="ms-money">${{ number_format($customer['paid_cents']/100,2) }}</span>
                    <span>{{ $customer['last_order']->created_at->copy()->timezone('America/New_York')->format('M j, Y') }}</span>
                    </summary>
                    <div class="mm-record-body">
                        <h3>{{ $customer['email'] }}</h3>
                        <p>{{ $customer['orders'] }} orders · ${{ number_format($customer['paid_cents']/100,2) }} paid</p>
                        <a class="text-link" href="?{{ http_build_query(['tab'=>'orders','customer'=>$customer['email'],'from'=>$from->toDateString(),'to'=>$to->toDateString(),'maker'=>request()->integer('maker') ?: null]) }}">View matching orders</a>
                    </div>
                </details>
            @empty
                <p class="ms-message">No purchases match this view.</p>
            @endforelse
        </div>
        <footer><span data-mm-count role="status"></span>Purchasers in this report. Select a customer to see their orders.</footer>
    </div>
</section>
