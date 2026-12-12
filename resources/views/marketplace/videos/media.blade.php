@php
    $film = $video->youtubeFilm();
    $watchUrl = route('marketplace.public.watch.show', $video->id);
    $openFeed = $video->format === 'short' && !($detail ?? false);
    $posterUrl = route('marketplace.public.watch.poster', $video->id);
    $playUrl = route('marketplace.public.watch.play', $video->id);
    $length = (int) $video->duration;
@endphp
<div class="market-film" data-film>
    <div class="market-film-stage {{ $film ? 'watch-youtube' : '' }}" @unless($openFeed) data-film-stage
        @if($film) data-youtube-film="{{ $film['video_id'] }}" @endif data-play-url="{{ $playUrl }}" @endunless>
        <a class="film-cover" href="{{ $openFeed ? ($openUrl ?? $watchUrl) : ($film['url'] ?? route('marketplace.public.watch.file', $video->id)) }}"
           @if($openFeed) aria-label="Watch {{ $video->title }} in Shorts" @else data-load-film aria-label="Play {{ $video->title }}" @endif>
            <img src="{{ $posterUrl }}" width="960" height="540" alt="" loading="lazy">
            <strong class="film-play" aria-hidden="true">▶</strong><span class="sr-only">Play film</span>
            @if($length > 0)<small class="film-duration">{{ gmdate($length >= 3600 ? 'G:i:s' : 'i:s', $length) }}</small>@endif
        </a>
        @unless($film || $openFeed)
            <template data-video-template><video controls playsinline preload="none" poster="{{ $posterUrl }}" aria-label="{{ $video->title }}" data-watch-player>
                <source src="{{ route('marketplace.public.watch.file', $video->id) }}" type="video/mp4">
                @if($video->captions)<track kind="captions" label="English" srclang="en" src="{{ route('marketplace.public.watch.captions', $video->id) }}" @if($video->format === 'long') default @endif>@endif
            </video></template>
        @endunless
    </div>
    <div class="film-links">
        @if($film && ($detail ?? false))<a class="text-link" href="{{ $film['url'] }}" rel="external">Watch on YouTube</a>@endif
        @unless($detail ?? false)<a class="text-link" href="{{ $openUrl ?? $watchUrl }}">{{ $openFeed ? 'Watch in Shorts' : 'Open video' }}</a>@endunless
        <details data-share-post><summary>Share video</summary><div><label>Video link<input type="url" readonly value="{{ $watchUrl }}"></label><button type="button" hidden data-title="{{ $video->title }}">Share link</button><small role="status"></small></div></details>
    </div>
</div>
