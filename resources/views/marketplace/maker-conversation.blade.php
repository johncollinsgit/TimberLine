@extends($fromMaker ? 'marketplace.management-layout' : 'marketplace.layout', ['consoleRole'=>'maker', 'consoleContext'=>$maker->name, 'consoleBase'=>'/maker/'.$maker->id, 'consoleTab'=>'audience', 'consoleTitle'=>'Private messages'])
@section('title', 'Private messages')
@section('content')
@php($endpoint = $fromMaker ? route('marketplace.public.maker.conversation.send', [$maker->id, $thread->id]) : route('marketplace.public.account.maker-messages.send', $maker->id))
<div class="page-shell narrow">
    <a class="back-link" href="{{ $fromMaker ? route('marketplace.public.maker.audience', $maker->id) : route('marketplace.public.account.messages') }}">Back to messages</a>
    <h1>{{ $fromMaker ? $displayName : $maker->name }}</h1>
    @if($canSend && $marketRequest !== null)
        @include('marketplace.partials.market-request-review')
    @endif
    @if(!$fromMaker && $follow)
        <details class="panel">
            <summary>Follower privacy</summary>
            @if($name || $follow->share_name)
                <p>{{ $name && $follow->share_name ? 'You appear as '.$name.' in this maker’s follower list and messages.' : 'This maker sees you as a private shopper.' }}</p>
                <form method="post" action="{{ $endpoint }}">@csrf
                    <input type="hidden" name="action" value="privacy">
                    <input type="hidden" name="share_name" value="{{ $follow->share_name ? 0 : 1 }}">
                    <button class="button secondary">{{ $follow->share_name ? 'Hide my name from this maker' : 'Share my community name with this maker' }}</button>
                </form>
            @else
                <p>This maker sees you as a private shopper. You can choose a discoverable name in <a class="text-link" href="{{ route('marketplace.public.social.hub') }}#preferences">community preferences</a> and share it here.</p>
            @endif
        </details>
    @endif
    @if($messages && $messages->isNotEmpty())
        <ol class="mm-conversation-history" aria-label="Conversation messages">
            @foreach($messages->getCollection()->reverse() as $message)
                <li class="panel"><strong>{{ $message->from_maker ? $maker->name : ($fromMaker ? $displayName : 'You') }}</strong>
                    <time datetime="{{ $message->created_at->toIso8601String() }}">{{ $message->created_at->utc()->format('M j, Y · H:i').' UTC' }}</time>
                    <p class="preserve-lines">{{ $message->body }}</p>
                </li>
            @endforeach
        </ol>
        <nav class="inline-actions" aria-label="Message history">
            @if($messages->nextPageUrl())<a class="text-link" href="{{ $messages->nextPageUrl() }}">Older messages</a>@endif
            @if($messages->previousPageUrl())<a class="text-link" href="{{ $messages->previousPageUrl() }}">Newer messages</a>@endif
        </nav>
    @endif
    @if($canSend && $marketRequest === null)
        @unless($thread)<p>Send a private message to let this shop reply. Either of you can close the conversation.</p>@endunless
        <form method="post" action="{{ $endpoint }}" class="stack panel">@csrf
            <input type="hidden" name="action" value="send">
            <input type="hidden" name="request_id" value="{{ old('request_id', (string) Str::uuid()) }}">
            <label>Your message<textarea name="body" rows="3" required maxlength="2000">{{ old('body') }}</textarea></label>
            <button class="button">Send message</button>
        </form>
    @elseif(!$canSend)
        <p class="notice" role="status">This conversation is closed.</p>
    @endif
    @if($thread && !$thread->stopped_at)
        <details class="panel"><summary>Close conversation</summary>
            <p>Closing keeps your message history. Neither of you can send more messages.</p>
            <form method="post" action="{{ $endpoint }}">@csrf
                <input type="hidden" name="action" value="stop">
                <button class="button secondary">Close this conversation</button>
            </form>
        </details>
    @endif
</div>
@endsection
