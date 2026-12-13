@if(!empty($video->studio_options['playlist']))
    <a class="clip-option text-link" href="{{ route('marketplace.public.watch', ['maker' => $video->maker->slug, 'playlist' => $video->studio_options['playlist']]) }}">Playlist · {{ $video->studio_options['playlist'] }}</a>
@endif
@if(!empty($video->studio_options['related']))
    @php($linked = \App\Models\Marketplace\MakerVideo::published()->where('maker_id', $video->maker_id)->find($video->studio_options['related']))
    @if($linked)<a class="clip-option text-link" href="{{ route('marketplace.public.watch.show', $linked->id) }}">Watch next · {{ $linked->title }}</a>@endif
@endif
