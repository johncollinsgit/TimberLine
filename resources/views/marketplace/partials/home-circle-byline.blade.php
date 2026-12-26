@php
    $circleUrl = route('marketplace.public.social.circle', $homeCircle->circle_id);
    $seat = $community['seats']->get($homeCircle->circle_id);
@endphp
<span class="mb-circle-art" aria-hidden="true"></span>
<div>
    <a class="community-author" href="{{ $circleUrl }}">{{ $homeCircle->name }}</a>
    <small>{{ $privateCircle ? 'Private' : 'Public' }} Circle ·
        <a href="{{ $storyUrl }}"><time datetime="{{ $entry->published_at->toIso8601String() }}">{{ $entry->published_at->shortAbsoluteDiffForHumans() }}</time></a>
        · @if($authorUrl)<a href="{{ $authorUrl }}">{{ $entry->public_name }}</a>@else{{ $entry->public_name }}@endif
        @if($circleProfile) @include('marketplace.social.circle-badges', ['person' => $circleProfile]) @endif
    </small>
</div>
@if(!$homeVerified && $homeCircle->founder_identity_id)
    <a class="mb-seat" href="{{ $circleUrl }}#circle-membership">View</a>
@elseif(!$privateCircle && !$seat && $homeCircle->founder_identity_id)
    @if($community['personal'])
        <form class="mb-seat" method="post" action="{{ route('marketplace.public.social.circle.change', $homeCircle->circle_id) }}">
            @csrf
            <input type="hidden" name="actor" value="person:{{ $viewer->id }}">
            <button name="action" value="join" aria-label="Join {{ $homeCircle->name }}">Join</button>
        </form>
    @else
        <a class="mb-seat" href="{{ route('marketplace.public.social.hub', ['return_circle' => $homeCircle->circle_id]) }}#preferences" aria-label="Set up your profile to join {{ $homeCircle->name }}">Join</a>
    @endif
@elseif($seat === 'invited' || (!$seat && !$privateCircle))
    <a class="mb-seat" href="{{ $circleUrl }}#circle-membership">{{ $seat ? 'Invitation' : 'View' }}</a>
@endif
