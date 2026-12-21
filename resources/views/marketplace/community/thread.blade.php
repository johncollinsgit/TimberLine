@extends('marketplace.layout')
@section('title', 'Story and comments')
@section('page-class', 'stories-page')
@section('hide-footer', true)
@section('content')
<div class="page-shell community-page story-thread">
    <a class="button compact secondary" href="{{ route('marketplace.public.stories') }}#community-{{ $post->id }}">Back to stories</a>
    <h1 class="sr-only">Story and comments</h1>
    @include('marketplace.community.entry', ['entry' => $post, 'fullStory' => true])
    <section id="comments">
        <h2>Comments</h2>
        @forelse($replies as $entry)
            @include('marketplace.community.entry')
        @empty
            <p>Be the first to comment.</p>
        @endforelse
        {{ $replies->links('marketplace.partials.pagination') }}
        @if($viewer)
            <h3>Add a comment</h3>
            @include('marketplace.community.form', ['replyTo' => $post])
        @else<a class="button secondary" href="{{ route('marketplace.public.account') }}">Sign in to comment</a>@endif
    </section>
</div>
@endsection
