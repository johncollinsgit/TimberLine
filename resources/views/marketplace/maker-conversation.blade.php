@extends($fromMaker ? 'marketplace.management-layout' : 'marketplace.layout', ['consoleRole'=>'maker', 'consoleContext'=>$maker->name, 'consoleBase'=>'/maker/'.$maker->id, 'consoleTab'=>'audience', 'consoleTitle'=>'Private messages'])
@section('title', 'Private messages')
@section('hide-footer', 'true')
@section('content')
@php
    $endpoint = $fromMaker ? route('marketplace.public.maker.conversation.send', [$maker->id, $thread->id]) : route('marketplace.public.account.maker-messages.send', $maker->id);
    $canClose = $thread && !$thread->stopped_at;
    $portrait = $maker->avatarUrl();
    $previousDay = null;
    $sameDraft = (int) old('reply_to') === ($reply ? $replyId : 0);
    $restoreQuestion = $question && (old('stamp') === $question['stamp'] || session('review_product') === $question['stamp']);
@endphp
@if($focused)
    @push('scripts')
        <script>
            window.addEventListener('load', () => requestAnimationFrame(() => {
                const message = document.querySelector('.mm-chat .chat-focused');
                const scroll = message?.closest('.chat-scroll');
                if (!scroll) return;
                scroll.scrollTop += message.getBoundingClientRect().top - scroll.getBoundingClientRect().top - 10;
                message.focus({preventScroll: true});
                window.scrollTo({top: 0, behavior: 'instant'});
            }), {once: true});
        </script>
    @endpush
@endif
@include('marketplace.partials.chat-style')
<div class="inbox-shell has-thread" data-inbox>
@include('marketplace.partials.chat-list', ['current'=>$thread?'direct-'.$thread->id:'new'])
<div class="mm-chat chat-room">
    <div class="chat-header">
        <a class="chat-icon" href="{{ $fromMaker ? route('marketplace.public.maker.audience', $maker->id) : route('marketplace.public.account.messages') }}" aria-label="Inbox" title="Back to Inbox">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7" stroke-width="2.8"/></svg>
        </a>
        <h1>
            @if($fromMaker)
                <span class="chat-shop">
                    <span class="chat-photo" aria-hidden="true">@include('marketplace.partials.maker-glyph',['glyph'=>'customers'])</span>
                    <span>{{ $displayName }}</span>
                </span>
                <a class="chat-recipient" href="{{ route('marketplace.public.maker', $maker->slug) }}" aria-label="View {{ $maker->name }} profile">{{ $displayName === 'Private shopper' ? '' : 'Shopper · ' }}#{{ $thread->id }} · {{ $maker->name }}</a>
            @else
                <a class="chat-shop" href="{{ route('marketplace.public.maker', $maker->slug) }}">
                    <span class="chat-photo" aria-hidden="true">
                        @if($portrait)
                            <img src="{{ $portrait }}" alt="" width="44" height="44" referrerpolicy="no-referrer">
                        @else
                            {{ Str::of($maker->name)->squish()->explode(' ')->take(2)->map(fn ($word) => Str::upper(mb_substr($word,0,1)))->implode('') }}
                        @endif
                    </span>
                    <span>{{ $maker->name }}</span>
                </a>
                <span class="chat-recipient">Maker</span>
            @endif
        </h1>
        @if($thread || (!$fromMaker && $follow))
            <button type="button" class="chat-icon" popovertarget="chat-settings" aria-label="Conversation settings" title="Conversation settings">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h3m5 0h8M4 17h8m5 0h3"/><circle cx="9.5" cy="7" r="2.5"/><circle cx="14.5" cy="17" r="2.5"/></svg>
            </button>
            <section id="chat-settings" popover aria-labelledby="chat-settings-title">
                <div class="chat-settings-heading">
                    <h2 id="chat-settings-title">Conversation settings</h2>
                    <button type="button" class="chat-icon" popovertarget="chat-settings" popovertargetaction="hide" aria-label="Close settings">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
                    </button>
                </div>
                @if($thread)
                    <div class="chat-alert-settings">
                        <div>
                            <h3>Message alerts</h3>
                            @if($alertsMuted)<p>Muted. Messages stay in Inbox.</p>@endif
                        </div>
                        <form method="post" action="{{ $endpoint }}">@csrf
                            <input type="hidden" name="action" value="alerts">
                            <input type="hidden" name="muted" value="{{ (int) !$alertsMuted }}">
                            <button class="button secondary">{{ $alertsMuted ? 'Unmute alerts' : 'Mute alerts' }}</button>
                        </form>
                    </div>
                @endif
                @if(!$fromMaker && $follow)
                    <h3>Name visibility</h3>
                    @if($name || $follow->share_name)
                        <p>{{ $name && $follow->share_name ? 'You appear as '.$name.' in this maker’s follower list and messages.' : 'This maker sees you as a private shopper.' }}</p>
                        <form method="post" action="{{ $endpoint }}">@csrf
                            <input type="hidden" name="action" value="privacy">
                            <input type="hidden" name="share_name" value="{{ $follow->share_name ? 0 : 1 }}">
                            <button class="button secondary">{{ $follow->share_name ? 'Hide my name from this maker' : 'Share my community name with this maker' }}</button>
                        </form>
                    @else
                        <p>This maker sees you as a private shopper. Choose a name in <a class="text-link" href="{{ route('marketplace.public.social.hub') }}#preferences">community preferences</a> to share it here.</p>
                    @endif
                @endif
                @if($canClose)
                    <details><summary>Close conversation</summary>
                        <p>Closing keeps your message history. Neither of you can send more messages.</p>
                        <form method="post" action="{{ $endpoint }}">@csrf
                            <input type="hidden" name="action" value="stop">
                            <button class="button secondary">Close this conversation</button>
                        </form>
                    </details>
                @endif
            </section>
        @endif
    </div>
    @if($focused && !$questionFocus && !$replyFocus)
        <a class="chat-alert-return" href="{{ route('marketplace.public.account.notifications', $alertFilters) }}">Back to alerts</a>
    @endif
    @if($replyUnavailable)<p class="notice" role="status">That reply is no longer available.</p>@endif
    @unless($fromMaker)
        <a hidden data-question-video class="chat-video" href="{{ route('marketplace.public.shop') }}">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M6 4.7a1.5 1.5 0 0 1 2.3-1.3l12 7.3a1.5 1.5 0 0 1 0 2.6l-12 7.3A1.5 1.5 0 0 1 6 19.3z"/></svg>
            Back to video
        </a>
    @endunless
    @if($canSend && $marketRequest !== null)
        @include('marketplace.partials.market-request-review')
    @endif
    @if($canSend && $question === [])
        <div class="stack mm-ask-item">
            <p role="status">This option is unavailable. No question was sent.</p>
            <a class="button secondary" href="{{ route('marketplace.public.maker', ['slug'=>$maker->slug, 'section'=>'products']) }}#maker-goods">Shop {{ $maker->name }}</a>
        </div>
    @elseif($canSend && $question)
        <form method="post" action="{{ $endpoint }}" class="stack mm-ask-item">
            @csrf
            @include('marketplace.partials.conversation-items', ['cards'=>[$question]])
            <input type="hidden" name="action" value="product_send">
            <input type="hidden" name="product" value="{{ $question['key'] }}">
            <input type="hidden" name="stamp" value="{{ $question['stamp'] }}">
            <input type="hidden" name="request_id" value="{{ (string) Str::uuid() }}">
            <input type="hidden" name="clip_source" value="">
            <label>Your question<textarea name="body" rows="2" required maxlength="2000" placeholder="What would you like to know?">{{ $restoreQuestion && is_string(old('body')) ? old('body') : '' }}</textarea></label>
            <label class="mm-ask-quantity">Quantity (optional) <input name="quantity" type="number" min="1" max="999" inputmode="numeric" value="{{ $restoreQuestion && is_numeric(old('quantity')) ? old('quantity') : '' }}"></label>
            <div class="mm-ask-actions">
                <a class="button secondary" href="{{ $question['url'] }}">Cancel</a>
                <button class="button" type="submit">Send question</button>
            </div>
        </form>
    @elseif($canSend && $marketRequest === null)
        @unless($thread)<p class="chat-intro">Send a private message to let this shop reply.</p>@endunless
        @if($thread && $messages->isEmpty() && $messages->currentPage() === 1)
            <p class="chat-intro">{{ $fromMaker ? 'This follower invited you to send the first message.' : 'You invited this maker to message you here.' }}</p>
        @endif
        <form method="post" action="{{ $endpoint }}" class="chat-compose">@csrf
            <input type="hidden" name="action" value="send">
            <input type="hidden" name="request_id" value="{{ $sameDraft ? old('request_id', (string) Str::uuid()) : (string) Str::uuid() }}">
            @if($reply)
                <input type="hidden" name="reply_to" value="{{ $replyId }}">
                <div class="chat-reply-context">
                    <span>Replying about <strong>{{ $reply['title'] }}</strong></span>
                    <a href="{{ route('marketplace.public.maker.conversation', [$maker->id, $thread->id]) }}" aria-label="Cancel reply">Cancel</a>
                </div>
            @endif
            <textarea id="chat-reply" aria-label="Your message" placeholder="Write a message…" name="body" rows="1" required maxlength="2000">{{ $sameDraft ? old('body') : '' }}</textarea>
            @include('marketplace.partials.inbox-emoji')
            <button class="chat-icon chat-send" aria-label="Send message" title="Send message">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3 4 18 8-18 8 3-8zm3 8h14"/></svg>
            </button>
        </form>
        @unless($thread)
            <details class="chat-invite">
                <summary>Let this maker write first</summary>
                <p>Invite this maker to send you a private message here. You can close the conversation at any time.</p>
                <form method="post" action="{{ $endpoint }}">@csrf
                    <button class="button secondary" name="action" value="invite">Invite maker to message me</button>
                </form>
            </details>
        @endunless
    @elseif(!$canSend)
        <p class="notice" role="status">This conversation is closed.</p>
    @endif
    @if($messages && $messages->isNotEmpty())
        <div class="chat-scroll" tabindex="0" role="region" aria-label="Message history">
            <div>
                @if($messages->nextPageUrl())<a class="chat-page" href="{{ $messages->nextPageUrl() }}">Older messages</a>@endif
                <ol class="mm-conversation-history" aria-label="Conversation messages">
                    @foreach($messages->getCollection()->reverse() as $message)
                        @php
                            $sent = $message->from_maker === $fromMaker;
                            $date = $message->created_at->timezone(config('marketplace.timezone','America/New_York'));
                            $day = $date->toDateString();
                            $offerReply = $fromMaker && !$sent && $canSend && $replyId !== $message->id && isset($products[$message->id]);
                            $original = !$fromMaker && !$sent ? ($products[$message->id]['question_message_id'] ?? null) : null;
                            $answer = !$fromMaker && $sent ? ($latestReplies[$message->id] ?? null) : null;
                            $watchSource = $focused === $message->id ? $sourceClip : null;
                        @endphp
                        @if($day !== $previousDay)
                            <li class="chat-day">{{ $date->isToday() ? 'Today' : $date->format('M j, Y') }}</li>
                            @php($previousDay = $day)
                        @endif
                        <li id="message-{{ $message->id }}" class="{{ $sent ? 'chat-sent' : 'chat-received' }}{{ $focused === $message->id ? ' chat-focused' : '' }}" @if($focused === $message->id) tabindex="-1" @endif>
                            <span class="chat-author">{{ $sent ? 'You' : ($fromMaker ? $displayName : $maker->name) }}</span>
                            @if($focused === $message->id)<span class="chat-focus-label">{{ $questionFocus ? 'Original question' : ($replyFocus ? 'Reply to your question' : 'From your alerts') }}</span>@endif
                            @isset($products[$message->id])
                                @include('marketplace.partials.conversation-items', ['cards'=>[$products[$message->id]]])
                            @endisset
                            <span class="chat-body">{{ $message->body }}</span>
                            @if($offerReply || $original || $answer || $watchSource)
                                <div class="chat-context-actions">
                                    @if($offerReply)
                                        <a class="chat-question-action" href="{{ route('marketplace.public.maker.conversation', [$maker->id, $thread->id, 'reply_to' => $message->id]) }}#chat-reply">Reply to question</a>
                                    @elseif($original)
                                        <a class="chat-question-action" href="{{ route('marketplace.public.account.maker-messages', [$maker->id, 'question' => $original]) }}#message-{{ $original }}">View question</a>
                                    @elseif($answer)
                                        <a class="chat-question-action" href="{{ route('marketplace.public.account.maker-messages', [$maker->id, 'reply' => $answer]) }}#message-{{ $answer }}">View latest reply</a>
                                    @endif
                                    @if($watchSource)
                                        <a class="chat-question-action" href="{{ route('marketplace.public.watch.show', $watchSource->id) }}#clip-{{ $watchSource->id }}">Watch original clip</a>
                                    @endif
                                </div>
                            @endif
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
