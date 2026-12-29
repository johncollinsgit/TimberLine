@php
    $stats = $reactions[$video->id];
    $tray = $clipTray ?? false;
    $likeLabel = !$stats['signedIn'] ? 'Sign in to like this video' : ($stats['liked'] ? 'Unlike video' : 'Like video');
@endphp
@if(!$tray)<div class="video-social">@endif
    <button type="button" class="video-heart{{ $tray ? ' clip-round' : '' }}" aria-label="{{ $likeLabel }}" title="{{ $likeLabel }}"
        aria-description="{{ number_format($stats['likes']) }} {{ Str::plural('like', $stats['likes']) }}"
        data-video-like="{{ $video->id }}" data-edition="{{ $video->revision }}" aria-pressed="{{ $stats['liked'] ? 'true' : 'false' }}"
        @if($stats['signedIn']) data-like-url="{{ route('marketplace.public.watch.like', $video->id) }}"
        @else @if($tray) data-clip-login @endif data-sign-in="{{ route('marketplace.public.account', $tray ? ['role' => 'customer', 'return_clip' => $video->id.'-like'] : []) }}" @endif>
        <svg viewBox="0 0 24 24" width="19" height="19" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="M20.3 5.5a5.5 5.5 0 0 0-7.8 0l-.5.6-.5-.6a5.5 5.5 0 0 0-7.8 7.8L12 21l8.3-7.7a5.5 5.5 0 0 0 0-7.8Z"/></svg>
        @if(!empty($isStoryFeed))<span class="story-verb" aria-hidden="true">Like</span>@endif
        <span @if(!empty($isStoryFeed)) data-count="{{ $stats['likes'] }}" @endif class="video-total" aria-live="polite">{{ number_format($stats['likes']) }}</span>
    </button>
    @if($stats['comments'] !== null)
        @if($tray)
        <button type="button" class="video-chat clip-round clip-comment" data-video-comment="{{ $video->id }}" aria-label="Comments" title="Comments" aria-description="{{ number_format($stats['comments']) }} {{ Str::plural('comment', $stats['comments']) }}">
        @else
        <a class="video-chat" data-video-comment="{{ $video->id }}"
            href="{{ route('marketplace.public.watch.show', [$video->id, 'comments'=>$video->id]) }}#video-comments-{{ $video->id }}"
            aria-label="Comments" title="Comments" aria-description="{{ number_format($stats['comments']) }} {{ Str::plural('comment', $stats['comments']) }}">
        @endif
            <svg viewBox="0 0 24 24" width="19" height="19" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="M21.5 11.4c0 4.8-4.3 8.6-9.5 8.6a10 10 0 0 1-4.4-1L3 20.7l1.3-4.4a8 8 0 0 1-1.8-4.9c0-4.8 4.3-8.6 9.5-8.6s9.5 3.8 9.5 8.6Z"/></svg>
            @if(!empty($isStoryFeed))<span class="story-verb" aria-hidden="true">Comment</span>@endif
            <span @if(!empty($isStoryFeed)) data-count="{{ $stats['comments'] }}" @endif class="video-total">{{ number_format($stats['comments']) }}</span>
        @if($tray)</button>@else</a>@endif
    @endif
@if(!$tray)
    @include('marketplace.videos.views')
    <span role="status" class="video-like-status"></span>
</div>@endif
