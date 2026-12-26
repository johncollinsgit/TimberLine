<form class="person-follow" method="post" data-person-choice
    action="{{ route('marketplace.public.community.people.follow', $profile->identity_id) }}"
    data-choice-login="{{ route('marketplace.public.account', ['role' => 'customer', 'return_to' => 'people']) }}">
    @csrf
    <input type="hidden" name="following" value="{{ $selected ? 0 : 1 }}">
    <button type="submit" aria-pressed="{{ $selected ? 'true' : 'false' }}"
        aria-label="{{ $selected ? 'Unfollow' : 'Follow' }} {{ $profile->public_name }}"
        data-on="Following" data-off="Follow"
        data-label-on="Unfollow {{ $profile->public_name }}" data-label-off="Follow {{ $profile->public_name }}">
        <svg viewBox="0 0 20 20" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path class="add" d="M3.5 10h13M10 3.5v13"/>
            <path class="tick" d="m3 10 4.5 4.5L17 5"/>
        </svg>
        <span data-choice-label>{{ $selected ? 'Following' : 'Follow' }}</span>
    </button>
    <small role="status"></small>
</form>
