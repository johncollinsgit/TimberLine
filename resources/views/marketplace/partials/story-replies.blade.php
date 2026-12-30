@php
    $film = isset($video);
    $login = match (true) {
        !$film => ['return_to' => 'comment-'.$post->id],
        $video->format === 'short' => ['return_clip' => $video->id.'-comments'],
        default => ['return_to' => 'film-'.$video->id],
    };
@endphp
<div data-story-panel="{{ $film ? 'video-'.$video->id : 'community-'.$post->id }}">
    @if($viewer)
        <form method="post" data-story-reply action="{{ $film ? route('marketplace.public.watch.comments', $video->id) : route('marketplace.public.community.reply', $post->id) }}">
            @csrf
            <input type="hidden" name="request_key" value="{{ Str::uuid() }}">
            @if($film)<input type="hidden" name="video_revision" value="{{ $video->revision }}">@endif
            <input type="hidden" data-reply-target name="{{ $film ? 'reply_to' : 'reply_to_id' }}" value="{{ $question?->id }}">
            <div data-reply-context @if(!$question) hidden @endif>
                <div><strong>Replying to <span>{{ $question?->public_name }}</span></strong>
                    <small>{{ $question ? Str::limit(Str::squish($question->body ?: $question->photo?->alt), 90, '…') : '' }}</small>
                </div>
                <button type="button" data-reply-clear>Cancel</button>
            </div>
            <div class="story-reply-as">
                @if($authors->count() > 1)
                    <label>Post as
                        <select name="actor">
                            @foreach($authors as $key => $actor)
                                <option value="{{ $key }}">{{ match($actor['kind']) { 'maker' => 'Maker · '.$actor['name'], 'market' => 'Organizer · '.$actor['name'].' · '.$actor['short_date'], default => 'Personal' } }}</option>
                            @endforeach
                        </select>
                    </label>
                @else
                    <input type="hidden" name="actor" value="customer">
                @endif
                @php $commentName = app(\App\Services\Marketplace\CommunityAuthors::class)->commentName($viewer); @endphp
                <details data-reply-personal>
                    <summary>Public name · <span>{{ $commentName ?: 'Market member' }}</span></summary>
                    <label>Optional name<input type="text" name="public_name" maxlength="100" autocomplete="off" placeholder="Market member" value="{{ $commentName }}"></label>
                    <small>Your profile name links to your profile. Clear it to appear as Market member.</small>
                </details>
            </div>
            <textarea name="body" aria-label="Public comment" rows="2" required maxlength="{{ $film ? 1500 : 3000 }}" placeholder="{{ $question ? 'Write a reply…' : 'Add a comment…' }}"></textarea>
            @if($film)
                <div class="story-reply-rules">
                    <label><input type="checkbox" name="promise" value="1" required aria-label="I agree to the community rules"> I agree to the community rules</label>
                    <details><summary aria-label="Read community rules">Read</summary>
                        <small>Be kind and stay on topic. No campaigning, harassment or spam. Keep order numbers and contact details private.</small>
                    </details>
                </div>
            @endif
            <div class="story-reply-send">
                <small>Public when posted</small>
                <button type="submit" class="button compact">{{ $question ? 'Reply' : 'Comment' }}</button>
            </div>
            <div role="alert" tabindex="-1" hidden></div>
        </form>
        <div data-reply-receipt tabindex="-1" role="status" hidden>
            <strong></strong> <a href="{{ route('marketplace.public.community.mine') }}">My posts</a>
            <button type="button" data-reply-more>Write another</button>
        </div>
    @else
        <a class="button compact" href="{{ route('marketplace.public.account', ['role' => 'customer', ...$login]) }}">Sign in to comment</a>
    @endif
    @forelse($comments as $note)
        @php
            $parent = $film ? $note->parent : $note->question;
            $text = $note->body ?: $note->photo?->alt;
        @endphp
        <div class="story-reply-row" @if($parent) data-nested @endif>
            <strong>@if($profile = $note->authorUrl())<a href="{{ $profile }}">{{ $note->public_name }}</a>@else{{ $note->public_name }}@endif</strong>
            @if($note->actor_kind !== 'customer')<small>{{ $note->actor_kind === 'maker' ? 'Maker' : 'Organizer' }}</small>@endif
            @if($parent)<small>to {{ $parent->public_name }}</small>@endif
            @if($note->id === $top)<small>Top comment</small>@endif
            <p>{{ $text }}</p>
            <a href="{{ $film ? \App\Services\Marketplace\VideoComments::discussionUrl($note) : route('marketplace.public.community.permalink', $note->id) }}">View comment</a>
            @if($viewer && !$parent && (!$film || $note->identity_id !== $viewer->id))
                <button type="button" data-discuss-id="{{ $note->id }}" data-byline="{{ $note->public_name }}" data-excerpt="{{ Str::limit(Str::squish($text), 90, '…') }}" aria-label="Reply to {{ $note->public_name }}">Reply</button>
            @endif
        </div>
    @empty
        <p data-empty-comments>No comments yet.</p>
    @endforelse
    @if($comments->hasMorePages())
        <a href="{{ $comments->nextPageUrl() }}{{ $film ? '' : '#comments' }}">More comments</a>
    @endif
</div>
