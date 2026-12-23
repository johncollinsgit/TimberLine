@php
    [$headline, $description] = match ($audience ?? null) {
        'maker' => ['Start your maker page', 'Bring your shop to the people you meet at the market.'],
        'market' => ['Organize a market', 'Claim your market, plan booths and connect with vendors.'],
        'customer' => ['Join as a Shopper', 'Keep your favorite finds, makers and market plans together.'],
        default => ['Find us between Saturdays', 'Shop handmade goods, meet local makers and find your next market.'],
    };
    $invitation = null;
    if (empty($share) && request()->routeIs('marketplace.public.join*', 'marketplace.public.invite', 'marketplace.public.invite.organizer', 'marketplace.public.sell', 'marketplace.public.stories', 'marketplace.public.community.index')) {
        $cardKey = match (request()->route()->getName()) {
            'marketplace.public.join.path' => request()->route('path'),
            'marketplace.public.sell', 'marketplace.public.invite' => 'maker',
            'marketplace.public.invite.organizer' => 'organizer',
            default => 'community',
        };
        $invitation = \App\Services\Marketplace\MarketplaceInvitations::cards()[$cardKey] ?? null;
        if ($invitation) {
            $headline = $invitation['title'];
            $description = $invitation['description'];
        }
    }
    $origin = rtrim(route('marketplace.public.home'), '/');
    $cardPhoto = \App\Services\Marketplace\MarketplaceSharePreview::image($origin, $share['images'] ?? []);
    $previewImage = $invitation['image'] ?? $cardPhoto ?? $origin.'/images/marketplace/'.$marketBrand::directory().'between-saturdays.jpg';
    $brandName = \App\Services\Marketplace\MarketplaceBrand::name();
    $headline = $share['title'] ?? $headline;
    $summary = Str::squish(strip_tags($share['description'] ?? ''));
    $description = $summary === '' ? $description : Str::limit($summary, 160, '…');
    $imageAlt = $invitation['headline'] ?? ($cardPhoto ? ($share['imageAlt'] ?? $headline) : $brandName.' · Find us between Saturdays');
@endphp
@if($invitation && request()->routeIs('marketplace.public.join*'))
<meta property="og:url" content="{{ $invitation['url'] }}">
<link rel="canonical" href="{{ $invitation['url'] }}">
@endif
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
