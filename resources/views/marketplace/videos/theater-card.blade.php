@php
    $context = $video->format === 'short' ? array_intersect_key($filters, ['maker'=>true, 'theme'=>true, 'playlist'=>true]) : [];
    $openUrl = route('marketplace.public.watch.show', [$video->id, ...$context]);
@endphp
<article class="cinema-video {{ $spotlight ? 'cinema-lead' : '' }}" data-watch-card>
    <div class="cinema-screen">
        @include('marketplace.videos.media', ['theaterCard' => true])
        @include('marketplace.videos.theater-tools')
    </div>
    @include('marketplace.videos.theater-meta')
    <div class="cinema-playing">
        @include('marketplace.videos.engagement')
        @if($original = $video->youtubePublishedAt()) @include('marketplace.videos.youtube-date') @endif
    </div>
</article>
