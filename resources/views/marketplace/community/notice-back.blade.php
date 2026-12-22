@if(($opened = session('opened_story_notice')) && $opened['viewer'] === $viewer?->id && $opened['entry'] === $entry->id)
    <a class="story-notice-back" href="{{ route('marketplace.public.account.notifications', ['page' => $opened['page']]) }}#story-notice-{{ $opened['key'] }}">Back to alerts</a>
@endif
