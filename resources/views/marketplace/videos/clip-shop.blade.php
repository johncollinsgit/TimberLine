<div class="clip-shop" @unless($video->youtubeFilm()) data-clip-shop-url="{{ route('marketplace.public.watch.clip-shop', $video->id) }}" @endunless>
    <a class="clip-shop-row clip-shop-maker" href="{{ route('marketplace.public.maker', ['slug' => $video->maker->slug, 'section' => 'products']) }}#maker-goods">
        @include('marketplace.partials.craft-avatar', ['maker' => $video->maker])
        <span><strong>{{ $video->maker->name }}</strong><small>Visit shop</small></span>
    </a>
    <div class="clip-context">
        @if($clipViewer ?? null)
            @php($isFollowed = in_array($video->maker_id, $followedMakers, true))
            <form class="clip-choice" data-clip-choice method="post" action="{{ route('marketplace.public.maker.follow', $video->maker->slug) }}">
                @csrf
                <input type="hidden" name="following" value="{{ $isFollowed ? 0 : 1 }}">
                <button type="submit" aria-pressed="{{ $isFollowed ? 'true' : 'false' }}" data-off="Follow" data-on="Following">{{ $isFollowed ? 'Following' : 'Follow' }}</button>
                <small role="status"></small>
            </form>
        @else
            <a class="button compact" href="{{ route('marketplace.public.join', ['maker' => $video->maker->slug, 'follow' => 1]) }}">Sign in to follow</a>
        @endif
        @if($video->commentsEnabled())<button type="button" data-ask-clip>Ask a question</button>@endif
    </div>
    @foreach($markets ?? [] as $market)
        <a class="clip-shop-row" href="{{ $market['href'] }}">{{ $market['label'] }}</a>
    @endforeach
    <div data-clip-shop-items aria-live="polite">
        @foreach($cards ?? [] as ['tag' => $tag, 'card' => $card])
            @include('marketplace.videos.clip-product')
        @endforeach
    </div>
</div>

@pushOnce('head', 'clip-shop-styles')
    <style>
        .clip-shop{font:500 14px/1.35 var(--sans);text-align:left;color:inherit}
        .clip-shop .clip-shop-row{display:flex;align-items:center;gap:12px;text-align:left;min-height:52px;width:100%;box-sizing:border-box;padding:8px;border:0;border-radius:12px;background:transparent;color:inherit;text-decoration:none;font:inherit;cursor:pointer}
        .clip-shop .clip-shop-row:is(:hover,:focus-visible){background:color-mix(in srgb,currentColor 7%,transparent)}

        .clip-shop .clip-shop-maker{width:calc(100% - 38px);padding-left:4px}
        .clip-shop .clip-shop-row img,.clip-shop .craft-avatar,.clip-shop time{flex:none;width:56px;height:56px;object-fit:cover;border-radius:10px}
        .clip-shop .clip-shop-maker .craft-avatar{display:grid;place-items:center;border-radius:50%}
        .clip-shop .clip-shop-row span{min-width:0;overflow-wrap:anywhere}
        .clip-shop strong,.clip-shop small{display:block;line-height:1.35;letter-spacing:0;font-size:14px;color:inherit}
        .clip-shop small{margin-top:3px;font-weight:450;font-size:12px;opacity:.82}
        .clip-shop time{display:grid;place-content:center;text-align:center;font-size:11px;font-weight:650;text-transform:uppercase;background:#f9ead0;color:#613b21}
        .clip-shop time b{font-size:18px}
        .clip-shop form{margin:0;padding:0}
        .clip-shop h3{font:650 14px/1.3 system-ui,sans-serif;text-transform:none;letter-spacing:0;color:inherit;margin:16px 8px 4px;padding-top:14px;border-top:1px solid color-mix(in srgb,currentColor 14%,transparent)}
    </style>
@endPushOnce
