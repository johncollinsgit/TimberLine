@php
    $start = $market->starts_at->timezone($market->timezone);
    $end = $market->ends_at->timezone($market->timezone);
    $cover = app(\App\Services\Marketplace\MarketCovers::class)->display($market, 'card');
    $sourcePost = app(\App\Services\Marketplace\MarketCovers::class)->instagram($market);
    $venueSlug = app(\App\Services\Marketplace\MarketPages::class)->venue($market);
    $venueLink = $venueSlug ? app(\App\Services\Marketplace\MarketFollows::class)->profile($venueSlug) : null;
    $art = $cover['scope'] === 'artwork';
    $image = $art ? '/images/marketplace/welcome/'.['market','makers-meadow','maker','blue-ridge'][$market->id % 4].'.webp' : $cover['src'];
    $dateText = $start->isSameDay($end) ? $start->format('D, M j'.($start->isCurrentYear()?'':', Y')) : $market->dateLabel();
@endphp
<div @class(['market-square','finder-row'=>($directoryTile ?? false)])>
    <div class="market-photo-link">
        <img class="market-cover" src="{{ $image }}" alt="{{ $art ? '' : $cover['alt'] }}" width="680" height="425" loading="{{ ($loop->index ?? 2) < 2 ? 'eager' : 'lazy' }}">
        <div class="market-caption">
            @if(($basketPreview ?? false) && ($directoryTile ?? false))
                <time datetime="{{ $start->toIso8601String() }}">{{ $dateText }}@if($start->isSameDay($end)) · <span>{{ $start->format($start->minute ? 'g:i a' : 'g a') }}–{{ $end->format($end->minute ? 'g:i a' : 'g a') }}</span>@endif</time>
            @else
                <time datetime="{{ $start->toIso8601String() }}">{{ $dateText }}@if($directoryTile ?? false) · {{ $start->format($start->minute ? 'g:i a' : 'g a') }}@endif</time>
            @endif
            <h3><a data-event-link href="{{ route('marketplace.public.markets.show', $market->slug) }}">@if($market->hasCancellationNotice)<span class="sr-only">Cancelled · </span>@endif{{ $market->name }}</a></h3>
            @if($venueLink)
                <a class="market-venue-link" href="{{ $venueLink['url'] }}">{{ $venueLink['name'] }}</a>
            @elseif($directoryTile ?? false)
                <span class="finder-place">{{ $market->address }}</span>
            @endif
            @if(($basketPreview ?? false) && ($directoryTile ?? false))
                @if($venueLink && $market->address && $market->address !== $venueLink['name'])
                    <span class="finder-place">{{ $market->address }}</span>
                @endif
                @if(!$market->hasCancellationNotice && filled($market->description))
                    <span class="mb-finder-blurb">{{ Str::limit(Str::squish(strip_tags($market->description)), 130, '…', preserveWords: true) }}</span>
                @endif
            @endif
        </div>
    </div>
    @if(($basketPreview ?? false) && ($directoryTile ?? false))
        <a class="mb-view-market" href="{{ route('marketplace.public.markets.show', $market->slug) }}" aria-label="View market · {{ $market->name }}">View market</a>
    @endif
    @if($market->hasCancellationNotice)
        <span class="market-cancelled">Cancelled</span>
    @elseif(($directoryTile ?? false) && isset($goingIds) && $market->ends_at->isFuture())
        @include('marketplace.partials.going', ['going'=>in_array($market->id, $goingIds)])
    @endif
    @if(($directoryTile ?? false) || ($bulletinTile ?? false) || isset($cover['credit']) || $sourcePost)
    <details class="market-options" name="market-options">
        <summary aria-label="Options for {{ $market->name }}">
            <svg aria-hidden="true" viewBox="0 0 24 24" width="20" height="20" fill="currentColor"><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/></svg>
        </summary>
        <div class="market-menu">
            @if($directoryTile ?? false)
                <div data-date>{{ $market->dateLabel() }}</div>
                <div data-event-address><a href="https://www.google.com/maps/search/?api=1&amp;query={{ rawurlencode($market->address) }}" title="Open in Google Maps" rel="noopener" target="_blank">{{ $market->address }}</a></div>
                @unless($market->hasCancellationNotice)
                    <button type="button" data-add-stop hidden>Add stop</button>
                    <button type="button" data-open-stops hidden>View plan</button>
                @endunless
                @if($market->source?->latitude !== null && $market->source?->longitude !== null)<button type="button" data-locate hidden>Show on map</button>@endif
                @foreach($market->makers as $maker)<a href="{{ route('marketplace.public.maker', $maker->slug) }}">{{ $maker->name }}</a>@endforeach
            @endif
            @if($bulletinTile ?? false)
                <a href="{{ $market->source->source_url }}" rel="external">Official event</a>
                <a href="{{ route('marketplace.public.organizer.setup', ['claim_market' => $market->id]) }}">Claim this market</a>
            @endif
            @if($sourcePost)
                <a href="https://www.instagram.com/{{ $sourcePost['type'] ?? 'p' }}/{{ $sourcePost['post'] }}/" rel="external">View {{ '@'.$sourcePost['handle'] }} on Instagram</a>
            @endif
            @isset($cover['credit'])<small>@include('marketplace.partials.event-credit')</small>@endisset
        </div>
    </details>
    @endif
</div>
