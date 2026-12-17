@php
    $preparing = $order->localPreparationStatus() && $order->fulfillment_status === 'unfulfilled';
    $collecting = $order->fulfillment_method === 'pickup';
    $completeLabel = match ($order->fulfillment_method) {
        'pickup' => 'Mark picked up',
        'local_delivery' => 'Mark delivered',
        default => 'Mark fulfilled',
    };
@endphp
<form class="eb-order-handoff" method="POST" action="{{ route('managed-website.orders.fulfill', ['order' => $order, 'tenant' => $tenant->slug]) }}" aria-label="Order fulfillment">
    @csrf
    <div class="eb-handoff-recipient">
        <strong>{{ data_get($order->customer_snapshot, 'name') ?: 'Guest' }} · {{ str($order->fulfillment_method)->headline() }}</strong>
        @if($order->fulfillment_method === 'local_delivery' && $fulfillmentAddress)
            <address class="text-sm not-italic">
                @if(data_get($fulfillmentAddress, 'name') && data_get($fulfillmentAddress, 'name') !== data_get($order->customer_snapshot, 'name'))
                    {{ data_get($fulfillmentAddress, 'name') }}<br>
                @endif
                {{ data_get($fulfillmentAddress, 'street1') }} {{ data_get($fulfillmentAddress, 'street2') }}<br>
                {{ data_get($fulfillmentAddress, 'city') }}, {{ data_get($fulfillmentAddress, 'state') }} {{ data_get($fulfillmentAddress, 'zip') }}
            </address>
        @endif
    </div>
    @if($preparing)
        <button class="fb-btn fb-btn-primary" type="submit" name="step" value="prepare">{{ $collecting ? 'Mark ready for pickup' : 'Mark out for delivery' }}</button>
    @endif
    <details>
        <summary>{{ $completeLabel }}</summary>
        <button class="fb-btn fb-btn-primary" type="submit" name="step" value="complete">{{ $collecting ? 'Confirm pickup' : ($order->fulfillment_method === 'local_delivery' ? 'Confirm delivery' : 'Confirm fulfillment') }}</button>
    </details>
</form>
