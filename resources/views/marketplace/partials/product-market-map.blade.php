<section class="product-market-section" aria-labelledby="product-market-heading" data-product-markets @include('marketplace.partials.map-provider')>
    <div class="heading-row">
        <div>
            <h2 id="product-market-heading">Find {{ $maker->name }} at a market</h2>
            <p>Explore the dates and places where you can meet this maker.</p>
        </div>
        <a class="text-link" href="{{ route('marketplace.public.markets') }}">Explore all markets</a>
    </div>
    @if($markets->isNotEmpty())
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
                            @if($market->source?->latitude !== null && $market->source?->longitude !== null)
                                <button type="button" data-show-market hidden>Show on map</button>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
            <div class="product-market-map" data-product-market-map aria-label="Map of markets attended by {{ $maker->name }}"></div>
        </div>
    @else
        <p>{{ $maker->name }} has no upcoming market dates listed. Follow the maker for updates.</p>
    @endif
</section>
