@php
    $story = $entry->story_context;
    $formatLabel = match ($story['format']) {
        'journal' => 'Studio journal', 'introduction' => 'Meet a maker', 'recap' => 'Market recap', default => null,
    };
    $destinations = $resolvedLinks ?? app(\App\Services\Marketplace\StudioStories::class)->links($entry);
    $excerpt = $story['format'] === 'journal' && !($fullStory ?? false) && mb_strlen($entry->body) > 260;
@endphp
@if($formatLabel)<span class="studio-format">{{ $formatLabel }}</span>@endif
@if(isset($story['title']))<h2 class="studio-title">{{ $story['title'] }}</h2>@endif
@if($entry->body)<p class="preserve-lines">{{ $excerpt ? Str::limit($entry->body, 260) : $entry->body }}</p>@endif
@if($excerpt)
    <a class="button compact secondary studio-more" href="{{ route('marketplace.public.community.show', $entry->id) }}">Read journal</a>
@endif
@if($destinations)
    <div class="studio-links">
        @foreach($destinations as $destination)
            <a href="{{ $destination['url'] }}"><span>{{ $destination['label'] }}</span><strong>{{ $destination['action'] }}</strong></a>
        @endforeach
    </div>
@endif
