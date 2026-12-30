<div class="cinema-tools">
    <details data-share-post class="cinema-share">
        <summary class="cinema-pill" aria-label="Share video" title="Share video">@include('marketplace.videos.theater-icon', ['icon' => 'share'])@if($withLabel ?? false) Share @endif</summary>
        <div class="cinema-drawer">
            <label>Video link<input type="url" readonly value="{{ route('marketplace.public.watch.show', $video->id) }}"></label>
            <button type="button" hidden data-title="{{ \App\Services\Marketplace\WatchTitle::display($video) }}">Share link</button>
            <small role="status"></small>
        </div>
    </details>
    @include('marketplace.videos.save')
</div>
