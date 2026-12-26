<?php

return [
    // New subscriptions only. Pausing enrollment must leave existing billing and cancellation accessible.
    'enabled' => env('MARKETPLACE_MAKER_PLUS_BILLING', false) === true,
    'live_verified' => env('MARKETPLACE_MAKER_PLUS_LIVE_VERIFIED', false) === true,
    'product' => env('MARKETPLACE_MAKER_PLUS_PRODUCT'),
    'price' => env('MARKETPLACE_MAKER_PLUS_PRICE'),
    'portal' => env('MARKETPLACE_MAKER_PLUS_PORTAL'),
];
