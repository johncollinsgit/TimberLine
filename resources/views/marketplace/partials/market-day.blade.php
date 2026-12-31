@php
    $art = '/images/marketplace/market-day/';
    $photos = $collections->sortByDesc(fn ($c) => filled($c['photo']));
    $open = $offers->isNotEmpty();
    $marketLink = $market ? route('marketplace.public.markets.show', $market->slug) : route('marketplace.public.markets');
    $followCount = $lineup->whereIn('id', $followed)->count();
    $singleCutoff = $deadlines->unique(fn ($date) => $date->timestamp)->count() === 1;
@endphp
@if($selectedMarket)
    <section class="day-scene" aria-labelledby="day-name">
        <div class="day-hero">
            <img src="{{ $art }}market.webp" alt="" fetchpriority="high" class="day-art">
            <div class="day-copy">
                <div class="day-kicker">{{ $market?->pickupWindow() ?? $marketBrand::name() }}</div>
                <h1 id="day-name">{{ $market?->name ?? 'Shop local makers' }}</h1>
                @if($open)
                    <p>@if($singleCutoff)Order by <strong>{{ $deadlines->first()->format('D, M j · g:i a T') }}</strong> for pickup.@else Pickup deadlines vary by item. @endif</p>
                @elseif($market)
                    <p>{{ $market->address }}</p>
                @endif
                <div class="day-actions">
                    @if($open)
                        <a class="day-primary" href="{{ route('marketplace.public.markets.shop', $market->slug) }}">Shop for pickup</a>
                    @else
                        <a class="day-primary" href="#all-products">Shop handmade</a>
                    @endif
                    <a class="day-secondary" href="{{ $marketLink }}" @if($dates->count()>1) data-day-open="day-dates" @endif>{{ $dates->count()>1 ? 'Change market' : ($market ? 'Market details' : 'Find markets') }}</a>
                </div>
            </div>
            <button type="button" data-day-mute class="day-primary day-icon" aria-label="Mute music" title="Mute music" hidden>
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M3 9h4l5-4v14l-5-4H3zM16 8a6 6 0 0 1 0 8m3-11a10 10 0 0 1 0 14"/>
                </svg>
            </button>
        </div>
        @if($lineup->isNotEmpty())
            @include('marketplace.partials.market-day-lineup')
        @elseif($market)
            <div class="day-strip day-details">
                <a href="{{ $marketLink }}">Market details</a>
                <a href="{{ route('marketplace.public.makers') }}">Meet the makers</a>
                <a href="{{ route('marketplace.public.markets') }}">All markets</a>
            </div>
        @endif
    </section>
@else
    <div class="collection-stage">
        @include('marketplace.partials.shop-collections')
        <button type="button" data-day-mute class="day-primary day-icon" aria-label="Mute music" title="Mute music" hidden>
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M3 9h4l5-4v14l-5-4H3zM16 8a6 6 0 0 1 0 8m3-11a10 10 0 0 1 0 14"/>
            </svg>
        </button>
    </div>
@endif
@if($highlight)
    @include('marketplace.partials.market-day-feature')
@endif
@if($marketPicks->isNotEmpty())
    @include('marketplace.partials.shop-discovery')
@endif
@if($shelves)
    <section class="day-block">
        <div class="day-heading">
            <h2>For you</h2>
            <div class="day-tabs" role="group" aria-label="Your products">
                @foreach($shelves as $name => $items)
                    <button aria-controls="day-{{ Str::slug($name) }}" aria-pressed="{{ $loop->first ? 'true':'false' }}">{{ $name }}</button>
                @endforeach
            </div>
        </div>
        @foreach($shelves as $name => $items)
            <div id="day-{{ Str::slug($name) }}" class="day-personal" @if(!$loop->first) hidden @endif>
                @foreach($items as $tile)
                    <a href="{{ $tile['url'] }}">
                        @isset($tile['photo'])<img loading="lazy" src="{{ $tile['photo'] }}" alt="">@endisset
                        <span><strong>{{ $tile['title'] }}</strong><small>{{ $tile['caption'] ?? $tile['maker']->name }}</small></span>
                        @isset($tile['price'])<b>{{ !empty($tile['from']) ? 'From ' : '' }}&#36;{{ number_format($tile['price']/100,2) }}</b>@endisset
                    </a>
                @endforeach
            </div>
        @endforeach
    </section>
@endif
@if($clips->isNotEmpty())
    <section class="day-block">
        <div class="day-heading"><h2>Maker Clips</h2><a class="day-soft" href="{{ route('marketplace.public.watch.clips') }}">Play all</a></div>
        <div class="day-grid">
            @foreach($clips->take(4) as $clip)
                <a class="day-clip" href="{{ route('marketplace.public.watch.show',$clip->id) }}#clip-{{ $clip->id }}">
                    <img src="{{ route('marketplace.public.watch.poster',$clip->id) }}" alt="" loading="lazy">
                    <span aria-hidden="true">▶</span><strong>{{ $clip->title }}</strong>
                </a>
            @endforeach
        </div>
    </section>
@endif
@unless($selectedMarket)
    <section class="day-block shop-gifts">
        <h2>Gift finder</h2>
        <div class="day-actions">
            @foreach([25,50,100] as $cap)
                <a class="day-secondary" href="{{ route('marketplace.public.shop', ['budget'=>$cap]) }}">Up to &#36;{{ $cap }}</a>
            @endforeach
            <button class="day-soft" data-day-open="day-gifts">More filters</button>
        </div>
    </section>
@endunless
@if(!$selectedMarket && $market)
    <section class="day-block shop-upcoming" id="nearby-markets" aria-label="Upcoming markets">
        <div class="day-heading"><h2>{{ $area === 'all' ? 'Upcoming markets' : 'Markets in '.$regions[$area] }}</h2><a class="day-soft" href="{{ route('marketplace.public.markets') }}">All markets</a></div>
        <div class="shop-dates">
            @foreach($nearby as $date)
                <article>
                    <a href="{{ route('marketplace.public.markets.show', $date->slug) }}">
                        <time datetime="{{ $date->starts_at->toIso8601String() }}">{{ $date->starts_at->copy()->timezone($date->timezone)->format('M') }}<b>{{ $date->starts_at->copy()->timezone($date->timezone)->format('j') }}</b></time>
                        <span><strong>{{ $date->name }}</strong><small>{{ $date->dateLabel() }}</small></span>
                    </a>
                    @if($shopIdentity)
                        <form method="post" action="{{ route('marketplace.public.market-life.save', $date->id) }}">
                            @csrf
                            @if($savedDates->contains($date->id))
                                <a class="day-icon" aria-label="Saved {{ $date->name }}" href="{{ route('marketplace.public.market-life') }}">✓</a>
                            @else
                                <button class="day-icon" aria-label="Save {{ $date->name }}"><svg width="18" height="20" viewBox="0 0 18 20" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M3 2h12v16l-6-4-6 4z"/></svg></button>
                            @endif
                        </form>
                    @endif
                </article>
            @endforeach
        </div>
        @if($lineup->isNotEmpty())
            <h3>{{ $market->name }}</h3>
            @include('marketplace.partials.market-day-lineup')
        @endif
    </section>
@endif
@if($open)
    <section class="day-block">
        <div class="day-heading"><h2>Fresh for {{ $market->starts_at->copy()->timezone($market->timezone)->format('l') }}</h2>
            <a href="{{ route('marketplace.public.markets.shop', $market->slug) }}" class="day-soft">Shop for pickup</a>
        </div>
        <div class="day-grid">
            @foreach($offers->take(4) as $offer)
                <a href="{{ route('marketplace.public.product',$offer->listing->slug) }}#event-pickup-{{ $offer->id }}" class="day-item">
                    <img src="{{ $offer->listing->images[0] ?? $offer->maker->avatarUrl() ?? $marketBrand::mark() }}" alt="" loading="lazy">
                    <strong>{{ $offer->listing->title }} {{ $offer->listing->variant_label }}</strong>
                    <b>&#36;{{ number_format($offer->listing->price_cents/100,2) }}</b>
                    <small>{{ $offer->maker->name }}</small>
                    <small>Order by {{ $deadlines[$offer->id]->format('M j · g:i a T') }}</small>
                    <span class="day-soft">{{ $offer->kind === 'resellable' ? 'Review pickup' : 'Ask maker first' }}</span>
                </a>
            @endforeach
        </div>
    </section>
@endif
@include('marketplace.partials.market-day-dialogs')
