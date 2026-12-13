@php
    $makerUrl = route('marketplace.public.maker', $maker->slug);
    $url = match ($kind) {
        'listing' => route('marketplace.public.product', $record->slug),
        'video' => route('marketplace.public.watch.show', $record->id),
        default => $makerUrl,
    };
    $picture = match ($kind) {
        'listing' => $record->images[0] ?? null,
        'video' => route('marketplace.public.watch.poster', $record->id),
        default => $maker->channelArt() ? $maker->channelArt().'-cover.webp' : $maker->image_url,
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
<article class="craft-post" id="{{ $anchor }}">
    <header><a class="post-author" href="{{ $makerUrl }}">@include('marketplace.partials.craft-avatar')
        <span><strong>{{ $maker->name }}</strong><small>{{ $byline }}@if($published){{ $byline ? ' · ' : '' }}<time datetime="{{ $published->toDateString() }}">{{ $published->format('M j, Y') }}</time>@endif</small></span></a>
        @if($identity)<form action="{{ route('marketplace.public.maker.follow', $maker->slug) }}" method="post">@csrf
            <input type="hidden" name="following" value="{{ $followedMakers->has($maker->id) ? '0' : '1' }}">
            <input type="hidden" name="feed" value="{{ $following ? 'following' : 'all' }}"><input type="hidden" name="posts" value="{{ $posts->currentPage() }}"><input type="hidden" name="post_anchor" value="{{ $anchor }}">
            <button class="follow-action" aria-label="{{ $followedMakers->has($maker->id) ? 'Unfollow' : 'Follow' }} {{ $maker->name }}">{{ $followedMakers->has($maker->id) ? 'Unfollow' : '+ Follow' }}</button>
        </form>@else<a class="follow-action" href="{{ route('marketplace.public.join', ['maker' => $maker->slug, 'follow' => 1]) }}" aria-label="Sign in to follow {{ $maker->name }}">+ Follow</a>@endif
    </header>
    @if($clip)
        <a class="post-clip" href="{{ $url }}" aria-label="Watch {{ $record->title }} in Shorts">
            <img class="post-clip-backdrop" src="{{ $picture }}" alt="" loading="lazy">
            <img src="{{ $picture }}" alt="" width="720" height="1280" @if($loop->first) fetchpriority="high" @else loading="lazy" @endif>
            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M7 4v16l13-8z" fill="currentColor"/></svg>
            @if($record->duration > 0)<small>{{ gmdate('i:s', (int) $record->duration) }}</small>@endif
        </a>
    @elseif($kind === 'video')
        @include('marketplace.videos.media', ['video' => $record, 'detail' => true])
    @elseif($picture)<a href="{{ $url }}" class="post-media" data-photo-group="feed" data-photo-title="{{ $maker->name }}" data-photo-action="{{ $kind === 'listing' ? 'View product' : 'Visit maker' }}" aria-label="{{ $record->title ?? $maker->name }}">
        <img src="{{ $picture }}" alt="{{ $kind === 'listing' ? $record->title : '' }}" @if($loop->first) fetchpriority="high" @else loading="lazy" @endif>
    </a>@endif
    <div class="post-copy">
        <div class="post-title">
            <h2><a href="{{ $url }}">{{ $record->title ?? $maker->name }}</a></h2>
            @if($kind === 'listing')<strong>${{ number_format($record->price_cents / 100, 2) }}</strong>@endif
            @if($clip)
                <details data-share-post class="post-share">
                    <summary aria-label="Share video"><svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 15V3M7 8l5-5 5 5M5 12v8h14v-8"/></svg></summary>
                    <div><label>Video link<input type="url" readonly value="{{ $url }}"></label><button type="button" hidden data-title="{{ $record->title }}">Share link</button><small role="status"></small></div>
                </details>
            @endif
        </div>
        @if($caption = Str::limit($kind === 'maker' ? $maker->story : $record->description, 200))
            <p>@if(Str::endsWith($caption, 'https://marketsandmakers.com/sell')){{ Str::beforeLast($caption, 'https://marketsandmakers.com/sell') }} <a class="text-link" href="{{ route('marketplace.public.sell') }}">Start a maker page</a>@else{{ $caption }}@endif</p>
        @endif
        @if($kind === 'video')
            @include('marketplace.videos.engagement', ['video'=>$record])
        @else
            <div class="post-tools">
                <a class="post-action" href="{{ $url }}">{{ $kind === 'listing' ? 'Shop this piece' : 'Visit shop' }}</a>
                <details data-share-post class="post-share"><summary>Share</summary><div><label>Post link<input type="url" readonly value="{{ $url }}"></label><button type="button" hidden data-title="{{ $record->title ?? $maker->name }}">Share link</button><small role="status"></small></div></details>
            </div>
        @endif
    </div>
</article>
