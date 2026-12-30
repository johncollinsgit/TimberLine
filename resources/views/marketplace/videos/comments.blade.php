@if(!$video->commentsEnabled())
    <p>Comments are off for this video.</p>
@else
@php
    ['viewer' => $commentViewer, 'authors' => $commentAuthors, 'comments' => $filmComments, 'origin' => $clipOrigin, 'focus' => $focusAnswer, 'top' => $top] =
        app(\App\Services\Marketplace\VideoComments::class)->panel(request(), $video);
    $shortDiscussion = $shortDiscussion ?? false;
    $longDiscussion = $video->format === 'long';
    $commentLogin = route('marketplace.public.account', match (true) {
        $shortDiscussion => ['role' => 'customer', 'return_clip' => $video->id.'-comments'],
        $longDiscussion => ['role' => 'customer', 'return_to' => 'film-'.$video->id],
        default => [],
    });
    $commentErrors = $errors->getBag('videoComment'.$video->id);
    $commentRetry = $commentErrors->any();
    $shopReply = $commentAuthors->has('maker:'.$video->maker_id);
    $replyTo = $commentRetry && is_numeric(old('reply_to')) ? $filmComments->firstWhere('id', (int) old('reply_to')) : null;
@endphp
@once
    @push('head')
        <style>
            .film-comments{color:#173b2e;background:#fffef9;padding:clamp(.75rem,2vw,1.2rem);border-radius:.75rem;overflow-wrap:anywhere;text-align:left;min-width:0;font-size:1rem;line-height:1.5}
            .film-comments [data-replying]:not([hidden]){display:flex;gap:.6rem;justify-content:space-between;align-items:center}
            .film-comments .film-answer p{white-space:pre-wrap;margin:.4rem 0}
            .film-comments .film-answer small,.film-comments small{color:#516557;line-height:1.45;font-size:.87rem}
            .film-comments form.stack{display:grid;gap:.65rem;min-width:0;margin:.65rem 0}
            .film-comments label{display:grid;gap:.25rem;min-width:0;color:inherit;text-align:left}
            .film-comments .film-agree{display:flex;gap:.6rem;align-items:flex-start;flex-direction:row;font-weight:400;font-size:.93rem}
            .film-comments .film-agree input{accent-color:#214a36;width:1.15rem;height:1.15rem;min-height:0;margin:.2rem 0;flex:none}
            .film-comments :is(input[type=text],textarea,select){width:100%;min-width:0;max-width:100%;font-size:1rem;color:#173b2e;background:#fff;padding:.58rem}
            .film-comments :is(summary,.text-button){cursor:pointer;color:#235438;min-height:40px;padding:.45rem 0;font-size:.92rem}
            .film-comments [role=alert]{color:#952e20}.film-comments [role=status]{padding:.75rem;background:#e7efdc}
        </style>
    @endpush
@endonce
<section class="film-comments" data-discussion id="video-comments-{{ $video->id }}" aria-label="Comments on {{ \App\Services\Marketplace\WatchTitle::display($video) }}">
    @if(session('video_comment_'.$video->id))
        <p role="status">{{ session('video_comment_'.$video->id) }}</p>
    @endif
    @if($commentViewer)
        <div data-comment-receipt hidden>
            <strong role="status" tabindex="-1"></strong>
            <a class="button secondary compact" href="{{ route('marketplace.public.community.mine') }}">My contributions</a>
            @if($shortDiscussion)
                <button class="button compact" type="button" data-continue-watching>Back to video</button>
            @else
                <button class="button compact" type="button" data-more-comments>Write another</button>
            @endif
        </div>
        <form class="stack" data-public-comment method="post" action="{{ route('marketplace.public.watch.comments', $video->id) }}"
            @if($shortDiscussion) data-comment-scope="{{ hash_hmac('sha256', 'short-comment:'.$commentViewer->id.':'.$video->id.':'.$video->revision, config('app.key')) }}" @endif
            @if($commentRetry) data-comment-retry @endif>
            @csrf
            <input type="hidden" name="request_key" value="{{ (string) Str::uuid() }}">
            <input type="hidden" name="video_revision" value="{{ $video->revision }}">
            <input type="hidden" name="comments_page" value="{{ $filmComments->currentPage() }}">
            @if($clipOrigin)<input type="hidden" name="clip_origin" value="{{ $clipOrigin }}">@endif
            @foreach($commentErrors->all() as $error)<div role="alert">{{ $error }}</div>@endforeach
            <input type="hidden" name="reply_to" value="{{ $replyTo?->id }}" @disabled(!$replyTo)>
            <div data-replying @if(!$replyTo) hidden @endif>
                <div aria-live="polite">
                    <span>Reply to <strong>{{ $replyTo?->public_name }}</strong></span>
                    <span data-question-text>{{ $replyTo?->body }}</span>
                </div>
                <button type="button" data-stop-reply aria-label="Close reply" title="Close reply">
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                        <path d="m6 6 12 12M18 6 6 18"/>
                    </svg>
                </button>
            </div>
            @if($shortDiscussion)
                <div class="film-restored" data-restored-comment hidden>
                    <small role="status">Unconfirmed comment restored.</small>
                    <button class="button compact secondary" type="button" data-discard-comment>Discard draft</button>
                </div>
            @endif
            <div role="alert" tabindex="-1" data-comment-error hidden>
                <span></span>
                <a class="button secondary compact" data-check-comments href="{{ route('marketplace.public.community.mine') }}">My contributions</a>
                <a class="button secondary compact" data-comment-login @if($shortDiscussion) data-clip-login @elseif($longDiscussion) data-film-login @endif href="{{ $commentLogin }}">Sign in</a>
            </div>
            <label class="film-text"><span class="sr-only">Leave a comment</span>
                <textarea name="body" rows="2" required maxlength="1500" placeholder="{{ $shortDiscussion ? 'Ask or comment…' : 'What caught your eye?' }}">{{ $commentRetry && is_string(old('body')) ? old('body') : '' }}</textarea>
            </label>
            @if($commentAuthors->count() > 1)
                <label class="film-author"><span data-author-label>{{ $replyTo ? 'Reply as' : 'Comment as' }}</span>
                    <select name="actor">
                        @foreach($commentAuthors as $key => $actor)
                            <option value="{{ $key }}" @selected($commentRetry && old('actor') === $key)>{{ $actor['name'] }}</option>
                        @endforeach
                    </select>
                </label>
            @else
                <input type="hidden" name="actor" value="customer">
            @endif
            @php($commentName = $commentRetry ? (is_string(old('public_name')) ? old('public_name') : '') : app(\App\Services\Marketplace\CommunityAuthors::class)->commentName($commentViewer))
            <details class="film-name" @if($commentRetry && old('public_name')) open @endif>
                <summary><span data-public-label>{{ $commentName ?: 'Market member' }}</span></summary>
                <label>Public name (optional)
                    <input type="text" name="public_name" maxlength="100" autocomplete="off" value="{{ $commentName }}">
                </label>
                <small>Your profile name links to your profile. Clear it to appear as Market member.</small>
            </details>
            <small class="film-visibility">Public after review</small>
            <div class="film-consent">
                <label class="film-agree"><input name="promise" type="checkbox" value="1" required aria-label="I agree to the community rules"> I agree to the community rules</label>
                <details class="film-rules">
                    <summary aria-label="Read community rules">Read</summary>
                    <p>Be kind and stay on topic. No campaigning, harassment or spam. Keep order numbers and contact details private.</p>
                </details>
            </div>
            <div class="inline-actions">
                <button class="button compact" type="submit">Send</button>
            </div>
        </form>
    @else
        @if($shortDiscussion)
            <a class="button compact" data-clip-login href="{{ $commentLogin }}">Sign in to comment</a>
        @else
            <p><a class="button secondary compact" @if($longDiscussion) data-film-login @endif href="{{ $commentLogin }}">Sign in to comment</a></p>
        @endif
    @endif
    @forelse($filmComments as $comment)
        <article class="film-answer" @if($comment->parent_id) data-response @endif id="answer-{{ $comment->id }}" tabindex="-1" @if($focusAnswer?->is($comment)) data-focus-answer @endif>
            @if($comment->maker)
                @include('marketplace.partials.craft-avatar', ['maker' => $comment->maker])
            @else
                <span class="craft-avatar craft-initial" aria-hidden="true">{{ mb_substr($comment->public_name, 0, 1) }}</span>
            @endif
            <div class="answer-message">
                @if($comment->parent && !$filmComments->contains('id', $comment->parent_id))
                    <a class="answer-context" href="{{ route('marketplace.public.watch.discussion', $comment->parent_id) }}">{{ Str::limit($comment->parent->body, 75) }}</a>
                @endif
                <div class="answer-head">
                    <strong>@if($authorUrl = $comment->authorUrl())<a class="community-author" href="{{ $authorUrl }}">{{ $comment->public_name }}</a>@else{{ $comment->public_name }}@endif</strong>
                    @if($comment->actor_kind !== 'customer')<span>{{ $comment->actor_kind === 'maker' ? 'Maker' : 'Organizer' }}</span>@endif
                    @unless($comment->parent_id)
                        @include('marketplace.partials.top-comment', ['candidate' => $comment->id])
                    @endunless
                </div>
                <p data-comment-text>{{ $comment->body }}</p>
            </div>
            <div class="answer-tools">
                <time datetime="{{ $comment->published_at->toIso8601String() }}" title="{{ $comment->published_at->format('M j, Y') }}">{{ $comment->published_at->format('M j') }}</time>
                @include('marketplace.partials.comment-heart', ['member' => $commentViewer, 'note' => $comment,
                    'endpoint' => route('marketplace.public.watch.comments.like', [$video->id, $comment->id]), 'edition' => $video->revision])
                @if($commentViewer && !$comment->parent_id && $commentViewer->id !== $comment->identity_id)
                    <button type="button" data-reply-to="{{ $comment->id }}" data-reply-name="{{ $comment->public_name }}"
                        @if($shopReply) data-reply-actor="maker:{{ $video->maker_id }}" @endif>{{ $shopReply ? 'Reply as maker' : 'Reply' }}</button>
                @endif
            </div>
            <span data-community-status role="status"></span>
            @if($commentViewer?->id === $comment->identity_id)
                <details>
                    <summary aria-label="Withdraw comment"><span aria-hidden="true">•••</span></summary>
                    <form method="post" action="{{ route('marketplace.public.watch.comments.withdraw', [$video->id, $comment->id]) }}">
                        @csrf
                        @if($clipOrigin)<input type="hidden" name="clip_origin" value="{{ $clipOrigin }}">@endif
                        <button class="button compact secondary">Confirm withdrawal</button>
                    </form>
                </details>
            @elseif($commentViewer)
                @php($reportErrors = $errors->getBag('videoReport'.$comment->id))
                <details @if($reportErrors->any()) open @endif>
                    <summary aria-label="Report this comment"><span aria-hidden="true">•••</span></summary>
                    <form class="stack" method="post" action="{{ route('marketplace.public.watch.comments.report', [$video->id, $comment->id]) }}">
                        @csrf
                        <input type="hidden" name="comments_page" value="{{ $filmComments->currentPage() }}">
                        @if($clipOrigin)<input type="hidden" name="clip_origin" value="{{ $clipOrigin }}">@endif
                        @foreach($reportErrors->all() as $error)<div role="alert">{{ $error }}</div>@endforeach
                        <label>What’s the issue?
                            <select name="topic">
                                <option value="">Other concern</option>
                                @foreach(\App\Services\Marketplace\CommunityReports::TOPICS as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>What should we review?
                            <textarea name="reason" required maxlength="250" rows="2">{{ $reportErrors->any() && is_string(old('reason')) ? old('reason') : '' }}</textarea>
                        </label>
                        <small>Only the moderation team receives this report.</small>
                        <button class="button secondary compact">Send report</button>
                    </form>
                </details>
            @endif
        </article>
    @empty
        @unless($shortDiscussion)<p>No comments yet. What would you like to know about this maker’s work?</p>@endunless
    @endforelse
    @if($filmComments->hasPages())
        <nav class="inline-actions" aria-label="Video comments">
            @if($filmComments->previousPageUrl())<a class="text-link" href="{{ $filmComments->previousPageUrl() }}">Newer comments</a>@endif
            @if($filmComments->nextPageUrl())<a class="text-link" href="{{ $filmComments->nextPageUrl() }}">Older comments</a>@endif
        </nav>
    @endif
</section>
@endif
