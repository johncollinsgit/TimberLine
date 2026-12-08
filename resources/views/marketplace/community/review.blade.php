@extends('marketplace.management-layout', ['consoleRole' => 'operator', 'consoleBase' => route('marketplace.operator.index'), 'consoleContext' => 'Marketplace operations'])
@section('title', 'Review community posts')
@section('content')
<section class="panel community-page">
    <h1>Review community posts</h1>
    <nav class="feed-tabs" aria-label="Community moderation">
        @foreach(['pending', 'reported', 'published'] as $tab)<a href="{{ route('marketplace.operator.community', ['filter' => $tab]) }}" @if($tab === $filter) aria-current="page" @endif>{{ ucfirst($tab) }}</a>@endforeach
    </nav>
    @forelse($entries as $entry)
        <article class="community-entry">
            <header><strong>{{ $entry->public_name }}</strong><small>{{ $entry->parent_id ? 'Comment' : 'Post' }} · {{ $entry->actor_kind }} · {{ $entry->status }}</small></header>
            @if($entry->parent_id)<p>Reply to post #{{ $entry->parent_id }}</p>@endif
            @if($entry->body)<p class="preserve-lines">{{ $entry->body }}</p>@endif
            @if($entry->photo)<img class="community-photo" src="{{ route('marketplace.operator.community.photo', $entry->id) }}" alt="{{ $entry->photo->alt }}" loading="lazy">@endif
            @if($entry->reported_at)<p>Reported for review · {{ $entry->report_reason }}</p>@endif
            <form method="post" class="inline-actions" action="{{ route('marketplace.operator.community.review', $entry->id) }}">
                @csrf
                @if($entry->status === 'pending')
                    <button name="action" value="approve" class="button">Publish</button>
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
    @empty<p>No {{ $filter }} contributions.</p>@endforelse
    {{ $entries->links('marketplace.partials.pagination') }}
    @if($reports->isNotEmpty())
        <h2>Community profile and circle reports</h2>
        @foreach($reports as $report)
            <article class="community-entry">
                <a class="text-link" href="{{ $report->target_kind === 'circle' ? route('marketplace.public.social.circle',$report->target_id) : route('marketplace.public.social.profile',[$report->target_kind,$report->target_id]) }}">Review {{ $report->target_kind }} #{{ $report->target_id }}</a>
                <p>{{ $report->reason }}</p>
                <form method="post" action="{{ route('marketplace.operator.community.social-report',$report->id) }}">@csrf<button class="button">Mark reviewed</button></form>
            </article>
        @endforeach
        {{ $reports->links('marketplace.partials.pagination') }}
    @endif
</section>
@endsection
