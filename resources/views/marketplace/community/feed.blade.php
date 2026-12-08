@extends('marketplace.layout')
@section('title', 'Community')
@section('content')
<div class="page-shell community-page">
    <h1>{{ $maker ? $maker->name.' posts' : ($market ? $market->name.' posts' : 'Community') }}</h1>
    <nav class="feed-tabs" aria-label="Community pages">
        <a href="{{ route('marketplace.public.community.index') }}" @unless($maker || $market) aria-current="page" @endunless>All posts</a>
        <a href="{{ route('marketplace.public.social.hub') }}">Maker circles &amp; friends</a>
        <a href="{{ route('marketplace.public.community.featured') }}">Featured photos</a>
        @if($viewer)<a href="{{ route('marketplace.public.community.mine') }}">Your contributions</a>@endif
    </nav>
    @if($viewer)
        <details class="community-compose" @if($errors->any()) open @endif><summary>Write a post or share a photo</summary>
            @include('marketplace.community.form', ['replyTo' => null, 'preferredActor' => $maker ? 'maker:'.$maker->id : ($market ? 'market:'.$market->id : 'customer')])
        </details>
    @else
        <p><a class="text-link" href="{{ route('marketplace.public.account') }}">Sign in to post, comment or like</a></p>
    @endif
    @forelse($posts as $entry)
        @include('marketplace.community.entry')
    @empty
        <p>No posts have been published here yet.</p>
    @endforelse
    {{ $posts->links('marketplace.partials.pagination') }}
</div>
@endsection
