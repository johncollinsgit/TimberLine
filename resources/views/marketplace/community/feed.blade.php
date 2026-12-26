@extends('marketplace.layout')
@section('title', 'Real Local Stories')
@section('page-class', 'stories-page')
@section('hide-footer', true)
@section('content')
@if($viewer)
    <div class="stories-layout community-archive">
        @include('marketplace.partials.community-menu', ['identity' => $viewer])
@endif
<div class="page-shell community-page story-thread">
    <header class="stories-heading"><div><h1>{{ $maker ? $maker->name.' stories' : ($market ? $market->name.' stories' : 'Real Local Stories') }}</h1><p>Only good news.</p></div></header>
    <nav class="stories-filter" aria-label="Community pages">
        <a href="{{ route('marketplace.public.stories') }}">All stories</a>
        <a href="{{ route('marketplace.public.social.hub') }}">Maker circles &amp; friends</a>
        <a href="{{ route('marketplace.public.community.featured') }}">Featured photos</a>
        @if($viewer)<a href="{{ route('marketplace.public.community.mine') }}">Your contributions</a>@endif
    </nav>
    @if($authors->isNotEmpty())
        <details class="community-compose" @if($errors->any()) open @endif><summary>Write a post or share a photo</summary>
            @include('marketplace.community.story-authors')
        </details>
    @elseif(!$viewer)
        <p><a class="text-link" href="{{ route('marketplace.public.account') }}">Sign in to comment or like</a></p>
    @endif
    <div class="stories-stream" data-community-stream>
    @php($storyDates = app(\App\Services\Marketplace\StudioStories::class)->feedDates($posts))
    @forelse($posts as $entry)
        @include('marketplace.community.entry')
    @empty
        <p>No posts have been published here yet.</p>
    @endforelse
    </div>
    @include('marketplace.community.discover-makers')
    {{ $posts->links('marketplace.partials.pagination') }}
</div>
@if($viewer)
    </div>
@endif
@endsection
