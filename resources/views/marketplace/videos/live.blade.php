@foreach($liveShows as $show)
    <section class="maker-live-player" aria-label="{{ $show->title }}">
        <h2>Live · {{ $show->title }}</h2>
        <a class="button compact" href="{{ route('marketplace.public.live.player', $show->id) }}" rel="external noopener" target="_blank">
            {{ $show->player_host === \App\Services\Marketplace\MakerYouTubeLive::HOST ? 'Watch live on YouTube' : 'Open live broadcast' }}
        </a>
    </section>
@endforeach
