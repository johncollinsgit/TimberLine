@unless(\App\Services\Marketplace\MarketplaceBrand::live())
    <meta name="robots" content="noindex,nofollow">
@endunless
<link rel="icon" type="image/svg+xml" href="/images/marketplace/basket/basket.svg">
<link rel="preload" as="font" type="font/woff2" crossorigin href="/images/marketplace/basket/baskervville.woff2">
<link rel="stylesheet" href="/images/marketplace/basket/identity.css">
@if(request()->routeIs('marketplace.public.organizer.*'))
    <link rel="stylesheet" href="/images/marketplace/basket/organizer.css">
@endif
@if(($consoleRole ?? '') === 'maker')
    <link rel="stylesheet" href="/images/marketplace/basket/maker.css">
@endif
