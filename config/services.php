<?php

$normalizeHost = static function (mixed $value): ?string {
    $host = strtolower(trim((string) $value));
    if ($host === '') {
        return null;
    }

    $host = preg_replace('#^https?://#', '', $host);
    $host = explode('/', (string) $host)[0] ?? '';
    $host = explode(':', (string) $host)[0] ?? '';
    $host = trim((string) $host, '.');

    return $host !== '' ? $host : null;
};

$canonicalScheme = strtolower(trim((string) env('TENANCY_CANONICAL_SCHEME', '')));
if (! in_array($canonicalScheme, ['http', 'https'], true)) {
    $appScheme = strtolower(trim((string) parse_url((string) env('APP_URL', ''), PHP_URL_SCHEME)));
    $canonicalScheme = in_array($appScheme, ['http', 'https'], true) ? $appScheme : 'https';
}

$canonicalLandlordHost = $normalizeHost(env('TENANCY_CANONICAL_LANDLORD_HOST', ''));
if ($canonicalLandlordHost === null) {
    $canonicalLandlordHost = $normalizeHost(parse_url((string) env('APP_URL', ''), PHP_URL_HOST));
}

$defaultGoogleRedirect = $canonicalLandlordHost !== null
    ? $canonicalScheme.'://'.$canonicalLandlordHost.'/auth/google/callback'
    : rtrim((string) env('APP_URL', 'http://localhost'), '/').'/auth/google/callback';
$defaultGoogleGbpRedirect = $canonicalLandlordHost !== null
    ? $canonicalScheme.'://'.$canonicalLandlordHost.'/marketing/candle-cash/google-business/callback'
    : rtrim((string) env('APP_URL', 'http://localhost'), '/').'/marketing/candle-cash/google-business/callback';
$defaultGoogleCalendarRedirect = $canonicalLandlordHost !== null
    ? $canonicalScheme.'://'.$canonicalLandlordHost.'/marketing/providers-integrations/workflow-automations/google-calendar/callback'
    : rtrim((string) env('APP_URL', 'http://localhost'), '/').'/marketing/providers-integrations/workflow-automations/google-calendar/callback';
$defaultAsanaWorkflowRedirect = $canonicalLandlordHost !== null
    ? $canonicalScheme.'://'.$canonicalLandlordHost.'/marketing/providers-integrations/workflow-automations/asana/callback'
    : rtrim((string) env('APP_URL', 'http://localhost'), '/').'/marketing/providers-integrations/workflow-automations/asana/callback';
$defaultQuickBooksRedirect = $canonicalLandlordHost !== null
    ? $canonicalScheme.'://'.$canonicalLandlordHost.'/integrations/quickbooks/callback'
    : rtrim((string) env('APP_URL', 'http://localhost'), '/').'/integrations/quickbooks/callback';
$defaultBouncieRedirect = $canonicalLandlordHost !== null
    ? $canonicalScheme.'://'.$canonicalLandlordHost.'/integrations/bouncie/callback'
    : rtrim((string) env('APP_URL', 'http://localhost'), '/').'/integrations/bouncie/callback';
$defaultInstagramRedirect = $canonicalLandlordHost !== null
    ? $canonicalScheme.'://'.$canonicalLandlordHost.'/integrations/instagram/callback'
    : rtrim((string) env('APP_URL', 'http://localhost'), '/').'/integrations/instagram/callback';
$workflowCommerceRedirect = static fn (string $provider): string => ($canonicalLandlordHost !== null
    ? $canonicalScheme.'://'.$canonicalLandlordHost
    : rtrim((string) env('APP_URL', 'http://localhost'), '/')).'/workflows/connections/'.$provider.'/callback';

return [

    'google_maps' => [
        'geocoding_api_key' => env('GOOGLE_MAPS_GEOCODING_API_KEY'),
        'places_api_key' => env('GOOGLE_MAPS_PLACES_API_KEY', env('GOOGLE_PLACES_API_KEY')),
        'fleet_api_key' => env('GOOGLE_MAPS_FLEET_API_KEY'),
        // Testing key must never render real fleet locations.
        'fleet_demo_api_key' => env('GOOGLE_MAPS_FLEET_DEMO_API_KEY'),
    ],

    'fleet_tracking' => [
        // Global kill switch. Tenant module access and legal/policy evidence are
        // separate gates; all must pass before any point is accepted or shown.
        'enabled' => env('FLEET_TRACKING_ENABLED', false),
        'bouncie_webhook_key' => env('BOUNCIE_WEBHOOK_KEY'),
        'bouncie_client_id' => env('BOUNCIE_CLIENT_ID'),
        'bouncie_client_secret' => env('BOUNCIE_CLIENT_SECRET'),
        'bouncie_redirect_uri' => env('BOUNCIE_REDIRECT_URI', $defaultBouncieRedirect),
        'bouncie_authorization_url' => env('BOUNCIE_AUTHORIZATION_URL', 'https://auth.bouncie.com/dialog/authorize'),
        'bouncie_token_url' => env('BOUNCIE_TOKEN_URL', 'https://auth.bouncie.com/oauth/token'),
        'bouncie_api_base' => env('BOUNCIE_API_BASE', 'https://api.bouncie.dev/v1'),
        'oauth_state_cache_store' => env('BOUNCIE_OAUTH_STATE_CACHE_STORE', env('CACHE_STORE', 'file')),
    ],

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'token' => env('AWS_SESSION_TOKEN'),
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
        'account_id' => env('AWS_ACCOUNT_ID'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', $defaultGoogleRedirect),
        'enabled' => env('GOOGLE_LOGIN_ENABLED', false),
        'auto_provision' => env('GOOGLE_LOGIN_AUTO_PROVISION', true),
        'allowed_domains' => array_values(array_filter(array_map(
            static fn (string $domain): string => strtolower(trim($domain)),
            explode(',', (string) env('GOOGLE_LOGIN_ALLOWED_DOMAINS', ''))
        ))),
    ],

    'google_calendar' => [
        'api_key' => env('GOOGLE_CALENDAR_API_KEY'),
        'asana_skylight_calendar_id' => env('ASANA_SKYLIGHT_CALENDAR_ID', 'e4790b1a07ff610489e40c5fb28d50f4f8b74dc2d4b24db2a9b13bef0df39541@group.calendar.google.com'),
        'oauth_client_id' => env('GOOGLE_CALENDAR_CLIENT_ID', env('GOOGLE_CLIENT_ID')),
        'oauth_client_secret' => env('GOOGLE_CALENDAR_CLIENT_SECRET', env('GOOGLE_CLIENT_SECRET')),
        'oauth_refresh_token' => env('GOOGLE_CALENDAR_REFRESH_TOKEN'),
        'oauth_access_token' => env('GOOGLE_CALENDAR_ACCESS_TOKEN'),
        'redirect_uri' => env('GOOGLE_CALENDAR_REDIRECT_URI', $defaultGoogleCalendarRedirect),
        'oauth_state_cache_store' => env('GOOGLE_CALENDAR_OAUTH_STATE_CACHE_STORE', env('CACHE_STORE', 'file')),
        'oauth_scopes' => env('GOOGLE_CALENDAR_OAUTH_SCOPES', 'https://www.googleapis.com/auth/calendar.events,https://www.googleapis.com/auth/calendar.calendarlist.readonly'),
    ],

    'asana' => [
        'personal_access_token' => env('ASANA_PERSONAL_ACCESS_TOKEN'),
        'api_base' => env('ASANA_API_BASE', 'https://app.asana.com/api/1.0'),
        'oauth_client_id' => env('ASANA_OAUTH_CLIENT_ID'),
        'oauth_client_secret' => env('ASANA_OAUTH_CLIENT_SECRET'),
        'oauth_refresh_token' => env('ASANA_OAUTH_REFRESH_TOKEN'),
        'oauth_access_token' => env('ASANA_OAUTH_ACCESS_TOKEN'),
        'redirect_uri' => env('ASANA_OAUTH_REDIRECT_URI', $defaultAsanaWorkflowRedirect),
        'oauth_state_cache_store' => env('ASANA_OAUTH_STATE_CACHE_STORE', env('CACHE_STORE', 'file')),
        'oauth_scopes' => env('ASANA_OAUTH_SCOPES', 'projects:read,tasks:read,workspaces:read'),
    ],

    'google_gbp' => [
        'client_id' => env('GOOGLE_GBP_CLIENT_ID'),
        'client_secret' => env('GOOGLE_GBP_CLIENT_SECRET'),
        'redirect_uri' => env('GOOGLE_GBP_REDIRECT_URI', $defaultGoogleGbpRedirect),
        'enabled' => env('GOOGLE_GBP_ENABLED', false),
        'scopes' => env('GOOGLE_GBP_SCOPES', 'https://www.googleapis.com/auth/business.manage'),
        'oauth_state_cache_store' => env('GOOGLE_GBP_OAUTH_STATE_CACHE_STORE', env('CACHE_STORE', 'file')),
    ],

    'square' => [
        'access_token' => env('SQUARE_ACCESS_TOKEN'),
        'base_url' => env('SQUARE_BASE_URL', 'https://connect.squareup.com'),
        'api_base' => env('SQUARE_BASE_URL', 'https://connect.squareup.com'),
        'environment' => env('SQUARE_ENVIRONMENT', 'production'),
        'location_id' => env('SQUARE_LOCATION_ID'),
        'oauth_client_id' => env('SQUARE_OAUTH_CLIENT_ID'),
        'oauth_client_secret' => env('SQUARE_OAUTH_CLIENT_SECRET'),
        'redirect_uri' => env('SQUARE_OAUTH_REDIRECT_URI', $workflowCommerceRedirect('square')),
        'authorization_url' => env('SQUARE_OAUTH_AUTHORIZATION_URL', 'https://connect.squareup.com/oauth2/authorize'),
        'token_url' => env('SQUARE_OAUTH_TOKEN_URL', 'https://connect.squareup.com/oauth2/token'),
        'oauth_scopes' => env('SQUARE_OAUTH_SCOPES', 'MERCHANT_PROFILE_READ ORDERS_READ ITEMS_READ'),
    ],

    'squarespace' => [
        'oauth_client_id' => env('SQUARESPACE_OAUTH_CLIENT_ID'),
        'oauth_client_secret' => env('SQUARESPACE_OAUTH_CLIENT_SECRET'),
        'redirect_uri' => env('SQUARESPACE_OAUTH_REDIRECT_URI', $workflowCommerceRedirect('squarespace')),
        'authorization_url' => env('SQUARESPACE_OAUTH_AUTHORIZATION_URL', 'https://login.squarespace.com/api/1/login/oauth/provider/authorize'),
        'token_url' => env('SQUARESPACE_OAUTH_TOKEN_URL', 'https://login.squarespace.com/api/1/login/oauth/provider/tokens'),
        'api_base' => env('SQUARESPACE_API_BASE', 'https://api.squarespace.com'),
        'oauth_scopes' => env('SQUARESPACE_OAUTH_SCOPES', 'website.orders.read website.webhook_subscriptions.read_write'),
    ],

    'wix' => [
        'app_id' => env('WIX_APP_ID'),
        'client_secret' => env('WIX_APP_SECRET'),
        'install_url' => env('WIX_INSTALL_URL'),
        'redirect_uri' => env('WIX_OAUTH_REDIRECT_URI', $workflowCommerceRedirect('wix')),
        'token_url' => env('WIX_OAUTH_TOKEN_URL', 'https://www.wixapis.com/oauth2/token'),
        'api_base' => env('WIX_API_BASE', 'https://www.wixapis.com'),
    ],

    'quickbooks' => [
        'client_id' => env('QUICKBOOKS_CLIENT_ID'),
        'client_secret' => env('QUICKBOOKS_CLIENT_SECRET'),
        'redirect_uri' => env('QUICKBOOKS_REDIRECT_URI', $defaultQuickBooksRedirect),
        'environment' => env('QUICKBOOKS_ENVIRONMENT', 'production'),
        'api_base' => env('QUICKBOOKS_API_BASE', env('QUICKBOOKS_ENVIRONMENT', 'production') === 'sandbox'
            ? 'https://sandbox-quickbooks.api.intuit.com'
            : 'https://quickbooks.api.intuit.com'),
        'scopes' => env('QUICKBOOKS_SCOPES', 'com.intuit.quickbooks.accounting'),
        'minor_version' => (int) env('QUICKBOOKS_MINOR_VERSION', 75),
        'oauth_state_cache_store' => env('QUICKBOOKS_OAUTH_STATE_CACHE_STORE', env('CACHE_STORE', 'file')),
        // BSF mappings were verified against Modern Forestry's connected QBO company.
        // Production activation is delivered via GitHub; explicit env values remain kill switches.
        'fundraiser_writes_enabled' => (bool) env('MODERN_FORESTRY_FUNDRAISER_QBO_WRITES_ENABLED', env('APP_ENV') === 'production'),
        'fundraiser_send_enabled' => (bool) env('MODERN_FORESTRY_FUNDRAISER_QBO_SEND_ENABLED', env('APP_ENV') === 'production'),
        'fundraiser_customer_id' => env('MODERN_FORESTRY_FUNDRAISER_QBO_CUSTOMER_ID', env('APP_ENV') === 'production' ? '100000001' : null),
        'fundraiser_item_id' => env('MODERN_FORESTRY_FUNDRAISER_QBO_ITEM_ID', env('APP_ENV') === 'production' ? '58' : null),
        'fundraiser_shipping_item_id' => env('MODERN_FORESTRY_FUNDRAISER_QBO_SHIPPING_ITEM_ID', env('APP_ENV') === 'production' ? '59' : null),
        'fundraiser_send_to' => env('MODERN_FORESTRY_FUNDRAISER_QBO_SEND_TO', 'info@bedsheetfundraising.com'),
        'fundraiser_review_recipients' => ['modernforestryshipping@gmail.com', 'johncollinsemail@gmail.com'],
        'fundraiser_connected_by' => env('MODERN_FORESTRY_FUNDRAISER_QBO_CONNECTED_BY', 'johncollinsemail@gmail.com'),
        'fundraiser_company_name' => env('MODERN_FORESTRY_FUNDRAISER_QBO_COMPANY_NAME', 'Modern Forestry'),
        'fundraiser_company_email' => env('MODERN_FORESTRY_FUNDRAISER_QBO_COMPANY_EMAIL', 'info@theforestrystudio.com'),
    ],

    // Instagram API with Instagram Login. Credentials are application-wide while
    // every authorized professional account is stored as a tenant connection.
    'instagram' => [
        'enabled' => env('INSTAGRAM_MESSAGING_ENABLED', false),
        'client_id' => env('INSTAGRAM_APP_ID'),
        'client_secret' => env('INSTAGRAM_APP_SECRET'),
        'redirect_uri' => env('INSTAGRAM_REDIRECT_URI', $defaultInstagramRedirect),
        'authorization_url' => env('INSTAGRAM_AUTHORIZATION_URL', 'https://www.instagram.com/oauth/authorize'),
        'token_url' => env('INSTAGRAM_TOKEN_URL', 'https://api.instagram.com/oauth/access_token'),
        'api_base' => rtrim((string) env('INSTAGRAM_API_BASE', 'https://graph.instagram.com'), '/'),
        'api_version' => trim((string) env('INSTAGRAM_API_VERSION', 'v24.0'), '/'),
        'scopes' => env('INSTAGRAM_SCOPES', 'instagram_business_basic,instagram_business_manage_messages'),
        'oauth_state_cache_store' => env('INSTAGRAM_OAUTH_STATE_CACHE_STORE', env('CACHE_STORE', 'file')),
        'webhook_verify_token' => env('INSTAGRAM_WEBHOOK_VERIFY_TOKEN'),
        'reply_window_hours' => max(1, (int) env('INSTAGRAM_REPLY_WINDOW_HOURS', 24)),
    ],

    'twilio' => [
        'account_sid' => env('TWILIO_ACCOUNT_SID'),
        'auth_token' => env('TWILIO_AUTH_TOKEN'),
        'messaging_service_sid' => env('TWILIO_MESSAGING_SERVICE_SID'),
        'from_number' => env('TWILIO_FROM_NUMBER'),
        'status_callback_url' => env('TWILIO_STATUS_CALLBACK_URL'),
    ],

    'sendgrid' => [
        'api_key' => env('SENDGRID_API_KEY'),
        'subuser_ips' => env('SENDGRID_SUBUSER_IPS'),
        'subuser_region' => env('SENDGRID_SUBUSER_REGION', 'global'),
    ],

    'modern_forestry_apns' => [
        'enabled' => env('MODERN_FORESTRY_APNS_ENABLED', false),
        'team_id' => env('MODERN_FORESTRY_APNS_TEAM_ID'),
        'key_id' => env('MODERN_FORESTRY_APNS_KEY_ID'),
        'bundle_id' => env('MODERN_FORESTRY_IOS_BUNDLE_ID', 'com.theforestrystudio.modernforestry'),
        'environment' => env('MODERN_FORESTRY_APNS_ENVIRONMENT', 'production'),
        'auth_key' => env('MODERN_FORESTRY_APNS_AUTH_KEY'),
        'auth_key_base64' => env('MODERN_FORESTRY_APNS_AUTH_KEY_BASE64'),
        'auth_key_path' => env('MODERN_FORESTRY_APNS_AUTH_KEY_PATH'),
        'timeout' => (int) env('MODERN_FORESTRY_APNS_TIMEOUT', 10),
    ],

    'everbranch_apns' => [
        'enabled' => env('EVERBRANCH_APNS_ENABLED', false),
        'team_id' => env('EVERBRANCH_APNS_TEAM_ID'),
        'key_id' => env('EVERBRANCH_APNS_KEY_ID'),
        'bundle_id' => env('EVERBRANCH_IOS_BUNDLE_ID', 'com.everbranch.app'),
        'environment' => env('EVERBRANCH_APNS_ENVIRONMENT', 'production'),
        'auth_key' => env('EVERBRANCH_APNS_AUTH_KEY'),
        'auth_key_base64' => env('EVERBRANCH_APNS_AUTH_KEY_BASE64'),
        'auth_key_path' => env('EVERBRANCH_APNS_AUTH_KEY_PATH'),
        'timeout' => (int) env('EVERBRANCH_APNS_TIMEOUT', 10),
    ],

    'everbranch_fcm' => [
        'enabled' => env('EVERBRANCH_FCM_ENABLED', false),
        'project_id' => env('EVERBRANCH_FCM_PROJECT_ID'),
        'client_email' => env('EVERBRANCH_FCM_CLIENT_EMAIL'),
        'private_key' => env('EVERBRANCH_FCM_PRIVATE_KEY'),
        'private_key_base64' => env('EVERBRANCH_FCM_PRIVATE_KEY_BASE64'),
        'private_key_path' => env('EVERBRANCH_FCM_PRIVATE_KEY_PATH'),
        'token_uri' => env('EVERBRANCH_FCM_TOKEN_URI', 'https://oauth2.googleapis.com/token'),
        'timeout' => (int) env('EVERBRANCH_FCM_TIMEOUT', 10),
    ],

    'modern_forestry' => [
        'support_alert_phone' => env('MODERN_FORESTRY_SUPPORT_ALERT_PHONE'),
    ],

    'stripe' => [
        'account_id' => env('STRIPE_ACCOUNT_ID'),
        'secret' => env('STRIPE_SECRET'),
        'publishable_key' => env('STRIPE_KEY'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'api_base' => env('STRIPE_API_BASE', 'https://api.stripe.com'),
        'timeout' => (int) env('STRIPE_API_TIMEOUT', 20),
    ],

    'braintree' => [
        'merchant_id' => env('BRAINTREE_MERCHANT_ID'),
        'public_key' => env('BRAINTREE_PUBLIC_KEY'),
        'private_key' => env('BRAINTREE_PRIVATE_KEY'),
        'environment' => env('BRAINTREE_ENVIRONMENT', 'sandbox'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Shopify Configuration
    |--------------------------------------------------------------------------
    |
    | Used by Production-OS ingestion layer.
    | Store keys must match artisan command arguments:
    |
    | php artisan shopify:import-orders retail
    | php artisan shopify:import-orders wholesale
    |
    */

    'shopify' => [

        'api_version' => env('SHOPIFY_API_VERSION', '2026-01'),
        // Dedicated Everbranch Automations app. These do not replace the
        // Modern Forestry retail/wholesale app registrations below.
        'automation_oauth_client_id' => env('SHOPIFY_AUTOMATIONS_CLIENT_ID'),
        'automation_oauth_client_secret' => env('SHOPIFY_AUTOMATIONS_CLIENT_SECRET'),
        'automation_redirect_uri' => env('SHOPIFY_AUTOMATIONS_REDIRECT_URI', $workflowCommerceRedirect('shopify')),
        'automation_oauth_scopes' => env('SHOPIFY_AUTOMATIONS_SCOPES', 'read_orders,read_fulfillments'),
        'allow_env_token_fallback' => (bool) env('SHOPIFY_ALLOW_ENV_TOKEN_FALLBACK', false),
        // Reporting window timezone used by embedded admin surfaces (Dashboard Lite, etc).
        // Defaults to the primary business timezone so "Today" matches merchant expectations.
        'reporting_timezone' => env('SHOPIFY_REPORTING_TIMEZONE', 'America/New_York'),

        'scopes' => env(
            'SHOPIFY_SCOPES',
            'read_products,write_products,read_orders,read_all_orders,read_reports,read_analytics,read_customers,write_customers,read_customer_merge,write_customer_merge,read_discounts,write_discounts,read_pixels,write_pixels,read_customer_events,read_validations,write_validations,read_own_subscription_contracts,write_own_subscription_contracts,read_customer_payment_methods,unauthenticated_read_checkouts,unauthenticated_read_collection_listings,unauthenticated_read_product_listings,unauthenticated_read_selling_plans,unauthenticated_write_checkouts'
        ),
        // Stores used by default when commands run without an explicit store argument.
        'active_store_keys' => env('SHOPIFY_ACTIVE_STORE_KEYS', 'retail'),
        // Launch-critical store keys. Optional stores remain visible but do not fail launch gates.
        'required_store_keys' => env('SHOPIFY_REQUIRED_STORE_KEYS', 'retail'),

        'stores' => [

            'retail' => [
                'pos_inventory' => true,
                'excluded_scopes' => [
                    'read_discounts_allocator_functions',
                    'write_discounts_allocator_functions',
                    'unauthenticated_read_collection_listings',
                ],
                'shop' => env('SHOPIFY_RETAIL_SHOP'),
                'access_token' => env('SHOPIFY_RETAIL_ACCESS_TOKEN'),
                'storefront_access_token' => env('SHOPIFY_RETAIL_STOREFRONT_ACCESS_TOKEN'),
                'client_id' => env('SHOPIFY_RETAIL_CLIENT_ID'),
                'client_secret' => env('SHOPIFY_RETAIL_CLIENT_SECRET'),
                'timezone' => env('SHOPIFY_RETAIL_TIMEZONE', env('SHOPIFY_REPORTING_TIMEZONE', 'America/New_York')),
            ],

            'wholesale' => [
                'shop' => env('SHOPIFY_WHOLESALE_SHOP'),
                'access_token' => env('SHOPIFY_WHOLESALE_ACCESS_TOKEN'),
                'client_id' => env('SHOPIFY_WHOLESALE_CLIENT_ID'),
                'client_secret' => env('SHOPIFY_WHOLESALE_CLIENT_SECRET'),
                'embedded_client_id' => env('SHOPIFY_WHOLESALE_EMBEDDED_CLIENT_ID'),
                'embedded_client_secret' => env('SHOPIFY_WHOLESALE_EMBEDDED_CLIENT_SECRET'),
                'embedded_app_handle' => env('SHOPIFY_WHOLESALE_EMBEDDED_APP_HANDLE', 'mf-wholesale-backstage'),
                'timezone' => env('SHOPIFY_WHOLESALE_TIMEZONE', env('SHOPIFY_REPORTING_TIMEZONE', 'America/New_York')),
            ],

        ],

        'customer_account' => [
            'client_id' => env('SHOPIFY_CUSTOMER_ACCOUNT_CLIENT_ID'),
            'client_secret' => env('SHOPIFY_CUSTOMER_ACCOUNT_CLIENT_SECRET'),
            'authorization_endpoint' => env('SHOPIFY_CUSTOMER_ACCOUNT_AUTHORIZATION_ENDPOINT'),
            'token_endpoint' => env('SHOPIFY_CUSTOMER_ACCOUNT_TOKEN_ENDPOINT'),
            'graphql_endpoint' => env('SHOPIFY_CUSTOMER_ACCOUNT_GRAPHQL_ENDPOINT'),
            'redirect_uri' => env('SHOPIFY_CUSTOMER_ACCOUNT_REDIRECT_URI', 'https://app.theeverbranch.com/api/mobile/v1/modern-forestry/auth/callback'),
            'callback_scheme' => env('SHOPIFY_CUSTOMER_ACCOUNT_CALLBACK_SCHEME', 'shop.20812479.modernforestry'),
            'scopes' => env('SHOPIFY_CUSTOMER_ACCOUNT_SCOPES', 'openid email customer-account-api:full'),
        ],

    ],

    'google_places' => [
        'api_key' => env('GOOGLE_PLACES_API_KEY'),
        'base_url' => env('GOOGLE_PLACES_BASE_URL', 'https://places.googleapis.com/v1'),
        // Configurable estimate shown before a run; reconcile this with the
        // tenant's current Maps Platform agreement rather than hard-coding price claims.
        'estimated_cost_per_request' => (float) env('GOOGLE_PLACES_ESTIMATED_COST_PER_REQUEST', 0),
        'default_sample_size' => (int) env('GOOGLE_PLACES_DEFAULT_SAMPLE_SIZE', 5),
        'large_search_threshold' => (int) env('GOOGLE_PLACES_LARGE_SEARCH_THRESHOLD', 40),
    ],

    'google_booking' => [
        'url' => env('GOOGLE_BOOKING_URL') ?: 'https://calendar.google.com/calendar/u/0/appointments/schedules/AcZssZ3Oj4ptqrCIm0a2aVd1ud7GtVJszMBUYKIqCYME5NP7YnoUr16UtKpslsPJNs2b117OnQqce7X0',
    ],

    'pexels' => [
        'key' => env('PEXELS_API_KEY'),
    ],

    'unsplash' => [
        'access_key' => env('UNSPLASH_ACCESS_KEY'),
    ],

    'pixabay' => [
        'key' => env('PIXABAY_API_KEY'),
    ],

    'stock_photos' => [
        'provider_order' => env('STOCK_PHOTO_PROVIDER_ORDER', 'pexels,unsplash,pixabay'),
    ],

    'openai' => [
        'api_key' => env('OPENAI_API_KEY', env('EVERBRANCH_BUD_AI_API_KEY')),
        'field_voice_model' => env('EVERBRANCH_FIELD_VOICE_MODEL', 'gpt-transcribe'),
        'field_voice_provider_cost_micros_per_minute' => (int) env('EVERBRANCH_FIELD_VOICE_PROVIDER_COST_MICROS_PER_MINUTE', 4500),
        'field_voice_buyer_rate_micros_per_minute' => (int) env('EVERBRANCH_FIELD_VOICE_BUYER_RATE_MICROS_PER_MINUTE', 4500),
    ],

    'modern_forestry_app_review' => [
        'email' => env('MF_APP_REVIEW_DEMO_EMAIL', 'app-review@theforestrystudio.com'),
        'password_hash' => env('MF_APP_REVIEW_DEMO_PASSWORD_HASH', '$2y$12$yB2JKPtEPuPeWIWnNLKhAe6ZZw.n133j8v6uGqo9tbnKI.M/inFjS'),
        'password' => env('MF_APP_REVIEW_DEMO_PASSWORD'),
    ],

];
