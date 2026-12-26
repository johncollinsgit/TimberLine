@extends('marketplace.layout')
@section('title', $name.' · Community')
@push('head') @vite('resources/js/marketplace-feed.js') @endpush
@section('content')
<div class="page-shell community-page social-network community-photo-page">
    @if($person)
        @include('marketplace.social.showcase')
    @elseif($cover)
        @include('marketplace.community.photo-heading', [
            'heading' => $name, 'description' => $maker->city, 'backUrl' => route('marketplace.public.social.hub'), 'backLabel' => 'Circles and friends',
            'actionUrl' => route('marketplace.public.maker', $maker->slug), 'actionLabel' => 'View maker profile',
        ])
    @else
        <header class="community-profile-intro">
            <a class="community-back" href="{{ route('marketplace.public.social.hub') }}">Circles and friends</a>
            <div>@if($maker)@include('marketplace.partials.craft-avatar')@else<span class="craft-avatar craft-initial" aria-hidden="true">{{ mb_substr($name, 0, 1) }}</span>@endif<h1>{{ $name }}</h1></div>
            @if($maker)<a class="text-link" href="{{ route('marketplace.public.maker', $maker->slug) }}">View maker profile</a>@endif
        </header>
    @endif
    <details class="community-compose" data-share-post>
        <summary>Share {{ $ownProfile && ! $preview ? 'my' : 'this' }} community profile</summary>
        <div class="stack">
            <label>Profile link<input type="url" readonly value="{{ route('marketplace.public.social.profile', [$kind, $target]) }}"></label>
            <button class="button secondary compact" type="button" hidden data-title="{{ $name }} on {{ \App\Services\Marketplace\MarketplaceBrand::name() }}">Share link</button>
            <small role="status"></small>
        </div>
    </details>
    @if($activity && array_sum($activity))
        @include('marketplace.partials.shopper-counts')
    @endif
    @if($passport)
        @include('marketplace.partials.market-passport')
    @elseif($ownProfile && $kind === 'person' && ! $preview)
        <a class="button secondary" href="{{ route('marketplace.public.account') }}#market-passport">View your private Market Passport</a>
    @endif
    @if($person && $viewer && !$ownProfile && !$preview && $connections->isEmpty())
        @include('marketplace.social.block-person')
    @endif
    @foreach($connections as $actorKey=>$connection)
        <div class="community-entry"><p>Connecting as {{ $connection['label'] }}</p>
        @include('marketplace.social.friend-form',['actorKey'=>$actorKey,'targetId'=>$target,'edge'=>$connection['edge']])
        @if($connection['sharedCircles']->isNotEmpty())<h3>Circles you share</h3><ul>@foreach($connection['sharedCircles'] as $circle)<li><a href="{{ route('marketplace.public.social.circle',$circle->id) }}">{{ $circle->name }}</a></li>@endforeach</ul>@endif
        @if($connection['mutuals']->isNotEmpty())<h3>Mutual friends</h3><ul>@foreach($connection['mutuals'] as $id=>$label)<li><a href="{{ route('marketplace.public.social.profile',[$kind,$id]) }}">{{ $label }}</a></li>@endforeach</ul>@endif</div>
    @endforeach
    <section class="community-entry"><h2>Maker circles</h2>
        @forelse($circles as $circle)<p><a class="button compact secondary" href="{{ route('marketplace.public.social.circle',$circle->id) }}">{{ $circle->name }}</a></p>
        @empty<p>No public circle memberships yet.</p>@endforelse
        <a class="text-link" href="{{ route('marketplace.public.social.hub') }}">Explore circles</a>
    </section>
    @if($maker)
        <section class="community-entry"><h2>Confirmed markets</h2>
        @forelse($markets as $market)<p><a class="community-author" href="{{ route('marketplace.public.markets.show',$market->slug) }}">{{ $market->name }}</a>
            · {{ $market->starts_at->timezone($market->timezone)->format('M j, Y') }} @if($market->ends_at->isPast()) · Past appearance @endif</p>
        @empty<p>No confirmed market appearances yet.</p>@endforelse
        {{ $markets->links('marketplace.partials.pagination') }}</section>
        <section class="community-entry"><h2>Top Supporters</h2>
        @forelse($names as $supporter)<p><strong>@include('marketplace.social.supporter')</strong></p>@empty<p>Recognition is open to community members who choose to participate.</p>@endforelse
        @if($viewer)
            <a href="{{ route('marketplace.public.social.hub') }}#preferences" class="text-link">Manage recognition</a>
        @else
            <a href="{{ route('marketplace.public.account') }}" class="text-link">Sign in to manage recognition</a>
        @endif</section>
    @endif
    @if(! $cover)
        @if($discovery->isNotEmpty())@include('marketplace.community.discover-makers')
        @else
            <aside class="community-craft-card">
                <img src="{{ $craft['src'] }}" alt="{{ $craft['alt'] }}" width="480" height="270" loading="lazy">
                <div><h2>Explore the crafts</h2><a class="button secondary compact" href="{{ route('marketplace.public.shop.category','art-prints') }}">Browse art &amp; prints</a>
                <small>Photo by <a href="{{ $craft['url'] }}">{{ $craft['credit'] }}</a></small></div>
            </aside>
        @endif
    @endif
    @if($viewer && ! $ownProfile)@include('marketplace.social.report',['reportKind'=>$kind,'reportId'=>$target])@endif
</div>
@endsection
