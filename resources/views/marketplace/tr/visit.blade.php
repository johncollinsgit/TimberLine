@php
    $directions = 'https://www.google.com/maps/dir/?api=1&destination='.rawurlencode($profile['address']);
    $showDirections = !($pastDate ?? false) && (!($basketEvent ?? false) || filled($profile['address']));
@endphp
<div class="inforow"><svg><use href="#pin"/></svg><div>
    @if($profile['place'] !== $profile['address'])<strong>{{ $profile['place'] }}</strong>@endif
    <p>{{ $profile['address'] }}</p>
    @if(!$event?->hasCancellationNotice && ($showDirections || ($boothFinder ?? false)))
        <div class="visit-wayfinding">
            @if($showDirections)<a target="_blank" rel="noopener" href="{{ $directions }}">Get directions</a>@endif
            @if($boothFinder ?? false)<a href="#directory" data-find-booth>Find a booth</a>@endif
        </div>
    @endif
</div></div>
@if($isTr)
    <div class="inforow"><svg><use href="#tenticon"/></svg><div><strong>At the market</strong>
        <p>{{ $brand['about'] ?: 'Live music, food trucks and a playground for kids.' }}</p>
        <a target="_blank" rel="noopener" href="{{ $profile['calendar_url'] }}">Market calendar</a>
    </div></div>
    <button id="visit" class="primary"><svg><use href="#fold"/></svg>Market map</button>
@else
    @if($profile['calendar_url'])<a target="_blank" rel="noopener" href="{{ $profile['calendar_url'] }}">Official calendar</a>@endif
    @if(isset($profile['photos_url']))<a target="_blank" rel="noopener" href="{{ $profile['photos_url'] }}">{{ $profile['photos_label'] }}</a>@endif
    @if($venue === \App\Services\Marketplace\TravelersRest::VENUE)
        <a href="{{ route('marketplace.public.tr') }}">Explore the TR maker directory and map</a>
    @elseif($event && isset(config('marketplace_venues')[$venue]))
        <a href="{{ route('marketplace.public.markets.venue',$venue) }}">{{ config('marketplace_venues')[$venue]['name'] }}</a>
    @endif
@endif
@if($profile['official_url'])<a class="official" target="_blank" rel="noopener" href="{{ $profile['official_url'] }}">{{ $event ? 'Official event information' : 'Official market website' }}</a>@endif
@if($event?->source?->external())
    <small>Last checked {{ \Illuminate\Support\Carbon::parse($event->source->verified_on)->format('M j, Y') }}</small>
@endif
