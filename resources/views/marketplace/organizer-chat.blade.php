@extends('marketplace.layout')
@section('title', 'Market messages')
@section('hide-footer', 'true')
@section('content')
@include('marketplace.partials.chat-style')
@php
    $endpoint = $thread ? route('marketplace.public.account.market-chat.reply', $thread->id) : route('marketplace.public.account.contact-organizer.send', $market->id);
    $previousDay = null;
@endphp
<div class="inbox-shell has-thread" data-inbox>
@include('marketplace.partials.chat-list', ['current'=>$thread?'market-'.$thread->id:'new'])
<div class="mm-chat chat-room">
    <div class="chat-header">
        <a class="chat-icon" href="{{ route('marketplace.public.account.messages', $asTeam ? ['inquiries' => $market->id] : []) }}#organizer-inbox" aria-label="Inbox" title="Back to Inbox">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7" stroke-width="2.8"/></svg>
        </a>
        <h1>
            <a class="chat-shop" href="{{ route('marketplace.public.markets.show', $market->slug) }}">{{ $market->name }}</a>
            <span class="chat-recipient">{{ $asTeam ? 'Private shopper · #'.$thread->id : 'Market organizers' }} · {{ $market->starts_at->timezone($market->timezone)->format('M j, Y') }}</span>
        </h1>
        @if($thread && $canSend)
            <button type="button" class="chat-icon" popovertarget="chat-settings" aria-label="Conversation settings" title="Conversation settings">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h3m5 0h8M4 17h8m5 0h3"/><circle cx="9.5" cy="7" r="2.5"/><circle cx="14.5" cy="17" r="2.5"/></svg>
            </button>
            <section id="chat-settings" popover aria-label="Conversation settings">
                <h2>Close conversation?</h2>
                <p>You’ll keep the history. Neither side can send more messages.</p>
                <form method="post" action="{{ $endpoint }}">@csrf
                    <button name="action" value="close" class="button secondary">Close conversation</button>
                    <button type="button" class="text-button" popovertarget="chat-settings" popovertargetaction="hide">Cancel</button>
                </form>
            </section>
        @endif
    </div>
    @if($canSend)
        @unless($thread)<p class="chat-intro">Only the approved organizers for this date can see and reply to your message.</p>@endunless
        <form method="post" action="{{ $endpoint }}" class="chat-compose">@csrf
            <input type="hidden" name="request_id" value="{{ (string) Str::uuid() }}">
            <textarea id="chat-reply" aria-label="Your message" placeholder="Write a message…" name="body" rows="1" required maxlength="2000">{{ old('body') }}</textarea>
            @include('marketplace.partials.inbox-emoji')
            <button class="chat-icon chat-send" aria-label="Send message" title="Send message">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3 4 18 8-18 8 3-8zm3 8h14"/></svg>
            </button>
        </form>
    @else
        <p class="notice" role="status">This conversation is closed.</p>
    @endif
    @if($messages)
        <div class="chat-scroll" tabindex="0" role="region" aria-label="Message history">
            <div>
                @if($messages->nextPageUrl())<a class="chat-page" href="{{ $messages->nextPageUrl() }}">Older messages</a>@endif
                <ol class="mm-conversation-history" aria-label="Conversation messages">
                    @foreach($messages->getCollection()->reverse() as $message)
                        @php
                            $line = $message->payload;
                            $sent = $line['sender'] === $reader->id;
                            $date = $message->created_at->timezone($market->timezone);
                            $day = $date->toDateString();
                        @endphp
                        @if($day !== $previousDay)
                            <li class="chat-day">{{ $date->isToday() ? 'Today' : $date->format('M j, Y') }}</li>
                            @php($previousDay = $day)
                        @endif
                        <li class="{{ $sent ? 'chat-sent' : 'chat-received' }}">
                            <span class="chat-author">{{ $sent ? 'You' : ($line['team'] ? 'Market organizer' : 'Private shopper') }}</span>
                            <span class="chat-body">{{ $line['body'] }}</span>
                            <time datetime="{{ $date->toIso8601String() }}" title="{{ $date->format('M j, Y g:i A T') }}">{{ $date->format('g:i A') }}</time>
                        </li>
                    @endforeach
                </ol>
                @if($messages->previousPageUrl())<a class="chat-page" href="{{ $messages->previousPageUrl() }}">Newer messages</a>@endif
            </div>
        </div>
    @endif
</div>
</div>
@endsection
