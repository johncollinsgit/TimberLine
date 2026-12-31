<?php

$forestryArchive = [];
foreach ([
    'pjLC3q3C0A0', 'BwxFTa6dSPw', 'GntVIlHJFPE', 'HJQGK6W-G5c', 'FbOw56bo94M', '6mNT1wiHbqw',
    'IKAfYkxZ2EE', '6pvPXzNBQBY', 'eFwy1e2O64Q', '18cyYT7F69s', 'X7iGeYZvK5k',
] as $episode) {
    $forestryArchive[$episode] = [
        'maker_slug' => 'modern-forestry-nmeiji',
        'channel_id' => 'UCbzQ9XZQutOW1ufaeD0tPFg',
        'poster' => 'images/marketplace/modern-forestry-podcast/'.$episode.'.webp',
    ];
}

$platformLive = (bool) env('MARKETPLACE_STRIPE_PLATFORM_LIVE', false);

return [
    'maker_provider_signup' => env('MARKETPLACE_MAKER_PROVIDER_SIGNUP', false) === true,
    'applications' => (bool) env('MARKETPLACE_MAKER_APPLICATIONS', false),
    // Public standalone posts start with approved businesses. Replies and circles remain available.
    'story_autoplay' => (bool) env('MARKETPLACE_STORY_AUTOPLAY', true),
    'customer_posts' => (bool) env('MARKETPLACE_CUSTOMER_POSTS', false),
    // Paid production offers are separate from maker uploads and public playback.
    'promo_video_packages' => (bool) env('MARKETPLACE_PROMO_VIDEO_PACKAGES', false),
    'google_maps' => [
        'key' => env('MARKETPLACE_GOOGLE_MAPS_KEY'),
        'map_id' => env('MARKETPLACE_GOOGLE_MAP_ID'),
        'places' => (bool) env('MARKETPLACE_GOOGLE_MAPS_PLACES', false),
    ],
    'seller_checks' => (bool) env('MARKETPLACE_SELLER_CHECKS', false),
    'squarespace' => [
        'enabled' => (bool) env('MARKETPLACE_SQUARESPACE_ENABLED', false),
        'client_id' => env('MARKETPLACE_SQUARESPACE_CLIENT_ID'),
        'client_secret' => env('MARKETPLACE_SQUARESPACE_CLIENT_SECRET'),
    ],
    'fedex' => [
        'enabled' => (bool) env('MARKETPLACE_FEDEX_ENABLED', false),
        'key' => env('MARKETPLACE_EASYPOST_KEY'),
        'account' => env('MARKETPLACE_FEDEX_ACCOUNT'),
        'labels' => (bool) env('MARKETPLACE_FEDEX_LABELS', false),
        'live_verified' => (bool) env('MARKETPLACE_FEDEX_LIVE_VERIFIED', false),
    ],
    // Default discovery window: Upstate South Carolina and nearby communities.
    // Moving the map or searching by name can discover events anywhere.
    'discovery_bounds' => ['south' => 34.40, 'north' => 35.25, 'west' => -83.10, 'east' => -81.65],
    'studio_meta' => [
        'id' => env('STUDIO_META_APP_ID'),
        'secret' => env('STUDIO_META_APP_SECRET'),
        'login_config' => env('STUDIO_META_LOGIN_CONFIG_ID'),
    ],
    'enabled' => (bool) env('MARKETPLACE_ENABLED', false),
    // Separate from in-person Pay, storefront checkout and customer marketing.
    'booth_invoices' => (bool) env('MARKETPLACE_BOOTH_INVOICES', false),
    'booth_sandbox_fees' => (bool) env('MARKETPLACE_BOOTH_SANDBOX_FEES', false),
    'booth_live_verified' => (bool) env('MARKETPLACE_BOOTH_LIVE_VERIFIED', false),
    'booth_signature_key' => env('MARKETPLACE_BOOTH_SIGNATURE_KEY'),
    'booth_deposits' => (bool) env('MARKETPLACE_BOOTH_DEPOSITS', false),
    'monday_delivery' => (bool) env('MARKETPLACE_MONDAY_DELIVERY', false),
    'support_twilio_account' => env('MARKETPLACE_SUPPORT_TWILIO_ACCOUNT_SID'),
    'support_twilio_token' => env('MARKETPLACE_SUPPORT_TWILIO_AUTH_TOKEN'),
    'support_alert_from' => env('MARKETPLACE_SUPPORT_ALERT_FROM'),
    'support_alert_service' => env('MARKETPLACE_SUPPORT_MESSAGING_SERVICE_SID'),
    'support_alert_to' => env('MARKETPLACE_SUPPORT_ALERT_TO'),
    'support_phone' => env('MARKETPLACE_SUPPORT_PHONE', '+18646892446'),
    // Private example-data preview only. This never grants merchant, tenant or payment access.
    'account_preview_user_ids' => array_values(array_map('intval', array_filter(
        explode(',', (string) env('MARKETPLACE_ACCOUNT_PREVIEW_USER_IDS', '')),
        fn (string $id): bool => ctype_digit($id) && (int) $id > 0,
    ))),
    'checkout_enabled' => (bool) env('MARKETPLACE_CHECKOUT_ENABLED', false),
    'maker_sale_terms' => env('MARKETPLACE_MAKER_SALE_TERMS', false),
    'checkout_provider' => env('MARKETPLACE_CHECKOUT_PROVIDER', 'everbranch'),
    // Exactly one reviewed maker:listing:studio. Blank permits reads only.
    'shopify_stock_pilot' => env('MARKETPLACE_SHOPIFY_STOCK_PILOT'),
    'treasury' => [
        'account_id' => env('MARKETPLACE_TREASURY_ACCOUNT_ID'),
        'operating_account_id' => env('EVERGROVE_OPERATING_STRIPE_ACCOUNT_ID'),
    ],
    'stripe_platform' => [
        'enabled' => (bool) env('MARKETPLACE_STRIPE_PLATFORM_ENABLED', false),
        'account_id' => env('MARKETPLACE_STRIPE_PLATFORM_ACCOUNT_ID'),
        'secret' => env('MARKETPLACE_STRIPE_PLATFORM_SECRET'),
        'webhook_secret' => env('MARKETPLACE_STRIPE_PLATFORM_WEBHOOK_SECRET'),
        'live' => $platformLive,
        'refund_reserve_cents' => env('MARKETPLACE_REFUND_RESERVE_CENTS', $platformLive ? 50000 : 0),
        'pilot_gross_cap_cents' => env('MARKETPLACE_PILOT_GROSS_CAP_CENTS', $platformLive ? 40000 : null),
        'pilot_buyer_ids' => env('MARKETPLACE_PILOT_BUYER_IDS'),
        'pilot_maker_listings' => env('MARKETPLACE_PILOT_MAKER_LISTINGS'),
        'refund_terms_approved' => (bool) env('MARKETPLACE_REFUND_TERMS_APPROVED', false),
        'saved_cards' => (bool) env('MARKETPLACE_SAVED_CARDS', false),
        'manual_cards' => (bool) env('MARKETPLACE_MANUAL_CARDS', false),
        'event_cards' => (bool) env('MARKETPLACE_EVENT_CARDS', false),
        'publishable_key' => env('MARKETPLACE_STRIPE_PUBLISHABLE_KEY'),
        'automatic_payouts' => (bool) env('MARKETPLACE_AUTOMATIC_PAYOUTS', false),
        'pilot_payout_maker_ids' => env('MARKETPLACE_PILOT_PAYOUT_MAKER_IDS'),
        'enrollment_pairs' => env('MARKETPLACE_STRIPE_ENROLLMENT_PAIRS'),
        'initial_hold_days' => (int) env('MARKETPLACE_INITIAL_HOLD_DAYS', 14),
        'business_day_payouts' => (bool) env('MARKETPLACE_MAKER_BUSINESS_DAY_PAYOUTS', true),
    ],
    // The dedicated merchant must itself be a Connect platform. Never draw on Everbranch's balance.
    'supplier_transfers' => [
        'enabled' => (bool) env('MARKETPLACE_SUPPLIER_TRANSFERS', false),
        'secret' => env('MARKETPLACE_SUPPLIER_STRIPE_SECRET'),
        'accounts' => json_decode((string) env('MARKETPLACE_SUPPLIER_ACCOUNTS', '{}'), true) ?: [],
    ],
    'stripe_webhook_secret' => env('MARKETPLACE_STRIPE_WEBHOOK_SECRET'),
    'stripe_sandbox' => [
        'own_account' => (bool) env('MARKETPLACE_STRIPE_TEST_OWN_ACCOUNT', false),
        'store_id' => env('MARKETPLACE_STRIPE_TEST_STORE_ID'),
        'account_id' => env('MARKETPLACE_STRIPE_TEST_CONNECTED_ACCOUNT_ID'),
        'live_account_id' => env('MARKETPLACE_STRIPE_TEST_BOUND_LIVE_ACCOUNT_ID'),
        'key' => env('MARKETPLACE_STRIPE_TEST_SECRET_KEY'),
        'webhook_secret' => env('MARKETPLACE_STRIPE_TEST_WEBHOOK_SECRET'),
    ],
    'paypal_enabled' => (bool) env('MARKETPLACE_PAYPAL_ENABLED', false),
    'paypal_webhook_id' => env('MARKETPLACE_PAYPAL_WEBHOOK_ID'),
    'paypal_webhook_verified' => (bool) env('MARKETPLACE_PAYPAL_WEBHOOK_VERIFIED', false),
    'paypal_live_verified' => (bool) env('MARKETPLACE_PAYPAL_LIVE_VERIFIED', false),
    'paypal_live_merchant_id' => env('MARKETPLACE_PAYPAL_LIVE_MERCHANT_ID'),
    'shop_pay_enabled' => (bool) env('MARKETPLACE_SHOP_PAY_ENABLED', false),
    // Hosted checkout stays with the verified maker, independent of the marketplace Wallet.
    'hosted_shop_pay_shops' => [
        'modern-forestry-nmeiji' => 'modernforestry.myshopify.com',
    ],
    'stripe_live_verified' => (bool) env('MARKETPLACE_STRIPE_LIVE_VERIFIED', false),
    // Only independently verified hosts belong here. No wildcard or tenant fallback.
    'host' => env('MARKETPLACE_VERIFIED_HOST', ''),
    // Select only as part of a verified domain handover. Blank retains the prior deployment.
    'profile' => env('MARKETPLACE_PROFILE', env('APP_ENV') === 'production' ? 'markets' : null),
    // Separate review gate for makerandbasket.com. Never grant this alias a marketplace session.
    // Live refunds are a separate rollout. Sandbox orders still use the existing test provider.
    'cancelled_pickup_auto_refunds' => env('MARKETPLACE_CANCELLED_PICKUP_AUTO_REFUNDS', false) === true,
    'market_reminders' => env('MARKETPLACE_MARKET_REMINDERS', false) === true,
    'shop_again' => env('MARKETPLACE_SHOP_AGAIN', false) === true,
    'return_study_members' => env('MARKETPLACE_RETURN_STUDY_MEMBERS', ''),
    'top_maker_preview' => env('MARKETPLACE_TOP_MAKER_PREVIEW', false) === true,
    'product_reviews' => env('MARKETPLACE_PRODUCT_REVIEWS', false) === true,
    // Independent of DNS, provider settings, checkout and any locally enabled preview.
    'basket_brand_live' => env('MARKETPLACE_BASKET_BRAND_LIVE', true) === true,
    'basket_design_preview' => env('MARKETPLACE_BASKET_DESIGN_PREVIEW', false) === true,
    'basket_alias_verified' => env('MARKETPLACE_BASKET_ALIAS_VERIFIED', false) === true,
    'google' => [
        'direct' => (bool) env('MARKETPLACE_GOOGLE_DIRECT', false),
        'client_id' => env('MARKETPLACE_GOOGLE_CLIENT_ID'),
        'client_secret' => env('MARKETPLACE_GOOGLE_CLIENT_SECRET'),
    ],
    'operator_user_ids' => array_filter(array_map('intval', explode(',', env('MARKETPLACE_OPERATOR_USER_IDS', '')))),
    'video_shopify_client_id' => env('MARKETPLACE_VIDEO_SHOPIFY_CLIENT_ID'),
    'video_shopify_client_secret' => env('MARKETPLACE_VIDEO_SHOPIFY_CLIENT_SECRET'),
    // Store-specific operator verification receipts. Public store links never confer order privileges.
    'external_order_connections' => json_decode((string) env('MARKETPLACE_VERIFIED_ORDER_CONNECTIONS', '{}'), true) ?: [],
    'api_version' => '2026-10',
    'currency' => 'USD',
    'youtube_read_key' => env('MARKETPLACE_YOUTUBE_READ_KEY'),
    'youtube_films' => [
        ...$forestryArchive,
        'HvqxBaLTTiY' => [
            'maker_slug' => 'modern-forestry-nmeiji',
            'channel_id' => 'UCbzQ9XZQutOW1ufaeD0tPFg',
            'poster' => 'images/marketplace/modern-forestry-story-cover.webp',
        ],
    ],
    'maker_youtube_channels' => [
        'modern-forestry-nmeiji' => 'UCbzQ9XZQutOW1ufaeD0tPFg',
        'evergrove-software-xwu72m' => 'UCE2XfZo8EQCTTPjqDBIbb8w',
        'john-collins-moloul' => 'UCNJuXn9vM_HesY3SscsY1jw',
        'free-range-humanity-d8xcnj' => 'UCX_dfnMMDFT6S8OHkD7wHWA',
    ],
    'stream_account' => env('MARKETPLACE_STREAM_ACCOUNT'),
    'stream_token' => env('MARKETPLACE_STREAM_TOKEN'),
    'video_upload_mb' => max(1, min(2048, (int) env('MARKETPLACE_VIDEO_UPLOAD_MB', 512))),
    'video_ffmpeg' => env('MARKETPLACE_VIDEO_FFMPEG', 'ffmpeg'),
    'video_ffprobe' => env('MARKETPLACE_VIDEO_FFPROBE', 'ffprobe'),
    'country' => 'US',
    'timezone' => 'America/New_York',
    'demo' => (bool) env('MARKETPLACE_DEMO', false),
];
