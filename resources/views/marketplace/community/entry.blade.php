<article class="community-entry{{ $entry->parent_id ? ' community-reply' : '' }}" id="community-{{ $entry->id }}">
    <header class="community-byline">
        @if($entry->maker)
            @include('marketplace.partials.craft-avatar', ['maker' => $entry->maker])
        @elseif($entry->market?->image_url)
            <img class="craft-avatar" src="{{ $entry->market->image_url }}" alt="" loading="lazy">
        @else
            <span class="craft-avatar craft-initial" aria-hidden="true">{{ mb_substr($entry->public_name, 0, 1) }}</span>
        @endif
        <div>
        @if($entry->maker)
            <a class="community-author" href="{{ route('marketplace.public.maker', ['slug'=>$entry->maker->slug, ...(($visitor ?? false) ? ['visitor'=>1] : [])]) }}">{{ $entry->public_name }}</a>
        @elseif($entry->market)
            <a class="community-author" href="{{ route('marketplace.public.markets.show', $entry->market->slug) }}">{{ $entry->public_name }}</a>
        @else<strong>{{ $entry->public_name }}</strong>@endif
        <small>{{ match($entry->actor_kind) { 'maker' => 'Maker', 'market' => 'Market organizer', default => 'Community member' } }} ·
            <a href="{{ route('marketplace.public.community.permalink', $entry->id) }}" aria-label="Open {{ $entry->parent_id ? 'comment' : 'post' }} from {{ $entry->published_at->format('M j, Y') }}"><time datetime="{{ $entry->published_at->toIso8601String() }}">{{ $entry->published_at->format('M j, Y') }}</time></a>
        </small>
        </div>
    </header>
    @if($entry->body)
        @php
            [$body, $link, $label] = $entry->maker_id && !$entry->parent_id
                ? \App\Services\Marketplace\MakerUpdates::linkedBody($entry->body)
                : [$entry->body, null, null];
        @endphp
        @if($body)<p class="preserve-lines">{{ $body }}</p>@endif
        @if($link)<a class="text-link" href="{{ $link }}">{{ $label }}</a>@endif
    @endif
    @if($entry->photo)
        <a class="community-picture" data-photo-group="community" data-photo-entry="{{ route('marketplace.public.community.permalink', $entry->id) }}" data-photo-title="{{ $entry->public_name }}" href="{{ route('marketplace.public.community.photo', $entry->id) }}">
            <img class="community-photo" src="{{ route('marketplace.public.community.photo', $entry->id) }}" alt="{{ $entry->photo->alt }}" loading="lazy">
        </a>
    @endif
    <div class="inline-actions community-actions">
        @if($viewer)<form method="post" action="{{ route('marketplace.public.community.like', $entry->id) }}">
            @csrf<input type="hidden" name="liked" value="{{ $entry->viewer_likes ? 0 : 1 }}">
            <button class="text-button" aria-pressed="{{ $entry->viewer_likes ? 'true' : 'false' }}">{{ $entry->viewer_likes ? 'Unlike' : 'Like' }}</button>
        </form>@endif
        <span data-like-count>{{ $entry->likes_count }} {{ Str::plural('like', $entry->likes_count) }}</span>
        @unless($entry->parent_id)
            <a class="text-link" href="{{ route('marketplace.public.community.show', $entry->id) }}#comments">{{ $entry->replies_count }} {{ Str::plural('comment', $entry->replies_count) }}</a>
        @endunless
        @if($viewer && $viewer->id !== $entry->identity_id)
            @include('marketplace.social.report', ['reportKind' => 'entry', 'reportId' => $entry->id, 'commentReport' => (bool) $entry->parent_id])
        @endif
    </div>
</article>
