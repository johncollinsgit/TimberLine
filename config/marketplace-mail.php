<?php

return [
    // Set after verifying the marketplace sending domain and reply forwarding.
    'signin_from_address' => env('MARKETPLACE_SIGNIN_FROM_ADDRESS'),
    // Independently enabled after reviewing the sender and real delivery.
    'order_updates_enabled' => (bool) env('MARKETPLACE_ORDER_EMAIL_ENABLED', false),
    'order_from_address' => env('MARKETPLACE_ORDER_EMAIL_FROM', env('MARKETPLACE_SIGNIN_FROM_ADDRESS')),
    'order_reply_to' => env('MARKETPLACE_ORDER_EMAIL_REPLY_TO'),
];
