@extends('marketplace.management-layout', ['consoleRole' => 'operator', 'consoleBase' => route('marketplace.operator.index'), 'consoleContext' => 'Marketplace operations'])
@section('title', 'Review community posts')
@section('content')
<section class="panel community-page">
    <h1>Review community posts</h1>
    @if(config('marketplace.top_maker_preview'))
        <a class="button" href="{{ route('marketplace.operator.quality') }}">Top Maker reviews</a>
    @endif
    <nav class="feed-tabs" aria-label="Community moderation">
        @foreach(['pending', 'reported', 'published'] as $tab)<a href="{{ route('marketplace.operator.community', ['filter' => $tab]) }}" @if($tab === $filter) aria-current="page" @endif>{{ ucfirst($tab) }}</a>@endforeach
    </nav>
    @if($case)
        <p>Case #{{ $case }} · Access logged</p>
        <a class="button secondary compact" href="{{ route('marketplace.operator.community', ['filter' => $filter]) }}">Back to queue</a>
    @elseif($privateCases?->total())
        <section aria-label="Private Circle cases">
            <h2>Private Circle cases</h2>
            <p>Opening a case records your access.</p>
            <div class="inline-actions">
                @foreach($privateCases as $item)
                    <a class="button compact" href="{{ route('marketplace.operator.community', ['filter' => $filter, 'case' => $item->id]) }}">Review case #{{ $item->id }}</a>
                @endforeach
            </div>
            {{ $privateCases->links('marketplace.partials.pagination') }}
        </section>
    @endif
    @unless($case)
        @include('marketplace.reviews.moderation')
        @if($reports->total())
            <a class="text-link" href="#community-reports">{{ $reports->total() }} open video, business and community {{ Str::plural('report', $reports->total()) }}</a>
        @endif
    @endunless
    @forelse($entries as $entry)
        <article class="community-entry">
            <header><strong>{{ $entry->public_name }}</strong><small>{{ $entry->video_id ? 'Video comment' : ($entry->parent_id ? 'Comment' : 'Post') }} · {{ $entry->actor_kind }} · {{ $entry->status }}</small></header>
            @if($entry->video_id)
                <p><a class="text-link" href="{{ route('marketplace.public.watch.show', $entry->video_id) }}" target="_blank" rel="noopener">Watch video #{{ $entry->video_id }}</a> · Comment on revision {{ $entry->video_revision }}</p>
            @endif
            @if($entry->reply_to_id)
                @if($entry->question)
                    <p>Reply to <strong>{{ $entry->question->public_name }}</strong> · {{ Str::limit(Str::squish($entry->question->body ?: $entry->question->photo?->alt), 160) }}</p>
                @else
                    <p>Original comment unavailable</p>
                @endif
            @elseif($entry->parent_id)
                <p>Reply to post #{{ $entry->parent_id }}</p>
            @endif
            @if($entry->story_context)
                @php([$destinations, $issue] = app(\App\Services\Marketplace\StudioStories::class)->review($entry))
                @include('marketplace.community.story-links', ['fullStory' => true, 'resolvedLinks' => $destinations])
                @if($issue)<p><strong>{{ $issue }}</strong></p>@endif
            @elseif($entry->body)
                <p class="preserve-lines">{{ $entry->body }}</p>
            @endif
            @php($choices = $entry->parent_id || $entry->video_id ? null : \App\Services\Marketplace\CirclePolls::options($entry))
            @if($choices)
                <ol aria-label="Poll choices">@foreach($choices as $option)<li>{{ $option }}</li>@endforeach</ol>
            @endif
            @if($entry->status === 'pending' && ($reason = \App\Services\Marketplace\CommunityPublishing::reason($entry, $entry->photo?->alt, $choices)))
                <p><strong>Flagged for review</strong> · {{ $reason }}</p>
            @endif
            @if($entry->photo)<img class="community-photo" src="{{ route('marketplace.operator.community.photo', $entry->id) }}" alt="{{ $entry->photo->alt }}" loading="lazy">@endif
            @if($entry->reported_at)<p>Reported for review · {{ $entry->report_reason }}</p>@endif
            <form method="post" class="inline-actions" action="{{ route('marketplace.operator.community.review', $entry->id) }}">
                @csrf
                @if($case)<input type="hidden" name="from_case" value="1">@endif
                @if($entry->status === 'pending')
                    @if($entry->story_context)
                        <input type="hidden" name="story_version" value="{{ $entry->story_context['version'] ?? 0 }}">
                    @endif
                    @if(!$entry->story_context || !$issue)
                        <button name="action" value="approve" class="button">Publish</button>
                    @endif
                    <button name="action" value="reject" class="button secondary">Reject</button>
                @else
                    <button name="action" value="hide" class="button secondary">Hide</button>
                    @if($entry->reported_at)<button name="action" value="dismiss" class="button secondary">Dismiss report</button>@endif
                    @if($entry->photo?->feature_consented_at)
                        <button name="action" value="{{ $entry->photo->featured_at ? 'unfeature' : 'feature' }}" class="button secondary">{{ $entry->photo->featured_at ? 'Remove from featured' : 'Feature photo' }}</button>
                    @endif
                @endif
            </form>
        </article>
    @empty
        @unless($privateCases?->total())<p>No {{ $filter }} contributions.</p>@endunless
    @endforelse
    {{ $entries->links('marketplace.partials.pagination') }}
    @unless($case)@include('marketplace.community.review-reports')@endunless
</section>
@endsection
