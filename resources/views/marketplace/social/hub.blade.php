@extends('marketplace.layout')
@section('title', 'Circles and friends')
@if($viewer)
    @push('head')
        <link rel="stylesheet" href="/images/marketplace/preferences.css">
    @endpush
@endif
@section('content')
<div class="page-shell community-page social-network network-home community-photo-page">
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
        <h2 class="circle-directory-heading">Browse circles</h2>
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
        @empty<p>{{ $yourCircles->total() ? 'No other circles to browse yet.' : 'Start a circle around a craft, market or neighborhood.' }}</p>@endforelse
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
                @empty<p>Your friend requests and connections will appear here.</p>@endforelse
                @if($kind==='person')
                    <a class="button compact secondary" href="{{ route('marketplace.public.community.people') }}">
                        @include('marketplace.partials.maker-glyph', ['glyph'=>'customers']) Find people nearby
                    </a>
                    @if($search !== '')
                        <a class="button compact secondary" href="{{ route('marketplace.public.community.people', ['area' => 'all', 'q' => $search]) }}">Search all areas</a>
                    @endif
                    @foreach($people as $id=>$label)<p><a class="button secondary compact" href="{{ route('marketplace.public.social.profile',['person',$id]) }}">{{ $label }}</a></p>@endforeach
                    @if($search!=='' && $people->isEmpty())<p>No public profiles match that name.</p>@endif
                @else<a class="button secondary" href="{{ route('marketplace.public.makers') }}">Find maker friends</a>@endif
            @else<p>Choose a public name to find friends.</p><a class="button" href="#preferences">Set up profile</a>@endif
        </section>
        <section id="preferences" class="community-entry mm-preferences" data-network-panel aria-labelledby="profile-settings">
            <h2 id="profile-settings">Profile settings</h2>
            <form method="post" class="stack community-form" enctype="multipart/form-data" action="{{ route('marketplace.public.social.settings') }}">@csrf
                @if(request()->integer('return_circle') > 0)<input type="hidden" name="return_circle" value="{{ request()->integer('return_circle') }}">@endif
                <input type="hidden" name="share_activity" value="0">
                <label>Public name
                    <input name="public_name" maxlength="100" value="{{ old('public_name', $prefs?->public_name) }}"
                        @error('public_name') aria-invalid="true" aria-describedby="name-error" @enderror>
                </label>
                @error('public_name')<small id="name-error">{{ $message }}</small>@enderror
                <details class="network-style" id="profile-details" @if($errors->hasAny(['public_intro', 'cover_subject', 'public_portrait', 'remove_portrait', 'spotlight_id', 'public_town', 'profile_posts', 'profile_posts.*', 'pinned_product'])) open @endif>
                    <summary>@include('marketplace.partials.maker-glyph', ['glyph' => 'pen']) {{ ($basketPreview ?? false) ? 'Profile, photos & posts' : 'Photo, cover & introduction' }}</summary>
                    <div class="stack">@include('marketplace.social.style-profile')</div>
                </details>
                <fieldset>
                    <legend>Privacy &amp; alerts</legend>
                    <x-marketplace.preference-switch name="discoverable" glyph="customers"
                        label="Let people find my profile and send friend requests."
                        hint="Anyone can view your public profile."
                        :checked="$selected('discoverable', $prefs?->discoverable)" />
                    @if($basketPreview ?? false)
                        <input type="hidden" name="edit_top_eight" value="1">
                        <x-marketplace.preference-switch name="share_top_eight" glyph="star" label="Show my Top 8"
                            hint="Your favorite makers only. Saved items stay private."
                            :checked="$selected('share_top_eight', $showTopEight)" />
                        <x-marketplace.preference-switch name="share_following" glyph="markets" label="Show makers I follow"
                            hint="New follows appear on my public profile. Sharing my name with a shop is a separate choice."
                            :checked="$selected('share_following', $showFollowing)" />
                    @endif
                    <x-marketplace.preference-switch name="share_activity" glyph="pickups" label="Show verified counts"
                        hint="Purchases, pickups and markets only. Spending stays private."
                        :checked="$selected('share_activity', $prefs?->share_activity && $prefs?->activity_shared_at)" />
                    <x-marketplace.preference-switch name="share_passport" glyph="stamp" label="Show Passport badges"
                        hint="Only earned milestones. Your orders stay private."
                        :checked="$selected('share_passport', $prefs?->share_passport)" />
                    <x-marketplace.preference-switch name="recognition" glyph="star" label="List me among Top Supporters"
                        hint="Makers can show your public name even if your profile is hidden."
                        :checked="$selected('recognition', $prefs?->recognition)" />
                    <div class="mm-preference-note mm-profile-hidden" role="status">
                        @include('marketplace.partials.maker-glyph', ['glyph' => 'info'])
                        @if($basketPreview ?? false)
                            Turn on profile discovery to show these on your profile.
                        @else
                            Turn on profile discovery to share Passport badges. Badge sharing turns off when you hide your profile.
                        @endif
                    </div>
                </fieldset>
                <div class="stack">
                    @if(($basketPreview ?? false) && $affiliations->isNotEmpty())
                        <fieldset id="profile-roles">
                            <legend>Verified roles on my profile</legend>
                            <small>Selected roles appear on your public profile. Each shop or market page links back to you.</small>
                            @foreach($affiliations as $key => $role)
                                <x-marketplace.preference-switch name="affiliations[]" :value="$key"
                                    :glyph="str_starts_with($key, 'maker:') ? 'markets' : 'pin'"
                                    :label="$role['name']" :hint="$role['role']"
                                    :checked="in_array($key, $shownRoles, true)" />
                            @endforeach
                        </fieldset>
                    @endif
                    <fieldset>
                        <legend>In-app notifications</legend>
                        @foreach(['notify_friend' => ['customers', 'Accepted friendships'], 'notify_circle' => ['audience', 'Circle invitations and approvals'], 'notify_recommendation' => ['markets', 'Recommendations of my shop']] as $field => [$glyph, $label])
                            <x-marketplace.preference-switch :name="$field" :glyph="$glyph" :label="$label" :checked="$selected($field, $prefs?->$field ?? true)" />
                        @endforeach
                    </fieldset>
                </div>
                <div class="mm-preference-actions">
                    <button class="button">Save preferences</button>
                    <button class="button secondary" name="after" value="preview">Save and preview profile</button>
                </div>
            </form>
            <nav class="mm-preference-links" aria-label="More preferences">
                <a href="{{ route('marketplace.public.market-life') }}#passport">Private passport @include('marketplace.partials.maker-glyph', ['glyph' => 'next'])</a>
                <a href="{{ route('marketplace.public.market-life') }}#roundup">Weekly roundup @include('marketplace.partials.maker-glyph', ['glyph' => 'next'])</a>
            </nav>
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
        const detail = ['#profile-details', '#profile-roles'].includes(location.hash);
        const chosen = panels.find(p => '#'+p.id === (detail ? '#preferences' : location.hash))
            ?? panels.find(p => p.id === nav.dataset.networkSwitch)
            ?? panels[0];
        for (const panel of panels) {
            panel.hidden = panel !== chosen;
            const link = nav.querySelector('[href="#'+panel.id+'"]');
            if (panel === chosen) link.setAttribute('aria-current','page');
            else link.removeAttribute('aria-current');
        }
        if (location.hash === '#profile-details') {
            const editor = document.getElementById('profile-details');
            if (editor) editor.open = true;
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
