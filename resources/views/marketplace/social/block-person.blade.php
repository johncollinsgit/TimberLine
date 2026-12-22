@php($friendship = $connections->get('person:'.$viewer->id)['edge'] ?? null)
<details class="sp-safety">
    <summary>{{ $friendship?->accepted ? 'Remove or block' : 'Block profile' }}</summary>
    <form class="stack" method="post" action="{{ route('marketplace.public.social.friend', ['person', $target]) }}">
        @csrf<input type="hidden" name="actor" value="person:{{ $viewer->id }}">
        @if($friendship?->accepted)<button class="button secondary compact" name="action" value="remove">Remove friend</button>@endif
        <small>Hides each other’s posts and comments while signed in. Ends friendships and requests.</small>
        <button class="button secondary compact" name="action" value="block">Block profile</button>
    </form>
</details>
