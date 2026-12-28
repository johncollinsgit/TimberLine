<?php

return [
    'sandbox' => (bool) env('MARKETPLACE_MONTHLY_ADS_SANDBOX', false),
    'monthly_cents' => (int) env('MARKETPLACE_MONTHLY_ADS_SANDBOX_CENTS', 0),
    'live_enrollment' => (bool) env('MARKETPLACE_MONTHLY_ADS_LIVE_ENROLLMENT', false),
    'live_price' => (int) env('MARKETPLACE_MONTHLY_ADS_LIVE_CENTS', 0),
    'live_makers' => array_filter(array_map('intval', explode(',', (string) env('MARKETPLACE_MONTHLY_ADS_LIVE_MAKERS', '')))),
    'live_terms' => env('MARKETPLACE_MONTHLY_ADS_LIVE_TERMS'),
    'live_tax_treatment' => env('MARKETPLACE_MONTHLY_ADS_LIVE_TAX_TREATMENT'),
];
