@extends('marketplace.layout')
@if(isset($post->story_context['video_ref']))
    @push('head') @vite('resources/js/marketplace-videos.js') @endpush
@endif
@section('title', 'Story and comments')
@section('page-class', 'stories-page')
@section('hide-footer', true)
@section('content')
<div class="page-shell community-page story-thread" data-watch-story>
    @if(session('opened_story_notice.entry') === $post->id && session('opened_story_notice.viewer') === $viewer?->id)
        @include('marketplace.community.notice-back', ['entry' => $post])
    @elseif($circle)
        <a class="thread-back" href="{{ route('marketplace.public.social.circle', $circle->id) }}#community-{{ $post->id }}">@include('marketplace.partials.maker-glyph', ['glyph'=>'next']) {{ $circle->name }}</a>
    @else
        <a @class(['thread-back', 'thread-return' => $position]) href="{{ route('marketplace.public.stories', $position) }}#community-{{ $post->id }}">@include('marketplace.partials.maker-glyph', ['glyph'=>'next']) {{ isset($position['feed']) ? 'Back to Following' : (($basketPreview ?? false) ? 'Community' : 'Stories') }}</a>
    @endif
    <h1 class="sr-only">Story and comments</h1>
    @include('marketplace.community.entry', ['entry' => $post, 'fullStory' => true])
    <section id="comments" data-discussion>
        <div class="inline-actions">
            <h2>Comments</h2>
            <a class="button secondary compact" data-top-link="{{ route('marketplace.public.community.permalink', '__winner__') }}"
               @if($top && !$replies->contains('id', $top)) href="{{ route('marketplace.public.community.permalink', $top) }}" @else hidden @endif>Top comment</a>
        </div>
        @forelse($replies as $entry)
            @include('marketplace.community.entry')
        @empty
            @unless($viewer)<p>Be the first to comment.</p>@endunless
        @endforelse
        {{ $replies->links('marketplace.partials.pagination') }}
        @if($viewer && $authors->isNotEmpty())
            <h3 class="sr-only">Add a comment</h3>
            @error('request_key')
                <a class="button compact secondary" href="{{ route('marketplace.public.community.mine') }}">Check My posts</a>
            @enderror
            @include('marketplace.community.form', ['replyTo' => $post])
        @elseif(!$viewer)<a class="button secondary" href="{{ route('marketplace.public.account', ['role' => 'customer', 'return_to' => 'comment-'.$post->id]) }}">Sign in to comment</a>@endif
    </section>
</div>
@endsection
