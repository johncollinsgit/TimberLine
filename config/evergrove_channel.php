<?php

return [
    'client_id' => '98eba3e7bd160314e915617e59063d38',
    'app_id' => '457023356929',
    'specification' => 'markets-and-makers-us',
    'client_secret' => env('EVERGROVE_MARKET_CHANNEL_CLIENT_SECRET'),
    'paid_enabled' => env('MARKETPLACE_SHOPIFY_PAID_ENABLED', false),
    'partner_id' => env('MARKETPLACE_SHOPIFY_PARTNER_ID'),
    'partner_token' => env('MARKETPLACE_SHOPIFY_PARTNER_TOKEN'),
    'attribution' => 'markets-and-makers',
];
