@php
    $basketInk = ($onDark ?? false) ? 'cream' : 'ink';
    $basketArt = '/images/marketplace/basket/'.$basketInk;
@endphp
<picture @class(['basket-lockup', 'watch-tent' => $inClips ?? false])>
    @if($basketInk === 'ink')
        <source type="image/svg+xml" media="(min-width: 941px) and (prefers-reduced-motion: no-preference)" srcset="{{ $basketArt }}-motion-wide.svg" width="539" height="120">
        <source type="image/svg+xml" media="(min-width: 941px)" srcset="{{ $basketArt }}-wide.svg" width="539" height="120">
    @endif
    <source type="image/svg+xml" media="(prefers-reduced-motion: no-preference)" srcset="{{ $basketArt }}-motion.svg">
    <img class="market-wordmark" src="{{ $basketArt }}.svg" width="356" height="120" alt="Maker &amp; Basket">
</picture>
