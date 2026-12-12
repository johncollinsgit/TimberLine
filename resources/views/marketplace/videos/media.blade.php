@php
    $film = $video->youtubeFilm();
    $watchUrl = route('marketplace.public.watch.show', $video->id);
    $openFeed = !$film && $video->format === 'short' && !($detail ?? false);
    $posterUrl = route('marketplace.public.watch.poster', $video->id);
    $playUrl = route('marketplace.public.watch.play', $video->id);
    $length = (int) $video->duration;
@endphp
<div class="market-film" data-film>
    <div class="market-film-stage {{ $film ? 'watch-youtube' : '' }}" @unless($film || $openFeed) data-film-stage data-play-url="{{ $playUrl }}" @endunless>
        <a class="film-cover" href="{{ $openFeed ? ($openUrl ?? $watchUrl) : ($film['url'] ?? route('marketplace.public.watch.file', $video->id)) }}" @if($film) target="_blank" rel="external noopener noreferrer" aria-label="Watch {{ $video->title }} on YouTube" @elseif($openFeed) aria-label="Watch {{ $video->title }} in Shorts" @else data-load-film aria-label="Play {{ $video->title }}" @endif>
            <img src="{{ $posterUrl }}" width="960" height="540" alt="" loading="lazy">
            <strong class="film-play" aria-hidden="true">▶</strong><span class="sr-only">{{ $film ? 'Watch on YouTube' : 'Play film' }}</span>
            @if($length > 0)<small class="film-duration">{{ gmdate($length >= 3600 ? 'G:i:s' : 'i:s', $length) }}</small>@endif
        </a>
        @unless($film || $openFeed)
            <template data-video-template><video controls playsinline preload="none" poster="{{ $posterUrl }}" aria-label="{{ $video->title }}" data-watch-player
                data-quality-options="{{ json_encode(\App\Services\Marketplace\MakerVideoQualities::options($video), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) }}">
                <source src="{{ route('marketplace.public.watch.file', $video->id) }}" type="video/mp4">
                @if($video->captions)<track kind="captions" label="English" srclang="en" src="{{ route('marketplace.public.watch.captions', $video->id) }}" default>@endif
            </video></template>
        @endunless
    </div>
    <div class="film-links">
        @if($film)<small>Opens on YouTube</small>@endif
        @unless($detail ?? false)<a class="text-link" href="{{ $openUrl ?? $watchUrl }}">{{ $openFeed ? 'Watch in Shorts' : 'Open video' }}</a>@endunless
        <details data-share-post><summary>Share video</summary><div><label>Video link<input type="url" readonly value="{{ $watchUrl }}"></label><button type="button" hidden data-title="{{ $video->title }}">Share link</button><small role="status"></small></div></details>
    </div>
</div>
