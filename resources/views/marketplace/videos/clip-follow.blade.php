@if($clipViewer ?? null)
    @php($isFollowed = in_array($video->maker_id, $followedMakers, true))
    <form class="clip-choice" data-clip-choice method="post" action="{{ route('marketplace.public.maker.follow', $video->maker->slug) }}"
        data-choice-login="{{ route('marketplace.public.account', ['role' => 'customer', 'return_clip' => $video->id.'-follow']) }}">
        @csrf
        <input type="hidden" name="following" value="{{ $isFollowed ? 0 : 1 }}">
        <button type="submit" aria-pressed="{{ $isFollowed ? 'true' : 'false' }}" data-off="Follow" data-on="Following"
            @if($inlineFollow) aria-describedby="clip-maker-{{ $video->id }}" aria-label="{{ $isFollowed ? 'Following' : 'Follow' }}" title="{{ $isFollowed ? 'Following' : 'Follow' }}" @endif>
            @if($inlineFollow)
                @include('marketplace.videos.clip-follow-icon')
            @else
                {{ $isFollowed ? 'Following' : 'Follow' }}
            @endif
        </button>
        <small role="status"></small>
    </form>
@else
    <a class="{{ $inlineFollow ? 'clip-follow' : 'button compact' }}"
        data-clip-login href="{{ route('marketplace.public.account', ['role' => 'customer', 'maker' => $video->maker->slug, 'follow' => 1, 'return_clip' => $video->id.'-follow']) }}"
        aria-label="Sign in to follow {{ $video->maker->name }}" title="Sign in to follow">
        @if($inlineFollow)
            @include('marketplace.videos.clip-follow-icon')
        @else
            Sign in to follow
        @endif
    </a>
@endif
