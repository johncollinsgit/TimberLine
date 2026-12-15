@props(['light' => false, 'width' => 148])
<img src="{{ asset($light ? 'brand/everbranch-lockup-light.png' : config('everbranch.brand_assets.lockup')) }}?v={{ config('everbranch.brand_assets.cache_tag') }}"
     alt="Everbranch" width="{{ $width }}" height="{{ round($width * 133 / 784) }}"
     {{ $attributes->class('eb-carved-logo') }}>
