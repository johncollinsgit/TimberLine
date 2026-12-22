@php
    [$headline, $description] = match ($audience ?? null) {
        'maker' => ['Start your maker page', 'Bring your shop to the people you meet at the market.'],
        'market' => ['Organize a market', 'Claim your market, plan booths and connect with vendors.'],
        'customer' => ['Join as a Shopper', 'Keep your favorite finds, makers and market plans together.'],
        default => ['Find us between Saturdays', 'Shop handmade goods, meet local makers and find your next market.'],
    };
    $origin = rtrim(route('marketplace.public.home'), '/');
    $cardPhoto = \App\Services\Marketplace\MarketplaceSharePreview::image($origin, $share['images'] ?? []);
    $previewImage = $cardPhoto ?? $origin.'/images/marketplace/'.(($basketPreview ?? false) ? 'basket/' : '').'between-saturdays.jpg';
    $brandName = \App\Services\Marketplace\MarketplaceBrand::name();
    $headline = $share['title'] ?? $headline;
    $summary = Str::squish(strip_tags($share['description'] ?? ''));
    $description = $summary === '' ? $description : Str::limit($summary, 160, '…');
    $imageAlt = $cardPhoto ? ($share['imageAlt'] ?? $headline) : $brandName.' · Find us between Saturdays';
@endphp
@isset($share['url'])
<link rel="canonical" href="{{ $share['url'] }}">
<meta property="og:url" content="{{ $share['url'] }}">
@endisset
@isset($share['title'])<meta name="description" content="{{ $description }}">@endisset
<meta property="og:type" content="website">
<meta property="og:site_name" content="{{ $brandName }}">
<meta property="og:title" content="{{ $headline }} · {{ $brandName }}">
<meta property="og:description" content="{{ $description }}">
<meta property="og:image" content="{{ $previewImage }}">
@unless($cardPhoto)
<meta property="og:image:type" content="image/jpeg">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
@endunless
<meta property="og:image:alt" content="{{ $imageAlt }}">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:image" content="{{ $previewImage }}">
<meta name="twitter:image:alt" content="{{ $imageAlt }}">
