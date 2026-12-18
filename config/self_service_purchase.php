<?php

return [
    // This switch controls subscriptions only. Older releases ignore the new name during rollout.
    'store_enabled' => filter_var(env('EVERBRANCH_STORE_SUBSCRIPTIONS_ENABLED', env('EVERBRANCH_STORE_CHECKOUT_ENABLED', false)), FILTER_VALIDATE_BOOL),
    'store_portal_configuration' => trim((string) env('EVERBRANCH_STORE_PORTAL_CONFIGURATION', '')),
    'store_terms_version' => 'everbranch-store-24-v1',
    'enabled' => filter_var(env('EVERBRANCH_SELF_SERVICE_PURCHASE_ENABLED', false), FILTER_VALIDATE_BOOL),
    'webhook_verified' => filter_var(env('EVERBRANCH_SELF_SERVICE_WEBHOOK_VERIFIED', false), FILTER_VALIDATE_BOOL),
    'automatic_tax_enabled' => filter_var(env('EVERBRANCH_SELF_SERVICE_AUTOMATIC_TAX_ENABLED', true), FILTER_VALIDATE_BOOL),
    'terms_version' => 'everbranch-simple-2026-11-14',
];
