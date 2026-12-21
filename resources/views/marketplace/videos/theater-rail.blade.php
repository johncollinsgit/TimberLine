@php
    $context = array_intersect_key($filters, ['maker'=>true, 'theme'=>true, 'playlist'=>true]);
@endphp
<section aria-label="Shorts" class="cinema-strip cinema-shorts" @if($basketPreview ?? false) id="watch-shorts" @endif>
    <div class="cinema-row">
        <h2>@include('marketplace.videos.theater-icon', ['icon'=>'shorts']) Shorts</h2>
        <a href="{{ route('marketplace.public.watch', ['format'=>'short', ...$context]) }}">Play all @include('marketplace.videos.theater-icon', ['icon'=>'next'])</a>
    </div>
    <div class="cinema-rail" tabindex="0" role="group" aria-label="Shorts videos">
        @foreach($items as $clip)
            @php($openUrl = route('marketplace.public.watch.show', [$clip->id, ...$context]))
            <article class="cinema-clip" data-watch-card @if($basketPreview ?? false) id="watch-card-{{ $clip->id }}" @endif>
                <div class="cinema-screen">
                    <a class="cinema-frame" aria-label="Play {{ $clip->title }} by {{ $clip->maker->name }} in Shorts" href="{{ $openUrl }}">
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
