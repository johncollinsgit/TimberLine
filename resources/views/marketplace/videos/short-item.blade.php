@php
    $film = $video->youtubeFilm();
    $watchUrl = route('marketplace.public.watch.show', $video->id);
    $posterUrl = route('marketplace.public.watch.poster', $video->id);
    $makerUrl = route('marketplace.public.maker', $video->maker->slug);
    $commentsOpen = request()->integer('comments') === $video->id;
    $hasShop = $cards->contains(fn ($entry) => !empty($entry['card']['check_on_click']) || (!empty($entry['card']['available']) && !empty($entry['card']['href'])));
@endphp
<article class="short-item" data-short-item="{{ $video->id }}" data-film data-watch-card data-film-detail
         @if($commentsOpen) data-short-comments-open @endif
         aria-labelledby="short-title-{{ $video->id }}">
    <div class="short-frame">
        <div class="short-rail">
            <button type="button" data-short-share hidden aria-label="Share video" title="Share video" data-share-url="{{ $watchUrl }}" data-title="{{ $video->title }}">
                <svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round">
                    <path d="M14 9V4L22 12L14 20V15Q7 15 2 21Q2 10 14 9Z"/>
                </svg>
            </button>
            <span class="short-share-status" role="status"></span>
        </div>
        <div class="market-film-stage short-stage {{ $film ? 'watch-youtube' : '' }}" data-short-stage
             @unless($film) data-play-url="{{ route('marketplace.public.watch.play', $video->id) }}" @endunless>
            <a class="film-cover" href="{{ $film['url'] ?? route('marketplace.public.watch.file', $video->id) }}"
               @if($film) target="_blank" rel="external noopener noreferrer" aria-label="Watch {{ $video->title }} on YouTube"
               @else data-load-film aria-label="Play {{ $video->title }}" @endif>
                <img src="{{ $posterUrl }}" width="540" height="960" loading="lazy" alt="">
                <span class="film-play" aria-hidden="true">▶</span>
                @if($film)<span class="film-duration">Watch on YouTube</span>@endif
            </a>
            @unless($film)
                <template data-video-template>
                    {{-- Only the active card mounts a player from this inert template. --}}
                    <video muted controls playsinline preload="auto" poster="{{ $posterUrl }}" aria-label="{{ $video->title }}" data-watch-player
                           src="{{ route('marketplace.public.watch.file', $video->id) }}"
                           data-quality-options="{{ json_encode(\App\Services\Marketplace\MakerVideoQualities::options($video), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) }}">
                        @if($video->captions)<track kind="captions" label="English" srclang="en" src="{{ route('marketplace.public.watch.captions', $video->id) }}">@endif
                    </video>
                </template>
            @endunless
        </div>
    </div>
    <div class="short-info">
        <div class="short-identity">
            <a class="short-maker" href="{{ $makerUrl }}">
                @include('marketplace.partials.craft-avatar', ['maker' => $video->maker])
                <strong>{{ $video->maker->name }}</strong>
            </a>
            @include('marketplace.videos.disclosures')
            <h2 id="short-title-{{ $video->id }}"><a href="{{ route('marketplace.public.watch.show', [$video->id, ...array_diff_key($filters, ['format' => true])]) }}">{{ $video->title }}</a></h2>
            @unless($film)
                <button class="short-sound" type="button" data-short-sound hidden aria-label="Sound" aria-pressed="false" title="Turn sound on">
                    <svg aria-hidden="true" viewBox="0 0 24 24">
                        <path d="M3 9h4l5-4v14l-5-4H3z"/>
                        <path class="short-muted" d="m16 9 6 6m0-6-6 6"/>
                        <path class="short-audible" d="M16 8q4 4 0 8m3-11q7 7 0 14"/>
                    </svg>
                </button>
            @endunless
            <button type="button" class="short-expand" aria-controls="short-details-{{ $video->id }}" aria-expanded="false" data-short-expand hidden>
                <span>{{ $hasShop ? 'Shop & details' : 'Details' }}</span><span>Close</span>
            </button>
        </div>
        @include('marketplace.videos.engagement')
        <div class="short-details" id="short-details-{{ $video->id }}" data-short-details>
            <div class="short-actions">
                @include('marketplace.videos.save')
                <details data-share-post>
                    <summary>Video link</summary>
                    <div>
                        <label>Video link<input type="url" readonly value="{{ $watchUrl }}"></label>
                        <button type="button" class="button compact" hidden data-title="{{ $video->title }}">Share link</button>
                        <small role="status"></small>
                    </div>
                </details>
            </div>
            <details data-video-thread class="watch-about" @if($commentsOpen) open @endif>
                <summary>Comments</summary>
                @include('marketplace.videos.comments', ['video' => $video])
            </details>
            @if($film)<p>Opens on YouTube</p>@endif
            @include('marketplace.videos.related')
            @foreach($markets as $market)
                <a class="short-market" href="{{ $market['href'] }}">
                    @include('marketplace.partials.icon', ['name' => 'pin']) {{ $market['label'] }}
                </a>
            @endforeach
            @if($cards->isNotEmpty())
                <section aria-label="Featured products">
                    @foreach($cards as ['tag' => $tag, 'card' => $card])
                        <article class="watch-product" id="watch-product-{{ $tag->id }}" tabindex="-1" data-tag-start="{{ $tag->start_seconds }}" data-tag-end="{{ $tag->end_seconds }}">
                            <h3>{{ $card['label'] ?? $tag->label }}</h3>
                            @if(!empty($card['variant']))<p>{{ $card['variant'] }}</p>@endif
                            @if($tag->start_seconds !== null && !$film)
                                <button type="button" class="watch-time" data-seek="{{ $tag->start_seconds }}" hidden>Shown at {{ gmdate($tag->start_seconds >= 3600 ? 'G:i:s' : 'i:s', $tag->start_seconds) }}</button>
                            @endif
                            @if(!empty($card['check_on_click']) || (!empty($card['available']) && !empty($card['href'])))
                                @if($card['affiliate'] ?? false)
                                    <p class="fine-print">Markets &amp; Makers may earn a commission on your purchase. Check that <strong>markets-and-makers</strong> appears in the referral field on your quote.</p>
                                @endif
                                <form action="{{ route('marketplace.public.watch.shop', [$video->id, $tag->id]) }}" method="post">@csrf
                                    <button class="button compact">{{ !empty($card['check_on_click']) ? 'Check availability' : match ($card['lane']) { 'maker_quote' => 'Request a quote', 'marketplace' => 'Shop on Markets & Makers', default => 'Preview product' } }}</button>
                                </form>
                            @else
                                <p>Currently unavailable</p>
                            @endif
                        </article>
                    @endforeach
                </section>
            @endif
            @include('marketplace.videos.transcript', ['guidePrefix' => 'short-'.$video->id.'-'])
            @php($description = \App\Services\Marketplace\WatchMarkets::description($video->description, $markets))
            @if($description !== '')<p class="preserve-lines">{{ $description }}</p>@endif
            <a class="text-link" href="{{ $makerUrl }}">Explore this maker’s business</a>
            @if($signedIn)
                @include('marketplace.social.report', ['reportKind' => 'video', 'reportId' => $video->id])
            @else
                <a class="text-link" href="{{ route('marketplace.public.account') }}">Sign in to report this video</a>
            @endif
        </div>
    </div>
</article>
