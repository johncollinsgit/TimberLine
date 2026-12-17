@extends('marketplace.layout')
@section('title', 'New message')
@section('content')
@include('marketplace.partials.chat-style')
<div class="mm-chat chat-index">
    <div class="chat-title">
        <h1>New message</h1>
        <a class="chat-tool" href="{{ route('marketplace.public.account.messages') }}">Inbox</a>
    </div>
    <form class="chat-search" method="get" action="{{ route('marketplace.public.account.messages') }}" role="search">
        <input type="hidden" name="new" value="1">
        <input type="search" name="q" aria-label="Find a maker by name" placeholder="Find a maker by name" value="{{ $term }}" maxlength="80">
        <button class="chat-tool">Search</button>
    </form>
    <section class="chat-list">
        <h2>{{ $term ? 'Search results' : 'Choose a maker' }}</h2>
        @forelse($makers as $maker)
            @php($image = $maker->avatarUrl())
            <div class="chat-entry">
                <a class="chat-person" href="{{ route('marketplace.public.maker',$maker->slug) }}">
                    <span class="chat-photo" aria-hidden="true">
                        @if($image)<img src="{{ $image }}" width="44" height="44" loading="lazy" referrerpolicy="no-referrer" alt="">
                        @else{{ mb_substr($maker->name,0,1) }}@endif
                    </span>
                    <span><strong>{{ $maker->name }}</strong><small>{{ $maker->city }}</small></span>
                </a>
                @if($maker->following)
                    <a class="chat-choice" href="{{ route('marketplace.public.account.maker-messages',$maker->id) }}" aria-label="Message {{ $maker->name }}">{{ $maker->conversation_id ? 'Open chat' : 'Message' }}</a>
                @else
                    <form method="post" action="{{ route('marketplace.public.account.maker-messages.send',$maker->id) }}">@csrf
                        <button class="chat-choice" name="action" value="follow_to_chat" aria-label="Follow &amp; message {{ $maker->name }}">Follow &amp; message</button>
                    </form>
                @endif
            </div>
        @empty
            <p>{{ $term ? 'No available makers match that name.' : 'No makers are available for a new conversation.' }}</p>
        @endforelse
        @if($term !== '')<a class="back-link" href="{{ route('marketplace.public.account.messages',['new'=>1]) }}">Show all makers</a>@endif
        {{ $makers->links('marketplace.partials.pagination') }}
    </section>
    <p class="chat-intro">Only shops with an active owner appear here. Following opens the composer. You decide when to send.</p>
</div>
@endsection
