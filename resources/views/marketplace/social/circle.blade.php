@extends('marketplace.layout')
@section('title', $circle->name)
@section('content')
<div class="page-shell community-page social-network network-circle community-photo-page">
    @include('marketplace.community.photo-heading', [
        'heading' => $circle->name, 'description' => $circle->introduction,
        'backUrl' => $alertsBack ?? route('marketplace.public.social.hub'), 'backLabel' => $alertsBack ? 'Back to notifications' : 'Circles and friends',
    ])
    <div id="circle-membership">
        <p class="circle-access">
            <strong>{{ ucfirst($circle->visibility) }} circle</strong> ·
            @if($privateCircle)
                Members only. We automatically check posts and replies for abuse. The site owner can review flagged or reported items.
            @elseif($personal)
                Anyone can read. Signed-in people can reply, react and vote. Join to start a thread.
            @else
                Anyone can read. Membership requires approval.
            @endif
        </p>
        @if($canRead && $personal && ($founder = $circlePeople->get($circle->founder_identity_id)))
            <div class="circle-person">
                @include('marketplace.social.circle-avatar', ['profile' => $founder, 'label' => $founder->public_name])
                <span>Founded by <a class="community-author" href="{{ route('marketplace.public.social.profile', ['person', $founder->identity_id]) }}">{{ $founder->public_name }}</a></span>
                @include('marketplace.social.circle-badges', ['person' => $founder])
            </div>
        @endif
        @if(!$viewer)
            <a class="button" href="{{ route('marketplace.public.account', ['role' => 'customer', 'return_to' => 'circle-'.$circle->id]) }}">Sign in to join</a>
        @elseif(!$verified)
            <a class="button" href="{{ route('marketplace.public.account') }}">Sign in again to take part</a>
        @elseif($actors->isEmpty())
            @if($privateCircle)<p>Choose a community name. You can keep your profile hidden.</p>@endif
            <a class="button" href="{{ route('marketplace.public.social.hub', ['return_circle' => $circle->id]) }}#preferences">Set up your community profile</a>
        @endif
    </div>
    @foreach($actors as $key=>$label)
        @php($seat=$seats->get($key))
        @if($verified && $key !== ($founderKey ?? null) && $seat?->status !== 'removed')
            <form id="circle-seat-{{ str_replace(':', '-', $key) }}" class="circle-membership" action="{{ route('marketplace.public.social.circle.change',$circle->id) }}" method="post">@csrf
                <input type="hidden" name="actor" value="{{ $key }}">
                <div>
                    @if(!$seat || $seat->status === 'invited')
                        <strong>{{ $label }}</strong>
                        <small>{{ $privateCircle ? 'Moderators will see your name. Once approved, members will see it too.' : 'Public membership' }}</small>
                    @elseif($seat->status === 'requested')
                        <strong>{{ $label }}</strong><small>Request pending</small>
                    @else
                        <strong>Member · {{ $label }}</strong>
                    @endif
                </div>
                <div class="circle-membership-actions">
                    @if(!$seat)<button class="button compact" name="action" value="join">{{ $personal && !$privateCircle ? 'Join' : 'Request to join' }}</button>
                    @elseif($seat->status==='invited')<button class="button compact" name="action" value="accept">{{ $privateCircle ? 'Request to join' : 'Accept invitation' }}</button><button class="button secondary compact" name="action" value="leave">Decline</button>
                    @elseif($seat->status==='requested')<button class="button secondary compact" name="action" value="leave">Cancel request</button>
                    @else<button class="button secondary compact" name="action" value="leave">Leave circle</button>@endif
                </div>
            </form>
        @endif
    @endforeach
    @if($canRead)
    @if($requests->isNotEmpty())
        <section class="circle-requests" aria-labelledby="circle-requests-heading">
            <h2 id="circle-requests-heading">Membership requests</h2>
            @foreach($requests as $key => $seat)
                <form class="circle-membership" method="post" action="{{ route('marketplace.public.social.circle.change', $circle->id) }}">
                    @csrf
                    <input type="hidden" name="actor" value="{{ $moderators->keys()->first() }}">
                    <input type="hidden" name="target" value="{{ $key }}">
                    <strong>{{ $names[$key] }}</strong>
                    <div class="circle-membership-actions">
                        <button class="button secondary compact" name="action" value="remove" aria-label="Decline {{ $names[$key] }}">Decline</button>
                        <button class="button compact" name="action" value="approve" aria-describedby="circle-request-{{ $seat->actor_kind }}-{{ $seat->actor_id }}">Approve</button>
                        <span class="sr-only" id="circle-request-{{ $seat->actor_kind }}-{{ $seat->actor_id }}">{{ $names[$key] }}</span>
                    </div>
                </form>
            @endforeach
        </section>
    @endif
    <h2 id="discussion">Circle discussion</h2>
    @if($postActors->isNotEmpty())
        <details class="community-compose" @if($errors->any() || request()->boolean('compose')) open @endif><summary>Share with the circle</summary>
            <form class="stack community-form" method="post" enctype="multipart/form-data" action="{{ route('marketplace.public.community.store') }}">@csrf
                <input name="request_key" type="hidden" value="{{ old('request_key',(string)Str::uuid()) }}"><input name="circle_id" type="hidden" value="{{ $circle->id }}">
                @if($personal)
                    <input type="hidden" name="actor" value="customer">
                    <div class="circle-person">
                        @include('marketplace.social.circle-avatar', ['profile' => $circlePeople->get($viewer->id), 'label' => $postActors->first()])
                        <strong>{{ $postActors->first() }}</strong>
                        @include('marketplace.social.circle-badges', ['person' => $circlePeople->get($viewer->id)])
                        <small>{{ $privateCircle ? 'Shared with Circle members.' : 'Anyone can read this.' }}</small>
                    </div>
                @else
                    <small>Anyone can see approved posts and circle members.</small>
                    <label>Post publicly as<select name="actor">@foreach($postActors as $key=>$label)<option value="{{ str_starts_with($key,'person:')?'customer':$key }}">{{ $label }}</option>@endforeach</select></label>
                @endif
                <label>Post or recommendation<textarea name="body" maxlength="3000">{{ old('body') }}</textarea></label>
                @include('marketplace.social.poll-fields')
                <label>Photo<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>
                <label>Describe the photo<input name="alt" maxlength="200" value="{{ old('alt') }}"></label>
                <label>Recommend a maker with a photo and a reason<select name="recommended_maker_id"><option value="">Regular post</option>@foreach($choices as $id=>$label)<option value="{{ $id }}">{{ $label }}</option>@endforeach</select></label>
                <button class="button">Post to circle</button>
            </form>
        </details>
    @endif
    @forelse($posts as $entry)
        @if($recommended=$recommendations->get($entry->id))<p><strong>{{ $entry->public_name }} recommends</strong> <a class="community-author" href="{{ route('marketplace.public.maker',$recommended->slug) }}">{{ $recommended->name }}</a></p>@endif
        @include('marketplace.community.entry')
        @if($moderators->isNotEmpty())<form method="post" action="{{ route('marketplace.public.social.circle.moderate',$circle->id) }}">@csrf
            <input type="hidden" name="actor" value="{{ $moderators->keys()->first() }}"><input type="hidden" name="entry" value="{{ $entry->id }}"><button class="text-button">Remove post</button>
        </form>@endif
    @empty<p>No published posts yet.</p>@endforelse
    {{ $posts->links('marketplace.partials.pagination') }}
    <details class="network-members" @if($find || ($moderators->isNotEmpty() && $reported->isNotEmpty())) open @endif><summary>Members &amp; tools</summary>
    <section class="community-entry"><h2>Members</h2><ul class="social-roster">
        @foreach($active as $key=>$seat)@if($names->has($key))
            @php($profile = $seat->actor_kind === 'person' ? $circlePeople->get($seat->actor_id) : null)
            <li class="circle-person">
                @if($profile || $seat->actor_kind === 'maker')
                    <a class="community-author roster-profile" href="{{ route('marketplace.public.social.profile', [$seat->actor_kind, $seat->actor_id]) }}">
                        @if($seat->actor_kind === 'maker' && ($memberMaker = $memberMakers->get($seat->actor_id)))
                            @include('marketplace.partials.craft-avatar', ['maker' => $memberMaker])
                        @else
                            @include('marketplace.social.circle-avatar', ['profile' => $profile, 'label' => $names[$key]])
                        @endif
                        {{ $names[$key] }}
                    </a>
                @else
                    <strong>{{ $names[$key] }}</strong>
                @endif
                @include('marketplace.social.circle-badges', ['person' => $profile])
                @if($seat->moderator)<small>Moderator</small>@endif
            </li>
        @endif @endforeach
    </ul></section>
    @if($postActors->isNotEmpty())
        <form class="market-feed-search" method="get"><label for="circle-find">Find a maker to recommend{{ $moderators->isNotEmpty() ? ' or a member to invite' : '' }}</label>
            <div><input type="search" id="circle-find" name="find" maxlength="100" value="{{ $find }}"><button class="button compact">Find profiles</button></div>
        </form>
    @endif
    @if($moderators->isNotEmpty())
        @if($reported->isNotEmpty())<section class="community-entry"><h2>Reported contributions</h2>@foreach($reported as $flag)
            <p><a href="{{ route('marketplace.public.community.permalink',$flag->id) }}">{{ $flag->public_name }} &middot; View contribution</a></p><p>{{ $flag->report_reason }}</p>
            <form method="post" class="inline-actions" action="{{ route('marketplace.public.social.circle.moderate',$circle->id) }}">@csrf
                <input type="hidden" name="actor" value="{{ $moderators->keys()->first() }}"><input type="hidden" name="entry" value="{{ $flag->id }}">
                <button class="button compact" name="action" value="hide">Remove contribution</button><button class="button secondary compact" name="action" value="dismiss">Dismiss report</button>
            </form>
        @endforeach</section>@endif
        <details class="community-compose"><summary>Manage circle members</summary>
            <form class="stack" method="post" action="{{ route('marketplace.public.social.circle.change',$circle->id) }}">@csrf
                @if($personal)
                    <input type="hidden" name="actor" value="{{ $moderators->keys()->first() }}">
                    @if($privateCircle)<small>Invitees must request access and receive moderator approval.</small>@endif
                @else
                    <label>Moderator<select name="actor">@foreach($moderators as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
                @endif
                <label>Invite a member<select name="target" required><option value="">{{ $personal ? 'Choose a person' : 'Choose a maker or person' }}</option>
                    @unless($personal)@foreach($choices as $id=>$label)<option value="maker:{{ $id }}">{{ $label }} · Maker</option>@endforeach@endunless
                    @foreach($invitePeople as $id=>$label)<option value="person:{{ $id }}">{{ $label }} · Person</option>@endforeach
                </select></label><button class="button secondary compact" name="action" value="invite">Invite to circle</button>
            </form>
            @foreach($seats as $key=>$seat)@if($names->has($key) && $key !== $founderKey && in_array($seat->status,['member','invited'],true))
                <form class="inline-actions" method="post" action="{{ route('marketplace.public.social.circle.change',$circle->id) }}">@csrf
                    <strong>{{ $names[$key] }} · {{ ucfirst($seat->status) }}</strong><input type="hidden" name="actor" value="{{ $moderators->keys()->first() }}"><input type="hidden" name="target" value="{{ $key }}">
                    @if($seat->status==='member' && !$seat->moderator)<button class="button secondary compact" name="action" value="promote">Make moderator</button>@endif
                    <button class="text-button" name="action" value="remove">Remove</button>
                </form>
            @endif @endforeach
        </details>
    @endif
    </details>
    @if($markets->isNotEmpty())<section class="community-entry"><h2>Find our makers at a market</h2>@foreach($markets as $market)
        <p><a class="button secondary compact" href="{{ route('marketplace.public.markets.show',$market->slug) }}">{{ $market->name }}</a> · {{ $market->starts_at->timezone($market->timezone)->format('M j, Y') }}</p>
    @endforeach</section>@endif
    @endif
    @if($viewer)@include('marketplace.social.report',['reportKind'=>'circle','reportId'=>$circle->id])@endif
</div>
@endsection
