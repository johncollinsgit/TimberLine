@php
    $market = $event;
    $cancelled = ($announcements['selected']['type'] ?? null) === 'cancelled';
    $start = $market->starts_at->timezone($market->timezone);
    $end = $market->ends_at->timezone($market->timezone);
    $span = $start->isSameDay($end)
        ? $start->copy()->utc()->format('Ymd\THis\Z').'/'.$end->copy()->utc()->format('Ymd\THis\Z')
        : $start->format('Ymd').'/'.$end->copy()->addDay()->format('Ymd');
    $calendar = http_build_query(['action'=>'TEMPLATE','text'=>$market->name,'dates'=>$span,'location'=>$market->address,'details'=>route('marketplace.public.markets.show',$market->slug)]);
@endphp
<div class="market-tools">
    @if(!$cancelled && $end->isFuture())
        @if($market->makers->isNotEmpty())
            <a href="{{ route('marketplace.public.markets.shop', $market->slug) }}">Shop this market</a>
        @endif
        @include('marketplace.plus.save')
        <a href="https://calendar.google.com/calendar/render?{{ $calendar }}">Add to Google Calendar</a>
    @endif
    @if($pastDate)
        @include('marketplace.partials.market-recap')
    @else
        <a href="{{ route('marketplace.public.community.index', ['market'=>$market->slug]) }}">Organizer posts &amp; photos</a>
    @endif
    @if(!$claimed && $end->isFuture())
        <a href="{{ route('marketplace.public.organizer.setup', ['claim_market'=>$market->id]) }}">Claim this market</a>
    @endif
</div>
@if(!$cancelled && !$pastDate && $market->pickup_location_id)
    <details class="pickup-info"><summary>Reserve for event pickup</summary>
        @include('marketplace.partials.event-pickup-details')
        @forelse($pickupOffers as $offer)
            <p><a href="{{ route('marketplace.public.product', $offer->listing->slug) }}#event-pickup-{{ $offer->id }}">{{ $offer->listing->title }}</a><br>
                <small>{{ $offer->maker->name }} · {{ \App\Services\Marketplace\EventBooths::label($offer->maker->pivot->booth) }}</small></p>
            @include('marketplace.pickup.deadline', ['until' => app(\App\Services\Marketplace\EventPickupOffers::class)->offerCutoff($offer)->copy()->timezone($market->timezone)])
        @empty
            <p>No maker items are accepting reservations for this date.</p>
        @endforelse
    </details>
@endif
