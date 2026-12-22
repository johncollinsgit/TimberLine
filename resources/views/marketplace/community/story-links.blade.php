@php
    $story = $entry->story_context;
    $formatLabel = match ($story['format']) {
        'journal' => 'Studio journal', 'introduction' => 'Meet a maker', 'recap' => 'Market recap', default => null,
    };
    $stories = app(\App\Services\Marketplace\StudioStories::class);
    $destinations = $resolvedLinks ?? $stories->links($entry, $storyDates ?? null);
    $notice = isset($resolvedLinks) ? null : $stories->lineupNotice($entry, $destinations);
    $cancelled = $destinations['event']['cancelled'] ?? false;
    $stale = $notice && (! $cancelled || $entry->actor_kind === 'maker' || isset($story['vendor']));
    $excerpt = $story['format'] === 'journal' && !($fullStory ?? false) && mb_strlen($entry->body) > 260;
@endphp
@if($notice)
    <div class="lineup-note">
        @if($cancelled)
            <strong>Market cancelled</strong>
        @else
            <strong>Lineup changed</strong><p>{{ $notice }}</p>
        @endif
    </div>
    @if($stale && $entry->body)
        <details class="studio-original">
            <summary>Original post</summary>
            @isset($story['title'])<h2 class="studio-title">{{ $story['title'] }}</h2>@endisset
            <p class="preserve-lines">{{ $entry->body }}</p>
        </details>
    @endif
@elseif($formatLabel)<span class="studio-format">{{ $formatLabel }}</span>@endif
@if(!$stale && isset($story['title']))<h2 class="studio-title">{{ $story['title'] }}</h2>@endif
@if(!$stale && $entry->body)<p class="preserve-lines">{{ $excerpt ? Str::limit($entry->body, 260) : $entry->body }}</p>@endif
@if($excerpt && !$stale)
    <a class="button compact secondary studio-more" href="{{ route('marketplace.public.community.show', $entry->id) }}">Read journal</a>
@endif
@if($destinations)
    <div class="studio-links">
        @foreach($destinations as $destination)
            @if($notice && isset($destination['market']))
                <a class="lineup-date" href="{{ $destination['url'] }}">
                    <span><b>{{ $destination['market'] }}</b>@foreach(explode(' · ', $destination['date']) as $part)<span>{{ $part }}</span>@endforeach</span>
                    <strong>{{ $cancelled ? 'View notice' : 'Market details' }}</strong>
                </a>
                @continue
            @endif
            <a href="{{ $destination['url'] }}">
                @if(!empty($destination['photo']))<img src="{{ $destination['photo'] }}" width="38" height="38" alt="" loading="lazy">@endif
                <span>{{ $destination['label'] }}</span><strong>{{ $destination['action'] }}</strong>
            </a>
        @endforeach
    </div>
@endif
