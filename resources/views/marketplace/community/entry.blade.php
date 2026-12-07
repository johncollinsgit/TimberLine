<article class="community-entry" id="community-{{ $entry->id }}">
    <header><strong>{{ $entry->public_name }}</strong>
        <small>{{ match($entry->actor_kind) { 'maker' => 'Maker', 'market' => 'Market organizer', default => 'Community member' } }} ·
            <time datetime="{{ $entry->published_at->toIso8601String() }}">{{ $entry->published_at->format('M j, Y') }}</time>
        </small>
    </header>
    @if($entry->body)<p class="preserve-lines">{{ $entry->body }}</p>@endif
    @if($entry->photo)<img class="community-photo" src="{{ route('marketplace.public.community.photo', $entry->id) }}" alt="{{ $entry->photo->alt }}" loading="lazy">@endif
    <div class="inline-actions">
        @if($viewer)<form method="post" action="{{ route('marketplace.public.community.like', $entry->id) }}">
            @csrf<input type="hidden" name="liked" value="{{ $entry->viewer_likes ? 0 : 1 }}">
            <button class="text-button">{{ $entry->viewer_likes ? 'Unlike' : 'Like' }}</button>
        </form>@endif
        <span>{{ $entry->likes_count }} {{ Str::plural('like', $entry->likes_count) }}</span>
        @unless($entry->parent_id)
            <a class="text-link" href="{{ route('marketplace.public.community.show', $entry->id) }}#comments">{{ $entry->replies_count }} {{ Str::plural('comment', $entry->replies_count) }}</a>
        @endunless
        @if($viewer && $viewer->id !== $entry->identity_id)
            <details><summary>Report</summary><form class="stack" method="post" action="{{ route('marketplace.public.community.report', $entry->id) }}">
                @csrf<label>Reason for review<input name="reason" required maxlength="320"></label><button class="text-button">Send report</button>
            </form></details>
        @endif
    </div>
</article>
