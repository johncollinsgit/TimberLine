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
        <div class="cinema-author-actions">
            @if($viewer)
                @php($followingMaker = $followed->has($video->maker_id))
                <form data-clip-choice method="post" action="{{ route('marketplace.public.maker.follow', $video->maker->slug) }}" data-choice-login="{{ route('marketplace.public.account', ['role'=>'customer']) }}">
                    @csrf
                    <input type="hidden" name="following" value="{{ $followingMaker ? 0 : 1 }}">
                    <button type="submit" aria-pressed="{{ $followingMaker ? 'true' : 'false' }}" data-off="Follow" data-on="Following">{{ $followingMaker ? 'Following' : 'Follow' }}</button>
                    <small role="status"></small>
                </form>
            @else
                <a href="{{ route('marketplace.public.join', ['maker'=>$video->maker->slug, 'follow'=>1]) }}">Follow</a>
            @endif
            <a class="cinema-meet" href="{{ route('marketplace.public.maker', $video->maker->slug) }}">Meet maker</a>
            <a class="watch-open" href="{{ $openUrl }}">{{ $video->format === 'short' ? 'Open Clips' : 'Full video' }}</a>
        </div>
    @endif
    <div class="cinema-playing">
        @include('marketplace.videos.engagement')
        @if($original = $video->youtubePublishedAt()) @include('marketplace.videos.youtube-date') @endif
    </div>
</article>
