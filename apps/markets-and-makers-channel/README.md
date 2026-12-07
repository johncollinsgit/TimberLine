# Markets & Makers Shopify channel

Evergrove publishes this dedicated app for Markets & Makers. The private pilot connects one approved maker to the retail Shopify store already linked to that maker’s Everbranch tenant. The channel specification covers physical goods sold in the United States in USD. Merchants keep their own checkout.

## Bind the publisher

1. Open the registered **Markets & Makers** app in the **Evergrove** organization (238629026). The public client ID in `shopify.app.toml` belongs to this app. [Shopify Dev Dashboard](https://dev.shopify.com/dashboard/238629026/apps/457023356929)
2. From this directory, an authorized Evergrove publisher can run `shopify app config validate --json`. The configured origin is `https://app.theeverbranch.com/integrations/markets-and-makers/channel`. Shopify accepted both extensions in the private pilot version. [Shopify app version](https://dev.shopify.com/dashboard/238629026/apps/457023356929/versions/1283875864577)
3. Set `EVERGROVE_MARKET_CHANNEL_CLIENT_SECRET` in the backend secret store using this dedicated app’s credentials. Configure the approved maker and retail store in the [private pilot settings](../../docs/operations/marketplace-shopify-channel-pilot.md). Deploy the backend before asking the merchant to install.

## Install and verify

The authorized publisher deploys the channel configuration and static order attribution extension, and selects the applicable Shopify distribution method. Shopify reviews apps distributed through its App Store, including sales channels. Public referral sales must use the merchant’s Shopify checkout with selected items preloaded. The private test-order endpoint is scoped to a zero-priced draft SKU. [Shopify sales channel requirements](https://shopify.dev/docs/apps/launch/shopify-app-store/app-store-requirements) · [Channel configuration](https://shopify.dev/docs/apps/build/sales-channels/channel-config-extension)

The retail store administrator installs the app and approves `read_products` and `write_orders`. They open the embedded **Markets & Makers** app and choose **Connect retail store**. Shopify App Bridge supplies the signed session token. The backend binds the offline grant to the shop ID, Shopify app client ID, approved tenant and local retail store, and refreshes expiring credentials under a database lock. [Shopify access tokens](https://shopify.dev/docs/apps/build/authentication-authorization/access-tokens)

Within the maker workspace, a maker owner imports the selected draft variant before initiating the private handoff. The handoff rechecks Shopify’s attribution definition and verifies the resulting `Order.attribution.handle`. The approved static handle is `markets-and-makers`. The existing retail order ingestor separately confirms receipt by Everbranch Shipping. [Shopify order attribution](https://shopify.dev/docs/apps/build/sales-channels/order-attribution)

The embedded app verifies uninstall and privacy webhook signatures against its own secret. An uninstall clears the dedicated credentials. Shop redaction erases data stored by this private app, retaining the opaque duplicate-order prevention key. The private test collects no customer contact or payment data.

## Local checks

Run `php vendor/bin/pest tests/Feature/Marketplace/EvergroveChannelInstallationTest.php tests/Feature/Marketplace/ShopifyChannelPilotTest.php` from the repository root with the disposable test database. These tests use simulated Shopify grants and order responses. A real installation and real Shopify order ID require the publisher and merchant steps above.
