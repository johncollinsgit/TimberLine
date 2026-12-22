@php
    $story = $entry->story_context;
    $formatLabel = match ($story['format']) {
        'journal' => 'Studio journal', 'introduction' => 'Meet a maker', 'recap' => 'Market recap', default => null,
    };
    $stories = app(\App\Services\Marketplace\StudioStories::class);
    $destinations = $resolvedLinks ?? $stories->links($entry);
    $notice = isset($resolvedLinks) ? null : $stories->lineupNotice($entry, $destinations);
    $cancelled = $destinations['event']['cancelled'] ?? false;
    $excerpt = $story['format'] === 'journal' && !($fullStory ?? false) && mb_strlen($entry->body) > 260;
@endphp
@if($notice || $cancelled)
    <div class="lineup-note">
        <strong>{{ $cancelled ? 'Market canceled' : 'Lineup changed' }}</strong>
        @unless($cancelled)<p>{{ $notice }}</p>@endunless
    </div>
    @if($notice && $entry->body)
        <details class="studio-original"><summary>Original post</summary><p class="preserve-lines">{{ $entry->body }}</p></details>
    @endif
@elseif($formatLabel)<span class="studio-format">{{ $formatLabel }}</span>@endif
@if(isset($story['title']))<h2 class="studio-title">{{ $story['title'] }}</h2>@endif
@if(!$notice && $entry->body)<p class="preserve-lines">{{ $excerpt ? Str::limit($entry->body, 260) : $entry->body }}</p>@endif
@if($excerpt)
    <a class="button compact secondary studio-more" href="{{ route('marketplace.public.community.show', $entry->id) }}">Read journal</a>
@endif
@if($destinations)
    <div @class(['studio-links', 'studio-links-recap' => $story['format'] === 'recap'])>
        @foreach($destinations as $destination)
            @if(($notice || $cancelled) && isset($destination['market']))
                <a class="lineup-date" href="{{ $destination['url'] }}">
                    <span><b>{{ $destination['market'] }}</b>@foreach(explode(' · ', $destination['date']) as $part)<span>{{ $part }}</span>@endforeach</span>
                    <strong>Market details</strong>
                </a>
                @continue
            @endif
            @if(!empty($destination['booth']))
                <a class="studio-booth-link" href="{{ $destination['url'] }}">
                    <span><b>{{ $destination['market'] }}</b> · <span class="studio-booth-number">{{ $destination['booth'] }}</span><small>{{ $destination['date'] }}</small></span>
                    <strong>{{ $destination['action'] }}</strong>
                </a>
                @continue
            @endif
            <a href="{{ $destination['url'] }}" @if(isset($destination['market'])) class="studio-event-link" @endif>
                @if(!empty($destination['photo']))<img src="{{ $destination['photo'] }}" width="38" height="38" alt="" loading="lazy">@endif
                <span>{{ $destination['label'] }}</span><strong>{{ $destination['action'] }}</strong>
            </a>
        @endforeach
    </div>
@endif
