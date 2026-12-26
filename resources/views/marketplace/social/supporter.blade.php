@if($supporter['person'])
    <a class="community-author" href="{{ route('marketplace.public.social.profile', ['person', $supporter['person']]) }}">{{ $supporter['name'] }}</a>
@else
    {{ $supporter['name'] }}
@endif
