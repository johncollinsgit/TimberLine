@php
    [$friendKind,$ownId] = explode(':',$actorKey);
    $side = (int)$ownId < (int)$targetId ? 'low' : 'high';
    $blockedByMe = $edge && $edge->{$side.'_blocked'};
    $blocked = $edge && ($edge->low_blocked || $edge->high_blocked);
@endphp
<form class="inline-actions" method="post" action="{{ route('marketplace.public.social.friend',[$friendKind,$targetId]) }}">
    @csrf<input type="hidden" name="actor" value="{{ $actorKey }}">
    @if($blockedByMe)
        <button class="button secondary compact" name="action" value="unblock">Unblock</button>
    @elseif(! $blocked)
        @if($edge?->accepted)
            <strong>Friends</strong>
            <button class="button secondary compact" name="action" value="{{ $edge->{$side.'_shared'} ? 'private' : 'share' }}">{{ $edge->{$side.'_shared'} ? 'Keep friendship private' : 'Allow mutual friends to see' }}</button>
            <button class="text-button" name="action" value="remove">Remove friend</button>
        @elseif($edge?->requested_by && (int)$edge->requested_by !== (int)$ownId)
            <button class="button compact" name="action" value="accept">Accept request</button><button class="button secondary compact" name="action" value="decline">Decline</button>
        @elseif($edge?->requested_by)
            <span>Request sent</span><button class="text-button" name="action" value="remove">Cancel request</button>
        @else
            <button class="button compact" name="action" value="request">Add friend</button>
        @endif
        <button class="text-button" name="action" value="block">Block</button>
    @endif
</form>
