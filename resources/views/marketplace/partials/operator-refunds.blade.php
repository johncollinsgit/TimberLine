@php($remainingShipping = number_format(max(0, $order->remainingShippingCents()) / 100, 2, '.', ''))
@if($order->canRefundShippingOnly() && $order->lines->isNotEmpty())
    <details>
        <summary>Refund shipping only</summary>
        <form action="{{ route('marketplace.operator.refund.preview', $order->lines->first()->id) }}" method="post" class="form-grid section-box">
            @csrf
            <input type="hidden" name="quantity" value="0">
            <label>Shipping amount ($)
                <input name="shipping_amount" type="number" min="0.01" step="0.01" max="{{ $remainingShipping }}" required>
                <small>${{ $remainingShipping }} remaining. Tax is added in the preview.</small>
            </label>
            <button class="button compact secondary">Preview shipping refund</button>
        </form>
    </details>
@endif
@if($order->lines->contains(fn ($line) => $line->refunded_quantity < $line->quantity))
    <details>
        <summary>Refund items through original payment</summary>
        @foreach($order->lines as $line)
            @if($line->refunded_quantity < $line->quantity)
                <form action="{{ route('marketplace.operator.refund.preview', $line->id) }}" method="post" class="form-grid section-box">
                    @csrf
                    <label>{{ $line->title }} · Quantity to refund
                        <input type="number" name="quantity" value="1" min="1" max="{{ $line->quantity-$line->refunded_quantity }}" required>
                    </label>
                    <label>Shipping to refund ($)
                        <input name="shipping_amount" value="0.00" type="number" min="0" step="0.01" max="{{ $remainingShipping }}" required>
                    </label>
                    <button class="button compact secondary">Preview provider refund</button>
                </form>
            @endif
        @endforeach
    </details>
@endif
