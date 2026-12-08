<article class="watch-tile {{ ($featured ?? false) ? 'watch-featured' : '' }}">
    @include('marketplace.videos.media')
    <div class="watch-tile-info">
        <small>{{ \App\Models\Marketplace\MakerVideo::THEMES[$video->theme] }}</small>
        <h2><a href="{{ route('marketplace.public.watch.show', $video->id) }}">{{ $video->title }}</a></h2>
        <a class="watch-byline" href="{{ route('marketplace.public.maker', $video->maker->slug) }}">
            @include('marketplace.partials.craft-avatar', ['maker' => $video->maker])<strong>{{ $video->maker->name }}</strong>
        </a>
    </div>
</article>
