@extends('marketplace.layout')
@section('title', $market->name)
@section('public-share')
    @include('marketplace.partials.market-date-share', ['sharedDate' => $market, 'shareCover' => app(\App\Services\Marketplace\MarketCovers::class)->display($market, 'card')])
@endsection
@if($basketPreview ?? false)
    @push('head')<link rel="stylesheet" href="/images/marketplace/basket/event.css">@endpush
@endif
@section('content')
<article class="page-shell event-guide">
    <a class="text-link" href="{{ route('marketplace.public.markets') }}">All markets</a>
    @if($market->source?->venue_slug === \App\Services\Marketplace\TravelersRest::VENUE)
        <a class="text-link" href="{{ route('marketplace.public.tr') }}">Explore the TR maker directory and map</a>
    @endif
    @php
        $pastDate = ! $market->ends_at->isFuture();
        $canVisit = !$pastDate && !$market->hasCancellationNotice;
        $boothFinder = \App\Services\Marketplace\EventBooths::canBrowse($market);
        $start = $market->starts_at->timezone($market->timezone);
        $end = $market->ends_at->timezone($market->timezone);
        $dates = $start->isSameDay($end)
            ? $start->copy()->utc()->format('Ymd\THis\Z').'/'.$end->copy()->utc()->format('Ymd\THis\Z')
            : $start->format('Ymd').'/'.$end->copy()->addDay()->format('Ymd');
        $calendar = http_build_query(['action' => 'TEMPLATE', 'text' => $market->name, 'dates' => $dates,
            'location' => $market->address, 'details' => route('marketplace.public.markets.show', $market->slug)]);
    @endphp
    <h1>{{ $market->name }}</h1>
    @if($market->hasCancellationNotice)<p class="notice" role="status">This market date is cancelled.</p>@endif
    @if($basketPreview ?? false)
        @include('marketplace.partials.basket-market-blurb', ['about' => $market->description])
    @endif
    @if($canVisit && $market->makers->isNotEmpty())
        <a class="button compact" href="{{ route('marketplace.public.markets.shop',$market->slug) }}">Shop this market</a>
    @endif
    <div class="event-guide-body">
        <aside class="event-visit" aria-labelledby="visit-title">
            <h2 id="visit-title">{{ $market->hasCancellationNotice ? 'Canceled date' : ($pastDate ? 'Past market' : 'Plan your visit') }}</h2>
            <p><strong>@if($start->isSameDay($end))
                <time datetime="{{ $start->toIso8601String() }}">{{ $start->format('l, F j, Y') }}</time><br>
                {{ $start->format('g:i a') }}–<time datetime="{{ $end->toIso8601String() }}">{{ $end->format('g:i a T') }}</time>
            @else
                {{ $market->dateLabel() }}
            @endif</strong></p>
            @if($pastDate)
                @if(filled($market->address))<p>{{ $market->address }}</p>@endif
                @include('marketplace.partials.market-recap')
            @elseif($market->hasCancellationNotice)
                @if(filled($market->address))<p>{{ $market->address }}</p>@endif
            @elseif($basketPreview ?? false)
                @if(filled($market->address))<p>{{ $market->address }}</p>@endif
                @include('marketplace.partials.basket-market-location')
            @else
                <p>{{ $market->address }}</p>
                <a class="button" href="https://www.google.com/maps/dir/?api=1&amp;destination={{ rawurlencode($market->address) }}">Get directions</a>
            @endif
            @if($boothFinder)<a class="button secondary" href="#directory">Find a booth</a>@endif
            @if($canVisit)
                @php($planner = app(\App\Services\Marketplace\MarketplaceAccess::class)->identity(request()))
                @include('marketplace.partials.going', ['going'=>$planner && DB::table('marketplace_market_rsvps')->where(['identity_id'=>$planner->id,'market_id'=>$market->id])->exists()])
            @endif
            @if($basketPreview ?? false)
                @include('marketplace.applications.event-action', ['market' => $market])
            @endif
            @unless($pastDate) @include('marketplace.plus.save') @endunless
            @if($canVisit)
                <a class="text-link" rel="external" href="https://calendar.google.com/calendar/render?{{ $calendar }}">Add to Google Calendar</a>
            @endif
            @if($market->source?->external())
                <div class="event-reference">
                    <a class="text-link" href="{{ $market->source->source_url }}" rel="external">Official event information</a>
                    <small>Last checked <time datetime="{{ $market->source->verified_on }}">{{ \Illuminate\Support\Carbon::parse($market->source->verified_on)->format('M j, Y') }}</time></small>
                </div>
            @endif
        </aside>
        <div class="event-story">
            @include('marketplace.partials.event-cover', ['size' => 'hero'])
            @include('marketplace.partials.event-discussion', ['event' => $market])
            @if(!$pastDate && str_starts_with($market->source?->source_key ?? '', 'village:2026-12-'))
                <p>The organizer announced extended hours starting Friday, December 11. <a class="text-link" href="https://www.instagram.com/p/DglyaIxOjhT/">Check the latest market hours</a>.</p>
            @endif
            @if(!($basketPreview ?? false) && $market->description)<p class="preserve-lines">{{ $market->description }}</p>@endif
            <div class="inline-actions event-actions">
                @unless($pastDate)
                    <a class="text-link" href="{{ route('marketplace.public.community.index', ['market' => $market->slug]) }}">Organizer posts &amp; photos</a>
                @endunless
                @if(str_starts_with($market->source?->source_key ?? '', 'pendleton:christkindlmarkt-'))<a class="text-link" href="https://www.townofpendleton.org/Community-Life/Public-Events/Christkindlmarkt">Browse the town’s market photo gallery</a>@endif
                @if($venue)<a class="text-link" href="{{ route('marketplace.public.markets.venue', $market->source->venue_slug) }}">{{ $venue['name'] }}</a>@endif
            </div>
            @unless($pastDate || ($basketPreview ?? false) || $market->hasCancellationNotice)
                @include('marketplace.applications.invitation', ['market' => $market])
            @endunless
            <section class="panel" id="directory" tabindex="-1"><h2>Meet the makers</h2>
                @if($boothFinder)
                    @push('head')<link rel="stylesheet" href="/images/marketplace/basket/booth-search.css">@endpush
                    <div data-booth-search hidden>
                        <input type="search" aria-label="Search maker or booth" placeholder="Maker or booth">
                        <p data-no-booths role="status" hidden>No makers match that search.</p>
                    </div>
                    <script type="module" src="/images/marketplace/basket/booth-search.js"></script>
                @endif
                <div data-booth-results>
                    @forelse($roster as $maker)
                        @php($label = \App\Services\Marketplace\EventBooths::label($maker->pivot->booth))
                        <a class="board-maker" @if($focusedMaker?->is($maker)) data-focused-maker @endif
                            @if($boothFinder) data-booth="{{ $label !== 'Booth pending' ? $label : '' }}" @endif
                            href="{{ route('marketplace.public.maker', $maker->slug) }}">@include('marketplace.partials.craft-avatar')<span><strong>{{ $maker->name }}</strong>@unless($pastDate || $market->hasCancellationNotice)<small>{{ $label }}</small>@endunless</span></a>
                    @empty
                        @if($pastDate)<a class="button secondary" href="{{ route('marketplace.public.makers') }}">Find makers</a>
                        @else<p>The maker lineup has yet to be announced.</p>@endif
                    @endforelse
                </div>
                @if(!$pastDate && $market->pickup_location_id && !$market->hasCancellationNotice)
                    <h3>Reserve for event pickup</h3>
                    @include('marketplace.partials.event-pickup-details')
                    @if($pickupOffers->isEmpty())<p>No maker items are accepting reservations for this date.</p>@else
                    <ul>@foreach($pickupOffers as $offer)
                        <li><a class="text-link" href="{{ route('marketplace.public.product', $offer->listing->slug) }}#event-pickup-{{ $offer->id }}">{{ $offer->listing->title }}</a>
                            <small>{{ $offer->maker->name }} · {{ \App\Services\Marketplace\EventBooths::label($offer->maker->pivot->booth) }}</small>
                            @include('marketplace.pickup.deadline', ['until' => app(\App\Services\Marketplace\EventPickupOffers::class)->offerCutoff($offer)->copy()->timezone($market->timezone)])
                        </li>
                    @endforeach</ul>
                    @endif
                @endif
            </section>
        </div>
    </div>
    @if($market->ends_at->isFuture() && ! $market->organizers()->where('status', 'approved')->exists())
        <aside class="event-claim">
            <div>
                <h2>Organizing this market?</h2>
                <p>Claim your market to manage posted dates, vendor spaces and updates.</p>
            </div>
            <a class="button compact secondary" href="{{ route('marketplace.public.organizer.setup', ['claim_market' => $market->id]) }}">Claim this market</a>
        </aside>
    @endif
</article>
@endsection
