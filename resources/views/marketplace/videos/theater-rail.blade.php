@php
    $context = array_intersect_key($filters, ['maker'=>true, 'theme'=>true, 'playlist'=>true]);
    if ($backstage) $context['theme'] = 'behind-the-scenes';
@endphp
<section aria-label="{{ $label }}" class="cinema-strip {{ $backstage ? 'cinema-behind' : 'cinema-shorts' }}">
    <div class="cinema-row">
        <h2>@unless($backstage) @include('marketplace.videos.theater-icon', ['icon'=>'shorts']) @endunless {{ $label }}</h2>
        <a href="{{ route('marketplace.public.watch', ['format'=>'short', ...$context]) }}">{{ $backstage ? 'See all' : 'Play all' }} @include('marketplace.videos.theater-icon', ['icon'=>'next'])</a>
    </div>
    <div class="cinema-rail" tabindex="0" role="group" aria-label="{{ $label }} videos">
        @foreach($items as $clip)
            <a class="cinema-clip" aria-label="Watch in Shorts · {{ $clip->title }} · {{ $clip->maker->name }}@if($clip->duration > 0) · {{ gmdate('i:s', (int) $clip->duration) }}@endif" href="{{ route('marketplace.public.watch.show', [$clip->id, ...$context]) }}">
                <span class="cinema-frame">
                    <img src="{{ route('marketplace.public.watch.poster', $clip->id) }}" width="270" height="480" alt="" loading="lazy">
                    @if($clip->duration > 0)<span>{{ gmdate('i:s', (int) $clip->duration) }}</span>@endif
                </span>
                <strong>{{ $clip->title }}</strong><small>{{ $clip->maker->name }}</small>
                @include('marketplace.videos.disclosures', ['video'=>$clip])
            </a>
        @endforeach
    </div>
</section>
