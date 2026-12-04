@foreach($liveShows as $show)
    <section class="maker-live-player" aria-label="{{ $show->title }}">
        <h2>Live · {{ $show->title }}</h2>
        <iframe src="{{ route('marketplace.public.live.player', $show->id) }}" referrerpolicy="strict-origin-when-cross-origin" title="{{ $show->title }}" allow="encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe>
    </section>
@endforeach
