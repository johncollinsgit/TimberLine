@extends('marketplace.layout')
@section('title', 'Markets')
@push('head') @vite('resources/js/marketplace-map.js') @endpush
@section('content')
<div class="page-shell market-discovery" data-market-directory @include('marketplace.partials.map-provider') data-default-bounds='@json(config("marketplace.discovery_bounds"))'>
    <header class="heading-row"><div><h1>Markets</h1><p>Find your next Saturday stop or plan a weekend trip.</p></div>
        <a class="button compact secondary" href="{{ route('marketplace.public.organizer.setup') }}">List or claim a market</a>
    </header>
    <form class="market-discovery-search" method="get" action="{{ route('marketplace.public.markets') }}" role="search">
        @foreach(request()->only(['maker', 'south', 'north', 'west', 'east', 'area', 'near', 'distance']) as $field => $value)
            <input type="hidden" name="{{ $field }}" value="{{ $value }}">
        @endforeach
        <label for="market-search">Find a market</label>
        <div><input id="market-search" type="search" name="q" maxlength="160" value="{{ request('q') }}" placeholder="Market name, maker or town"></div>
        <label for="market-day">Visit on</label>
        <div><input type="date" id="market-day" name="day" min="{{ now('America/New_York')->toDateString() }}" value="{{ $filters['day'] ?? '' }}"><button class="button compact">Search markets</button></div>
    </form>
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
        <a href="{{ route('marketplace.public.markets.venue', 'travelers-rest-farmers-market') }}">Travelers Rest Farmers Market</a>
    </nav>
    <div class="market-discovery-summary">
        <strong>{{ $markets->total() }} {{ Str::plural('date', $markets->total()) }}{{ !empty($filters['distance']) ? ' within '.$filters['distance'].' mi' : '' }}@if(!empty($filters['day'])) on {{ \Illuminate\Support\Carbon::parse($filters['day'])->format('M j, Y') }}@endif</strong>
        @if(request()->hasAny(['q', 'area', 'maker', 'south', 'market', 'day']))
            <a class="text-link" href="{{ route('marketplace.public.markets') }}">Clear filters</a>
        @endif
    </div>
    <nav class="map-switch" aria-label="Market display" hidden><button type="button" data-list-view aria-pressed="true">List</button><button type="button" data-map-view aria-pressed="false">Map</button></nav>
    @include('marketplace.partials.market-stops')
    <div class="market-explorer">
        <section class="market-results" aria-label="Upcoming market dates" data-market-list>
            @forelse($markets as $market)
                @php($start = $market->starts_at->timezone($market->timezone))
                <article class="market-result" id="market-{{ $market->id }}" data-market-card
                    data-event-end="{{ $market->ends_at->timezone($market->timezone)->toIso8601String() }}"
                    data-visit-hours="{{ $start->format('D, M j, Y · g:i a') }}–{{ $market->ends_at->timezone($market->timezone)->format('g:i a T') }}"
                    @unless($start->isSameDay($market->ends_at->timezone($market->timezone))) data-range="{{ $market->dateLabel() }}" @endunless
                    @if($market->source?->latitude !== null && $market->source?->longitude !== null)
                        data-lat="{{ $market->source->latitude }}" data-lng="{{ $market->source->longitude }}"
                    @endif>
                    @include('marketplace.partials.event-cover', ['size' => 'card'])
                    <time class="eyebrow" datetime="{{ $start->toIso8601String() }}" data-date>{{ $market->dateLabel() }}</time>
                    <h2><a data-event-link href="{{ route('marketplace.public.markets.show', $market->slug) }}">{{ $market->name }}</a></h2>
                    <p data-event-address>{{ $market->address }}</p>
                    @if($market->makers->isNotEmpty())
                        <p>Meet @foreach($market->makers as $maker)<a class="text-link" href="{{ route('marketplace.public.maker', $maker->slug) }}">{{ $maker->name }}</a>{{ $loop->last ? '.' : ', ' }}@endforeach</p>
                    @endif
                    <div class="inline-actions"><a class="button compact secondary" href="{{ route('marketplace.public.markets.show', $market->slug) }}">Event details</a>
                        <button type="button" class="button compact secondary" data-add-stop hidden>Add stop</button>
                        <button type="button" class="text-button" data-open-stops hidden>View plan</button>
                        @if($market->source?->latitude !== null && $market->source?->longitude !== null)<button type="button" class="text-button" data-locate hidden>Show on map</button>@endif
                    </div>
                </article>
            @empty
                <div class="craft-empty"><h2>No upcoming markets in this view</h2>
                    <a class="text-link" href="{{ route('marketplace.public.markets', ['area' => 'all']) }}">See all markets</a>
                </div>
            @endforelse
            {{ $markets->links('marketplace.partials.pagination') }}
        </section>
        <aside class="market-map-panel" aria-label="Market locations" hidden>
            <div class="market-map-canvas" data-market-map aria-label="Map of upcoming market locations"></div>
            <div class="market-map-tools"><button type="button" class="button compact" data-search-area>Search this map area</button>
                <button type="button" class="button compact secondary" data-fit-events>Fit all pins</button></div>
            <p class="fine-print" data-map-status role="status">Pins show dates on this page. Move the map and select “Search this map area” to find more.</p>
        </aside>
    </div>
</div>
@endsection
