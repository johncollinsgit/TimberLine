@php
    $filmTitle = \App\Services\Marketplace\WatchTitle::display($video);
    $film = $video->youtubeFilm();
    $watchUrl = route('marketplace.public.watch.show', $video->id);
    $openFeed = !$film && $video->format === 'short' && !($detail ?? false);
    $openDetail = ($basketPreview ?? false) && ($theaterCard ?? false) && !($spotlight ?? false) && !$film;
    $posterUrl = route('marketplace.public.watch.poster', $video->id);
    $playUrl = route('marketplace.public.watch.play', $video->id);
    $length = (int) $video->duration;
@endphp
<div class="market-film" data-film>
    <div class="market-film-stage {{ $film ? 'watch-youtube' : '' }}" @unless($film || $openFeed || $openDetail) data-film-stage data-play-url="{{ $playUrl }}" @endunless>
        <a class="film-cover" href="{{ ($openFeed || $openDetail) ? ($openUrl ?? $watchUrl) : ($film['url'] ?? route('marketplace.public.watch.file', $video->id)) }}" @if($film) target="_blank" rel="external noopener noreferrer" title="{{ $video->title }}" aria-label="Watch {{ $filmTitle }} on YouTube" @elseif($openFeed) aria-label="Watch {{ $filmTitle }} in Clips" @elseif($openDetail) aria-label="Open {{ $filmTitle }}" @else data-load-film aria-label="Play {{ $filmTitle }}" @endif>
            <img src="{{ $posterUrl }}" width="960" height="540" alt="" @if($spotlight ?? false) fetchpriority="high" @else loading="lazy" @endif>
            <strong class="film-play" aria-hidden="true">@if(($basketPreview ?? false) && !$film && (($spotlight ?? false) || ($compactDetail ?? false)))@include('marketplace.videos.tent-play')@else▶@endif</strong><span class="sr-only">{{ $film ? 'Watch on YouTube' : 'Play film' }}</span>
            @if($film && ($theaterCard ?? false))<span class="cinema-out">Watch on YouTube</span>@endif
            @if($openDetail && $openFeed)<span class="cinema-out">Clips</span>@endif
            @if($length > 0)<small class="film-duration">{{ gmdate($length >= 3600 ? 'G:i:s' : 'i:s', $length) }}</small>@endif
        </a>
        @unless($film || $openFeed || $openDetail)
            <template data-video-template><video @if($clipViewer ?? false) muted @endif controls playsinline preload="auto" poster="{{ $posterUrl }}" aria-label="{{ $filmTitle }}" data-watch-player
                src="{{ route('marketplace.public.watch.file', $video->id) }}"
                data-quality-options="{{ json_encode(\App\Services\Marketplace\MakerVideoQualities::options($video), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) }}">
                @if($video->captions)<track kind="captions" label="English" srclang="en" src="{{ route('marketplace.public.watch.captions', $video->id) }}" @if($video->format === 'long') default @endif>@endif
            </video></template>
        @endunless
    </div>
    @if($compactDetail ?? false)
        <h1 id="watch-title">{{ $filmTitle }}</h1>
    @endif
    @unless(($theaterCard ?? false) || ($clipViewer ?? false))
    <div class="film-links{{ ($compactDetail ?? false) ? ' watch-long-actions' : '' }}">
        @if($compactDetail ?? false)
            @include('marketplace.videos.save')
            @if($hasProducts)
                <a class="watch-long-jump" href="#watch-shop">Shop this video</a>
            @endif
            @if($featuredMarkets->isNotEmpty())
                <a class="watch-long-jump" href="#watch-markets">{{ $featuredMarkets->count() === 1 ? 'Featured market' : 'Featured markets' }}</a>
            @endif
        @endif
        @if($film)<small>Opens on YouTube</small>@endif
        @unless(($detail ?? false) || $openFeed)<a class="text-link" href="{{ $openUrl ?? $watchUrl }}">Open video</a>@endunless
        <details data-share-post>
            <summary>@if($compactDetail ?? false)<svg aria-hidden="true" viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 15V3M7 8l5-5 5 5M5 12v8h14v-8"/></svg>@endif<span>Share video</span></summary>
            <div><label>Video link<input type="url" readonly value="{{ $watchUrl }}"></label><button type="button" hidden data-title="{{ $filmTitle }}">Share link</button><small role="status"></small></div>
        </details>
    </div>
    @endunless
</div>
