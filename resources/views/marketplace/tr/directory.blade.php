@php
    $pageName = $brand['display_name'] ?: $profile['name'];
    $photos = $brand['banners'] ?: ($brand['fallback_banners'] ?? []);
    $visitNotes = array_filter(array_replace($brand['fallback_visit'] ?? [], array_filter($brand['visit'], 'strlen')));
    $announcements = app(\App\Services\Marketplace\MarketNotices::class)->guide($venue, $dates, $event);
    $pastDate = $event && ! $event->ends_at->isFuture();
    $basketEvent = ($basketPreview ?? false) && $event && ! $isTr;
    $boothFinder = $event && !$isTr && \App\Services\Marketplace\EventBooths::canBrowse($event);
    $marketDay = $boothFinder && now($event->timezone)->gte($event->starts_at->copy()->tz($event->timezone)->startOfDay());
@endphp
<!DOCTYPE html>
<html lang="en"@if($basketEvent) data-basket-preview @endif>
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
@if($event)
    @include('marketplace.partials.market-date-share', ['sharedDate' => $event, 'shareCover' => $photos[0] ?? $cover])
@endif
@if($basketEvent)
    <title>{{ $pageName }} · {{ $marketBrand::name() }}</title>
    @include('marketplace.partials.basket-head')
    <link rel="stylesheet" href="/images/marketplace/basket/event.css?v=market-guide-9">
@else
<title>{{ $pageName }} · {{ \App\Services\Marketplace\MarketplaceBrand::name() }}</title>
@endif

@if($brand['logo'])<link rel="icon" href="{{ $brand['logo'] }}">@endif
<link rel="stylesheet" href="/images/marketplace/tr/market.css?v=market-guide-11"><link rel="stylesheet" href="/images/marketplace/tr/chat.css?v=1">
<link rel="stylesheet" href="/images/marketplace/tr/connect.css?v=2">
@include('marketplace.tr.theme')
@if(!empty($history['rows']))<link rel="stylesheet" href="/images/marketplace/basket/market-profile.css">@endif
@if($event && $pickupOffers?->isNotEmpty())
    @vite('resources/js/marketplace-pickup-clock.js')
@endif
</head>
<body @if($pastDate) data-past-date @endif data-directory="{{ $isTr ? 'Tr' : 'market' }}" data-save-key="{{ $isTr ? 'tr:2026:favorites' : 'market:'.$venue.':favorites' }}" data-name="{{ $pageName }}">
<svg xmlns="http://www.w3.org/2000/svg" style="display:none">
<symbol id="heart" viewBox="0 0 24 24"><path d="M20.7 5.7a5.5 5.5 0 0 0-7.8 0L12 6.6l-.9-.9a5.5 5.5 0 0 0-7.8 7.8L12 22l8.7-8.5a5.5 5.5 0 0 0 0-7.8Z"/></symbol>
<symbol id="pin" viewBox="0 0 24 24"><path d="M20 10c0 5.5-8 12-8 12S4 15.5 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.8"/></symbol>
<symbol id="find" viewBox="0 0 24 24"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></symbol>



<symbol id="x" viewBox="0 0 24 24"><path d="m6 6 12 12M6 18 18 6"/></symbol>
<symbol id="tenticon" viewBox="0 0 24 24"><path d="M2 10l10-7 10 7H2Zm3 0v11m14-11v11M3 16h18v5H3Z"/></symbol><symbol id="cal" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18"/></symbol>
<symbol id="fold" viewBox="0 0 24 24"><path d="M2 5l7-3 6 3 7-3v17l-7 3-6-3-7 3ZM9 2v17m6-14v17"/></symbol>
</svg>
<header><nav class="wrap"><a href="{{ \App\Services\Marketplace\MemberHome::current()?->url ?? route('marketplace.public.home') }}" data-member-home>@if($basketEvent)@include('marketplace.partials.basket-wordmark')@else<img src="{{ ($basketPreview ?? false) ? $marketBrand::art('ink.svg') : '/images/marketplace/markets-makers-wordmark.png?v=tent' }}" alt="{{ \App\Services\Marketplace\MarketplaceBrand::name() }}">@endif</a>
<span class="tagline">Find us between Saturdays</span>
<a class="mediaLink" href="{{ $media }}">Media</a><button id="marketInfo" aria-haspopup="dialog">Market info</button>
<button id="saved" aria-label="Saved makers"><svg><use href="#heart"/></svg><span>Saved</span></button>
@unless($planner ?? null)<a class="guest-directory" href="{{ route('marketplace.public.account') }}" aria-label="Sign in">@include('marketplace.partials.icon',['name'=>'user'])</a>@endunless
@include('marketplace.tr.inbox')
</nav></header>
<main class="wrap">
<aside id="sidebar" aria-label="Market information">
<div class="sidewrap">@include('marketplace.tr.logo')
<h1>{{ $pageName }}</h1>
@if($canFollow) @include('marketplace.partials.follow-market') @endif
<div class="details">
@include('marketplace.tr.visit')
</div></div></aside><div class="content">
@foreach(array_filter([$announcements['general'], $announcements['selected']]) as $update)
    <div class="announcement" data-kind="{{ $update['type'] }}" data-until="{{ $update['expires'] }}" role="status">
        <strong>{{ $update['label'] }}</strong> {{ $update['text'] }}
    </div>
@endforeach
<section class="hero">
<div class="intro">@include('marketplace.tr.logo')
<div><h1 class="mobiletitle">{{ $pageName }}</h1>
<button class="location" id="park"><svg><use href="#pin"/></svg>{{ $isTr ? 'Trailblazer Park, Travelers Rest, SC' : $profile['place'] }}</button></div></div>
<div class="market-scenes" role="group" aria-label="Around the market">
    @if($photos)
        @foreach($photos as $photo)
            <img class="{{ $loop->first ? 'farmer' : 'scene' }}" src="{{ $photo['src'] }}" alt="{{ $photo['alt'] }}"
                 fetchpriority="{{ $loop->first ? 'high' : 'low' }}" style="object-position:{{ (int)$photo['x'] }}% {{ (int)$photo['y'] }}%">
        @endforeach
    @elseif($isTr)
        <img class="farmer" src="/images/marketplace/tr/pavilion.webp" fetchpriority="high" width="2500" height="1667" alt="Market vendors in front of the Travelers Rest Farmers Market pavilion">
        <img class="scene" src="/images/marketplace/tr/lawn.webp" fetchpriority="low" alt="White tents and shoppers along the Festival Lawn">
        <img class="scene" src="/images/marketplace/tr/estrada-farms.webp" fetchpriority="low" alt="Baskets of bright red strawberries from Estrada Farms">
    @else
        <img class="farmer" src="{{ $cover['src'] }}" alt="{{ $cover['alt'] }}" fetchpriority="high">
        @php($extraPhotos = $makers->filter(fn ($m) => !empty($m['photo']) && $m['photo'] !== $cover['src'])->unique('photo')->take(2))
        @if($extraPhotos->count() === 2)
            @foreach($extraPhotos as $entry)
                <img class="scene" src="{{ $entry['photo'] }}" alt="{{ $entry['name'] }}" fetchpriority="low">
            @endforeach
        @endif
    @endif
    <button type="button" id="scene-motion" hidden>Pause photos</button>
</div>
@if(!$isTr && ((!$photos && isset($cover['credit'])) || $post))
    <small class="guide-credit">
        @if(!$photos && isset($cover['credit']))@include('marketplace.partials.event-credit')@endif
        @if($post)<a href="https://www.instagram.com/{{ $post['type'] ?? 'p' }}/{{ $post['post'] }}/">{{ $post['title'] }} · Original post from {{ '@'.$post['handle'] }}</a>@endif
    </small>
@endif
<div @class(['mobile-actions', 'with-booth-finder' => $boothFinder])>
    @if($canFollow) @include('marketplace.partials.follow-market') @endif
    @if($isTr)
        <button type="button" class="outline" data-map aria-haspopup="dialog"><svg aria-hidden="true"><use href="#fold"/></svg>Market map</button>
    @elseif(!$pastDate && !$event?->hasCancellationNotice && (!$basketEvent || filled($profile['address'])))
        <a class="outline" href="https://www.google.com/maps/dir/?api=1&amp;destination={{ rawurlencode($profile['address']) }}"><svg aria-hidden="true"><use href="#pin"/></svg>Directions</a>
    @endif
    @if($boothFinder)<a class="outline" href="#directory" data-find-booth><svg aria-hidden="true"><use href="#tenticon"/></svg>Find a booth</a>@endif
    @if(!empty($history['rows']))<a class="outline" href="#past-makers">Past makers · {{ count($history['rows']) }}</a>@endif
</div>
</section>
@if($basketEvent && (!$pastDate || filled($brand['about'] ?: $profile['about'])))
    <div class="mb-guide-overview">
        @include('marketplace.partials.basket-market-blurb', ['about' => $brand['about'] ?: $profile['about']])
        @unless($pastDate || $event->hasCancellationNotice) @include('marketplace.partials.basket-market-location', ['market' => $event, 'showDirections' => false]) @endunless
    </div>
@endif
@include('marketplace.tr.schedule')
@if($basketEvent)
    @include('marketplace.applications.event-action', ['market' => $event])
@endif
<div class="guide-actions">
    @if($visitNotes && !$pastDate && !$event?->hasCancellationNotice)
        <button type="button" class="guide-action" data-plan aria-haspopup="dialog"><svg aria-hidden="true"><use href="#pin"/></svg>Plan your visit</button>
    @endif
    @include('marketplace.tr.contact-organizer')
    @if($isTr && $dates->isNotEmpty() && !app(\App\Services\Marketplace\DirectoryConnections::class)->joined(null))
        <div class="directory-claim">
            <a href="{{ route('marketplace.public.organizer.setup',['claim_market'=>$dates->first()->id]) }}">Claim this market</a>
            <a href="{{ route('marketplace.public.tr.connect',0) }}" aria-label="Notify me when an organizer joins">Organizer alerts</a>
        </div>
    @endif
    @unless($basketEvent || $pastDate)
        @include('marketplace.tr.applications')
    @endunless
</div>
@if(!$isTr && !$basketEvent && ($brand['about'] || $profile['about']))<p class="market-about">{{ $brand['about'] ?: $profile['about'] }}</p>@endif
@if($basketEvent && $organizers->isNotEmpty())
    <div class="guide-credit"><strong>Organizer team</strong>
        @foreach($organizers as $id => $label)
            <a href="{{ route('marketplace.public.social.profile', ['person', $id]) }}">{{ $label }}</a>
        @endforeach
    </div>
@endif
@if($event) @include('marketplace.tr.date-tools') @endif
@if($event) @include('marketplace.partials.event-discussion', ['event' => $event]) @endif
@if($isTr && $brand['about'])<p class="market-about tr-mobile">{{ $brand['about'] }}</p>@endif
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if(!empty($history['rows']) && $makers->isEmpty() && !$pastDate && !$event?->hasCancellationNotice)
    <p class="profile-pending">{{ $event ? 'Lineup pending · '.$event->starts_at->timezone($event->timezone)->format('M j') : 'Upcoming lineups pending' }}</p>
@endif
<section id="directory" aria-label="Maker directory" tabindex="-1" @if(!empty($history['rows']) && $makers->isEmpty()) hidden @endif @if($boothFinder) data-booth-roster @endif
    @if($marketDay) data-market-day @endif @if($pastDate && $makers->count() <= 3) data-small-roster @endif>
<div class="tools">
<h2 id="heading">Meet the makers</h2>
<label class="search"><svg><use href="#find"/></svg><input id="q" aria-label="{{ $boothFinder ? 'Search maker or booth' : 'Search makers or products' }}"
    type="search" placeholder="{{ $boothFinder ? 'Maker or booth' : 'Search makers or products' }}"></label>
<label class="filter"><select aria-label="{{ $isTr ? 'Category' : 'Maker city' }}" id="cat">@if($isTr)<option value="">All categories</option><option>Farm &amp; garden</option><option>Food &amp; drink</option><option>Handmade</option><option>Food trucks</option>@else<option value="">All cities</option>@foreach($makers->pluck('cat')->filter()->unique()->sort() as $city)<option>{{ $city }}</option>@endforeach @endif</select><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h4m4 0h10M3 17h10m4 0h4"/><circle cx="9" cy="7" r="2"/><circle cx="15" cy="17" r="2"/></svg></label>
</div>
<div class="meta"><span id="status" role="status"></span><button id="reset" hidden>Show all</button></div>
<div id="grid">
    @foreach($makers as $listed)
        @if($listed['approved'])<a @if(!empty($listed['focused'])) data-focused-maker @endif href="{{ route('marketplace.public.maker',$listed['slug']) }}">{{ $listed['name'] }} · {{ $listed['sub'] }}</a>@endif
    @endforeach
</div>
<button class="outline" id="more">Show more makers</button>
</section>
@include('marketplace.partials.past-makers')
</div></main>
<footer class="wrap">@if($isTr)<a href="https://www.travelersrestfarmersmarket.com/" target="_blank" rel="noopener">Travelers Rest Farmers Market</a><a href="https://travelersrestfarmersmarket.mymarket.org/profiles" target="_blank" rel="noopener">2026 vendor directory</a><span><a href="/Tr/admin">Market organizer</a></span>@else
    <a href="{{ route('marketplace.public.markets') }}">All markets</a>
    <a href="{{ $media }}">Market videos</a>
    <a href="{{ route('marketplace.public.organizer.dashboard') }}">Organizer desk</a>
@endif</footer>
@if($visitNotes || $isTr)
    @include('marketplace.tr.plan-visit')
@endif
<dialog id="panel" aria-labelledby="title"></dialog>
@include('marketplace.tr.chat-actions', ['rows' => $makers])
<script>const makers = {{ Js::from($makers) }};</script>
<script src="/images/marketplace/tr/market.js?v=market-guide-10"></script>

</body></html>
