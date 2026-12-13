@if(!$video->youtubeFilm())
    <span class="video-views" data-video-views="{{ $video->id }}">{{ number_format($video->views) }} {{ (int) $video->views === 1 ? 'view' : 'views' }}</span>
@endif
