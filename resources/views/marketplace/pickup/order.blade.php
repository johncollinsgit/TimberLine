@if($pickupRecord)
<section class="section-box">
    <h3>Event pickup agreement</h3>
    <p>{{ $pickupRecord->terms['market'] }} · {{ str_replace('_', ' ', ucfirst($pickupRecord->status)) }}</p>
    <p class="preserve-lines">{{ $pickupRecord->terms['terms'] }}</p>
    @if(in_array($pickupRecord->status, ['reserved','alternative_confirmed'], true) && $pickupRecord->resolve_at->isFuture())
        @if($pickupRecord->status === 'alternative_confirmed')<p class="preserve-lines">{{ $pickupRecord->private_details['alternative_terms'] }} · {{ \Illuminate\Support\Carbon::parse($pickupRecord->private_details['alternative_at'])->timezone($pickupRecord->terms['timezone'])->format('M j, g:i a T') }}</p>@endif
        <p>Resolve by {{ $pickupRecord->resolve_at->timezone($pickupRecord->terms['timezone'])->format('M j, g:i a T') }}.</p>
        <details><summary>Request a different arrangement</summary>
            <form class="stack" method="post" action="{{ route('marketplace.public.pickup.options', $line->id) }}">@csrf
                <label>Preferred option<select name="choice"><option value="alternative">Arrange another pickup</option><option value="shipping">Get a paid shipping quote</option></select></label>
                <label>Preferred time and place, or your shipping address<textarea name="details" maxlength="1000" required></textarea></label>
                <button class="button">Send request</button>
            </form>
        </details>
    @elseif(in_array($pickupRecord->status, ['shipping_offered','shipping_accepted','alternative_offered'], true) && $pickupRecord->resolve_at->isFuture())
        @if($pickupRecord->status === 'alternative_offered')
            <p class="preserve-lines">{{ $pickupRecord->private_details['alternative_terms'] }} · {{ \Illuminate\Support\Carbon::parse($pickupRecord->private_details['alternative_at'])->timezone($pickupRecord->terms['timezone'])->format('M j, g:i a T') }}</p>
        @else<p>Shipping quote <strong>${{ number_format($pickupRecord->private_details['invoice']['cents']/100,2) }}</strong>, including applicable taxes. Your original payment method is never charged automatically.</p>@endif
        <form class="stack" method="post" action="{{ route('marketplace.public.pickup.confirm', $line->id) }}">@csrf<input type="hidden" name="quote" value="{{ $pickupRecord->quoteKey() }}">
            <label class="check"><input type="checkbox" name="accepted" value="1" required> I accept this arrangement.</label>
            <button class="button">{{ $pickupRecord->status === 'alternative_offered' ? 'Confirm this pickup' : 'Review shipping payment' }}</button>
        </form>
    @elseif($pickupRecord->status === 'shipping_paid')<p>Your shipping payment is confirmed. The maker can now ship this item.</p>
    @elseif($pickupRecord->status === 'refund_due')<p>Your refund to the original payment method is being reconciled.</p>@endif
</section>
@endif
