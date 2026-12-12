@props(['width' => 104, 'full' => false, 'light' => false])
@php
    $key = $full ? 'lockup' : 'wordmark';
    $url = asset(config('everbranch.brand_assets.'.$key)).'?v='.config('everbranch.brand_assets.cache_tag');
@endphp
<img src="{{ $url }}" alt="Everbranch" width="{{ $width }}" height="{{ round($width / ($full ? 5.9 : 6)) }}"
    {{ $attributes->style([
        'display:inline-block;vertical-align:middle;height:auto;max-width:100%',
        'width:'.$width.'px',
        'filter:brightness(0) invert(1)' => $light,
    ]) }}>
