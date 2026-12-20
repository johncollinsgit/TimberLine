@extends('marketplace.layout')
@section('title', 'Event pickup offers')
@section('content')
<div class="page-shell narrow">
    <a class="back-link" href="{{ route('marketplace.public.maker.dashboard', $maker->id) }}">{{ $maker->name }}</a>
    <h1>Event pickup</h1>
    @include('marketplace.pickup.packing')
    @if($markets->isNotEmpty() && $listings->isNotEmpty())
        <form class="panel stack" method="post" action="{{ route('marketplace.public.pickup.offer', $maker->id) }}">
            @csrf<input type="hidden" name="enabled" value="1"><h2>Offer an item for pickup</h2>
            <label>Event<select name="market_id" required>@foreach($markets as $market)<option value="{{ $market->id }}">{{ $market->name }} · {{ $market->starts_at->timezone($market->timezone)->format('M j') }}</option>@endforeach</select></label>
            <label>Product<select name="listing_id" required>@foreach($listings as $listing)<option value="{{ $listing->id }}">{{ $listing->title }}</option>@endforeach</select></label>
            <label>Item type<select name="kind"><option value="resellable">Resellable</option><option value="perishable">Perishable</option><option value="personalized">Personalized</option></select></label>
            <label>Collection and no-show terms for perishable or personalized goods<textarea name="terms" maxlength="1500"></textarea></label>
            <p class="fine-print">{{ \App\Services\Marketplace\EventPickupPolicy::standardTerms($policy) }} Perishable and personalized items require your approval before payment. Allocate stock to this event in your stock workspace.</p>
            <button class="button">Opt in and save terms</button>
        </form>
    @endif
    <h2>Offered items</h2>
    @forelse($activeOffers as $offer)
        <article class="panel"><strong>{{ $offer->listing->title }}</strong> · {{ $offer->market->name }}
            @php($deadlines = app(\App\Services\Marketplace\EventPickupOffers::class))
            <p>Final quantities by {{ $deadlines->finalCutoff($offer)->copy()->timezone($offer->market->timezone)->format('D, M j, g:i a T') }}</p>
            @include('marketplace.pickup.deadline', ['until' => $deadlines->offerCutoff($offer)->timezone($offer->market->timezone)])
            <form method="post" action="{{ route('marketplace.public.pickup.offer', $maker->id) }}">@csrf
                <input type="hidden" name="enabled" value="0"><input type="hidden" name="market_id" value="{{ $offer->market_id }}"><input type="hidden" name="listing_id" value="{{ $offer->listing_id }}"><input type="hidden" name="kind" value="resellable">
                <button class="text-button">Stop new reservations</button>
            </form>
        </article>
    @empty<p>No event items are open for reservation.</p>@endforelse
    <h2>Requests</h2>
    @forelse($asks as $ask)
        <article class="panel"><strong>{{ $ask->quantity }} × {{ $ask->offer->listing->title }}</strong><p>{{ $ask->offer->market->name }} · Respond by {{ $ask->expires_at->timezone($ask->offer->market->timezone)->format('M j, g:i a T') }}.</p>
            <form method="post" class="inline-actions" action="{{ route('marketplace.public.pickup.decide', [$maker->id, $ask->id]) }}">@csrf
                @if($ask->offer->requiresReadinessConfirmation())
                    <div>
                        <p><strong>Production estimate</strong> · {{ $ask->offer->listing->lead_time }}</p>
                        <label class="check"><input type="checkbox" name="ready_confirmation" value="{{ $ask->approvalHash($ask->offer, $ask->terms_hash) }}" required>
                            I can have all {{ $ask->quantity }} ready at {{ $ask->offer->market->name }} by {{ $ask->offer->market->starts_at->timezone($ask->offer->market->timezone)->format('M j, Y · g:i a T') }}.
                        </label>
                    </div>
                @endif
                <button class="button" name="decision" value="approved">Approve request</button><button class="text-button" name="decision" value="declined" formnovalidate>Decline</button>
            </form>
        </article>
    @empty<p>No requests are waiting.</p>@endforelse
    {{ $asks->links('marketplace.partials.pagination') }}
    @if($returns->isNotEmpty())
        <h2>Uncollected items to inspect</h2>
        @foreach($returns as $return)
            <article class="panel"><h3>{{ $return->line->title }}</h3>
                <p>{{ $return->terms['market'] }} · {{ $return->private_details['no_show_units'] }} refunded after the pickup deadline.</p>
                <form class="stack" method="post" action="{{ route('marketplace.public.pickup.return-stock', [$maker->id, $return->order_line_id]) }}">@csrf
                    <label>Units to return to marketplace stock<input type="number" name="quantity" min="0" max="{{ $return->private_details['no_show_units'] }}" required></label>
                    <p>Enter zero to keep every unit off sale. Returned units go to their original pickup location.</p>
                    <label class="check"><input type="checkbox" name="inspected" value="1" required> I inspected these units and confirmed this quantity can be sold again.</label>
                    <button class="button">Record stock decision</button>
                </form>
            </article>
        @endforeach
        {{ $returns->links('marketplace.partials.pagination') }}
    @endif
    <h2 id="arrangements">Pickup arrangements</h2>
    @forelse($resolutions as $record)
        <article class="panel"><h3>{{ $record->line->title }}</h3><p>{{ $record->line->order->number }} · {{ $record->terms['market'] }} · {{ str_replace('_', ' ', $record->status) }}</p>
            @if($record->line->order->review_required && ! $record->line->order->heldForPickupChange())
                <p>The marketplace team is reviewing this order. Fulfillment is paused.</p>
            @elseif($record->makerCanOffer())
                @if($record->line->order->heldForPickupChange())<p>This paid pickup needs a new arrangement. Choose how to handle your item.</p>@endif
                @if(in_array($record->status, ['shipping_requested','alternative_requested'], true))<p class="preserve-lines">Customer request: {{ $record->private_details['customer_request'] }}</p>@endif
                <form class="stack" method="post" action="{{ route('marketplace.public.pickup.alternative', [$maker->id,$record->order_line_id]) }}">@csrf
                    <label>Pickup time ({{ $record->terms['timezone'] }})<input type="datetime-local" name="collect_at" required></label>
                    <label>Place and instructions<textarea name="details" required maxlength="1000"></textarea></label><button class="button">Propose another pickup</button>
                </form>
                @if($record->line->order->heldForPickupChange())
                    <form method="post" class="inline-actions" action="{{ route('marketplace.public.pickup.remedy', [$maker->id,$record->order_line_id]) }}">@csrf
                        <input type="hidden" name="previous_status" value="{{ $record->status }}">
                        @if(! in_array($record->status, ['shipping_suggested','shipping_requested'], true))<button class="button" name="choice" value="shipping">Offer a shipping quote</button>@endif
                        <button class="text-button" name="choice" value="refund">Request refund review</button>
                    </form>
                    @if($record->status === 'shipping_suggested')<p>Waiting for the customer to request a quote with their shipping address.</p>@endif
                @endif
            @elseif($record->status === 'shipping_requested')<p>Your customer requested a shipping quote. The marketplace team will verify the invoice before the customer can pay.</p>
            @elseif($record->status === 'refund_review')<p>The marketplace team will review the original payment for this item.</p>
            @elseif($record->status === 'alternative_offered')<p>Your customer can review the proposed time and collection instructions on their order.</p>
            @elseif($record->status === 'alternative_confirmed')<p>The customer confirmed the new pickup. The marketplace team must clear the hold before handoff.</p>
            @elseif($record->status === 'shipping_paid' && ! $record->line->order->review_required)
                <p class="preserve-lines">Ship to {{ $record->private_details['customer_request'] }}</p>
                <form method="post" class="stack" action="{{ route('marketplace.public.maker.fulfill', [$maker->id,$record->order_line_id]) }}">@csrf
                    <input type="hidden" name="uuid" value="{{ (string) Str::uuid() }}"><input type="hidden" name="action" value="shipped">
                    <label>Carrier tracking number<input name="tracking_number" required maxlength="160"></label>
                    <label>Tracking link<input type="url" name="tracking_url" maxlength="1000"></label>
                    <button class="button">Confirm shipped</button>
                </form>
            @else<p class="preserve-lines">Use the item’s agreed terms to resolve this pickup with the marketplace team. {{ $record->terms['terms'] }}</p>@endif
        </article>
    @empty<p>No other arrangements require your attention.</p>@endforelse
    {{ $resolutions->links('marketplace.partials.pagination') }}
</div>
@endsection
