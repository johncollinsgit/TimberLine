@php
    $story = $entry->story_context;
    $formatLabel = match ($story['format']) {
        'journal' => 'Studio journal', 'introduction' => 'Meet a maker', 'recap' => 'Market recap', default => null,
    };
    $stories = app(\App\Services\Marketplace\StudioStories::class);
    $feedPost = is_array($post ?? null) && ($post['record'] ?? null) === $entry ? $post : null;
    $destinations = $resolvedLinks ?? $feedPost['storyLinks'] ?? $stories->links($entry, $storyDates ?? null, $viewer ?? null);
    $notice = isset($resolvedLinks) ? null : $stories->storyNotice($entry, $destinations);
    $cancelled = $destinations['event']['cancelled'] ?? false;
    $excerpt = $story['format'] === 'journal' && !($fullStory ?? false) && mb_strlen($entry->body) > 260;
    $actions = array_filter($destinations, fn ($destination) => isset($destination['url']));
    $storyAction = $feedPost['action'] ?? null;
    if ($storyAction) {
        unset($actions[$storyAction['kind'] === 'date' ? 'event' : 'product']);
    }
@endphp
@if($notice || $cancelled)
    <div class="lineup-note">
        <strong>{{ $notice['title'] ?? 'Market canceled' }}</strong>
        @if($notice && !$cancelled && !($destinations['event']['moved'] ?? false))<p>{{ $notice['caption'] }}</p>@endif
    </div>
    @if($notice && ($entry->body || isset($story['title'])))
        <details class="studio-original"><summary>Original post</summary>
            @if(isset($story['title']))<h2 class="studio-title">{{ $story['title'] }}</h2>@endif
            @if($entry->body)<p class="preserve-lines">{{ $entry->body }}</p>@endif
        </details>
    @endif
@elseif($formatLabel)<span class="studio-format">{{ $formatLabel }}</span>@endif
@if(!$notice && isset($story['title']))<h2 class="studio-title">{{ $story['title'] }}</h2>@endif
@if(!$notice && $entry->body)<p class="preserve-lines">{{ $excerpt ? Str::limit($entry->body, 260) : $entry->body }}</p>@endif
@if(!$notice && $excerpt)
    <a class="button compact secondary studio-more" href="{{ $storyUrl ?? route('marketplace.public.community.show', $entry->id) }}">Read journal</a>
@endif
@if($story['format'] === 'welcome')
    @include('marketplace.partials.founder-welcome', ['welcome' => $destinations['video'] ?? null])
@elseif($actions)
    <div @class(['studio-links', 'studio-links-recap' => $story['format'] === 'recap'])>
        @foreach($actions as $destination)
            @if(($notice || $cancelled) && isset($destination['market']))
                <a class="lineup-date" href="{{ $destination['url'] }}">
                    <span><b>{{ $destination['market'] }}</b>@foreach(explode(' · ', $destination['date']) as $part)<span>{{ $part }}</span>@endforeach</span>
                    <strong>{{ $destination['action'] }}</strong>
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
            @if(isset($destination['price']))
                <a class="studio-product" href="{{ $destination['url'] }}">
                    @if(!empty($destination['photo']))
                        <img src="{{ $destination['photo'] }}" alt="" width="58" height="58" loading="lazy" referrerpolicy="no-referrer">
                    @endif
                    <span>{{ $destination['label'] }}<b>{{ $destination['price'] }}</b></span>
                    <strong>{{ $destination['action'] }}</strong>
                </a>
                @continue
            @endif
            @if(!empty($destination['video']))
                <a class="studio-product" href="{{ $destination['url'] }}">
                    @if($destination['photo'])
                        <img src="{{ $destination['photo'] }}" alt="" width="58" height="58" loading="lazy">
                    @endif
                    <span>{{ $destination['label'] }}</span>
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
@if($storyAction)
    @include('marketplace.partials.story-action')
@endif
