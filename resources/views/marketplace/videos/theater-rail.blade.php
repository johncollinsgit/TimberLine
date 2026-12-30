@php
    $shelfTitle = ($additional ?? false) ? 'More Clips' : 'Clips';
    $shelfId = ($additional ?? false) ? 'more-clips' : 'watch-shorts';
    $context = array_intersect_key($filters, ['maker'=>true, 'theme'=>true, 'playlist'=>true]);
@endphp
<section aria-label="{{ $shelfTitle }}" class="cinema-strip {{ ($additional ?? false) ? 'cinema-more' : 'cinema-shorts' }}" data-clip-shelf id="{{ $shelfId }}">
    <div class="cinema-row">
        <h2>@include('marketplace.videos.theater-icon', ['icon'=>'shorts']) {{ $shelfTitle }}</h2>
        <div class="cinema-paging" hidden>
            <button type="button" aria-label="Previous clips" aria-controls="{{ $shelfId }}-rail" data-rail-step="-1">@include('marketplace.videos.theater-icon', ['icon'=>'back'])</button>
            <button type="button" aria-label="Next clips" aria-controls="{{ $shelfId }}-rail" data-rail-step="1">@include('marketplace.videos.theater-icon', ['icon'=>'next'])</button>
        </div>
        @unless($additional ?? false)
            <a href="{{ route('marketplace.public.watch', ['format'=>'short', ...$context]) }}">Play all @include('marketplace.videos.theater-icon', ['icon'=>'next'])</a>
        @endunless
    </div>
    <div class="cinema-rail" id="{{ $shelfId }}-rail" tabindex="0" role="group" aria-label="Video clips">
        @foreach($items as $clip)
            @php($openUrl = route('marketplace.public.watch.show', [$clip->id, ...$context]))
            <article class="cinema-clip" data-watch-card @if($basketPreview ?? false) id="watch-card-{{ $clip->id }}" @endif>
                <div class="cinema-screen">
                    <a class="cinema-frame" aria-label="Play {{ $clip->title }} by {{ $clip->maker->name }} in Clips" href="{{ $openUrl }}">
                        <img src="{{ route('marketplace.public.watch.poster', $clip->id) }}" width="270" height="480" alt="" loading="lazy">
                        @if($clip->duration > 0)<span>{{ gmdate('i:s', (int) $clip->duration) }}</span>@endif
                    </a>
                    @include('marketplace.videos.theater-tools', ['video'=>$clip])
                </div>
                @include('marketplace.videos.theater-meta', ['video'=>$clip])
            </article>
        @endforeach
    </div>
</section>
