<?php

$bool = static fn (string $key, bool $default = false): bool => filter_var(
    env($key, $default),
    FILTER_VALIDATE_BOOL,
    FILTER_NULL_ON_FAILURE
) ?? $default;

$tenantIds = static function (string $key): array {
    return collect(explode(',', (string) env($key, '')))
        ->map(static fn (string $value): int => (int) trim($value))
        ->filter(static fn (int $id): bool => $id > 0)
        ->unique()
        ->values()
        ->all();
};

return [
    'shop_pay_wallet_enabled' => $bool('MANAGED_WEBSITE_SHOP_PAY_WALLET_ENABLED'),
    'shop_pay_wallet_tenant_ids' => $tenantIds('MANAGED_WEBSITE_SHOP_PAY_WALLET_TENANT_IDS'),
    'shop_pay_api_version' => '2026-10',
    'invoices_enabled' => $bool('MANAGED_WEBSITE_INVOICES_ENABLED'),
    'invoice_tenant_ids' => $tenantIds('MANAGED_WEBSITE_INVOICE_TENANT_IDS'),
    'invoice_bank_payments_enabled' => $bool('MANAGED_WEBSITE_INVOICE_BANK_PAYMENTS_ENABLED'),
    // Every gate defaults to false. Empty allowlists never mean "everyone".
    'commerce_enabled' => $bool('MANAGED_WEBSITE_COMMERCE_ENABLED'),
    // Restrict the existing checkout switch to one storefront without enabling invoices or Branch purchases.
    'commerce_pilot_tenant_id' => env('MANAGED_WEBSITE_COMMERCE_PILOT_TENANT_ID', 'all'),
    // A tenant-specific catalog/cart preview without live payment checkout.
    'commerce_preview_tenant_ids' => $tenantIds('MANAGED_WEBSITE_COMMERCE_PREVIEW_TENANT_IDS'),
    // Native retail operations, shipping, and connected-store imports each have
    // their own gate and allowlist. Enabling the Website editor or a legacy
    // Shopify connection can never implicitly enable one of these lanes.
    'commerce_operations_enabled' => $bool('MANAGED_WEBSITE_COMMERCE_OPERATIONS_ENABLED'),
    // One explicitly approved comped native retail website. Does not open checkout.
    'retail_publication_pilot_tenant_id' => trim((string) env('MANAGED_WEBSITE_RETAIL_PUBLICATION_PILOT_TENANT_ID', '')),
    'store_sales_enabled' => $bool('EVERBRANCH_STORE_SALES_ENABLED'),
    'store_rewards_enabled' => $bool('EVERBRANCH_STORE_REWARDS_ENABLED'),
    'commerce_operations_tenant_ids' => $tenantIds('MANAGED_WEBSITE_COMMERCE_OPERATIONS_TENANT_IDS'),
    'commerce_shipping_enabled' => $bool('MANAGED_WEBSITE_COMMERCE_SHIPPING_ENABLED'),
    'commerce_shipping_tenant_ids' => $tenantIds('MANAGED_WEBSITE_COMMERCE_SHIPPING_TENANT_IDS'),
    // Staff can prepare accounts and quotes while actual freight bookings are paused.
    'freight_booking_enabled' => $bool('MANAGED_WEBSITE_FREIGHT_BOOKING_ENABLED'),
    'freight_booking_tenant_ids' => $tenantIds('MANAGED_WEBSITE_FREIGHT_BOOKING_TENANT_IDS'),
    // Transactional native order updates never use a marketing/provider fallback.
    'order_notifications_enabled' => $bool('MANAGED_WEBSITE_ORDER_NOTIFICATIONS_ENABLED'),
    'order_notifications_connection' => trim((string) env('MANAGED_WEBSITE_ORDER_NOTIFICATIONS_CONNECTION', 'website_order_notifications')),
    // Keep native receipts off unrelated application queues and their backlog.
    'order_notifications_queue' => trim((string) env('MANAGED_WEBSITE_ORDER_NOTIFICATIONS_QUEUE', 'website-order-notifications')),
    'order_notifications_tenant_ids' => $tenantIds('MANAGED_WEBSITE_ORDER_NOTIFICATIONS_TENANT_IDS'),
    'order_notifications_sender_approved' => $bool('MANAGED_WEBSITE_ORDER_NOTIFICATIONS_SENDER_APPROVED'),
    'order_notifications_mailer' => trim((string) env('MANAGED_WEBSITE_ORDER_NOTIFICATIONS_MAILER', '')),
    'order_notifications_from_address' => trim((string) env('MANAGED_WEBSITE_ORDER_NOTIFICATIONS_FROM_ADDRESS', '')),
    'order_notifications_from_name' => trim((string) env('MANAGED_WEBSITE_ORDER_NOTIFICATIONS_FROM_NAME', 'Everbranch')),
    'inbox_reply_domain' => trim((string) env('MANAGED_WEBSITE_INBOX_REPLY_DOMAIN', '')),
    'inbox_reply_tenant_ids' => $tenantIds('MANAGED_WEBSITE_INBOX_REPLY_TENANT_IDS'),
    'inbox_reply_oauth_secret' => (string) env('MANAGED_WEBSITE_INBOX_REPLY_OAUTH_SECRET', ''),
    'pirate_ship_bridge_enabled' => $bool('MANAGED_WEBSITE_PIRATE_SHIP_BRIDGE_ENABLED'),
    'pirate_ship_bridge_tenant_ids' => $tenantIds('MANAGED_WEBSITE_PIRATE_SHIP_BRIDGE_TENANT_IDS'),
    'commerce_imports_enabled' => $bool('MANAGED_WEBSITE_COMMERCE_IMPORTS_ENABLED'),
    'commerce_imports_tenant_ids' => $tenantIds('MANAGED_WEBSITE_COMMERCE_IMPORTS_TENANT_IDS'),
    'easypost_api_base' => rtrim((string) env('MANAGED_WEBSITE_EASYPOST_API_BASE', 'https://api.easypost.com/v2'), '/'),
    'editor_enabled' => $bool('MANAGED_WEBSITE_EDITOR_ENABLED'),
    'publishing_enabled' => $bool('MANAGED_WEBSITE_PUBLISHING_ENABLED'),
    'public_render_enabled' => $bool('MANAGED_WEBSITE_PUBLIC_RENDER_ENABLED'),
    'editor_tenant_ids' => $tenantIds('MANAGED_WEBSITE_EDITOR_TENANT_IDS'),
    // Custom domains are a separate public-host gate. They are deliberately
    // opt-in per tenant and never turn a DNS record into a live site by itself.
    'custom_domains_enabled' => $bool('MANAGED_WEBSITE_CUSTOM_DOMAINS_ENABLED'),
    'custom_domain_activation_enabled' => $bool('MANAGED_WEBSITE_CUSTOM_DOMAIN_ACTIVATION_ENABLED'),
    'custom_domain_tenant_ids' => $tenantIds('MANAGED_WEBSITE_CUSTOM_DOMAIN_TENANT_IDS'),
    'custom_domain_target' => trim((string) env('MANAGED_WEBSITE_CUSTOM_DOMAIN_TARGET', '')),
    // A dedicated Worker-to-origin authentication key, never APP_KEY or a
    // Cloudflare API token. This does not enable a site or trust proxy headers.
    'relay' => [
        'enabled' => $bool('MANAGED_WEBSITE_RELAY_ENABLED'),
        'secret' => env('MANAGED_WEBSITE_RELAY_SECRET', ''),
    ],
    'cloudflare' => [
        'enabled' => $bool('MANAGED_WEBSITE_CLOUDFLARE_ENABLED'),
        'zone_id' => trim((string) env('MANAGED_WEBSITE_CLOUDFLARE_ZONE_ID', '')),
        'api_token' => env('MANAGED_WEBSITE_CLOUDFLARE_API_TOKEN'),
    ],
    // Commerce is a distinct, tenant-owned lane. Its webhooks and checkout
    // fail closed until the global gate, tenant entitlement, Connect readiness,
    // tax decision, and dedicated endpoint secret are all present.
    'stripe_webhook_secret' => env('MANAGED_WEBSITE_STRIPE_WEBHOOK_SECRET'),
    'stripe_connect_webhook_secret' => env('MANAGED_WEBSITE_STRIPE_CONNECT_WEBHOOK_SECRET'),
    'allowed_blocks' => ['announcement', 'header', 'hero', 'text', 'image', 'services', 'testimonial', 'faq', 'contact_form', 'cta', 'product_grid', 'footer', 'image_with_text', 'service_cards', 'trust_bar', 'gallery', 'faq_list'],
    'media_max_bytes' => max(1024 * 1024, (int) env('MANAGED_WEBSITE_MEDIA_MAX_BYTES', 10 * 1024 * 1024)),
    'screenshot_enabled' => $bool('MANAGED_WEBSITE_SCREENSHOT_ENABLED'),
    'screenshot_node_binary' => env('MANAGED_WEBSITE_SCREENSHOT_NODE_BINARY', 'node'),
    'screenshot_timeout_seconds' => max(15, (int) env('MANAGED_WEBSITE_SCREENSHOT_TIMEOUT_SECONDS', 60)),
    'cache_seconds' => max(60, (int) env('MANAGED_WEBSITE_PUBLIC_CACHE_SECONDS', 300)),
];
