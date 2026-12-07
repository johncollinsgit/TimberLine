@php
    $art = $maker->channelArt();
    $portrait = $art ? $art.'-avatar.webp' : $maker->image_url;
@endphp
@if($portrait)<img class="craft-avatar" src="{{ $portrait }}" alt="" width="44" height="44" loading="lazy">
@else<span class="craft-avatar craft-initial" aria-hidden="true">{{ mb_substr($maker->name, 0, 1) }}</span>@endif
