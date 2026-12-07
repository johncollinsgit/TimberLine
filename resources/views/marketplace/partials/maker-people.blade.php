@if($people->isNotEmpty())
    <section id="maker-people"><h2>Behind the business</h2><div class="profile-businesses">
        @foreach($people as $person)
            <a href="{{ route('marketplace.public.maker', $person->slug) }}">
                @include('marketplace.partials.craft-avatar', ['maker' => $person])
                <span><strong>{{ $person->name }}</strong>@if($person->city)<small>{{ $person->city }}</small>@endif</span>
            </a>
        @endforeach
    </div></section>
@endif
