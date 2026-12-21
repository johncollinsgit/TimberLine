@if($person->public_portrait)
    <span class="sp-avatar sp-photo" aria-hidden="true"></span>
@else
    <span class="sp-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($name, 0, 1)) }}</span>
@endif
