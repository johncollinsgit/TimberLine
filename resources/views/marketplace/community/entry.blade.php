@php
    $circleProfile = $entry->relationLoaded('circlePerson') ? $entry->getRelation('circlePerson') : null;
    $circleInfo = $entry->relationLoaded('circleContext') ? $entry->getRelation('circleContext') : null;
    $inPrivateCircle = ($privateCircle ?? false) || $circleInfo?->visibility === 'private';
    $storyLikes = (int) $entry->likes_count;
    $storyComments = (int) $entry->replies_count;
    $storyUrl = route('marketplace.public.community.show', ['entry' => $entry->id, ...($storyPosition ?? [])]);
    $authorUrl = $entry->authorUrl($visitor ?? false);
    $storyMaker = !empty($isStoryFeed) && $entry->actor_kind === 'maker' && $entry->maker && $entry->identity_id !== $viewer?->id;
    $personalByline = isset($profilePerson) && $entry->actor_kind === 'customer';
@endphp
<article class="community-entry{{ $entry->parent_id ? ' community-reply' : '' }}" id="{{ !empty($homeCard) ? 'home-thread' : 'community' }}-{{ $entry->id }}" @if($inPrivateCircle) data-private-gallery @endif @if(isset($entry->story_context['video_ref'])) data-watch-card @endif>
    <header class="community-byline{{ $storyMaker ? ' story-byline' : '' }}">
        @if(!empty($homeCard) && $circleInfo)
            @include('marketplace.partials.home-circle-byline', ['homeCircle' => $circleInfo, 'privateCircle' => $inPrivateCircle])
        @else
        @if($authorUrl && !$personalByline)<a href="{{ $authorUrl }}" tabindex="-1" aria-hidden="true">@endif
        @if($personalByline)
            @include('marketplace.social.shopper-avatar', ['person'=>$profilePerson])
        @elseif($circleProfile?->public_portrait || $entry->authorPortrait)
            <img src="data:image/jpeg;base64,{{ $circleProfile?->public_portrait ?: $entry->authorPortrait }}" class="craft-avatar" alt="" loading="lazy">
        @elseif($entry->maker)
            @include('marketplace.partials.craft-avatar', ['maker' => $entry->maker])
        @elseif($entry->market?->image_url)
            <img class="craft-avatar" src="{{ $entry->market->image_url }}" alt="" loading="lazy">
        @elseif($entry->market)
            <span class="craft-avatar thread-market" aria-hidden="true">@include('marketplace.partials.maker-glyph', ['glyph'=>'markets'])</span>
        @else
            <span class="craft-avatar craft-initial" aria-hidden="true">{{ mb_substr($entry->public_name, 0, 1) }}</span>
        @endif
        @if($authorUrl && !$personalByline)</a>@endif
        <div>
        @if($storyMaker)<div class="story-signature">@endif
        @if($authorUrl && !$personalByline)
            <a class="community-author" href="{{ $authorUrl }}">{{ $entry->public_name }}</a>
        @else<strong>{{ $personalByline ? $name : $entry->public_name }}</strong>@endif
        @if($storyMaker)
            @include('marketplace.partials.story-follow', ['maker' => $entry->maker, 'anchor' => 'community-'.$entry->id])
        </div>@endif
        @if($circleProfile) @include('marketplace.social.circle-badges', ['person' => $circleProfile]) @endif
        @if($entry->parent_id)
            @if($entry->reply_to_id && $entry->question)
                <a class="story-answer-source" href="{{ route('marketplace.public.community.permalink', $entry->reply_to_id) }}">to {{ $entry->question->public_name }}</a>
            @endif
            @include('marketplace.partials.top-comment', ['candidate' => $entry->id])
        @else
            <small>{{ $personalByline ? 'Public' : match($entry->actor_kind) { 'maker' => 'Maker', 'market' => 'Market organizer', default => 'Community member' } }} ·
                <a href="{{ !empty($storyPosition) ? $storyUrl : route('marketplace.public.community.permalink', $entry->id) }}" aria-label="Open post from {{ $entry->published_at->format('M j, Y') }}"><time datetime="{{ $entry->published_at->toIso8601String() }}">{{ $entry->published_at->format('M j, Y') }}</time></a>
            </small>
        @endif
        </div>
        @endif
        @if(!empty($profilePinned))<span class="sp-pin">Pinned</span>@endif
    </header>
    @if($entry->body && !$entry->story_context)
        @php
            [$body, $link, $label] = $entry->maker_id && !$entry->parent_id
                ? \App\Services\Marketplace\MakerUpdates::linkedBody($entry->body)
                : [$entry->body, null, null];
        @endphp
        @if(!empty($homeCard) && mb_strlen((string) $body) > 380)
            <p class="preserve-lines">{{ Str::limit($body, 360, '…') }}</p>
            <a class="text-link" href="{{ $storyUrl }}">Read full post</a>
        @elseif($body)<p class="preserve-lines">{{ $body }}</p>@endif
        @if($link)<a class="text-link" href="{{ $link }}">{{ $label }}</a>@endif
    @endif
    @include('marketplace.social.poll')
    @if($entry->photo)
        <a class="community-picture" data-photo-group="community" data-photo-entry="{{ route('marketplace.public.community.permalink', $entry->id) }}" data-photo-title="{{ $entry->public_name }}" href="{{ route('marketplace.public.community.photo', $entry->id) }}">
            <img class="community-photo" src="{{ route('marketplace.public.community.photo', $entry->id) }}" alt="{{ $entry->photo->alt }}" loading="lazy">
        </a>
    @endif
    @if(!empty($profilePinned) && isset($find))
        <div class="sp-product">
            <a href="{{ route('marketplace.public.product', $find->slug) }}" aria-label="View {{ $find->title }} from {{ $find->maker->name }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8h16l1 13H3L4 8Zm4 1V6a4 4 0 0 1 8 0v3"/></svg>
                <span>{{ $find->maker->name }}</span> · &#36;{{ number_format($find->price_cents / 100, 2) }}
            </a>
        </div>
    @endif
    @if($entry->story_context)
        @include('marketplace.community.story-links')
    @endif
    @if(!empty($isStoryFeed) && !$entry->story_context && !empty($post['action']))
        @include('marketplace.partials.story-action', ['storyAction' => $post['action']])
    @endif
    <div class="inline-actions community-actions" @unless($entry->parent_id) id="story-actions-{{ $entry->id }}" @endunless>
        @if($entry->parent_id)
            <a class="reply-date" href="{{ route('marketplace.public.community.permalink', $entry->id) }}" aria-label="Open comment from {{ $entry->published_at->format('M j, Y') }}">
                <time datetime="{{ $entry->published_at->toIso8601String() }}">{{ $entry->published_at->format('M j') }}</time>
            </a>
            @if($viewer && !$entry->reply_to_id && isset($replies))
                <a class="story-answer-trigger" data-answer="{{ $entry->id }}" data-author="{{ $entry->public_name }}"
                   data-excerpt="{{ Str::limit(Str::squish($entry->body ?: $entry->photo?->alt), 90) }}"
                   aria-label="Reply to {{ $entry->public_name }}"
                   href="{{ route('marketplace.public.community.show', ['entry' => $entry->parent_id, 'page' => $replies->currentPage(), 'respond' => $entry->id]) }}#reply-context">Reply</a>
            @endif
            @include('marketplace.partials.comment-heart', ['member' => $viewer, 'note' => $entry, 'endpoint' => route('marketplace.public.community.like', $entry->id)])
        @else
        @if($viewer)<form method="post" data-community-like action="{{ route('marketplace.public.community.like', $entry->id) }}">
            @csrf<input type="hidden" name="liked" value="{{ $entry->viewer_likes ? 0 : 1 }}">
            <button class="text-button story-like" aria-label="{{ $entry->viewer_likes ? 'Unlike post' : 'Like post' }}" aria-description="{{ $storyLikes }} {{ Str::plural('like', $storyLikes) }}" aria-pressed="{{ $entry->viewer_likes ? 'true' : 'false' }}">
        @else<a class="text-link story-like" href="{{ route('marketplace.public.account', ['role' => 'customer', 'return_to' => 'entry-'.$entry->id]) }}" aria-label="Sign in to like this post" aria-description="{{ $storyLikes }} {{ Str::plural('like', $storyLikes) }}">@endif
            @include('marketplace.partials.story-action-icon', ['actionIcon' => 'like'])
            <span class="story-action-label" data-like-label>{{ $entry->viewer_likes ? 'Unlike' : 'Like' }}</span>
            <span data-like-count data-count="{{ $storyLikes }}">{{ number_format($storyLikes) }}</span>
        @if($viewer)</button></form>@else</a>@endif
        @endif
        @unless($entry->parent_id)
            <a class="text-link story-comment" aria-label="Comments" aria-description="{{ $storyComments }} {{ Str::plural('comment', $storyComments) }}" href="{{ $storyUrl }}#comments">
                @include('marketplace.partials.story-action-icon', ['actionIcon' => 'comment'])
                <span class="story-action-label">Comment</span><span data-comment-count data-count="{{ $storyComments }}">{{ number_format($storyComments) }}</span>
            </a>
            @unless($inPrivateCircle)
            <details data-share-post class="story-share"><summary aria-label="Share post">@include('marketplace.partials.story-action-icon', ['actionIcon' => 'share'])<span class="story-action-label">Share</span></summary><div><label>Link<input type="url" readonly value="{{ route('marketplace.public.community.show', $entry->id) }}"></label><button type="button" hidden data-title="{{ $entry->public_name }}">Share link</button><small role="status"></small></div></details>
            @endunless
        @endunless
        @if($entry->parent_id && session('opened_story_notice'))
            @include('marketplace.community.notice-back')
        @endif
        <small data-community-status role="status"></small>
    </div>
    @if(!empty($isStoryFeed))
        @include('marketplace.partials.story-preview', ['discussionKey' => 'community-'.$entry->id])
    @endif
    @if(isset($profilePerson) && $viewer && $viewer->id === $entry->identity_id)
        @include('marketplace.social.profile-post', ['profile' => $profilePerson, 'show' => false])
    @endif
    @if($viewer && $viewer->id !== $entry->identity_id)
        @include('marketplace.social.report', ['reportKind' => 'entry', 'reportId' => $entry->id, 'commentReport' => (bool) $entry->parent_id, 'compactReport' => true])
    @endif
</article>
