@extends('marketplace.layout')
@section('title', 'Circles and friends')
@section('content')
<div class="page-shell community-page social-network community-photo-page">
    @include('marketplace.community.photo-heading', [
        'heading' => 'Circles and friends', 'description' => 'Find the people behind the work and join the circles where they share it.',
        'actionUrl' => ! $viewer ? route('marketplace.public.join', ['role'=>'customer']) : ($prefs?->discoverable ? route('marketplace.public.social.profile', ['person',$viewer->id]) : '#preferences'),
        'actionLabel' => ! $viewer ? 'Join the community' : ($prefs?->discoverable ? 'View my community profile' : 'Set up my community profile'),
    ])
    <nav class="feed-tabs" aria-label="Community pages"><a href="{{ route('marketplace.public.community.index') }}">Community posts</a><a href="#circles">Maker circles</a>@if($viewer)<a href="#connections">Friends</a><a href="#preferences">Preferences</a>@endif</nav>
    <section id="circles"><h2>Maker circles</h2>
        @forelse($circles as $circle)
            <article class="community-entry community-circle-card">
                @if($photo = $founderPhotos->get($circle->founder_maker_id))
                    <a class="circle-card-photo" href="{{ route('marketplace.public.social.circle', $circle->id) }}" aria-label="Visit {{ $circle->name }}"><img src="{{ $photo['src'] }}" alt="{{ $photo['alt'] }}" width="368" height="260" loading="lazy"></a>
                @endif
                <div><div class="community-byline">
                @if($founder=$founders->get($circle->founder_maker_id))@include('marketplace.partials.craft-avatar',['maker'=>$founder])@endif
                <div>@if($founder)<small>Founded by {{ $founder->name }}</small>@endif<h3><a href="{{ route('marketplace.public.social.circle',$circle->id) }}">{{ $circle->name }}</a></h3></div></div>
                <p>{{ $circle->introduction }}</p><a class="button compact secondary" href="{{ route('marketplace.public.social.circle',$circle->id) }}">Visit circle</a></div>
            </article>
        @empty<p>Maker circles are open for founding members.</p>@endforelse
        {{ $circles->links('marketplace.partials.pagination') }}
        @include('marketplace.community.discover-makers')
        @if($actors->keys()->contains(fn($k)=>str_starts_with($k,'maker:')))
            <details class="community-compose"><summary>Start a maker circle</summary>
                <form class="stack" method="post" action="{{ route('marketplace.public.social.create') }}">@csrf
                    <label>Founding maker<select name="actor">@foreach($actors as $key=>$label)@if(str_starts_with($key,'maker:'))<option value="{{ $key }}">{{ $label }}</option>@endif @endforeach</select></label>
                    <label>Circle name<input name="name" maxlength="100" required></label><label>Pinned introduction<textarea name="introduction" maxlength="500" required></textarea></label>
                    <button class="button">Create circle</button>
                </form>
            </details>
        @endif
    </section>
    @if($viewer)
        <section id="connections"><h2>Your connections</h2>
            @if($actors->count()>1)<nav class="feed-tabs" aria-label="Choose a profile">@foreach($actors as $key=>$label)<a href="{{ route('marketplace.public.social.hub',['as'=>$key]) }}#connections" @if($key===$actor) aria-current="page" @endif>{{ $label }}</a>@endforeach</nav>@endif
            @if($actor)
                @php([$kind,$ownId]=explode(':',$actor))
                <p>Connecting as <strong>{{ $actors[$actor] }}</strong></p>
                @foreach($invitations as $invite)<a class="button secondary" href="{{ route('marketplace.public.social.circle',$invite->id) }}">Invitation to {{ $invite->name }}</a>@endforeach
                @if($kind==='person')
                    <form class="market-feed-search" method="get"><input type="hidden" name="as" value="{{ $actor }}"><label for="community-find">Find people by public name</label>
                        <div><input id="community-find" type="search" name="q" value="{{ $search }}" maxlength="100"><button class="button">Search</button></div>
                    </form>
                    @foreach($people as $id=>$label)<p><a class="community-author" href="{{ route('marketplace.public.social.profile',['person',$id]) }}">{{ $label }}</a></p>@endforeach
                    @if($search!=='' && $people->isEmpty())<p>No public profiles match that name.</p>@endif
                @else<a class="button secondary" href="{{ route('marketplace.public.makers') }}">Find maker friends</a>@endif
                @forelse($edges as $id=>$edge)
                    @if(isset($names[$id]) || $edge->{(int)$ownId === (int)$edge->low_id ? 'low_blocked' : 'high_blocked'})
                        <article class="community-entry"><h3>@if(isset($names[$id]) && !$edge->low_blocked && !$edge->high_blocked)<a class="community-author" href="{{ route('marketplace.public.social.profile', [$kind,$id]) }}">{{ $names[$id] }}</a>@else{{ $names[$id] ?? 'Unavailable profile' }}@endif</h3>
                            @include('marketplace.social.friend-form',['targetId'=>$id,'actorKey'=>$actor,'edge'=>$edge])
                        </article>
                    @endif
                @empty<p>Your friend requests and connections will appear here.</p>@endforelse
            @else<p>Choose a public name and turn on your community profile below to find friends.</p>@endif
        </section>
        <section id="preferences" class="community-entry"><h2>Community preferences</h2>
            <form method="post" class="stack community-form" enctype="multipart/form-data" action="{{ route('marketplace.public.social.settings') }}">@csrf
                <label>Public name<input name="public_name" maxlength="100" value="{{ old('public_name',$prefs?->public_name) }}"></label>
                @include('marketplace.social.style-profile')
                <label class="check"><input type="checkbox" name="discoverable" value="1" @checked($prefs?->discoverable)> Show my community profile so people can find and friend me.</label>
                <input type="hidden" name="share_activity" value="0">
                <label class="check"><input type="checkbox" name="share_activity" value="1" @checked($prefs?->share_activity ?? true)> Show Marketplace totals on my public profile (items, markets visited and pickups). Orders and plans stay private.</label>
                <label class="check"><input type="checkbox" name="share_passport" value="1" @checked($prefs?->share_passport)> Show earned Market Passport stamps on my public profile, including pickup milestones and any Top 8 I’ve chosen to share.</label>
                <small>Order details, dates, locations and saved products stay private. You can turn off sharing at any time.</small>
                <label class="check"><input type="checkbox" name="recognition" value="1" @checked($prefs?->recognition)> Show my public name among a maker’s Top Supporters. Published contributions and qualifying orders count. My purchases and spending stay private.</label>
                <fieldset><legend>In-app notifications</legend>
                @foreach(['notify_friend'=>'Accepted friendships','notify_circle'=>'Circle invitations','notify_recommendation'=>'Recommendations of my shop'] as $field=>$label)
                    <label class="check"><input type="checkbox" name="{{ $field }}" value="1" @checked($prefs?->$field ?? true)> {{ $label }}</label>
                @endforeach</fieldset>
                <button class="button">Save preferences</button>
                <button class="button secondary" name="after" value="preview">Save and view public profile if visible</button>
            </form>
        </section>
    @endif
</div>
@endsection
