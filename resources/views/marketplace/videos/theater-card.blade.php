@php
    $context = $video->format === 'short' ? array_intersect_key($filters, ['maker'=>true, 'theme'=>true, 'playlist'=>true]) : [];
    $openUrl = route('marketplace.public.watch.show', [$video->id, ...$context]);
@endphp
<article class="cinema-video {{ $spotlight ? 'cinema-lead' : '' }}" data-watch-card data-format="{{ $video->format }}"
    @if($basketPreview ?? false) id="watch-card-{{ $video->id }}" @if($spotlight && !$video->youtubeFilm()) data-watch-lead @endif @endif>
    <div class="cinema-screen">
        @include('marketplace.videos.media', ['theaterCard' => true, 'detail' => ($basketPreview ?? false) && $spotlight])
        @include('marketplace.videos.theater-tools')
    </div>
    @include('marketplace.videos.theater-meta')
    @if(($basketPreview ?? false) && $spotlight)
        <a class="watch-open" href="{{ $openUrl }}">{{ $video->format === 'short' ? 'Open Clips' : 'Full video' }}</a>
    @endif
    <div class="cinema-playing">
        @include('marketplace.videos.engagement')
        @if($original = $video->youtubePublishedAt()) @include('marketplace.videos.youtube-date') @endif
    </div>
</article>
