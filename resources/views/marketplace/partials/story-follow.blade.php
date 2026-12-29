@if($identity)<form @if(!empty($isStoryFeed)) data-story-follow data-clip-choice data-choice-login="{{ route('marketplace.public.account', ['role' => 'customer']) }}" @endif action="{{ route('marketplace.public.maker.follow', $maker->slug) }}" method="post">@csrf
    <input type="hidden" name="following" value="{{ $followedMakers->has($maker->id) ? '0' : '1' }}">
    <input type="hidden" name="feed" value="{{ $following ? 'following' : 'all' }}"><input type="hidden" name="posts" value="{{ $feedPage }}"><input type="hidden" name="post_anchor" value="{{ $anchor }}">
    @if($feedCursor)<input type="hidden" name="after" value="{{ $feedCursor }}">@endif
    <button class="follow-action" @if(!empty($isStoryFeed)) data-on="Following" data-off="Follow" data-label-on="Unfollow {{ $maker->name }}" data-label-off="Follow {{ $maker->name }}" aria-pressed="{{ $followedMakers->has($maker->id) ? 'true' : 'false' }}" @endif aria-label="{{ $followedMakers->has($maker->id) ? 'Unfollow' : 'Follow' }} {{ $maker->name }}"><span data-choice-label>{{ $followedMakers->has($maker->id) ? 'Following' : 'Follow' }}</span></button>
    @if(!empty($isStoryFeed))<small role="status"></small>@endif
</form>@else<a class="follow-action" href="{{ route('marketplace.public.join', ['maker' => $maker->slug, 'follow' => 1]) }}" aria-label="Sign in to follow {{ $maker->name }}">Follow</a>@endif
