<div data-portfolio="{{ json_encode(config('evergrove_site.portfolio')) }}">
    <section id="{{ $galleryId }}" class="wrap">
        <h2>{{ $galleryId === 'work' ? 'Our work in action' : 'Choose a demo' }}</h2>
        <ul>
            @foreach(config('evergrove_site.portfolio') as $item)
                @if($galleryId === 'work' && isset($item['site']))
                    <li><a href="{{ $item['site'] }}">{{ $item['name'] }}</a></li>
                @endif
                @if(isset($item['demo']) && ($galleryId === 'work' || empty($item['externalDemo'])))
                    <li><a href="{{ $item['demo'] }}">{{ $item['name'] }} demo</a></li>
                @endif
            @endforeach
        </ul>
    </section>
</div>
