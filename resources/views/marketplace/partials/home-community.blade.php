@php
    $authors = $community['authors'];
    $homeVerified = \App\Services\Marketplace\CommunityPublishing::verified(request(), $viewer);
    $clip = $videos->firstWhere('format', 'short') ?? $videos->first();
    $upcoming = $markets->first(fn ($market) => !$market->hasCancellationNotice);
@endphp
<section class="mb-community" aria-labelledby="home-community">
    <header>
        <h1 id="home-community">Your community</h1>
        @if($authors->has('customer'))
            <a class="mb-new-post" href="{{ route('marketplace.public.social.me', ['compose' => 1]) }}">
                @include('marketplace.partials.home-pencil') New post
            </a>
        @else
            <details class="mb-composer" data-market-menu>
                <summary class="mb-new-post">@include('marketplace.partials.home-pencil') New post</summary>
                <div>
                    @if($authors->isEmpty() && $community['joined']->isEmpty())
                        <p>Join a Circle or start one to share your first post.</p>
                        <a href="{{ route('marketplace.public.social.hub', ['create_circle' => 1]) }}#circles">Start a Circle</a>
                    @else
                        <strong>Where would you like to post?</strong>
                        @foreach($community['joined'] as $group)
                            <a href="{{ route('marketplace.public.social.circle', ['id' => $group->id, 'compose' => 1]) }}#discussion">{{ $group->name }} · {{ ucfirst($group->visibility) }} Circle</a>
                        @endforeach
                        @include('marketplace.community.story-authors')
                    @endif
                    <a href="{{ route('marketplace.public.social.hub') }}#circles">Find a Circle</a>
                </div>
            </details>
        @endif
    </header>
    <div class="mb-community-grid">
        <div class="mb-home-stream">
            @forelse($community['entries'] as $entry)
                @include('marketplace.community.entry', ['homeCard' => true])
            @empty
                <div class="mb-welcome">
                    @if($upcoming)
                        <small>Coming up</small>
                        <h2><a href="{{ route('marketplace.public.markets.show', $upcoming->slug) }}">{{ $upcoming->name }}</a></h2>
                        <p>{{ $upcoming->dateLabel() }}</p>
                        <a class="mb-meet" href="{{ route('marketplace.public.markets.show', $upcoming->slug) }}">See market details</a>
                    @else
                        <h2>Meet your neighbors</h2>
                        <p>Follow makers and markets or join a Circle to see their posts here.</p>
                        <a class="mb-meet" href="{{ route('marketplace.public.social.hub') }}#circles">Explore Circles</a>
                    @endif
                </div>
            @endforelse
            <a class="mb-all-posts" href="{{ route('marketplace.public.stories') }}">Explore Community</a>
        </div>
        <aside aria-label="Discover more">
            <a class="mb-spotlight" href="{{ $clip ? route('marketplace.public.watch.show', $clip->id) : route('marketplace.public.makers') }}"
               @if($clip) data-watch-card id="home-feature-{{ $clip->id }}" @endif>
                <img src="{{ $clip ? route('marketplace.public.watch.poster', $clip->id) : '/images/marketplace/welcome/maker.webp' }}" alt="" width="960" height="640">
                <span>
                    <strong>{{ $clip ? $clip->title : 'Meet the makers' }}</strong>
                    {{ $clip ? 'Watch · '.$clip->maker->name : 'Explore local studios' }}
                </span>
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12h16M13 5l7 7-7 7"/></svg>
            </a>
            <nav class="mb-network" aria-label="Community shortcuts">
                <a href="{{ route('marketplace.public.social.hub') }}#circles">Friends &amp; Circles</a>
                <a href="{{ route('marketplace.public.stories', ['feed' => 'following']) }}">Following</a>
                <a href="{{ route('marketplace.public.shop') }}">Shop handmade</a>
                <a href="{{ route('marketplace.public.watch') }}">Watch</a>
            </nav>
        </aside>
    </div>
</section>
