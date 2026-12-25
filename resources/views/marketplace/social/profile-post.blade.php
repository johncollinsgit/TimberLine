<form method="post" class="sp-visibility" action="{{ route('marketplace.public.social.profile.post', $entry->id) }}">
    @csrf
    <input type="hidden" name="profile_revision" value="{{ $profile->profile_revision }}">
    <button type="submit" class="button compact secondary" name="show" value="{{ $show ? 1 : 0 }}">{{ $show ? 'Show on profile' : 'Hide from profile' }}</button>
</form>
