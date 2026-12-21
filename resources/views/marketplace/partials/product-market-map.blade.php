@if($markets->isNotEmpty())
    @push('head') @vite('resources/js/marketplace-map.js') @endpush
    <section class="product-market-section" aria-labelledby="product-market-heading" data-product-markets @include('marketplace.partials.map-provider')>
        <div class="heading-row">
            <h2 id="product-market-heading">Upcoming markets</h2>
            <a class="button secondary" href="{{ route('marketplace.public.markets') }}">All markets</a>
        </div>
        <div class="product-market-explorer">
            <div class="product-market-list" aria-label="Upcoming markets for {{ $maker->name }}">
                @foreach($markets as $market)
                    <article class="product-market-card" data-product-market
                        @if($market->source?->latitude !== null && $market->source?->longitude !== null)
                            data-lat="{{ $market->source->latitude }}" data-lng="{{ $market->source->longitude }}"
                        @endif>
                        @include('marketplace.partials.event-cover', ['size' => 'card'])
                        <div>
                            <time datetime="{{ $market->starts_at->toIso8601String() }}">{{ $market->dateLabel() }}</time>
                            <h3><a data-market-link href="{{ route('marketplace.public.markets.show', $market->slug) }}">{{ $market->name }}</a></h3>
                            <p>{{ $market->address }}</p>
                            <a class="market-open" href="{{ route('marketplace.public.markets.show', $market->slug) }}" aria-label="View {{ $market->name }}">View market</a>
                            @if($market->source?->latitude !== null && $market->source?->longitude !== null)
                                <button type="button" data-show-market hidden>Show on map</button>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
            <div class="product-market-map" data-product-market-map aria-label="Map of markets attended by {{ $maker->name }}"></div>
        </div>
    </section>
@endif
