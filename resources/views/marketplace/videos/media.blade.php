@php
    $film = $video->youtubeFilm();
    $watchUrl = route('marketplace.public.watch.show', $video->id);
    $posterUrl = route('marketplace.public.watch.poster', $video->id);
    $playUrl = route('marketplace.public.watch.play', $video->id);
    $length = (int) $video->duration;
@endphp
<div class="market-film" data-film>
    <div class="market-film-stage {{ $film ? 'watch-youtube' : '' }}" @unless($film) data-film-stage data-play-url="{{ $playUrl }}" @endunless>
        <a class="film-cover" href="{{ $film['url'] ?? route('marketplace.public.watch.file', $video->id) }}" @if($film) target="_blank" rel="external noopener noreferrer" aria-label="Watch {{ $video->title }} on YouTube" @else data-load-film aria-label="Play {{ $video->title }}" @endif>
            <img src="{{ $posterUrl }}" width="960" height="540" alt="" loading="lazy">
            <strong class="film-play" aria-hidden="true">▶</strong><span class="sr-only">{{ $film ? 'Watch on YouTube' : 'Play film' }}</span>
            @if($length > 0)<small class="film-duration">{{ gmdate($length >= 3600 ? 'G:i:s' : 'i:s', $length) }}</small>@endif
        </a>
        @unless($film)
            <template data-video-template><video controls playsinline preload="none" poster="{{ $posterUrl }}" aria-label="{{ $video->title }}" data-watch-player
                data-quality-options="{{ json_encode(\App\Services\Marketplace\MakerVideoQualities::options($video), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) }}">
                <source src="{{ route('marketplace.public.watch.file', $video->id) }}" type="video/mp4">
                @if($video->captions)<track kind="captions" label="English" srclang="en" src="{{ route('marketplace.public.watch.captions', $video->id) }}" default>@endif
            </video></template>
        @endunless
    </div>
    @if($compactDetail ?? false)
        <h1>{{ $video->title }}</h1>
    @endif
    <div class="film-links">
        @if($compactDetail ?? false)
            <a class="watch-artist" href="{{ route('marketplace.public.maker', $video->maker->slug) }}">
                @include('marketplace.partials.craft-avatar', ['maker' => $video->maker])
                <strong>{{ $video->maker->name }}</strong>
            </a>
            @include('marketplace.videos.save')
        @endif
        @if($film)<small>Opens on YouTube</small>@endif
        @unless($detail ?? false)<a class="text-link" href="{{ $watchUrl }}">Open video</a>@endunless
        <details data-share-post>
            <summary>@if($compactDetail ?? false)<svg aria-hidden="true" viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 15V3M7 8l5-5 5 5M5 12v8h14v-8"/></svg>@endif<span>Share video</span></summary>
            <div><label>Video link<input type="url" readonly value="{{ $watchUrl }}"></label><button type="button" hidden data-title="{{ $video->title }}">Share link</button><small role="status"></small></div>
        </details>
    </div>
</div>
