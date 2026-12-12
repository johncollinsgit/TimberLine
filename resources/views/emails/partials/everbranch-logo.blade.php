@php
    $logoPath = ($lightLogo ?? false)
        ? config('everbranch.brand_assets.lockup_light_png', 'brand/everbranch-lockup-light.png')
        : config('everbranch.brand_assets.lockup_png', 'brand/everbranch-lockup.png');
    $logoUrl = asset($logoPath).'?v='.rawurlencode(config('everbranch.brand_assets.cache_tag', 'eb1'));
@endphp
<img src="{{ $logoUrl }}" alt="Everbranch" width="177" height="30" style="display:block;width:177px;max-width:100%;height:auto;border:0;font:bold 21px/30px Georgia,serif;color:{{ ($lightLogo ?? false) ? '#fffdf7' : '#173d31' }};">
