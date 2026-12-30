@extends('marketplace.layout')
@section('title', 'Circles and friends')
@if($viewer)
    @push('head')
        <link rel="stylesheet" href="/images/marketplace/preferences.css">
        <link rel="stylesheet" href="/images/marketplace/profile-studio.css">
        <script src="/images/marketplace/profile-studio.js" defer></script>
    @endpush
@endif
@section('content')
<div class="page-shell community-page social-network network-home community-photo-page{{ $viewer ? ' network-studio' : '' }}">
    @php
        $waiting = $incoming->count();
        $circleInvites = $myCircles->where('status', 'invited')->count();
        $initialPanel = ($waiting || $search !== '' || request()->filled('as')) ? 'connections' : 'circles';
        $creating = request()->boolean('create_circle') || $errors->hasAny(['circle_profile', 'name', 'introduction', 'visibility']);
        if (($errors->any() && !old('actor')) || session('status') === 'Community preferences saved.') $initialPanel = 'preferences';
        if ($creating) $initialPanel = 'circles';
        // Missing switches on a validation retry mean the member turned them off.
        $wasSubmitted = session()->hasOldInput('share_activity') || session()->hasOldInput('edit_showcase');
        $selected = fn ($field, $saved) => $wasSubmitted ? in_array(old($field), [1, '1', true], true) : $saved;
        // Offer links during first setup only. Never opt existing profiles into new visibility.
        $newProfile = $viewer && $prefs === null;
        $showFollowing = $choices['share_following'] ?? $newProfile;
        $shownRoles = $wasSubmitted
            ? (array) old('affiliations', [])
            : ($choices['affiliations'] ?? ($newProfile ? $affiliations->keys()->all() : []));
    @endphp
    <header class="network-banner">
        <h1>{{ $viewer ? 'My community' : 'Circles & friends' }}</h1>
        @if($viewer)
            <a class="button compact secondary" href="{{ $prefs?->discoverable ? route('marketplace.public.social.profile', ['person',$viewer->id]) : '#preferences' }}" aria-label="{{ $prefs?->discoverable ? 'View my community profile' : 'Set up my community profile' }}">{{ $prefs?->discoverable ? 'My profile' : 'Set up profile' }}</a>
        @else
            <a class="button compact circle-join" href="{{ route('marketplace.public.join.path', 'shopper') }}" aria-label="Join the community">Join free</a>
        @endif
    </header>
    <nav class="network-switch" aria-label="Community pages" data-network-switch="{{ $initialPanel }}">
        @if($viewer)
            <a href="#preferences" aria-label="Profile preview">@include('marketplace.partials.maker-glyph', ['glyph'=>'eye']) Profile</a>
        @endif
        <a href="#circles">@if($viewer)@include('marketplace.partials.maker-glyph', ['glyph'=>'audience']) @endif Circles @if($circleInvites)<b aria-label="{{ $circleInvites }} invited">{{ $circleInvites }}</b>@endif</a>
        @if($viewer)
            <a href="#connections">@include('marketplace.partials.maker-glyph', ['glyph'=>'customers']) Friends @if($waiting)<b aria-label="{{ $waiting }} pending">{{ $waiting }}</b>@endif</a>
            <a href="{{ route('marketplace.public.account.favorites', ['view' => 'makers']) }}#favorite-makers">@include('marketplace.partials.maker-glyph', ['glyph'=>'star']) Top 8</a>
            <a href="#alerts">@include('marketplace.partials.maker-glyph', ['glyph'=>'bell']) Settings</a>
        @else
            <a href="{{ route('marketplace.public.community.index') }}">Community posts</a>
        @endif
    </nav>
    <section id="circles" data-network-panel>
        @if($viewer)
            <details class="community-compose circle-create" @if($creating) open @endif>
                <summary>Start a circle</summary>
                @if(!$verified)
                    <p>Sign in again to start a circle.</p>
                    <a class="button compact" href="{{ route('marketplace.public.account') }}">Go to account</a>
                @elseif(!$prefs?->discoverable || !$prefs->public_name)
                    <p>Choose your community name and turn on profile discovery to start a circle.</p>
                    <a class="button compact" href="#preferences">Set up your community profile</a>
                @else
                    <form class="stack community-form" method="post" action="{{ route('marketplace.public.social.create') }}">
                        @csrf
                        <div class="community-byline">
                            @include('marketplace.social.circle-avatar', ['profile' => $prefs, 'label' => $prefs->public_name])
                            <div><strong>{{ $prefs->public_name }}</strong><br><small>You’ll be the first moderator.</small></div>
                        </div>
                        <label>Circle name<input name="name" maxlength="100" value="{{ old('name') }}" required></label>
                        <label>Public summary<textarea name="introduction" maxlength="500" required>{{ old('introduction') }}</textarea></label>
                        <fieldset class="circle-visibility">
                            <legend>Who can take part?</legend>
                            <label><input type="radio" name="visibility" value="public" @checked(old('visibility', 'public') === 'public')>
                                <span><strong>Public</strong>Anyone can read. Signed-in people can reply, react and vote. Join to start a thread.</span></label>
                            <label><input type="radio" name="visibility" value="private" @checked(old('visibility') === 'private')>
                                <span><strong>Private</strong>Only the name and summary are public. A moderator approves each member, even after an invitation. The site owner can review flagged or reported posts and replies.</span></label>
                        </fieldset>
                        <button class="button">Create circle</button>
                    </form>
                @endif
            </details>
        @endif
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
                                    <span>{{ ucfirst($circle->visibility) }}</span>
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
        @if($viewer || $circles->isNotEmpty())
            <h2 class="circle-directory-heading">Browse circles</h2>
        @endif
        @forelse($circles as $circle)
            <article class="community-entry community-circle-card">
                @if($photo = $founderPhotos->get($circle->founder_maker_id))
                    <a class="circle-card-photo" href="{{ route('marketplace.public.social.circle', $circle->id) }}" aria-label="Visit {{ $circle->name }}"><img src="{{ $photo['src'] }}" alt="{{ $photo['alt'] }}" width="368" height="260" loading="lazy"></a>
                @endif
                <div>
                    <div class="community-byline">
                        @php($founder = $circle->visibility === 'public' ? $circlePeople->get($circle->founder_identity_id) : null)
                        @if($founder)
                            @include('marketplace.social.circle-avatar', ['profile' => $founder, 'label' => $founder->public_name])
                        @elseif($makerFounder = $founders->get($circle->founder_maker_id))
                            @include('marketplace.partials.craft-avatar', ['maker' => $makerFounder])
                        @endif
                        <div>
                            <small>{{ ucfirst($circle->visibility) }} @if($founder) · Founded by {{ $founder->public_name }} @elseif($makerFounder) · Founded by {{ $makerFounder->name }} @endif</small>
                            <h3><a href="{{ route('marketplace.public.social.circle', $circle->id) }}">{{ $circle->name }}</a></h3>
                            @include('marketplace.social.circle-badges', ['person' => $founder])
                        </div>
                    </div>
                    <p>{{ $circle->introduction }}</p>
                    <div class="circle-membership-actions">
                        <a class="button compact secondary" href="{{ route('marketplace.public.social.circle', $circle->id) }}">Visit circle</a>
                        @if($joinable->contains($circle->id))
                            <form method="post" action="{{ route('marketplace.public.social.circle.change', $circle->id) }}">
                                @csrf
                                <input type="hidden" name="actor" value="person:{{ $viewer->id }}">
                                <button class="button compact" name="action" value="join" aria-label="Join {{ $circle->name }}">Join</button>
                            </form>
                        @endif
                    </div>
                </div>
            </article>
        @empty
            @if(!$viewer)
                <div class="circle-welcome">
                    <img src="/images/marketplace/welcome/makers-meadow.webp" alt="">
                    <div>
                        <h2>Find your local crowd</h2>
                        <p>Explore nearby markets or join free to start a circle around your favorite craft.</p>
                        <a class="button compact secondary" href="{{ route('marketplace.public.market-feed') }}">Explore market updates</a>
                    </div>
                </div>
            @elseif(!$yourCircles->total())
                <div class="network-prompt">
                    <img src="/images/marketplace/welcome/makers-meadow.webp" alt="" loading="lazy">
                    <div><h3>Bring your people together</h3>
                        <p>Start a circle around a craft, market or neighborhood.</p>
                        @if(!$verified)
                            <a class="button compact" href="{{ route('marketplace.public.account') }}">Sign in to start</a>
                        @elseif(!$prefs?->discoverable || !$prefs->public_name)
                            <a class="button compact" href="#preferences">Set up profile</a>
                        @else
                            <button class="button compact" type="button" data-start-circle hidden>Create a circle</button>
                        @endif
                    </div>
                </div>
            @else
                <p>{{ $yourCircles->total() ? 'No other circles to browse yet.' : 'Start a circle around a craft, market or neighborhood.' }}</p>
            @endif
        @endforelse
        {{ $circles->links('marketplace.partials.pagination') }}
        @include('marketplace.community.discover-makers')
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
                @empty
                    <div class="network-prompt">
                        <img src="/images/marketplace/welcome/market.webp" alt="" loading="lazy">
                        <div>
                            <h3>{{ $kind === 'person' ? 'Find your market friends' : 'Meet other makers' }}</h3>
                            @if($kind === 'person')
                                <form method="get" action="{{ route('marketplace.public.community.people') }}">
                                    <input type="hidden" name="area" value="all">
                                    <input type="search" name="q" maxlength="100" placeholder="Name or town" aria-label="Search people by name or town">
                                    <button type="submit" class="button compact">Search</button>
                                </form>
                            @else
                                <a class="button compact" href="{{ route('marketplace.public.makers') }}">Find maker friends</a>
                            @endif
                        </div>
                    </div>
                @endforelse
                @if($kind==='person')
                    <a class="button compact secondary" href="{{ route('marketplace.public.community.people') }}">
                        @include('marketplace.partials.maker-glyph', ['glyph'=>'customers']) Find people nearby
                    </a>
                    @if($search !== '')
                        <a class="button compact secondary" href="{{ route('marketplace.public.community.people', ['area' => 'all', 'q' => $search]) }}">Search all areas</a>
                    @endif
                    @foreach($people as $id=>$label)<p><a class="button secondary compact" href="{{ route('marketplace.public.social.profile',['person',$id]) }}">{{ $label }}</a></p>@endforeach
                    @if($search!=='' && $people->isEmpty())<p>No public profiles match that name.</p>@endif
                @elseif($edges->isNotEmpty())<a class="button secondary" href="{{ route('marketplace.public.makers') }}">Find maker friends</a>@endif
            @else
                <div class="network-prompt">
                    <img src="/images/marketplace/welcome/market.webp" alt="" loading="lazy">
                    <div><h3>Meet your market neighbors</h3><p>Choose a public name to find friends.</p>
                        <a class="button" href="#preferences">Set up profile</a>
                    </div>
                </div>
            @endif
            @include('marketplace.social.friend-invite')
        </section>
        @include('marketplace.social.profile-studio')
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
        const alerts = location.hash === '#alerts';
        const detail = alerts || ['#profile-details', '#profile-roles'].includes(location.hash);
        const chosen = panels.find(p => '#'+p.id === (detail ? '#preferences' : location.hash))
            ?? panels.find(p => p.id === nav.dataset.networkSwitch)
            ?? panels[0];
        for (const panel of panels) {
            panel.hidden = panel !== chosen;
            const link = nav.querySelector('[href="#'+panel.id+'"]');
            if (panel === chosen && !alerts) link.setAttribute('aria-current','page');
            else link.removeAttribute('aria-current');
        }
        const settings = nav.querySelector('[href="#alerts"]');
        if (settings) {
            if (alerts) settings.setAttribute('aria-current','page');
            else settings.removeAttribute('aria-current');
            document.querySelector('[data-profile-settings]').hidden = !alerts;
            document.querySelector('[data-profile-main]').hidden = alerts;
            document.querySelector('#profile-settings').textContent = alerts ? 'Settings' : 'Profile preview';
        }
        if (location.hash === '#profile-details') {
            const editor = document.getElementById('profile-details');
            if (editor) editor.open = true;
        }
    }
    document.addEventListener('click', event => {
        const link = event.target.closest('a[href^="#"]');
        if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button) return;
        if (!panels.some(p => '#'+p.id === link.hash) && !(link.hash === '#alerts' && nav.contains(link))) return;
        event.preventDefault();
        if (location.hash !== link.hash) history.pushState(null, '', link.hash);
        show();
        if (nav.getBoundingClientRect().top < 72) nav.scrollIntoView({block:'start'});
    });
    window.addEventListener('hashchange', show);
    window.addEventListener('popstate', show);
    show();
    if (['#preferences', '#connections', '#circles', '#alerts'].includes(location.hash)) {
        window.addEventListener('load', () => nav.scrollIntoView({block:'start', behavior:'instant'}), {once:true});
    }
})();
</script>
@endpush
