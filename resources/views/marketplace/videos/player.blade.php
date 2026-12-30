@extends('marketplace.layout')
@section('title', \App\Services\Marketplace\WatchTitle::display($video))
@if($available ?? true)
    @section('public-share')
        @include('marketplace.videos.share-preview', ['sharedVideo' => $video])
    @endsection
@endif
@section('body-mode', 'cinema-page')
@push('head') @vite('resources/js/marketplace-videos.js') @endpush
@section('content')
@php
    $available = $available ?? true;
    $featuredMarkets = $featuredMarkets ?? collect();
    $makerUrl = route('marketplace.public.maker', $video->maker->slug);
    $channelArt = $video->maker->channelArt();
    $hasProducts = $cards->isNotEmpty();
@endphp
<div class="watch-channel cinema" data-watch-library data-current-film="{{ $video->id }}">
    @include('marketplace.videos.theater-header', ['filters' => [], 'backToWatch' => true])
    <div class="page-shell watch-long">
    <div class="watch-feature" data-film-detail data-film-id="{{ $video->id }}" data-film-revision="{{ $video->revision }}">
        <section class="watch-long-screen" data-watch-card aria-labelledby="watch-title">
            @if($available)
                @include('marketplace.videos.media', ['detail' => true, 'compactDetail' => true])
                @include('marketplace.videos.engagement')
            @else
                <h1 id="watch-title">{{ \App\Services\Marketplace\WatchTitle::display($video) }}</h1>
                <p role="status">This video is temporarily unavailable. <a class="text-link" href="{{ route('marketplace.public.watch') }}">Find another maker video</a></p>
            @endif
        </section>

        <aside class="watch-long-side" aria-label="Featured in this video">
            <a href="{{ $makerUrl }}" class="watch-long-maker">
                @if($channelArt && ! $hasProducts)
                    <img class="watch-long-cover" src="{{ asset($channelArt.'-cover.webp') }}" alt="" loading="lazy">
                @endif
                @include('marketplace.partials.craft-avatar', ['maker' => $video->maker])
                <span>
                    <strong>{{ $video->maker->name }}</strong>
                    <span>@if($original = $video->youtubePublishedAt())@include('marketplace.videos.youtube-date')@else Explore this maker’s business @endif</span>
                </span>
                <svg width="18" height="18" viewBox="0 0 20 20" stroke="currentColor" stroke-width="1.7" fill="none" aria-hidden="true"><path d="M3 10h14M11 4l6 6-6 6"/></svg>
            </a>

            @if($makerClips->isNotEmpty())
                <section class="watch-maker-clips" aria-label="Clips by {{ $video->maker->name }}">
                    <div class="cinema-row">
                        <h2>@include('marketplace.videos.theater-icon', ['icon'=>'shorts']) Clips</h2>
                        @if($makerClips->count() > 1)
                            <a href="{{ route('marketplace.public.watch', ['format'=>'short', 'maker'=>$video->maker->slug]) }}">Play all</a>
                        @endif
                    </div>
                    <div class="watch-maker-strip">
                        @foreach($makerClips as $clip)
                            <div>
                                <a href="{{ route('marketplace.public.watch.show', [$clip->id, 'maker'=>$video->maker->slug]) }}">
                                    <span class="cinema-frame">
                                        <img src="{{ route('marketplace.public.watch.poster', $clip->id) }}" width="270" height="480" alt="" loading="lazy">
                                        @if($clip->duration > 0)<span>{{ gmdate('i:s', (int) $clip->duration) }}</span>@endif
                                    </span>
                                    <strong>{{ $clip->title }}</strong>
                                </a>
                                @include('marketplace.videos.disclosures', ['video'=>$clip])
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            @if($featuredMarkets->isNotEmpty())
                <section id="watch-markets" class="watch-long-markets" aria-labelledby="watch-market-label">
                    <h2 id="watch-market-label">{{ $featuredMarkets->count() === 1 ? 'Featured market' : 'Featured markets' }}</h2>
                    @foreach($featuredMarkets as $market)
                        <a href="{{ $market['href'] }}">
                            <svg width="20" height="20" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6" fill="none" aria-hidden="true">
                                <path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/>
                            </svg>
                            <span>{{ $market['label'] }}</span>
                            <span class="watch-long-market-link">View market
                                <svg width="16" height="16" viewBox="0 0 20 20" stroke="currentColor" stroke-width="1.7" fill="none" aria-hidden="true"><path d="M3 10h14M11 4l6 6-6 6"/></svg>
                            </span>
                        </a>
                    @endforeach
                </section>
            @endif

            @if($hasProducts)
                <section id="watch-shop" class="watch-long-shop" aria-label="Featured products">
                    <h2>Shop this video</h2>
                    @foreach($cards as ['tag' => $tag, 'card' => $card])
                        <article class="watch-product" id="watch-product-{{ $tag->id }}" tabindex="-1" data-tag-start="{{ $tag->start_seconds }}" data-tag-end="{{ $tag->end_seconds }}">
                            <div class="watch-long-item">
                                <h3>{{ $card['label'] ?? $tag->label }}</h3>
                                @if($tag->start_seconds !== null)
                                    <button type="button" class="watch-time" data-seek="{{ $tag->start_seconds }}" hidden>
                                        <svg width="12" height="12" viewBox="0 0 12 12" fill="currentColor" aria-hidden="true"><path d="M2 1v10l9-5Z"/></svg>
                                        Shown at {{ gmdate($tag->start_seconds >= 3600 ? 'G:i:s' : 'i:s', $tag->start_seconds) }}
                                    </button>
                                @endif
                            </div>
                            @if(!empty($card['variant']) || !empty($card['price']))
                                <p>{{ implode(' · ', array_filter([$card['variant'] ?? null, $card['price'] ?? null])) }}</p>
                            @endif
                            @if($card['affiliate'] ?? false)
                                <p class="fine-print">{{ \App\Services\Marketplace\MarketplaceBrand::name() }} may earn a commission on your purchase. Check that <strong>markets-and-makers</strong> appears in the referral field on your quote.</p>
                            @endif
                            @if(!empty($card['preview_url']))
                                <a class="button compact" href="{{ $card['preview_url'] }}">View product</a>
                            @elseif(!empty($card['check_on_click']) || (!empty($card['available']) && !empty($card['href'])))
                                <form action="{{ route('marketplace.public.watch.shop', [$video->id, $tag->id]) }}" method="post">@csrf
                                    <button class="button compact">{{ !empty($card['check_on_click']) ? 'Check availability' : match ($card['lane']) { 'maker_quote' => 'Request a quote', 'marketplace' => 'Shop on '.\App\Services\Marketplace\MarketplaceBrand::name(), default => 'Preview product' } }}</button>
                                </form>
                            @else
                                <p class="watch-long-unavailable">Currently unavailable</p>
                            @endif
                        </article>
                    @endforeach
                </section>
            @endif
        </aside>

        <div class="watch-long-info">
            @if($available)
                @include('marketplace.videos.transcript')
            @endif
            <details data-video-thread class="watch-about" @if(request()->integer('comments') === $video->id) open @endif>
                <summary>Comments</summary>
                @include('marketplace.videos.comments', ['video' => $video])
            </details>
            @include('marketplace.videos.disclosures')
            @include('marketplace.videos.related')
            @if(!empty($video->studio_options['location']) || !empty($video->studio_options['recorded_on']))
                <p>{{ implode(' · ', array_filter([$video->studio_options['location'] ?? '', $video->studio_options['recorded_on'] ?? ''])) }}</p>
            @endif
            @php($description = \App\Services\Marketplace\WatchMarkets::description($video->description, $featuredMarkets))
            @if($description !== '')<p class="preserve-lines">{{ $description }}</p>@endif
            @if(app(\App\Services\Marketplace\MarketplaceAccess::class)->identity(request()))
                @include('marketplace.social.report', ['reportKind' => 'video', 'reportId' => $video->id])
            @else
                <a class="text-link" href="{{ route('marketplace.public.account') }}">Sign in to report this video</a>
            @endif
        </div>
    </div>

    <div class="watch-next" hidden data-watch-next>
        <span>Next in your queue</span>
        <a class="text-link" data-watch-next-link></a>
    </div>
    @if($next->isNotEmpty())
        <section class="watch-suggestions" aria-labelledby="watch-next-title">
            <h2 id="watch-next-title">What to watch next</h2>
            <div class="watch-grid">
                @foreach($next as $suggestion)
                    @include('marketplace.videos.tile', ['video' => $suggestion, 'recommendedFor' => $video])
                @endforeach
            </div>
        </section>
    @endif
</div>
</div>
@endsection
