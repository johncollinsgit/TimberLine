@extends('marketplace.layout')
@section('title', 'Markets')
@push('head') @vite('resources/js/marketplace-map.js') @endpush
@section('content')
<div class="page-shell market-discovery" data-market-directory>
    <header class="heading-row"><div><h1>Markets</h1><p>Upcoming markets, craft shows and pop-ups in the Upstate and beyond.</p></div>
        <a class="text-link" href="{{ route('marketplace.public.markets.venue', 'travelers-rest-farmers-market') }}">Travelers Rest Farmers Market</a>
    </header>
    @if(request()->hasAny(['maker', 'market', 'south']))
        <p><a class="text-link" href="{{ route('marketplace.public.markets') }}">See all upcoming markets</a></p>
    @endif
    <nav class="map-switch" aria-label="Market display" hidden><button type="button" data-list-view aria-pressed="true">List</button><button type="button" data-map-view aria-pressed="false">Map</button></nav>
    <div class="market-explorer">
        <section class="market-results" aria-label="Upcoming market dates" data-market-list>
            @forelse($markets as $market)
                @php($start = $market->starts_at->timezone($market->timezone))
                <article class="market-result" id="market-{{ $market->id }}" data-market-card
                    @if($market->source?->latitude !== null && $market->source?->longitude !== null)
                        data-lat="{{ $market->source->latitude }}" data-lng="{{ $market->source->longitude }}"
                    @endif>
                    @if($market->image_url)<img src="{{ $market->image_url }}" alt="" loading="lazy" class="market-cover">@endif
                    <time class="eyebrow" datetime="{{ $start->toIso8601String() }}" data-date>{{ $start->format('D, M j, Y · g:i a T') }}</time>
                    <h2><a data-event-link href="{{ route('marketplace.public.markets.show', $market->slug) }}">{{ $market->name }}</a></h2>
                    <p>{{ $market->address }}</p>
                    @if($market->makers->isNotEmpty())
                        <p>Meet @foreach($market->makers as $maker)<a class="text-link" href="{{ route('marketplace.public.maker', $maker->slug) }}">{{ $maker->name }}</a>{{ $loop->last ? '.' : ', ' }}@endforeach</p>
                    @endif
                    <div class="inline-actions"><a class="text-link" href="{{ route('marketplace.public.markets.show', $market->slug) }}">Event details</a>
                        @if($market->source?->latitude !== null && $market->source?->longitude !== null)<button type="button" class="text-button" data-locate hidden>Show on map</button>@endif
                    </div>
                </article>
            @empty
                <div class="craft-empty"><h2>No upcoming markets{{ request()->filled('south') ? ' in this area' : '' }}</h2>
                    <a class="text-link" href="{{ request()->filled('south') ? route('marketplace.public.markets') : route('marketplace.public.shop') }}">{{ request()->filled('south') ? 'Clear map area' : 'Browse the shop' }}</a>
                </div>
            @endforelse
            {{ $markets->links('marketplace.partials.pagination') }}
        </section>
        <aside class="market-map-panel" aria-label="Market locations" hidden>
            <div class="market-map-canvas" data-market-map aria-label="Map of upcoming market locations"></div>
            <div class="market-map-tools"><button type="button" class="button compact" data-search-area>Search this map area</button></div>
            <p class="fine-print" data-map-status role="status">Pins show verified locations for dates on this page.</p>
        </aside>
    </div>
</div>
@endsection
