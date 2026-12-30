@php
    $basketInk = ($onDark ?? false) ? 'cream' : 'ink';
    $tent = $marketBrand::tent();
    $basketArt = $marketBrand::art($basketInk);
@endphp
<picture @class(['basket-lockup', 'watch-tent' => $inClips ?? false]) @if($tent) data-tent-logo="{{ $basketArt }}" @endif>
    @if($tent && ($wideWatchLogo ?? false))
        <source type="image/svg+xml" media="(min-width: 981px)" srcset="{{ $basketArt }}-wide.svg" width="539" height="120">
    @elseif($basketInk === 'ink' && !($compactLogo ?? false))
        @unless($tent)
            <source type="image/svg+xml" media="(min-width: 941px) and (prefers-reduced-motion: no-preference)" srcset="{{ $basketArt }}-motion-wide.svg" width="539" height="120">
        @endunless
        <source type="image/svg+xml" media="(min-width: 941px)" srcset="{{ $basketArt }}-wide.svg" width="539" height="120">
    @endif
    @unless($tent)
        <source type="image/svg+xml" media="(prefers-reduced-motion: no-preference)" srcset="{{ $basketArt }}-motion.svg">
    @endunless
    <img class="{{ $logoClass ?? 'market-wordmark' }}" src="{{ $basketArt }}.svg" width="356" height="120" alt="{{ $marketBrand::name() }}">
</picture>
@if($tent)
    @once
        <script defer src="/images/marketplace/tent/wordmark.js"></script>
    @endonce
@endif
