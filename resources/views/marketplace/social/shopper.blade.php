@extends('marketplace.layout')
@section('title', $name.' · Community')
@push('head')
    @vite('resources/js/marketplace-feed.js')
    <link rel="preload" as="image" href="{{ $backdrop['src'] }}" fetchpriority="high">
    <link rel="stylesheet" href="/images/marketplace/basket/shopper.css?v=3">
    <script src="/images/marketplace/basket/shopper.js" defer></script>
@endpush
@section('content')
@php
    $top = $passport['makers'] ?? collect();
    $url = route('marketplace.public.social.profile', [$kind, $target]);
    $settings = route('marketplace.public.social.hub').'#preferences';
    $panels = ['posts' => 'Posts'];
    if ($top->isNotEmpty()) $panels['makers'] = 'Top 8';
    if ($photos->isNotEmpty()) $panels['photos'] = 'Photos';
    $panels['about'] = 'About';
@endphp
<div class="sp-page community-page" @if($person->public_portrait) style="--portrait:url('data:image/jpeg;base64,{{ $person->public_portrait }}')" @endif>
    @if($preview)<p role="status">Public view of your profile</p>@endif
    <header class="sp-hero">
        <div class="sp-cover" role="img" aria-label="{{ $backdrop['alt'] }}" style="--profile-cover:url('{{ $backdrop['src'] }}')"></div>
        @if($viewer && !$ownProfile)
            <details class="sp-options">
                <summary aria-label="Profile options"><svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/></svg></summary>
                @include('marketplace.social.block-person')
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
                    <a class="button compact" data-profile-login href="{{ route('marketplace.public.account', ['role' => 'customer', 'return_to' => 'profile-'.$target]) }}">Sign in</a>
                @endif
                <details class="sp-share" data-share-post>
                    <summary aria-label="Share profile"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 15V2m-5 5 5-5 5 5M7 10H4v12h16V10h-3"/></svg></summary>
                    <div class="stack">
                        <label>Profile link<input readonly type="url" value="{{ $url }}"></label>
                        <button class="button secondary compact" type="button" hidden data-title="{{ $name }} on {{ $marketBrand::name() }}">Share link</button>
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
                @include('marketplace.social.profile-roles', ['roleLimit' => 2])
                @if($ownProfile && !$preview)<a class="button secondary compact" href="{{ $url }}?visitor=1">View as a visitor</a>@endif
                @isset($backdrop['credit'])<small>Cover by <a href="{{ $backdrop['url'] }}">{{ $backdrop['credit'] }}</a></small>@endisset
            </div>
        </div>
        <nav class="sp-tabs" aria-label="Profile">
            @foreach($panels as $key => $title)<a href="#{{ $key }}">{{ $title }}</a>@endforeach
        </nav>
    </header>
    <div class="sp-layout">
        <aside class="sp-aside sp-details">
            <section class="sp-card">
                <h2>About</h2>
                @if($town)<div class="sp-town">@include('marketplace.partials.maker-glyph', ['glyph' => 'pin']){{ $town }}</div>@endif
                @include('marketplace.social.profile-roles', ['roleLimit' => 3])
                @if($activity && array_sum($activity))@include('marketplace.partials.shopper-counts')@endif
                @if($circles->isNotEmpty())
                    <h2>Circles</h2>
                    @foreach($circles->take(3) as $circle)
                        <a class="sp-line" href="{{ route('marketplace.public.social.circle',$circle->id) }}">{{ $circle->name }}</a>
                    @endforeach
                @endif
                <a class="button secondary compact" href="#about">More about {{ Str::before($name, ' ') }}</a>
            </section>
        </aside>
        <div class="sp-content">
            <section class="sp-feed" id="posts" aria-label="Posts">
                @if($ownProfile && !$preview && config('marketplace.customer_posts'))
                    @include('marketplace.social.profile-composer')
                @endif
                @forelse($stories as $post)
                    @include('marketplace.community.entry', ['entry'=>$post, 'viewer'=>$preview ? null : $viewer, 'profilePerson'=>$person, 'profilePinned'=>$post->id == $person->spotlight_id])
                    @if($loop->first)@include('marketplace.social.profile-favorites')@endif
                @empty
                    <div class="sp-card">
                        <p>No posts shared here yet.</p>
                        <a class="button secondary compact" href="{{ route('marketplace.public.community.index') }}">Explore community</a>
                    </div>
                    @include('marketplace.social.profile-favorites')
                @endforelse
                {{ $stories->links('marketplace.partials.pagination') }}
            </section>
            @if($photos->isNotEmpty())
                <section id="photos" class="sp-grid" aria-label="Photos">
                    @foreach($photos as $post)
                        <a href="{{ route('marketplace.public.community.permalink',$post->id) }}">
                            <img loading="lazy" src="{{ route('marketplace.public.community.photo',$post->id) }}" alt="{{ $post->photo->alt }}">
                        </a>
                    @endforeach
                    {{ $photos->links('marketplace.partials.pagination') }}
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
                <h2>About {{ $name }}</h2>
                @include('marketplace.social.profile-roles')
                @if($activity && array_sum($activity))@include('marketplace.partials.shopper-counts')@endif
                @if($passport)
                    @include('marketplace.partials.market-passport', ['passport' => ['makers' => collect()] + $passport])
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
        <aside class="sp-aside sp-explore">
            @include('marketplace.social.profile-favorites')
            <section class="sp-card">
                <h2>Discover</h2>
                <a class="sp-line" href="{{ route('marketplace.public.markets') }}">@include('marketplace.partials.maker-glyph', ['glyph' => 'markets']) Find markets</a>
                <a class="sp-line" href="{{ route('marketplace.public.makers') }}">@include('marketplace.partials.maker-glyph', ['glyph' => 'bag']) Meet makers</a>
                <a class="sp-line" href="{{ route('marketplace.public.social.hub') }}#circles">@include('marketplace.partials.maker-glyph', ['glyph' => 'customers']) Explore circles</a>
            </section>
        </aside>
    </div>
</div>
@endsection
