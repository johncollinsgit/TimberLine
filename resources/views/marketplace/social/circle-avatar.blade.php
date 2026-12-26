@if($profile?->public_portrait)
    <img class="craft-avatar" width="44" height="44" alt="" loading="lazy" src="data:image/jpeg;base64,{{ $profile->public_portrait }}">
@else
    <span class="craft-avatar craft-initial" aria-hidden="true">{{ mb_strtoupper(mb_substr($label, 0, 1)) }}</span>
@endif
