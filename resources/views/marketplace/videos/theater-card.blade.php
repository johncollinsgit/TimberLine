@php
    $featured = ($basketPreview ?? false) && $spotlight;
    $context = $video->format === 'short' ? array_intersect_key($filters, ['maker'=>true, 'theme'=>true, 'playlist'=>true]) : [];
    $openUrl = route('marketplace.public.watch.show', [$video->id, ...$context]);
@endphp
<article class="cinema-video {{ $spotlight ? 'cinema-lead' : '' }}" data-watch-card data-format="{{ $video->format }}"
    @if($basketPreview ?? false) id="watch-card-{{ $video->id }}" @if($spotlight && !$video->youtubeFilm()) data-watch-lead @endif @endif>
    <div class="cinema-screen">
        @include('marketplace.videos.media', ['theaterCard' => true, 'detail' => ($basketPreview ?? false) && $spotlight])
        @if(!$featured)
            @include('marketplace.videos.theater-tools')
        @elseif(filled($video->maker->city))
            <span class="cinema-place"><svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>{{ $video->maker->city }}</span>
        @endif
    </div>
    @if($featured)
        <h2 class="cinema-title"><a href="{{ $openUrl }}" title="{{ $video->format === 'short' ? 'Open Clips' : 'Full video' }}"><span class="sr-only">{{ $video->format === 'short' ? 'Open Clips' : 'Full video' }}: </span>{{ \App\Services\Marketplace\WatchTitle::display($video) }}</a></h2>
        <div class="cinema-byline">
            <a class="cinema-maker" href="{{ route('marketplace.public.maker', $video->maker->slug) }}">
                @include('marketplace.partials.craft-avatar', ['maker' => $video->maker])
                <span>{{ $video->maker->name }}@if(filled($video->maker->city))<small>{{ $video->maker->city }}</small>@endif</span>
            </a>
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
                <a class="cinema-meet" href="{{ route('marketplace.public.maker', $video->maker->slug) }}"><svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.65" aria-hidden="true"><path d="M4 11v10h16V11M2 8l3-5h14l3 5M2 8h20a3.4 3.4 0 0 1-6.7 0 3.35 3.35 0 0 1-6.6 0A3.4 3.4 0 0 1 2 8ZM9 21v-6h6v6"/></svg>Meet maker</a>
            </div>
            <div class="cinema-interact">
                @include('marketplace.videos.engagement')
                @include('marketplace.videos.theater-tools', ['withLabel' => true])
            </div>
        </div>
        @include('marketplace.videos.disclosures')
        @if($original = $video->youtubePublishedAt()) @include('marketplace.videos.youtube-date') @endif
    @else
        @include('marketplace.videos.theater-meta')
        <div class="cinema-playing">
            @include('marketplace.videos.engagement')
            @if($original = $video->youtubePublishedAt()) @include('marketplace.videos.youtube-date') @endif
        </div>
    @endif
</article>
