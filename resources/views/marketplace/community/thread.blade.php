@extends('marketplace.layout')
@section('title', 'Community post')
@section('content')
<div class="page-shell community-page">
    <a class="back-link" href="{{ route('marketplace.public.community.index') }}">Community</a>
    <h1>Community post</h1>
    @include('marketplace.community.entry', ['entry' => $post])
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
