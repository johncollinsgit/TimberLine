@extends('marketplace.layout')
@section('title', $name.' · Community')
@push('head')
    @vite('resources/js/marketplace-feed.js')
    <link rel="stylesheet" href="/images/marketplace/basket/shopper.css">
    <script src="/images/marketplace/basket/shopper.js" defer></script>
@endpush
@section('content')
@php
    $top = $passport['makers'] ?? collect();
    $url = route('marketplace.public.social.profile', [$kind, $target]);
    $settings = route('marketplace.public.social.hub').'#preferences';
    $panels = ['posts' => 'Posts'];
    if ($photos->isNotEmpty()) $panels['photos'] = 'Photos';
    if ($top->isNotEmpty()) $panels['makers'] = 'Top 8';
    $panels['about'] = 'About';
@endphp
<div class="sp-page community-page" @if($person->public_portrait) style="--portrait:url('data:image/jpeg;base64,{{ $person->public_portrait }}')" @endif>
    @if($preview)<p role="status">Public view of your profile</p>@endif
    <header class="sp-hero">
        <img class="sp-cover" alt="{{ $backdrop['alt'] }}" src="{{ $backdrop['src'] }}">
        @if($viewer && !$ownProfile)
            <details class="sp-options">
                <summary aria-label="Profile options"><svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/></svg></summary>
                @foreach($connections as $actorKey => $connection)
                    <details class="sp-safety">
                        <summary>{{ $connection['edge']?->accepted ? 'Remove or block' : 'Block profile' }}</summary>
                        <form class="stack" method="post" action="{{ route('marketplace.public.social.friend',[$kind,$target]) }}">
                            @csrf<input type="hidden" name="actor" value="{{ $actorKey }}">
                            @if($connection['edge']?->accepted)<button class="button secondary compact" name="action" value="remove">Remove friend</button>@endif
                            <small>Blocking clears this connection and stops new friend requests.</small>
                            <button class="button secondary compact" name="action" value="block">Block profile</button>
                        </form>
                    </details>
                @endforeach
                @include('marketplace.social.report',['reportKind'=>$kind,'reportId'=>$target])
            </details>
        @endif
        <div class="sp-info">
            @include('marketplace.social.shopper-avatar')
            <div class="sp-actions">
                @if($ownProfile)
                    <a class="button compact" href="{{ $settings }}">{{ $preview ? 'Back to editing' : 'Edit profile' }}</a>
                @elseif($connections->isNotEmpty())
                    @foreach($connections as $actorKey => $connection)
                        @include('marketplace.social.friend-form', ['targetId'=>$target,'edge'=>$connection['edge'],'profileBar'=>true])
                    @endforeach
                @elseif($viewer)
                    <a class="button compact" href="{{ $settings }}">Set up profile</a>
                @else
                    <a class="button compact" href="{{ route('marketplace.public.account') }}">Sign in</a>
                @endif
                <details class="sp-share" data-share-post>
                    <summary aria-label="Share profile"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 15V2m-5 5 5-5 5 5M7 10H4v12h16V10h-3"/></svg></summary>
                    <div class="stack">
                        <label>Profile link<input readonly type="url" value="{{ $url }}"></label>
                        <button class="button secondary compact" type="button" hidden data-title="{{ $name }} on Maker &amp; Basket">Share link</button>
                        <small role="status"></small>
                    </div>
                </details>
            </div>
            <div class="sp-intro">
                <h1>{{ $name }}</h1>
                @if($town)
                    <div class="sp-town"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 10q0 5-8 12Q4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>{{ $town }}</div>
                @endif
                @if($person->public_intro)<p>{{ $person->public_intro }}</p>@endif
                @if($ownProfile && !$preview)<a class="button secondary compact" href="{{ $url }}?visitor=1">View as a visitor</a>@endif
                @isset($backdrop['credit'])<small>Cover by <a href="{{ $backdrop['url'] }}">{{ $backdrop['credit'] }}</a></small>@endisset
            </div>
        </div>
        <nav class="sp-tabs" aria-label="Profile">
            @foreach($panels as $key => $title)<a href="#{{ $key }}">{{ $title }}</a>@endforeach
        </nav>
    </header>
    <div class="sp-layout">
        @if($top->isNotEmpty() || $circles->isNotEmpty())
            <aside class="sp-aside">
                @if($top->isNotEmpty())
                    <section class="sp-card">
                        <a class="sp-see" href="#makers"><h2>Top 8</h2><span>See all</span></a>
                        <div class="sp-row">
                            @foreach($top->take(3) as $maker)
                                <a aria-label="{{ $maker->name }}" href="{{ route('marketplace.public.maker',$maker->slug) }}">@include('marketplace.partials.craft-avatar')</a>
                            @endforeach
                        </div>
                    </section>
                @endif
                @if($circles->isNotEmpty())
                    <section class="sp-card">
                        <h2>Circles</h2>
                        @foreach($circles->take(4) as $circle)
                            <a class="sp-line" href="{{ route('marketplace.public.social.circle',$circle->id) }}">{{ $circle->name }}</a>
                        @endforeach
                    </section>
                @endif
            </aside>
        @endif
        <div class="sp-content">
            <section class="sp-feed" id="posts" aria-label="Posts">
                @forelse($stories as $post)
                    @include('marketplace.community.entry', ['entry'=>$post, 'viewer'=>$preview ? null : $viewer, 'profilePerson'=>$person, 'profilePinned'=>$post->id == $person->spotlight_id])
                @empty
                    <div class="sp-card">
                        <p>No posts shared here yet.</p>
                        @if($ownProfile && !$preview)
                            <a class="button compact" href="{{ route('marketplace.public.community.index') }}">Share a story</a>
                        @else
                            <a class="button secondary compact" href="{{ route('marketplace.public.community.index') }}">Explore community</a>
                        @endif
                    </div>
                @endforelse
            </section>
            @if($photos->isNotEmpty())
                <section id="photos" class="sp-grid" aria-label="Photos">
                    @foreach($photos as $post)
                        <a href="{{ route('marketplace.public.community.permalink',$post->id) }}">
                            <img loading="lazy" src="{{ route('marketplace.public.community.photo',$post->id) }}" alt="{{ $post->photo->alt }}">
                        </a>
                    @endforeach
                </section>
            @endif
            @if($top->isNotEmpty())
                <section id="makers" class="sp-grid" aria-label="Top 8">
                    @foreach($top as $maker)
                        <a href="{{ route('marketplace.public.maker',$maker->slug) }}">@include('marketplace.partials.craft-avatar'){{ $maker->name }}</a>
                    @endforeach
                </section>
            @endif
            <section id="about" class="sp-card" aria-label="About">
                @if($activity && array_sum($activity))@include('marketplace.partials.shopper-counts')@endif
                @if($passport)
                    @include('marketplace.partials.market-passport')
                @elseif($ownProfile && !$preview)
                    <a class="button secondary" href="{{ route('marketplace.public.account') }}#market-passport">View your private Market Passport</a>
                @endif
                @foreach($connections as $actorKey => $connection)
                    @if($connection['mutuals']->isNotEmpty())
                        <h2>Mutual friends</h2>
                        @foreach($connection['mutuals'] as $id => $label)
                            <a class="sp-line" href="{{ route('marketplace.public.social.profile',[$kind,$id]) }}">{{ $label }}</a>
                        @endforeach
                    @endif
                @endforeach
                <h2>Circles</h2>
                @foreach($circles as $circle)
                    <a class="sp-line" href="{{ route('marketplace.public.social.circle',$circle->id) }}">
                        {{ $circle->name }}
                        @if($connections->contains(fn ($c) => $c['sharedCircles']->contains('id', $circle->id)))<small>In common</small>@endif
                    </a>
                @endforeach
                <a class="button secondary compact" href="{{ route('marketplace.public.social.hub') }}">Explore circles</a>
            </section>
        </div>
    </div>
</div>
@endsection
