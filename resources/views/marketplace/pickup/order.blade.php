@if($pickupRecord)
<section class="section-box">
    <h3>Event pickup agreement</h3>
    @include('marketplace.pickup.work-review', ['pickup' => $pickupRecord, 'role' => 'shopper'])
    <p>{{ $pickupRecord->terms['market'] }} · {{ str_replace('_', ' ', ucfirst($pickupRecord->status)) }}</p>
    <p class="preserve-lines">{{ $pickupRecord->terms['terms'] }}</p>
    @if($pickupRecord->terms['kind'] !== 'resellable' && isset($pickupRecord->terms['policy']))
        <p>{{ \App\Services\Marketplace\EventPickupPolicy::options($pickupRecord->terms['policy']) }}</p>
    @endif
    <small>Pickup policy · version {{ $pickupRecord->terms['policy']['version'] ?? 1 }}</small>
    @if($order->heldForPickupChange())
        <p class="notice">{{ $order->review_reason === \App\Models\Marketplace\Order::MAKER_WITHDREW ? 'A maker can’t attend this market.' : 'The event or pickup details changed.' }} Your pickup is on hold while a new arrangement or refund is reviewed. Missed collection rules are paused.</p>
    @endif
    @if($order->heldForPickupChange() && ($change = $pickupRecord->private_details['changed_event'] ?? null))
        @foreach(['Booked' => $pickupRecord->terms, 'Updated' => $change] as $label => $when)
            @if(($when['status'] ?? null) === 'cancelled')
                <p><strong>Market cancelled</strong></p>
            @else
                <p><strong>{{ $label }}</strong> · {{ $when['address'] }}<br>
                    {{ \Illuminate\Support\Carbon::parse($when['starts_at'])->timezone($when['timezone'])->format('M j, g:i a') }} –
                    {{ \Illuminate\Support\Carbon::parse($when['ends_at'])->timezone($when['timezone'])->format('g:i a T') }}</p>
            @endif
        @endforeach
        @if(isset($pickupRecord->private_details['refund_requested_at']) || $pickupRecord->status === 'refund_due')
            <p role="status">Refund requested. Payment confirmation pending.</p>
        @elseif(($until = $pickupRecord->cancellationDeadline()) && $until->isFuture() && $pickupRecord->terms['kind'] === 'resellable')
            <p>Choose another arrangement by {{ $until->timezone($pickupRecord->terms['timezone'])->format('M j, g:i a T') }} or this item will be due for a refund.</p>
            <form method="post" action="{{ route('marketplace.public.pickup.cancelled-refund', $line->id) }}">@csrf
                <input type="hidden" name="quote" value="{{ $pickupRecord->quoteKey() }}">
                <button class="button secondary" name="confirm" value="1">Request refund now</button>
            </form>
        @endif
    @endif
    @if($pickupRecord->buyerCanRequest())
        @if($pickupRecord->status === 'alternative_offered')<p>The proposed time has passed. Send your maker a new request below.</p>@endif
        @if($pickupRecord->status === 'alternative_confirmed')<p class="preserve-lines">{{ $pickupRecord->private_details['alternative_terms'] }} · {{ \Illuminate\Support\Carbon::parse($pickupRecord->private_details['alternative_at'])->timezone($pickupRecord->terms['timezone'])->format('M j, g:i a T') }}</p>@endif
        @if(! $order->review_required)<p>Resolve by {{ $pickupRecord->resolve_at->timezone($pickupRecord->terms['timezone'])->format('M j, g:i a T') }}.</p>@endif
        @if($pickupRecord->status === 'shipping_suggested')<p>Your maker can offer shipping. Send your address to request the price.</p>@endif
        @if($pickupRecord->allows('alternative') || $pickupRecord->allows('shipping'))
        <details @if($pickupRecord->status === 'shipping_suggested') open @endif><summary>Request a different arrangement</summary>
            <form class="stack" method="post" action="{{ route('marketplace.public.pickup.options', $line->id) }}">@csrf
                <label>Preferred option<select name="choice">
                    @if($pickupRecord->allows('alternative'))<option value="alternative">Arrange another pickup</option>@endif
                    @if($pickupRecord->allows('shipping'))<option value="shipping" @selected($pickupRecord->status === 'shipping_suggested')>Get a paid shipping quote</option>@endif
                </select></label>
                <label>Preferred time and place, or your shipping address<textarea name="details" maxlength="1000" required></textarea></label>
                <button class="button">Send request</button>
            </form>
        </details>
        @endif
    @elseif(in_array($pickupRecord->status, ['shipping_offered','shipping_accepted','alternative_offered'], true) && $pickupRecord->canArrange())
        @if($pickupRecord->status === 'alternative_offered')
            <p class="preserve-lines">{{ $pickupRecord->private_details['alternative_terms'] }} · {{ \Illuminate\Support\Carbon::parse($pickupRecord->private_details['alternative_at'])->timezone($pickupRecord->terms['timezone'])->format('M j, g:i a T') }}</p>
        @else<p>Shipping quote <strong>${{ number_format($pickupRecord->private_details['invoice']['cents']/100,2) }}</strong>, including applicable taxes. Your original payment method is never charged automatically.</p>@endif
        @if($pickupRecord->status === 'alternative_offered' || ! $order->review_required)
        <form class="stack" method="post" action="{{ route('marketplace.public.pickup.confirm', $line->id) }}">@csrf<input type="hidden" name="quote" value="{{ $pickupRecord->quoteKey() }}">
            <label class="check"><input type="checkbox" name="accepted" value="1" required> I accept this arrangement.</label>
            <button class="button">{{ $pickupRecord->status === 'alternative_offered' ? 'Confirm this pickup' : 'Review shipping payment' }}</button>
        </form>
        @else<p>The marketplace team must clear the order before you can pay for shipping.</p>@endif
    @elseif($pickupRecord->status === 'alternative_requested')<p>Your maker received your request for another pickup.</p>
    @elseif($pickupRecord->status === 'shipping_requested')<p>Your shipping quote request is waiting for review.</p>
    @elseif($pickupRecord->status === 'refund_review')<p>Your maker requested a refund review for this item. The marketplace team will check the original payment and update this order.</p>
    @elseif($pickupRecord->status === 'shipping_paid')<p>Your shipping payment is confirmed. {{ $order->review_required ? 'Fulfillment is paused for review.' : 'The maker can now ship this item.' }}</p>
    @elseif($pickupRecord->status === 'refund_due')<p>Your refund to the original payment method is being reconciled.</p>@endif
</section>
@endif
