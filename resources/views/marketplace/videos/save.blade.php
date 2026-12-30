<div class="watch-actions" hidden data-watch-actions data-id="{{ $video->id }}" data-revision="{{ (int) $video->revision }}"
    data-title="{{ \App\Services\Marketplace\WatchTitle::display($video) }}" data-maker="{{ $video->maker->name }}" data-external="{{ (int) ($video->source_type === \App\Models\Marketplace\MakerVideo::YOUTUBE) }}"
    data-url="{{ route('marketplace.public.watch.show', $video->id) }}" data-poster="{{ route('marketplace.public.watch.poster', $video->id) }}">
    <button type="button" data-watch-save aria-pressed="false">
        <svg aria-hidden="true" viewBox="0 0 20 20" width="17" height="17"><path d="M4 3a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v15l-6-4-6 4z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" /></svg>
        <span>Watch later</span>
    </button>
    <button type="button" class="watch-reset" data-watch-reset hidden>Start over</button>
    <small data-watch-position hidden></small>
</div>
