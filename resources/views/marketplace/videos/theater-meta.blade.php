<div class="cinema-meta">
    <a class="cinema-maker" href="{{ route('marketplace.public.maker', $video->maker->slug) }}">
        @include('marketplace.partials.craft-avatar', ['maker' => $video->maker])
        <span>{{ $video->maker->name }}</span>
    </a>
    <h2><a href="{{ $openUrl }}">{{ $video->title }}</a></h2>
</div>
@include('marketplace.videos.disclosures')
