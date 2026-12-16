@if($brand['logo'])
    <img class="logo" alt="{{ $pageName }}" src="{{ $brand['logo'] }}">
@else
    <span class="logo monogram" aria-hidden="true">{{ Str::upper(Str::substr($pageName,0,1)) }}</span>
@endif
