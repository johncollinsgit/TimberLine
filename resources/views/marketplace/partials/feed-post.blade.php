@php
    $postTitle = $kind === 'video' ? \App\Services\Marketplace\WatchTitle::display($record) : ($record->title ?? $maker->name);
    $makerUrl = route('marketplace.public.maker', $maker->slug);
    $url = match ($kind) {
        'listing' => route('marketplace.public.product', $record->slug),
        'video' => route('marketplace.public.watch.show', $record->id),
        default => $makerUrl,
    };
    $picture = match ($kind) {
        'listing' => $record->images[0] ?? null,
        'video' => route('marketplace.public.watch.poster', !empty($isStoryFeed) ? [$record->id, 'story_revision' => $record->revision] : $record->id),
        default => $maker->avatarUrl(),
    };
    $published = match ($kind) { 'video' => $record->youtubePublishedAt() ?? $record->publish_at, 'maker' => $maker->approved_at ?? $maker->created_at, default => $record->created_at };
    $clip = $kind === 'video' && $record->format === 'short' && ! $record->youtubeFilm();
    $anchor = 'post-'.$kind.'-'.$record->id;
    $label = match ($kind) {
        'listing' => $record->category ?: 'Handmade goods',
        'video' => null,
        default => 'Meet the maker',
    };
    $byline = collect([$label, $maker->city])->filter()->implode(' · ');
@endphp
<article @class([
    'craft-post',
    'story-video' => $kind === 'video',
    'story-short' => $clip,
    'welcome-repeat' => $kind === 'video' && ($welcome['film']->id ?? null) === $record->id,
]) id="{{ $anchor }}">
    @if($kind === 'video')
        <a class="post-clip" href="{{ $url }}"
            @if(!empty($isStoryFeed) && !$record->youtubeFilm() && config('marketplace.story_autoplay'))
                @php($media = [$record->id, 'story_revision' => $record->revision])
                data-story-video="{{ route('marketplace.public.watch.file', $media) }}"
                data-story-id="{{ $record->id }}" data-story-revision="{{ $record->revision }}"
                data-play-url="{{ route('marketplace.public.watch.play', $media) }}"
                @if($record->captions) data-story-captions="{{ route('marketplace.public.watch.captions', $media) }}" @endif
            @endif
            aria-label="Watch {{ $postTitle }}{{ $clip ? ' in Clips' : '' }}">
            <img class="post-clip-backdrop" src="{{ $picture }}" alt="" loading="lazy">
            <img src="{{ $picture }}" alt="" width="720" height="{{ $clip ? 1280 : 405 }}" @if($loop->first) fetchpriority="high" @else loading="lazy" @endif>
            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M7 4v16l13-8z" fill="currentColor"/></svg>
            @if($record->duration > 0)<small>{{ gmdate($record->duration >= 3600 ? 'G:i:s' : 'i:s', (int) $record->duration) }}</small>@endif
        </a>
    @elseif($picture)<a href="{{ $url }}" class="post-media" data-photo-group="feed" data-photo-title="{{ $maker->name }}" data-photo-action="{{ $kind === 'listing' ? 'View product' : 'Visit maker' }}" aria-label="{{ $record->title ?? $maker->name }}">
        <img src="{{ $picture }}" alt="{{ $kind === 'listing' ? $record->title : '' }}" @if($loop->first) fetchpriority="high" @else loading="lazy" @endif>
    </a>
    @else
        <a class="post-monogram" href="{{ $url }}" aria-label="{{ $record->title ?? $maker->name }}">@include('marketplace.partials.craft-avatar')</a>
    @endif
    <div class="post-copy">
        <div class="post-title">
            <h2><a href="{{ $url }}">{{ $kind === 'maker' ? ($maker->city ? 'Meet a maker in '.$maker->city : 'Meet the maker') : $postTitle }}</a></h2>
            @if($kind === 'listing')<strong>${{ number_format($record->price_cents / 100, 2) }}</strong>@endif
        </div>
        @if(!empty($isStoryFeed))
            @include('marketplace.partials.story-action', ['storyAction' => $post['action'] ?? null])
        @endif
        @if($kind === 'video')
            @include('marketplace.videos.engagement', ['video' => $record])
        @endif
        @if(empty($isStoryFeed) && Str::endsWith($record->description ?? '', 'https://marketsandmakers.com/sell'))
            <a class="text-link" href="{{ route('marketplace.public.sell') }}">Start a maker page</a>
        @endif
    </div>
    @if(!empty($isStoryFeed) && $kind === 'video')
        @include('marketplace.partials.story-preview', ['discussionKey' => 'video-'.$record->id])
    @endif
    @if(!empty($isStoryFeed))
        <header class="story-byline">
            <a href="{{ $makerUrl }}" tabindex="-1" aria-hidden="true">@include('marketplace.partials.craft-avatar')</a>
            <div>
                <div class="story-signature">
                    <a class="post-author" href="{{ $makerUrl }}"><strong>{{ $maker->name }}</strong></a>
                    @include('marketplace.partials.story-follow')
                </div>
                <small>{{ $byline }}@if($published){{ $byline ? ' · ' : '' }}<time datetime="{{ $published->toDateString() }}">{{ $published->format('M j, Y') }}</time>@endif</small>
            </div>
        </header>
    @else
        <header><a class="post-author" href="{{ $makerUrl }}">@include('marketplace.partials.craft-avatar')
            <span><strong>{{ $maker->name }}</strong><small class="sr-only">{{ $byline }}@if($published){{ $byline ? ' · ' : '' }}<time datetime="{{ $published->toDateString() }}">{{ $published->format('M j, Y') }}</time>@endif</small></span></a>
            @include('marketplace.partials.story-follow')
        </header>
    @endif
    <details data-share-post class="post-share">
        <summary aria-label="Share {{ $kind === 'video' ? 'video' : 'post' }}"><svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 15V3M7 8l5-5 5 5M5 12v8h14v-8"/></svg></summary>
        <div><label><span @if(!empty($isStoryFeed)) class="sr-only" @endif>Link</span><input type="url" readonly value="{{ $url }}"></label><button type="button" hidden data-title="{{ $postTitle }}">Share link</button><small role="status"></small></div>
    </details>
</article>
