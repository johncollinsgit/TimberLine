@extends('marketplace.layout')
@section('title', 'Find a market')
@push('head') @vite('resources/js/marketplace-map.js') @endpush
@if($basketPreview ?? false)
    @push('head')
        <link rel="stylesheet" href="/images/marketplace/basket/finder.css">
    @endpush
@endif
@section('content')
<div class="page-shell market-discovery market-finder" data-market-directory @include('marketplace.partials.map-provider') data-default-bounds='@json(config("marketplace.discovery_bounds"))'>
    <header class="heading-row market-banner"><h1>Find a market</h1>
        <a class="market-create" aria-label="Add your own Market" href="{{ route('marketplace.public.organizer.setup') }}">+ Add market</a>
    </header>
    <form class="market-discovery-search" method="get" action="{{ route('marketplace.public.markets') }}" role="search">
        @foreach(request()->only(['maker', 'south', 'north', 'west', 'east', 'area', 'near', 'distance']) as $field => $value)
            <input type="hidden" name="{{ $field }}" value="{{ $value }}">
        @endforeach
        <label class="sr-only" for="market-search">{{ ($basketPreview ?? false) ? 'Market, maker or town' : 'Find a market' }}</label>
        <input id="market-search" type="search" name="q" maxlength="160" value="{{ request('q') }}" placeholder="{{ ($basketPreview ?? false) ? 'Search' : 'Market, maker or town' }}">
        <label class="market-date-field" for="market-day">
            <span><svg aria-hidden="true" viewBox="0 0 24 24" width="16" height="16" stroke="currentColor" fill="none" stroke-width="2" stroke-linecap="round"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M7 3v4m10-4v4M3 10h18"/></svg>Visit on</span>
            <input type="date" id="market-day" name="day" min="{{ now('America/New_York')->toDateString() }}" value="{{ $filters['day'] ?? '' }}">
        </label>
        <button class="button compact" aria-label="Search markets"><svg aria-hidden="true" viewBox="0 0 24 24" width="20" height="20" stroke="currentColor" fill="none" stroke-width="2" stroke-linecap="round"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg></button>
    </form>
    @if($basketPreview ?? false)
        <div class="mb-finder-tools">
        <details class="mb-locations">
            <summary>@include('marketplace.partials.icon', ['name' => 'pin']) Location</summary>
    @endif
    <div class="market-filters">
    <div class="market-nearby" data-nearby hidden>
        <select aria-label="Search radius" data-radius hidden>
            @foreach(\App\Services\Marketplace\MarketLocation::RADII as $radius)
                <option value="{{ $radius }}" @selected(($filters['distance'] ?? 25) == $radius)>{{ $radius }} mi</option>
            @endforeach
        </select>
        <button type="button" class="text-link" data-near-me hidden>Near me</button>
        <button type="button" class="text-link" data-near-place hidden>Near this address</button>
        <button type="button" class="text-link" data-start-places hidden>Find a place</button>
        <div data-place-search hidden></div>
        <span role="status" data-near-status></span>
    </div>
    <nav class="market-area-links" aria-label="Market area">
        <a href="{{ route('marketplace.public.markets') }}" @if(empty($filters['area']) && !request()->filled('q') && !request()->filled('south')) aria-current="page" @endif>Upstate &amp; nearby</a>
        <a href="{{ route('marketplace.public.markets', ['area' => 'all']) }}" @if(($filters['area'] ?? null) === 'all') aria-current="page" @endif>All markets</a>
    </nav>
    </div>
    @if($basketPreview ?? false)
        </details>
    @endif
    <div class="directory-tools">
        <nav class="map-switch" aria-label="Market display" hidden><button type="button" data-list-view aria-pressed="true"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M4 6h1m4 0h11M4 12h1m4 0h11M4 18h1m4 0h11"/></svg>List</button><button type="button" data-map-view aria-pressed="false"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M3 5l6-2 6 2 6-2v16l-6 2-6-2-6 2zM9 3v16M15 5v16"/></svg>Map</button></nav>
    <div class="market-discovery-summary">
        <strong>{{ $markets->total() }} {{ Str::plural('date', $markets->total()) }}{{ !empty($filters['distance']) ? ' within '.$filters['distance'].' mi' : '' }}@if(!empty($filters['day'])) on {{ \Illuminate\Support\Carbon::parse($filters['day'])->format('M j, Y') }}@endif</strong>
        @if(request()->hasAny(['q', 'area', 'maker', 'south', 'market', 'day']))
            <a class="text-link" href="{{ route('marketplace.public.markets') }}">Clear filters</a>
        @endif
    </div>
    @include('marketplace.partials.market-stops')
    <a class="market-past-link" href="{{ route('marketplace.public.markets.past-makers') }}">
        <svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 4v5h5M3.6 9a9 9 0 1 1 .5 7M12 7v5l3 2"/></svg>
        Find a past maker <span aria-hidden="true">→</span>
    </a>
    </div>
    @if($basketPreview ?? false)
        </div>
    @endif
    <div class="market-explorer">
        <section class="market-results" aria-label="Upcoming market dates" data-market-list>
            @forelse($markets->getCollection()->groupBy(fn ($event) => $event->starts_at->timezone($event->timezone)->toDateString()) as $date => $events)
            <section class="market-day" aria-labelledby="date-{{ $date }}">
                <h2 hidden id="date-{{ $date }}"><time datetime="{{ $date }}">{{ $events->first()->starts_at->timezone($events->first()->timezone)->format('D, M j, Y') }}</time></h2>
                @foreach($events as $market)
                @php($start = $market->starts_at->timezone($market->timezone))
                @php($end = $market->ends_at->timezone($market->timezone))
                <article class="market-result" id="market-{{ $market->id }}" data-market-card
                    @unless($market->hasCancellationNotice) data-event-end="{{ $end->toIso8601String() }}" @endunless
                    data-visit-hours="{{ $start->format('D, M j, Y · g:i a') }}–{{ $end->format('g:i a T') }}"
                    @unless($start->isSameDay($end)) data-range="{{ $market->dateLabel() }}" @endunless
                    @if($market->source?->latitude !== null && $market->source?->longitude !== null)
                        data-lat="{{ $market->source->latitude }}" data-lng="{{ $market->source->longitude }}"
                    @endif>
                    @include('marketplace.partials.market-square', ['directoryTile'=>true])
                </article>
                @endforeach
            </section>
            @empty
                <div class="craft-empty"><h2>No upcoming markets in this view</h2>
                    <a class="text-link" href="{{ route('marketplace.public.markets', ['area' => 'all']) }}">See all markets</a>
                </div>
            @endforelse
            {{ $markets->links('marketplace.partials.pagination') }}
        </section>
        @if($basketPreview ?? false)
            @foreach($extraPins ?? [] as $pin)
                <div hidden data-extra-pin data-lat="{{ $pin->source->latitude }}" data-lng="{{ $pin->source->longitude }}">
                    <a data-event-link href="{{ route('marketplace.public.markets.show', $pin->slug) }}">@if($pin->hasCancellationNotice)Cancelled · @endif{{ $pin->name }}</a>
                    <span data-date>{{ $pin->dateLabel() }}</span>
                </div>
            @endforeach
        @endif
        <aside class="market-map-panel" aria-label="Market locations" hidden>
            <div class="market-map-canvas" data-market-map aria-label="Map of upcoming market locations"></div>
            <div class="market-map-tools"><button type="button" class="button compact" data-search-area>Search this map area</button>
                <button type="button" class="button compact secondary" data-fit-events>Fit all pins</button></div>
            <p class="fine-print" data-map-status role="status">@if($basketPreview ?? false)Select a pin for market dates.@else Pins show dates on this page. Move the map and select “Search this map area” to find more.@endif</p>
        </aside>
    </div>
    @unless($markets->getCollection()->contains('source.venue_slug', \App\Services\Marketplace\TravelersRest::VENUE))
        <div class="inline-actions">
            <a class="text-link" href="{{ route('marketplace.public.tr') }}">Travelers Rest Farmers Market</a>
        </div>
    @endunless
</div>
@endsection
