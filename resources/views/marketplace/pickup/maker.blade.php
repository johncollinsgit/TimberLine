@extends('marketplace.layout')
@section('title', 'Event pickup offers')
@push('head')
<style>
.page-shell.pickup-desk{padding-block:1rem;overflow-wrap:anywhere}
.pickup-desk :is(h1,h2){margin:.8rem 0 .55rem;font-size:clamp(1.2rem,4vw,1.5rem);line-height:1.2}
.pickup-desk h1{font-size:clamp(1.45rem,5vw,1.9rem);margin:0}
.pickup-desk .pickup-head,.pickup-desk .offer-date{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}
.pickup-desk .feed-tabs{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));margin:.5rem 0;gap:4px}
.pickup-desk .feed-tabs a{font-size:.85rem;white-space:normal;min-height:44px;display:grid;place-items:center;text-align:center;padding:3px 0}
.pickup-desk #pickup-policy{margin-block:.65rem;padding:.2rem 1rem}
.pickup-desk summary{cursor:pointer;min-height:44px;display:flex;align-items:center;justify-content:space-between;gap:8px;list-style:none}
.pickup-desk summary::-webkit-details-marker{display:none}
.pickup-desk summary::after{content:"";width:9px;height:9px;flex:none;border:solid currentColor;border-width:0 2px 2px 0;transform:translateY(-2px) rotate(45deg)}
.pickup-desk details[open]>summary::after{transform:translateY(2px) rotate(225deg)}
.pickup-desk :is(#offers,#packing,#pickup-policy,#arrangements,#offered){scroll-margin-top:6rem}
.pickup-desk #offers,.pickup-desk .pickup-offer{display:grid;gap:12px;min-width:0}
.pickup-desk #offers{padding:1rem}
.pickup-desk #offers :is(h2,p){margin:0}
.pickup-desk #offers label{display:grid;gap:4px;min-width:0;font-size:.9rem}
.pickup-desk #offers :is(select,textarea){max-width:100%;min-width:0;width:100%;box-sizing:border-box;padding:.55rem;font-size:1rem;min-height:44px}
.pickup-desk .offer-date strong{flex:1 1 13rem}
.pickup-desk .offer-date small{display:block;font-weight:400}
.pickup-desk #offers [hidden]{display:none}
.pickup-desk .button{min-height:44px;border-radius:10px}
.pickup-desk #requests{scroll-margin-top:6rem}
</style>
@endpush
@section('content')
<div class="page-shell narrow pickup-desk">
    <div class="pickup-head">
        <h1>Event pickup</h1>
        <a class="button compact secondary" href="{{ route('marketplace.public.maker.dashboard', $maker->id) }}">{{ $maker->name }}</a>
    </div>
    @include('marketplace.pickup.packing')
    <section class="panel" id="offers">
        <h2>Offer an item for pickup</h2>
        @if($pickupDate)
            <div class="offer-date">
                <strong>{{ $pickupDate->name }}<small>{{ $pickupDate->dateLabel() }}</small></strong>
                @if($markets->count() > 1)
                    <details>
                        <summary>Change date</summary>
                        @foreach($markets as $date)
                            @if(!$date->is($pickupDate))
                                <a class="button compact secondary" href="{{ route('marketplace.public.pickup.maker', ['makerId' => $maker->id, 'market' => $date->id]) }}#offers">{{ $date->name }} · {{ $date->dateLabel() }}</a>
                            @endif
                        @endforeach
                    </details>
                @endif
            </div>
        @endif
        @if($pickupDate && $listings->isNotEmpty())
            <form class="pickup-offer" method="post" action="{{ route('marketplace.public.pickup.offer', $maker->id) }}">
                @csrf
                <input type="hidden" name="enabled" value="1">
                <input type="hidden" name="market_id" value="{{ $pickupDate->id }}">
                <label>Product
                    <select name="listing_id" required>
                        @foreach($listings as $listing)
                            <option value="{{ $listing->id }}" @selected((int) old('listing_id') === $listing->id)>{{ $listing->title }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Item type
                    <select name="kind">
                        <option value="resellable">Resellable</option>
                        <option value="perishable" @selected(old('kind') === 'perishable')>Perishable</option>
                        <option value="personalized" @selected(old('kind') === 'personalized')>Personalized</option>
                    </select>
                </label>
                <label data-custom-terms>Collection and no-show terms for perishable or personalized goods
                    <textarea name="terms" rows="3" maxlength="1500">{{ old('terms') }}</textarea>
                    <small>You approve these requests before payment.</small>
                </label>
                <p class="fine-print" data-standard-terms>{{ \App\Services\Marketplace\EventPickupPolicy::standardTerms($policy) }}</p>
                <button class="button">Opt in and save terms</button>
                <a class="button compact secondary" href="{{ route('marketplace.public.maker.dashboard', ['id' => $maker->id, 'tab' => 'products']) }}">Manage pickup stock</a>
            </form>
            @push('scripts')
            <script>
            (() => {
                const form = document.querySelector('.pickup-offer');
                const sync = () => {
                    const custom = form.elements.kind.value !== 'resellable';
                    form.querySelector('[data-custom-terms]').hidden = !custom;
                    form.querySelector('[data-standard-terms]').hidden = custom;
                    form.elements.terms.disabled = !custom;
                    form.elements.terms.required = custom;
                };
                form.elements.kind.addEventListener('change', sync);
                window.addEventListener('pageshow', sync);
                sync();
            })();
            </script>
            @endpush
        @else
            @if(!$pickupDate)
                <p>{{ request()->has('market') ? 'This date is closed for new reservations.' : 'Pickup opens when you and the organizer confirm a date and the organizer turns on reservations.' }}</p>
                @if($markets->isNotEmpty())
                    <a class="button compact secondary" href="{{ route('marketplace.public.pickup.maker', $maker->id) }}#offers">See open dates</a>
                @else
                    <a class="button compact secondary" href="{{ route('marketplace.public.maker.dashboard', ['id' => $maker->id, 'tab' => 'markets']) }}">My markets</a>
                @endif
            @else
                <p>No eligible products. Check approval, pickup location and prep time for this date.</p>
            @endif
            <a class="button compact" href="{{ route('marketplace.public.maker.dashboard', ['id' => $maker->id, 'tab' => 'products']) }}">Set up products</a>
        @endif
    </section>
    <h2 id="offered">Offered items</h2>
    @forelse($activeOffers as $offer)
        <article class="panel"><strong>{{ $offer->listing->title }}</strong> · {{ $offer->market->name }}
            @php($deadlines = app(\App\Services\Marketplace\EventPickupOffers::class))
            <p>Final quantities by {{ $deadlines->finalCutoff($offer)->copy()->timezone($offer->market->timezone)->format('D, M j, g:i a T') }}</p>
            @include('marketplace.pickup.deadline', ['until' => $deadlines->offerCutoff($offer)->timezone($offer->market->timezone)])
            <form method="post" action="{{ route('marketplace.public.pickup.offer', $maker->id) }}">@csrf
                <input type="hidden" name="enabled" value="0"><input type="hidden" name="market_id" value="{{ $offer->market_id }}"><input type="hidden" name="listing_id" value="{{ $offer->listing_id }}"><input type="hidden" name="kind" value="resellable">
                <button class="button secondary compact">Stop new reservations</button>
            </form>
        </article>
    @empty<p>No event items are open for reservation.</p>@endforelse
    <h2 id="requests">Requests</h2>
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
            @include('marketplace.pickup.work-review', ['pickup' => $record, 'role' => 'maker'])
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
