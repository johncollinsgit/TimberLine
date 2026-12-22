<form method="post" action="{{ route('marketplace.public.markets.follow', $venue) }}" class="venue-follow">
    @csrf
    <input type="hidden" name="following" value="{{ $following ? '0' : '1' }}">
    <button type="submit" class="button secondary" aria-pressed="{{ $following ? 'true' : 'false' }}"
        aria-label="{{ !$planner ? 'Sign in to follow' : ($following ? 'Unfollow' : 'Follow') }} {{ config('marketplace_venues')[$venue]['name'] ?? $market->name ?? $profile['name'] }}">
        {{ $following ? 'Following' : 'Follow market' }}
    </button>
    @if($following)
        <a class="button secondary venue-see-updates" href="{{ route('marketplace.public.stories', ['feed' => 'following']) }}">See updates</a>
    @endif
</form>
