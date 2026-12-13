@php
    $openUrl = route('marketplace.public.watch.show', $video->id);
    $creator = $video->maker;
    $profile = route('marketplace.public.maker', $creator->slug);
    $location = app(\App\Services\Marketplace\MakerProfile::class)->biography($creator)['location'] ?? null;
@endphp
<article class="cinema-video {{ $spotlight ? 'cinema-lead' : '' }}" data-watch-card>
    @include('marketplace.videos.media', ['theaterCard' => true])
    <h2><a href="{{ $openUrl }}">{{ $video->title }}</a></h2>
    <div class="cinema-meta">
        <a href="{{ $profile }}" class="cinema-maker">
            @include('marketplace.partials.craft-avatar', ['maker' => $creator])
            <span>{{ $creator->name }}
                @if($original = $video->youtubePublishedAt())
                    <small>@include('marketplace.videos.youtube-date')</small>
                @elseif($spotlight && $location)
                    <small>{{ $location }}</small>
                @endif
            </span>
        </a>
        <div class="cinema-tools">
            <a class="cinema-pill" href="{{ $profile }}?section=products" aria-label="Shop {{ $creator->name }}">
                @include('marketplace.videos.theater-icon', ['icon' => 'shop'])<span>Shop</span>
            </a>
            <details data-share-post class="cinema-share">
                <summary class="cinema-pill" aria-label="Share video">@include('marketplace.videos.theater-icon', ['icon' => 'share'])<span>Share</span><span class="sr-only"> video</span></summary>
                <div class="cinema-drawer"><label>Video link<input type="url" readonly value="{{ $openUrl }}"></label>
                    <button type="button" hidden data-title="{{ $video->title }}">Share link</button><small role="status"></small>
                </div>
            </details>
            @include('marketplace.videos.save')
        </div>
    </div>
    @include('marketplace.videos.engagement')
    @include('marketplace.videos.disclosures')
</article>
