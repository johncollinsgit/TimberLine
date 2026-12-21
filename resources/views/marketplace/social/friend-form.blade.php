@php
    [$friendKind,$ownId] = explode(':',$actorKey);
    $side = (int)$ownId < (int)$targetId ? 'low' : 'high';
    $blockedByMe = $edge && $edge->{$side.'_blocked'};
    $blocked = $edge && ($edge->low_blocked || $edge->high_blocked);
@endphp
<form class="friend-controls" method="post" action="{{ route('marketplace.public.social.friend',[$friendKind,$targetId]) }}">
    @csrf<input type="hidden" name="actor" value="{{ $actorKey }}">
    @if($blockedByMe)
        <button class="button secondary compact" name="action" value="unblock">Unblock</button>
    @elseif(! $blocked)
        @if($edge?->accepted)
            <strong>Friends</strong>
            <button class="button secondary compact" name="action" value="{{ $edge->{$side.'_shared'} ? 'private' : 'share' }}">{{ $edge->{$side.'_shared'} ? 'Keep friendship private' : 'Allow mutual friends to see' }}</button>
            <small>{{ $edge->{$side.'_shared'} ? 'Only mutual friends can see this when both of you agree.' : 'This friendship is private.' }}</small>
        @elseif($edge?->requested_by && (int)$edge->requested_by !== (int)$ownId)
            <button class="button compact" name="action" value="accept">Accept request</button><button class="button secondary compact" name="action" value="decline">Decline</button>
        @elseif($edge?->requested_by)
            <span>Request sent</span><button class="button secondary compact" name="action" value="remove">Cancel request</button>
        @else
            <button class="button compact" name="action" value="request">Add friend</button>
        @endif
        <details>
            <summary>{{ $edge?->accepted ? 'Remove or block' : 'Block profile' }}</summary>
            @if($edge?->accepted)
                <button class="button secondary compact" name="action" value="remove">Remove friend</button>
            @endif
            <small>Blocking clears this connection and stops new friend requests.</small>
            <button class="button secondary compact" name="action" value="block">Block profile</button>
        </details>
    @endif
</form>
