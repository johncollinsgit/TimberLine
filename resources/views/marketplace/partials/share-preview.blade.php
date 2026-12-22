@php
    [$headline, $description] = match ($audience ?? null) {
        'maker' => ['Start your maker page', 'Bring your shop to the people you meet at the market.'],
        'market' => ['Organize a market', 'Claim your market, plan booths and connect with vendors.'],
        'customer' => ['Join as a Shopper', 'Keep your favorite finds, makers and market plans together.'],
        default => ['Find us between Saturdays', 'Shop handmade goods, meet local makers and find your next market.'],
    };
    $previewImage = rtrim(route('marketplace.public.home'), '/').'/images/marketplace/'.(($basketPreview ?? false) ? 'basket/' : '').'between-saturdays.jpg';
@endphp
<meta property="og:type" content="website">
<meta property="og:site_name" content="{{ \App\Services\Marketplace\MarketplaceBrand::name() }}">
<meta property="og:title" content="{{ $headline }} · {{ \App\Services\Marketplace\MarketplaceBrand::name() }}">
<meta property="og:description" content="{{ $description }}">
<meta property="og:image" content="{{ $previewImage }}">
<meta property="og:image:type" content="image/jpeg">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="{{ \App\Services\Marketplace\MarketplaceBrand::name() }} · Find us between Saturdays">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:image" content="{{ $previewImage }}">
