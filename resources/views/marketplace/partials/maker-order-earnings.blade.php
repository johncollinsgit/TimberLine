@include('marketplace.partials.store-order-status', ['checkoutId' => $line->order->checkout_id,'makerId' => $line->maker_id])
@if(!request()->attributes->has('studio_maker') && collect($line->order->checkout?->snapshot['carrier']['parcels'] ?? [])->contains('maker_id',$line->maker_id))
    <a class="button" href="{{ route('marketplace.public.maker.labels',[$line->maker_id,$line->order_id]) }}">{{ collect($line->order->checkout->snapshot['carrier']['parcels'])->firstWhere('maker_id',$line->maker_id)['carrier'] ?? 'FedEx' }} labels &amp; tracking</a>
@endif
@unless($line->order->test_mode)
    @php
        $gross = $line->unit_price_cents * $line->quantity;
        $original = $line->makerTotalCents();
        $retained = $line->retainedMakerCents();
        $snapshot = collect($line->order->checkout?->snapshot['lines'] ?? [])->firstWhere('listing_id', $line->listing_id);
        $fees = $snapshot['fees'] ?? null;
    @endphp
    <details class="section-box">
        <summary>Merchandise earnings &middot; ${{ number_format($retained / 100, 2) }}</summary>
        <dl>
            <dt>Original merchandise</dt><dd>${{ number_format($gross / 100, 2) }}</dd>
            @if(isset($fees['marketplace_cents'], $fees['processing_cents'], $fees['sold_item_cents']))
                <dt>Marketplace fee</dt><dd>&minus;${{ number_format($fees['marketplace_cents'] / 100, 2) }}</dd>
                <dt>Payment processing including this line’s order fee share</dt><dd>&minus;${{ number_format($fees['processing_cents'] / 100, 2) }}</dd>
                @if($fees['sold_item_cents'] > 0)
                    <dt>Sold-item fees</dt><dd>&minus;${{ number_format($fees['sold_item_cents'] / 100, 2) }}</dd>
                @endif
            @else
                <dt>Agreed seller fees</dt><dd>&minus;${{ number_format(($gross - $original) / 100, 2) }}</dd>
            @endif
            @if($line->refunded_quantity > 0)
                <dt>Merchandise reversed for {{ $line->refunded_quantity }} refunded {{ \Illuminate\Support\Str::plural('unit', $line->refunded_quantity) }}</dt>
                <dd>&minus;${{ number_format(($original - $retained) / 100, 2) }}</dd>
            @endif
        </dl>
    </details>
@endunless
