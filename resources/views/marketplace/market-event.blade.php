@extends('marketplace.layout')
@section('title', $market->name)
@section('public-share')
    @include('marketplace.partials.market-date-share', ['sharedDate' => $market, 'shareCover' => app(\App\Services\Marketplace\MarketCovers::class)->display($market, 'card')])
@endsection
@if($basketPreview ?? false)
    @push('head')<link rel="stylesheet" href="/images/marketplace/basket/event.css">@endpush
@endif
@push('head')<link rel="stylesheet" href="/images/marketplace/basket/market-profile.css">@endpush
@section('content')
<article class="page-shell event-guide market-profile">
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
        $trMarket = $market->source?->venue_slug === \App\Services\Marketplace\TravelersRest::VENUE;
        $hasHistory = !empty($history['rows']);
        $weatherUpdate = $canVisit ? app(\App\Services\Marketplace\MarketWeather::class)->latest($market) : null;
    @endphp
    <nav class="profile-trail" aria-label="Market navigation">
        <a href="{{ route('marketplace.public.markets') }}">← All markets</a>
        @if($venue)<a href="{{ route('marketplace.public.markets.venue', $market->source->venue_slug) }}">{{ $venue['name'] }}</a>@endif
    </nav>
    @if($weatherUpdate)
        <p class="notice" role="status"><strong>Weather update</strong> {{ $weatherUpdate->payload['body'] }}</p>
    @endif
    <div class="profile-lead">
        <div class="profile-intro">
            @if($market->hasCancellationNotice)<p class="notice" role="status">This market date is cancelled.</p>
            @elseif($pastDate)<p class="profile-state">Past market</p>@endif
            <h1>{{ $market->name }}</h1>
            <div class="profile-when">
                @if($start->isSameDay($end))
                    <time datetime="{{ $start->toIso8601String() }}">{{ $start->format('l, F j, Y') }}</time>
                    <span>{{ $start->format('g:i a') }}–<time datetime="{{ $end->toIso8601String() }}">{{ $end->format('g:i a T') }}</time></span>
                @else
                    {{ $market->dateLabel() }}
                @endif
            </div>
            @if(filled($market->address))
                <p class="profile-address">
                    @if($canVisit)
                        <a href="#visit-title">
                            <svg aria-hidden="true" width="17" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                            {{ $market->address }}
                        </a>
                    @else
                        {{ $market->address }}
                    @endif
                </p>
            @endif
            @if($basketPreview ?? false)
                @include('marketplace.partials.basket-market-blurb', ['about' => $market->description])
            @elseif($market->description)<p class="preserve-lines">{{ $market->description }}</p>@endif
            <div class="profile-actions">
                @if($canVisit && $roster->isNotEmpty())
                    <a class="button compact" href="{{ route('marketplace.public.markets.shop',$market->slug) }}">Shop this market</a>
                @endif
                @if($boothFinder)<a class="button secondary" href="#directory">Find a booth</a>@endif
                @if($hasHistory)<a class="button {{ $roster->isNotEmpty() ? 'secondary' : '' }}" href="#past-makers">Past makers · {{ count($history['rows']) }}</a>@endif
                @if($canVisit)
                    @php($planner = app(\App\Services\Marketplace\MarketplaceAccess::class)->identity(request()))
                    @include('marketplace.partials.going', ['going'=>$planner && DB::table('marketplace_market_rsvps')->where(['identity_id'=>$planner->id,'market_id'=>$market->id])->exists()])
                    @if(!$hasHistory || blank($market->address))
                        <a class="button secondary" href="#visit-title">Plan your visit</a>
                    @endif
                @endif
            </div>
        </div>
        @include('marketplace.partials.event-cover', ['size' => 'hero', 'profileCover' => true])
    </div>
    <div class="event-guide-body">
        <aside class="event-visit" aria-labelledby="visit-title">
            <h2 id="visit-title">{{ $market->hasCancellationNotice ? 'Canceled date' : ($pastDate ? 'Past market' : 'Plan your visit') }}</h2>
            @if($pastDate)
                @include('marketplace.partials.market-recap')
            @elseif($canVisit && ($basketPreview ?? false))
                @include('marketplace.partials.basket-market-location')
            @elseif($canVisit && filled($market->address))
                <a class="button" href="https://www.google.com/maps/dir/?api=1&amp;destination={{ rawurlencode($market->address) }}">Get directions</a>
            @endif
            @if($canVisit && !empty($venue['visit']))
                <details class="profile-tips">
                    <summary>Parking &amp; accessibility</summary>
                    @foreach($venue['visit'] as $key => $note)
                        <p><strong>{{ \App\Services\Marketplace\MarketPages::VISIT_LABELS[$key] }}</strong> {{ $note }}</p>
                    @endforeach
                </details>
            @endif
            @if($trMarket)<a class="text-link" href="{{ route('marketplace.public.tr') }}">Explore the TR maker directory and map</a>@endif
            @unless($pastDate) @include('marketplace.plus.save') @endunless
            @if($canVisit)
                <a class="text-link" rel="external" href="https://calendar.google.com/calendar/render?{{ $calendar }}">Add to Google Calendar</a>
            @endif
            @if($basketPreview ?? false)
                @include('marketplace.applications.event-action', ['market' => $market])
            @endif
            @if($market->source?->external())
                <div class="event-reference">
                    <a class="text-link" href="{{ $market->source->source_url }}" rel="external">Official event information</a>
                    <small>Last checked <time datetime="{{ $market->source->verified_on }}">{{ \Illuminate\Support\Carbon::parse($market->source->verified_on)->format('M j, Y') }}</time></small>
                </div>
            @endif
        </aside>
        <div class="event-story">
            @if(!$pastDate && str_starts_with($market->source?->source_key ?? '', 'village:2026-12-'))
                <p>The organizer announced extended hours starting Friday, December 11. <a class="text-link" href="https://www.instagram.com/p/DglyaIxOjhT/">Check the latest market hours</a>.</p>
            @endif
            @unless($pastDate || ($basketPreview ?? false) || $market->hasCancellationNotice)
                @include('marketplace.applications.invitation', ['market' => $market])
            @endunless
            @if($roster->isNotEmpty() || (!$pastDate && $market->pickup_location_id && !$market->hasCancellationNotice))
            <section class="panel" id="directory" tabindex="-1"><h2>{{ $pastDate ? 'Past listings' : 'Meet the makers' }} · {{ $start->format('M j') }}</h2>
                @if($boothFinder)
                    @push('head')<link rel="stylesheet" href="/images/marketplace/basket/booth-search.css">@endpush
                    <div data-booth-search hidden>
                        <input type="search" aria-label="Search maker or booth" placeholder="Maker or booth">
                        <p data-no-booths role="status" hidden>No makers match that search.</p>
                    </div>
                    <script type="module" src="/images/marketplace/basket/booth-search.js"></script>
                @endif
                <div data-booth-results>
                    @foreach($roster as $maker)
                        @php($label = \App\Services\Marketplace\EventBooths::label($maker->pivot->booth))
                        <a class="board-maker" @if($focusedMaker?->is($maker)) data-focused-maker @endif
                            @if($boothFinder) data-booth="{{ $label !== 'Booth pending' ? $label : '' }}" @endif
                            href="{{ route('marketplace.public.maker', $maker->slug) }}">@include('marketplace.partials.craft-avatar')<span><strong>{{ $maker->name }}</strong>@unless($pastDate || $market->hasCancellationNotice)<small>{{ $label }}</small>@endunless</span></a>
                    @endforeach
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
            @elseif($canVisit)
                <p class="profile-pending" id="directory">Lineup pending · {{ $start->format('M j') }}</p>
            @endif
            @include('marketplace.partials.past-makers')
            @if($otherDates->isNotEmpty())
                <nav class="profile-dates" aria-label="More market dates">
                    <h2>More dates</h2>
                    @foreach($otherDates as $date)
                        <a href="{{ route('marketplace.public.markets.show', $date->slug) }}">{{ $date->starts_at->timezone($date->timezone)->format('D, M j') }}</a>
                    @endforeach
                </nav>
            @endif
            <div class="profile-community">
                @include('marketplace.partials.event-discussion', ['event' => $market, 'weatherInHeader' => true])
                @unless($pastDate)
                    <a class="text-link" href="{{ route('marketplace.public.community.index', ['market' => $market->slug]) }}">Organizer posts &amp; photos</a>
                @endunless
                @if($pastDate && $roster->isEmpty() && !$hasHistory)<a class="button secondary" href="{{ route('marketplace.public.makers') }}">Find makers</a>@endif
                @if(str_starts_with($market->source?->source_key ?? '', 'pendleton:christkindlmarkt-'))<a class="text-link" href="https://www.townofpendleton.org/Community-Life/Public-Events/Christkindlmarkt">Browse the town’s market photo gallery</a>@endif
            </div>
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
