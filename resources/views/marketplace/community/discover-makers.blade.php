@if($discovery->isNotEmpty())
    <section class="community-discovery" aria-label="Discover makers">
        <div><h2>Discover makers</h2><a class="text-link" href="{{ route('marketplace.public.makers') }}">All makers</a></div>
        <ul>@foreach($discovery as $photo)
            <li><a href="{{ $photo['url'] }}"><img src="{{ $photo['src'] }}" alt="{{ $photo['alt'] }}" width="440" height="270" loading="lazy"><span><strong>{{ $photo['credit'] }}</strong><small>View maker profile</small></span></a></li>
        @endforeach</ul>
    </section>
@endif
