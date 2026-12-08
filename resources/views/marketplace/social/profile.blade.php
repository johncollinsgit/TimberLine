@extends('marketplace.layout')
@section('title', $name.' · Community')
@section('content')
<div class="page-shell community-page social-network">
    <nav class="feed-tabs"><a href="{{ route('marketplace.public.social.hub') }}">Circles and friends</a>@if($maker)<a href="{{ route('marketplace.public.maker',$maker->slug) }}">Maker profile</a>@endif</nav>
    <header class="community-byline">@if($maker)@include('marketplace.partials.craft-avatar')@endif<h1>{{ $name }}</h1></header>
    @if($maker)<p>{{ $maker->city }}</p>@endif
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
        @forelse($names as $label)<p><strong>{{ $label }}</strong></p>@empty<p>Recognition is open to community members who choose to participate.</p>@endforelse
        <a href="{{ route('marketplace.public.social.hub') }}#preferences" class="text-link">Manage recognition</a></section>
    @endif
    @if($ownProfile && $kind === 'person')
        <a class="button secondary" href="{{ route('marketplace.public.social.hub') }}#preferences">Edit my community profile</a>
    @elseif($viewer && ! $ownProfile)@include('marketplace.social.report',['reportKind'=>$kind,'reportId'=>$target])@endif
</div>
@endsection
