@extends('marketplace.layout')
@section('title', $video->title)
@push('head') @vite('resources/js/marketplace-videos.js') @endpush
@section('content')
<div class="page-shell watch-channel watch-detail" data-watch-library data-current-film="{{ $video->id }}">
    <div class="watch-detail-nav">
        <a href="{{ route('marketplace.public.watch') }}"><span aria-hidden="true">‹</span> Watch</a>
        <details>
            <summary>My library</summary>
            @include('marketplace.videos.library')
        </details>
    </div>
    <div class="watch-detail-main">
    <div class="watch-feature" data-film-detail>
        <section data-watch-card>
            @if($available)
                @include('marketplace.videos.media', ['detail' => true, 'compactDetail' => true])
            @else
                <h1>{{ $video->title }}</h1>
                <p role="status">This video is temporarily unavailable. <a class="text-link" href="{{ route('marketplace.public.watch') }}">Find another maker video</a></p>
            @endif
            @if($available) @include('marketplace.videos.transcript') @endif
            @php($canReport = app(\App\Services\Marketplace\MarketplaceAccess::class)->identity(request()) !== null)
            <details class="watch-about" @if(request()->integer('comments') === $video->id) open @endif>
                <summary>Comments</summary>
                @include('marketplace.videos.comments', ['video' => $video])
            </details>
            <details class="watch-about">
                <summary>About this video</summary>
                @if($video->description)<p class="preserve-lines">{{ $video->description }}</p>@endif
                <div class="inline-actions">
                    <a class="text-link" href="{{ route('marketplace.public.maker', $video->maker->slug) }}">Explore this maker’s business</a>
                    <a class="text-link" href="{{ route('marketplace.public.watch', ['theme' => $video->theme]) }}">{{ \App\Models\Marketplace\MakerVideo::THEMES[$video->theme] }}</a>
                    @unless($canReport)
                        <a class="text-link" href="{{ route('marketplace.public.account') }}">Sign in to report this video</a>
                    @endunless
                </div>
                @if($canReport)
                    @include('marketplace.social.report', ['reportKind' => 'video', 'reportId' => $video->id])
                @endif
            </details>
        </section>
        @if($cards->isNotEmpty())
            <aside aria-label="Featured products"><h2>Shop this video</h2>
            @foreach($cards as ['tag' => $tag, 'card' => $card])
                <article class="watch-product" id="watch-product-{{ $tag->id }}" tabindex="-1" data-tag-start="{{ $tag->start_seconds }}" data-tag-end="{{ $tag->end_seconds }}">
                    <h3>{{ $card['label'] ?? $tag->label }}</h3>
                    @if(!empty($card['variant']))<p>{{ $card['variant'] }}</p>@endif
                    @if($tag->start_seconds !== null)<button type="button" class="watch-time" data-seek="{{ $tag->start_seconds }}" hidden>Shown at {{ gmdate($tag->start_seconds >= 3600 ? 'G:i:s' : 'i:s', $tag->start_seconds) }}</button>@endif
                    @if(!empty($card['available']) && !empty($card['href']))
                        @if($card['affiliate'] ?? false)
                            <p class="fine-print">Markets &amp; Makers may earn a commission on your purchase. Check that <strong>markets-and-makers</strong> appears in the referral field on your quote.</p>
                        @endif
                        <form action="{{ route('marketplace.public.watch.shop', [$video->id, $tag->id]) }}" method="post">@csrf
                            <button class="button compact">{{ match ($card['lane']) { 'maker_quote' => 'Request a quote', 'marketplace' => 'Shop on Markets & Makers', default => 'Preview product' } }}</button>
                        </form>
                    @else
                        <p>Currently unavailable</p>
                    @endif
                </article>
            @endforeach
            </aside>
        @endif
    </div>
    <div class="watch-next" hidden data-watch-next>
        <span>Next in your queue</span>
        <a class="text-link" data-watch-next-link></a>
    </div>
    </div>
    @if($next->isNotEmpty())
        <section class="watch-suggestions">
            <h2><span aria-hidden="true">Up next</span><span class="sr-only">What to watch next</span></h2>
            <div class="watch-grid">
                @foreach($next as $suggestion)
                    @include('marketplace.videos.tile', ['video' => $suggestion, 'recommendedFor' => $video])
                @endforeach
            </div>
        </section>
    @endif
</div>
@endsection
