<?php

return [
    // New subscriptions only. Pausing enrollment must leave existing billing and cancellation accessible.
    'enabled' => env('MARKETPLACE_MAKER_PLUS_BILLING', false) === true,
    'live_verified' => env('MARKETPLACE_MAKER_PLUS_LIVE_VERIFIED', false) === true,
    'live_verified_v2' => env('MARKETPLACE_MAKER_PLUS_LIVE_VERIFIED_V2', false) === true,
    'embedded_sandbox' => env('MARKETPLACE_MAKER_PLUS_EMBEDDED_SANDBOX', false) === true,
    'product' => env('MARKETPLACE_MAKER_PLUS_PRODUCT'),
    'price' => env('MARKETPLACE_MAKER_PLUS_PRICE'), // Original $5 offer, never used for new subscriptions.
    'price_v2' => env('MARKETPLACE_MAKER_PLUS_PRICE_V2'),
    'portal' => env('MARKETPLACE_MAKER_PLUS_PORTAL'),
];
