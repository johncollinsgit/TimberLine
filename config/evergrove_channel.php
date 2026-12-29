<?php

$partnerApp = env('EVERGROVE_MARKET_CHANNEL_PARTNER_APP', false) === true;

return [
    'client_id' => $partnerApp ? '3d2ecdde10aea650efacff6ef0bc2654' : '98eba3e7bd160314e915617e59063d38',
    'app_id' => $partnerApp ? '461063225345' : '457023356929',
    'handle' => $partnerApp ? 'markets-makers-1' : 'markets-makers',
    'specification' => 'markets-and-makers-us',
    'client_secret' => env($partnerApp ? 'EVERGROVE_MARKET_CHANNEL_PARTNER_SECRET' : 'EVERGROVE_MARKET_CHANNEL_CLIENT_SECRET'),
    // Installed stores and the isolated app-review environment have independent access.
    'public_install' => in_array(env('APP_ENV'), ['testing', 'local'], true)
        || ($partnerApp && env('MARKETPLACE_SHOPIFY_PUBLIC_INSTALL', false) === true),
    'paid_enabled' => env('MARKETPLACE_SHOPIFY_PAID_ENABLED', false),
    'review_shop_gid' => env('MARKETPLACE_SHOPIFY_REVIEW_SHOP_GID'),
    'partner_id' => env('MARKETPLACE_SHOPIFY_PARTNER_ID'),
    'partner_token' => env('MARKETPLACE_SHOPIFY_PARTNER_TOKEN'),
    'attribution' => 'markets-and-makers',
];
