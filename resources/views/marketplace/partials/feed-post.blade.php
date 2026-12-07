@php
    $stallUrl = route('marketplace.public.maker', $maker->slug);
    $url = match ($kind) {
        'listing' => route('marketplace.public.product', $record->slug),
        'video' => route('marketplace.public.watch.show', $record->id),
        default => $stallUrl,
    };
    $picture = match ($kind) {
        'listing' => $record->images[0] ?? null,
        'video' => route('marketplace.public.watch.poster', $record->id),
        default => $maker->channelArt() ? $maker->channelArt().'-cover.webp' : $maker->image_url,
    };
    $published = match ($kind) { 'video' => $record->publish_at, 'stall' => $maker->approved_at ?? $maker->created_at, default => $record->created_at };
    $anchor = 'post-'.$kind.'-'.$record->id;
    $label = match ($kind) {
        'listing' => $record->category ?: 'Handmade goods',
        'video' => $record->format === 'short' ? 'Short film' : 'Long video',
        default => 'Meet the maker',
    };
@endphp
<article class="craft-post" id="{{ $anchor }}">
    <header><a class="post-author" href="{{ $stallUrl }}">@include('marketplace.partials.craft-avatar')
        <span><strong>{{ $maker->name }}</strong><small>{{ $label }}@if(filled($maker->city)) · {{ $maker->city }}, SC @endif
            @if($published) · <time datetime="{{ $published->toDateString() }}">{{ $published->format('M j, Y') }}</time>@endif</small></span></a>
        @if($identity)<form action="{{ route('marketplace.public.maker.follow', $maker->slug) }}" method="post">@csrf
            <input type="hidden" name="following" value="{{ $followedMakers->has($maker->id) ? '0' : '1' }}">
            <input type="hidden" name="feed" value="{{ $following ? 'following' : 'all' }}"><input type="hidden" name="posts" value="{{ $posts->currentPage() }}"><input type="hidden" name="post_anchor" value="{{ $anchor }}">
            <button class="follow-action" aria-label="{{ $followedMakers->has($maker->id) ? 'Unfollow' : 'Follow' }} {{ $maker->name }}">{{ $followedMakers->has($maker->id) ? 'Unfollow' : '+ Follow' }}</button>
        </form>@else<a class="follow-action" href="{{ route('marketplace.public.account', ['maker' => $maker->slug]) }}" aria-label="Sign in to follow {{ $maker->name }}">+ Follow</a>@endif
    </header>
    @if($picture)<a href="{{ $url }}" class="post-media" aria-label="{{ $record->title ?? $maker->name }}">
        <img src="{{ $picture }}" alt="{{ $kind === 'listing' ? $record->title : '' }}" @if($loop->first) fetchpriority="high" @else loading="lazy" @endif>
        @if($kind === 'video')<span class="post-play">▶ &nbsp;{{ gmdate($record->duration >= 3600 ? 'G:i:s' : 'i:s', (int) $record->duration) }}</span>@endif
    </a>@endif
    <div class="post-copy"><div class="post-title"><h2><a href="{{ $url }}">{{ $record->title ?? $maker->name }}</a></h2>@if($kind === 'listing')<strong>${{ number_format($record->price_cents / 100, 2) }}</strong>@endif</div>
        @if($caption = Str::limit($kind === 'stall' ? $maker->story : $record->description, 200))<p>{{ $caption }}</p>@endif
        <div class="post-tools"><a class="post-action" href="{{ $url }}">{{ match ($kind) { 'listing' => 'Shop this piece', 'video' => 'Watch video', default => 'Visit this stall' } }} <span aria-hidden="true">↗</span></a>
        <details data-share-post class="post-share"><summary>Share</summary><div><label>Post link<input type="url" readonly value="{{ $url }}"></label><button type="button" hidden data-title="{{ $record->title ?? $maker->name }}">Share link</button><small role="status"></small></div></details>
        </div>
    </div>
</article>
