# Markets & Makers Shopify sales channel

Evergrove owns the dedicated Shopify app. Its public client ID and extension definitions live here. The app secret comes from the Everbranch runtime setting `EVERGROVE_MARKET_CHANNEL_CLIENT_SECRET`. Configure the same HTTPS app origin that Shopify uses for launch and callbacks.

## Connect a maker

1. An approved maker with one installed retail Shopify store opens **Connected store products**, selects **Connect Shopify**, then approves the connection in their own Shopify admin.
2. The embedded channel checks the signed launch and App Bridge identity token. It verifies the shop, installed app and granted scopes. It creates or reuses the maker’s US channel connection, matches that channel ID to its catalog publication, and obtains a Storefront token for that shop. Offline grants and refresh tokens are encrypted independently of the existing retail integration.
3. The maker selects variants and accepts the pending Shopify checkout fee terms in the maker workspace. Shopify must make each variant available to the channel for it to appear in a buyer’s cart.
4. Shopify hosts checkout and pays the merchant. The cart sets the `markets-and-makers` attribution source and carries a private checkout reference. Shopify sends order and refund callbacks to the order reconciliation endpoint. The merchant handles fulfillment and returns.

A renewed grant stays tied to the same permanent shop and maker. An uninstall clears the dedicated credentials. Shopify privacy deliveries appear in Everbranch’s existing privacy review queue for follow-up. The US maker account determines the channel even when the same app also has channels for other regions. An ambiguous US assignment or publication requires resolution by the merchant.

## Development store verification

Use `evergrove-markets-makers-channel-qa.myshopify.com` (Shop ID `101596627251`) for QA. The app ID is `457023356929`. The existing QA connection is named `markets-and-makers-qa` and uses publication `gid://shopify/Publication/324272455987`. Its external account is the dedicated QA fixture. A live maker must authenticate their own marketplace account.

The development preview granted `read_product_listings` and `read_publications`, established the US channel, generated an app-owned Storefront token and returned a preloaded checkout on the QA store with the expected variant, amount and currency. The free digital sample is variant `gid://shopify/ProductVariant/68204823413043`. The customer browser reached the development store’s password screen. Confirm the checkout in an authorized QA storefront session, then verify Shopify’s paid order, attribution and signed webhook delivery before treating a live merchant as tested end to end.

`shopify app config validate` checks the app configuration locally. `shopify app dev --store evergrove-markets-makers-channel-qa.myshopify.com` applies a preview to that development store. The QA configuration includes the four order and refund topics. Release the matching merchant-facing app version through the normal release process when the receiving endpoints are available. Public Shopify distribution and protected customer data approvals follow the app’s Shopify account settings.

The Modern Forestry pilot remains parked. Its retail grant and production catalog are separate from this installation and QA store.

[Shopify channel configuration](https://shopify.dev/docs/apps/build/sales-channels/channel-connections) · [Order attribution](https://shopify.dev/docs/apps/build/sales-channels/order-attribution) · [Managed app permissions](https://shopify.dev/docs/apps/build/authentication-authorization/manage-access-scopes)
