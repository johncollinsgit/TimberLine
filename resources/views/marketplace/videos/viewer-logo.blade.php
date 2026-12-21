@if($basketPreview ?? false)
    @include('marketplace.partials.basket-wordmark', ['onDark' => true, 'inClips' => true])
@else
<picture class="watch-tent">
    <source type="image/webp" media="(prefers-reduced-motion: no-preference)" srcset="/images/marketplace/tent-opening.webp">
    <img src="/images/marketplace/markets-makers-wordmark.png?v=tent" width="800" height="270" alt="Markets &amp; Makers">
</picture>
@endif
<svg viewBox="0 0 24 24" aria-hidden="true" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m10 5-7 7 7 7M3 12h18"/></svg>
