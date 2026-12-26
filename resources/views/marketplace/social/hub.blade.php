@extends('marketplace.layout')
@section('title', 'Circles and friends')
@section('content')
<div class="page-shell community-page social-network network-home community-photo-page">
    @php
        $waiting = $incoming->count();
        $circleInvites = $myCircles->where('status', 'invited')->count();
        $initialPanel = ($waiting || $search !== '' || request()->filled('as')) ? 'connections' : 'circles';
        if (($errors->any() && !old('actor')) || session('status') === 'Community preferences saved.') $initialPanel = 'preferences';
    @endphp
    <header class="network-banner">
        <h1>Circles &amp; friends</h1>
        @if($viewer)
            <a class="button compact secondary" href="{{ $prefs?->discoverable ? route('marketplace.public.social.profile', ['person',$viewer->id]) : '#preferences' }}" aria-label="{{ $prefs?->discoverable ? 'View my community profile' : 'Set up my community profile' }}">{{ $prefs?->discoverable ? 'My profile' : 'Set up profile' }}</a>
        @else
            <a class="button compact" href="{{ route('marketplace.public.join',['role'=>'customer']) }}">Join the community</a>
        @endif
    </header>
    <nav class="network-switch" aria-label="Community pages" data-network-switch="{{ $initialPanel }}">
        <a href="#circles">Circles @if($circleInvites)<b aria-label="{{ $circleInvites }} invited">{{ $circleInvites }}</b>@endif</a>
        @if($viewer)
            <a href="#connections">Friends @if($waiting)<b aria-label="{{ $waiting }} pending">{{ $waiting }}</b>@endif</a>
            <a href="{{ route('marketplace.public.account.favorites', ['view' => 'makers']) }}#favorite-makers">Top 8</a>
            <a href="#preferences">Settings</a>
        @else
            <a href="{{ route('marketplace.public.community.index') }}">Community posts</a>
        @endif
    </nav>
    <section id="circles" data-network-panel>
        @if($yourCircles->isNotEmpty())
            <section class="circle-overview" aria-labelledby="your-circles-heading">
                <h2 id="your-circles-heading">Your circles</h2>
                <ul>
                    @foreach($yourCircles as $circle)
                        @php
                              $seats = $yourSeats->get($circle->id, collect());
                              $action = $seats->contains('status', 'invited') ? 'Review invite' : ($seats->contains('status', 'member') ? 'Open discussion' : 'View request');
                          @endphp
                          <li>
                            <a class="circle-overview-link" href="{{ route('marketplace.public.social.circle', $circle->id) }}{{ $action === 'Open discussion' ? '#discussion' : '' }}">
                                <span class="circle-overview-name">{{ $circle->name }}</span>
                                <span class="circle-overview-status">
                                    @foreach($yourSeats->get($circle->id, []) as $seat)
                                        @php($key = $seat->actor_kind.':'.$seat->actor_id)
                                        <span>
                                            @if(count($yourSeats->get($circle->id)) > 1){{ $actors[$key] }} · @endif
                                            {{ match ($seat->status) {
                                                'invited' => 'Invitation',
                                                'requested' => 'Request pending',
                                                'member' => $seat->moderator ? 'Moderator' : 'Member',
                                            } }}
                                        </span>
                                    @endforeach
                                    @if($count = $requestCounts->get($circle->id))
                                        <strong>{{ trans_choice(':count request|:count requests', $count) }}</strong>
                                    @endif
                                </span>
                                <span class="button compact secondary">{{ $action }}</span>
                              </a>
                        </li>
                    @endforeach
                </ul>
                {{ $yourCircles->links('marketplace.partials.pagination') }}
            </section>
        @endif
        <h2 class="circle-directory-heading">Browse circles</h2>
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
        @empty<p>{{ $yourCircles->total() ? 'No other circles to browse yet.' : 'Maker circles are open for founding members.' }}</p>@endforelse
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
        <section id="connections" data-network-panel><h2 class="sr-only">Your connections</h2>
            @if($privateBlocks->isNotEmpty())
                <h3>Blocked profiles</h3>
                @foreach($privateBlocks as $id => $label)
                    <form class="community-entry network-person" method="post" action="{{ route('marketplace.public.social.friend', ['person', $id]) }}">
                        @csrf<input type="hidden" name="actor" value="person:{{ $viewer->id }}">
                        <strong>{{ $label }}</strong>
                        <button class="button secondary compact" name="action" value="unblock">Unblock</button>
                    </form>
                @endforeach
            @endif
            @if($actors->count()>1)<nav class="feed-tabs" aria-label="Choose a profile">@foreach($actors as $key=>$label)<a href="{{ route('marketplace.public.social.hub',['as'=>$key]) }}#connections" @if($key===$actor) aria-current="page" @endif>{{ $label }}</a>@endforeach</nav>@endif
            @if($actor)
                @php([$kind,$ownId]=explode(':',$actor))
                @if($actors->count()>1)<p class="network-actor">Connecting as <strong>{{ $actors[$actor] }}</strong></p>@endif
                @forelse($edges as $id=>$edge)
                    @if(isset($names[$id]) || $edge->{(int)$ownId === (int)$edge->low_id ? 'low_blocked' : 'high_blocked'})
                        <article class="community-entry network-person">
                            @if($incoming->has($id))<small>Friend request</small>@endif
                            <h3>@if(isset($names[$id]) && !$edge->low_blocked && !$edge->high_blocked)<a class="community-author" href="{{ route('marketplace.public.social.profile', [$kind,$id]) }}">{{ $names[$id] }}</a>@else{{ $names[$id] ?? 'Unavailable profile' }}@endif</h3>
                            @include('marketplace.social.friend-form',['targetId'=>$id,'actorKey'=>$actor,'edge'=>$edge])
                        </article>
                    @endif
                @empty<p>Your friend requests and connections will appear here.</p>@endforelse
                @if($kind==='person')
                    <form class="market-feed-search" method="get" action="{{ route('marketplace.public.social.hub') }}#connections"><input type="hidden" name="as" value="{{ $actor }}"><label for="community-find">Find people by public name</label>
                        <div><input id="community-find" type="search" name="q" value="{{ $search }}" maxlength="100"><button class="button">Search</button></div>
                    </form>
                    @foreach($people as $id=>$label)<p><a class="button secondary compact" href="{{ route('marketplace.public.social.profile',['person',$id]) }}">{{ $label }}</a></p>@endforeach
                    @if($search!=='' && $people->isEmpty())<p>No public profiles match that name.</p>@endif
                @else<a class="button secondary" href="{{ route('marketplace.public.makers') }}">Find maker friends</a>@endif
            @else<p>Choose a public name to find friends.</p><a class="button" href="#preferences">Set up profile</a>@endif
        </section>
        <section id="preferences" class="community-entry" data-network-panel><h2>Privacy &amp; alerts</h2>
            <form method="post" class="stack community-form" enctype="multipart/form-data" action="{{ route('marketplace.public.social.settings') }}">@csrf
                @if(request()->integer('return_circle') > 0)<input type="hidden" name="return_circle" value="{{ request()->integer('return_circle') }}">@endif
                <label>Public name<input name="public_name" maxlength="100" value="{{ old('public_name',$prefs?->public_name) }}"></label>
                <label class="check"><input type="checkbox" name="discoverable" value="1" @checked($prefs?->discoverable)> Let people find my profile and send friend requests.</label>
                <input type="hidden" name="share_activity" value="0">
                <label class="check"><input type="checkbox" name="share_activity" value="1" @checked(old('share_activity', $prefs?->share_activity && $prefs?->activity_shared_at))> Show verified purchase and pickup totals on my profile.</label>
                <label class="check"><input type="checkbox" name="share_passport" value="1" @checked($prefs?->share_passport)> Show Passport stamps and my shared Top 8.</label>
                <label class="check"><input type="checkbox" name="recognition" value="1" @checked($prefs?->recognition)> List my name among a maker’s Top Supporters.</label>
                <small>Orders, spending and saves stay private. You control Top 8 sharing in Favorites.</small>
                <fieldset><legend>In-app notifications</legend>
                @foreach(['notify_friend'=>'Accepted friendships','notify_circle'=>'Circle invitations and approvals','notify_recommendation'=>'Recommendations of my shop'] as $field=>$label)
                    <label class="check"><input type="checkbox" name="{{ $field }}" value="1" @checked($prefs?->$field ?? true)> {{ $label }}</label>
                @endforeach</fieldset>
                <details class="network-style" @if($errors->hasAny(['public_intro', 'cover_subject', 'public_portrait','spotlight_id','public_town','profile_posts','profile_posts.*','affiliations','affiliations.*','pinned_product'])) open @endif>
                    <summary>{{ ($basketPreview ?? false) ? 'Profile, photos & posts' : 'Photo, cover & introduction' }}</summary>
                    <div class="stack">@include('marketplace.social.style-profile')</div>
                </details>
                <button class="button">Save preferences</button>
                <button class="button secondary" name="after" value="preview">Save and preview profile</button>
            </form>
        </section>
    @endif
    <div class="network-exits">
        <a class="button compact secondary" href="{{ route('marketplace.public.stories') }}">Browse stories</a>
        @if($viewer)<a class="button compact secondary" href="{{ route('marketplace.public.community.mine') }}">My posts</a>@endif
    </div>
</div>
@endsection
@push('scripts')
<script>
(() => {
    const nav = document.querySelector('[data-network-switch]');
    const panels = Array.from(document.querySelectorAll('[data-network-panel]'));
    function show() {
        const chosen = panels.find(p => '#'+p.id === location.hash)
            ?? panels.find(p => p.id === nav.dataset.networkSwitch)
            ?? panels[0];
        for (const panel of panels) {
            panel.hidden = panel !== chosen;
            const link = nav.querySelector('[href="#'+panel.id+'"]');
            if (panel === chosen) link.setAttribute('aria-current','page');
            else link.removeAttribute('aria-current');
        }
    }
    document.addEventListener('click', event => {
        const link = event.target.closest('a[href^="#"]');
        if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button) return;
        if (!panels.some(p => '#'+p.id === link.hash)) return;
        event.preventDefault();
        if (location.hash !== link.hash) history.pushState(null, '', link.hash);
        show();
        if (nav.getBoundingClientRect().top < 0) nav.scrollIntoView({block:'start'});
    });
    window.addEventListener('hashchange', show);
    window.addEventListener('popstate', show);
    show();
})();
</script>
@endpush
