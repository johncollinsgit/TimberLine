@if($people->isNotEmpty())
    <section id="maker-people"><h2>Behind the business</h2><div class="profile-businesses">
        @foreach($people as $person)
            <a href="{{ $person['url'] }}">
                @if($person['photo'])<img class="craft-avatar" src="{{ $person['photo'] }}" alt="" width="44" height="44" loading="lazy">
                @else<span class="craft-avatar craft-initial" aria-hidden="true">{{ mb_substr($person['name'], 0, 1) }}</span>@endif
                <span><strong>{{ $person['name'] }}</strong>
                    @if(!empty($person['community']))<small>Community profile</small>
                    @elseif($person['city'])<small>{{ $person['city'] }}</small>@endif
                </span>
            </a>
        @endforeach
    </div></section>
@endif
