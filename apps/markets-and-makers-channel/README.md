# Markets & Makers Shopify channel

Evergrove owns the Markets & Makers Shopify app. Its channel configuration covers physical goods sold in the United States in USD. Merchants keep their own checkout.

## Modern Forestry pilot — paused December 7, 2026

John stopped the live test before installation. No test order was created, no published Modern Forestry product was edited, and synchronization to the public Markets & Makers site remains unverified. Resume only if John reopens the pilot.

| Component | State at the pause |
| --- | --- |
| Shopify app | Shopify confirmed **Markets & Makers** in **Evergrove**, organization `238629026`, app `457023356929`. The active configuration is `private-pilot-20261207`. It contains the sales channel and the order-attribution definition `markets-and-makers`. [Active Shopify version](https://dev.shopify.com/dashboard/238629026/apps/457023356929/versions/1283875864577) |
| Merchant installation | Shopify identified the retail store as `modernforestry.myshopify.com`, serving `theforestrystudio.com`. The app was absent from all 32 installations returned by the store. Modern Forestry was also absent from the Evergrove organization’s store list. |
| Test product | Created and read back **Markets & Makers private channel test**, SKU `MM-PRIVATE-PILOT`, variant `50603362615555`. Shopify returned **DRAFT**, **USD 0.00**, and no online-store URL. The draft remains available for reuse. [Product in Modern Forestry admin](https://admin.shopify.com/store/modernforestry/products/9871484846339) |
| Everbranch | The dedicated app secret, approved maker ID `1`, retail domain, variant ID and SKU were saved in the Forge runtime environment. The pilot order switch was never enabled. The production release checked at the pause lacked the channel adapter. |
| Code and tests | The [order pilot (#744)](https://github.com/johncollinsgit/TimberLine/pull/744) and [channel adapter (#749)](https://github.com/johncollinsgit/TimberLine/pull/749) were open and unmerged. Five adapter and pilot tests passed with 182 assertions using simulated Shopify responses. The independent [selected product sync (#746)](https://github.com/johncollinsgit/TimberLine/pull/746) passed 50 local tests with 529 assertions. |

### Where to resume

1. **Choose distribution first.** Shopify makes this choice permanent for an app. Public distribution fits independent makers and requires review. A separate store-specific pilot app would preserve the current app’s multi-store option. John had not chosen a route. If a separate pilot app is used, bind its own client ID and credentials before installation. [Shopify distribution methods](https://shopify.dev/docs/apps/launch/distribution/select-distribution-method)
2. **Check fulfillment safeguards and the deployed version.** The `codex/evergrove-market-channel` worktree has an uncommitted inventory safeguard in `app/Services/Shopify/ShopifyOrderIngestor.php` and an unfinished test in `tests/Feature/Marketplace/ShopifyChannelPilotTest.php`. Its mock of the final `StockLedger` class fails. Resolve that test and verify the merchant’s automations will leave a tagged test order unfulfilled before enabling the order switch. The store reported Manual, Printful, and Canal fulfillment services. Verify the adapter is deployed before opening it from Shopify.
3. **Verify the order in Shopify.** After merchant installation and connection, reuse the draft above. Follow the [one-order procedure](../../docs/operations/marketplace-shopify-channel-pilot.md#one-test-order). Record the Shopify order number, USD 0.00 total, test flag, unfulfilled status and `Order.attribution.handle = markets-and-makers`. If a request has an uncertain result, reconcile its original identifier before any retry.
4. **Verify the public product separately.** The draft cannot demonstrate a public storefront update. Choose an approved, published Modern Forestry variant, record its original title and both storefront URLs, then make one reversible title edit. Verify it appears on [Modern Forestry’s Markets & Makers profile](https://marketsandmakers.com/makers/modern-forestry-nmeiji), restore the title and verify the restoration. No public test product was selected or changed before the pause. [Catalog sync procedure](https://github.com/johncollinsgit/TimberLine/blob/97b8acb252e762a8a3f4a37d303894c8acd0162f/docs/operations/marketplace-selected-catalog.md)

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
