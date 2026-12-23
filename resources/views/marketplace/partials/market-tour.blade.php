@php
    $tourNow = now();
    [$cancelled, $active] = $markets->partition(fn ($market) => $market->hasCancellationNotice);
    [$upcoming, $earlier] = $active->partition(fn ($market) => $market->ends_at->gt($tourNow));
    $artIndex = 0;
    $seasonal = $storeGoods->first(fn ($item) => $item['maker_slug'] === $maker->slug && !empty($item['photo_url']));
    $tourPhotos = $marketArt;
    if ($seasonal && !$photos) {
        $tourPhotos = $marketArt->sortByDesc(fn ($photo) => $photo['src'] === $seasonal['photo_url'])->values();
    }
@endphp
<section class="mm-tour" id="maker-appearances" aria-label="Market dates">
    @if($upcoming->isNotEmpty())
        <div class="mm-tour-heading">
            <h2>Upcoming markets</h2>
            <button id="mm-saved-stops" type="button" aria-pressed="false" hidden>
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h12v18l-6-4-6 4z"/></svg>Saved <span data-saved-count>0</span>
            </button>
        </div>
    @else
        <div class="mm-tour-quiet">
            @if($marketArt->isNotEmpty() && $earlier->isEmpty())<img src="{{ $marketArt->first()['src'] }}" alt="{{ $marketArt->first()['alt'] }}">@endif
            <div><h2>No upcoming dates yet</h2><a class="text-link" href="{{ route('marketplace.public.markets') }}">Explore nearby markets</a></div>
        </div>
    @endif
    @foreach(['upcoming' => $upcoming, 'cancelled' => $cancelled, 'past' => $earlier] as $kind => $group)
        @continue($group->isEmpty())
        @php
            $liveVisit = $kind === 'upcoming';
        @endphp
        @unless($liveVisit)<h2 class="mm-tour-archive">{{ $kind === 'cancelled' ? 'Cancelled dates' : 'Past markets' }}</h2>@endunless
        <div class="mm-tour-grid {{ $liveVisit ? 'mm-tour-next' : 'mm-tour-past' }}">
        @foreach($group as $market)
            @php
                $isFirst = $liveVisit && $loop->first;
                $cover = app(\App\Services\Marketplace\MarketCovers::class)->display($market, $isFirst ? 'hero' : 'card');
                if ($cover['scope'] === 'artwork' && $marketArt->isNotEmpty()) {
                    $cover = $tourPhotos[$artIndex++ % $tourPhotos->count()] + ['scope' => 'maker'];
                }
                $start = $market->starts_at->copy()->tz($market->timezone);
                $end = $market->ends_at->copy()->tz($market->timezone);
                $localNow = $tourNow->copy()->tz($market->timezone);
                $clock = fn ($date) => $date->format($date->minute ? 'g:i a' : 'g a');
                $time = $start->isSameDay($end)
                    ? $start->format('D').' · '.$clock($start).' – '.$clock($end).' '.$end->format('T')
                    : $start->format('M j, g:i a').' – '.$end->format('M j, g:i a T');
                $eventLink = route('marketplace.public.markets.show', $market->slug);
                $appearance = \App\Services\Marketplace\EventBooths::appearanceLink($market, $maker->slug, $market->appearance_booth);
                $isNow = $liveVisit && $start->lte($localNow);
                $city = preg_match('/(?:^|,\s*)([^,]+),\s*([A-Z]{2})(?:\s+\d{5}(?:-\d{4})?)?(?:,\s*USA)?$/u', trim($market->address), $parts)
                    ? trim($parts[1]).', '.$parts[2] : null;
            @endphp
            <article class="mm-stop" @if($liveVisit) data-appearance-id="{{ $market->id }}" @endif>
                <a class="mm-stop-hero" data-photo="{{ $cover['scope'] }}" href="{{ $eventLink }}">
                    <img src="{{ $cover['src'] }}" alt="{{ $cover['alt'] }}" width="900" height="600" loading="{{ $isFirst ? 'eager' : 'lazy' }}">
                    <time class="mm-stop-ticket" datetime="{{ $start->toIso8601String() }}">
                        {{ $start->format('M') }}<strong>{{ $start->format('j') }}</strong>
                        @if(!$liveVisit || $start->year !== $localNow->year)<small>{{ $start->year }}</small>@endif
                    </time>
                    @if($kind === 'cancelled')<span class="mm-stop-now">Cancelled</span>
                    @elseif($isNow || ($liveVisit && $start->isSameDay($localNow)))<span class="mm-stop-now">{{ $isNow ? 'Happening now' : 'Today' }}</span>@endif
                    <div>
                        @if($city)<span class="mm-stop-city">{{ $city }}</span>@endif
                        <h3>{{ $market->name }}</h3>
                        @if($liveVisit)<span class="mm-stop-time">{{ $time }}</span>@endif
                    </div>
                </a>
                @if($liveVisit)
                    <div class="mm-stop-actions">
                        @if($appearance['booth'])
                            <a class="button mm-booth-link" href="{{ $appearance['url'] }}">Find {{ $appearance['booth'] }}</a>
                        @endif
                        @if(filled($market->address))
                            <a class="mm-directions" href="https://www.google.com/maps/dir/?api=1&amp;destination={{ rawurlencode($market->address) }}" title="{{ $market->address }}" aria-label="Directions to {{ $market->address }}">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 10 21 3l-7 18-2-9z"/></svg>Directions
                            </a>
                        @else
                            <a class="mm-directions" href="{{ $eventLink }}">Event details</a>
                        @endif
                        @include('marketplace.partials.appearance-tools')
                    </div>
                @endif
                @isset($cover['credit'])<small class="mm-stop-credit">@include('marketplace.partials.event-credit')</small>@endisset
            </article>
        @endforeach
        </div>
    @endforeach
</section>
