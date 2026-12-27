# Markets & Makers Shopify sales channel

### Maker signup and inventory preview

Choose **Connect Shopify** during signup and continue to Shopify Admin to select the store.
Signup and maker setup both open Shopify’s managed installation flow without collecting a shop domain. The signed channel handoff, named maker, data agreement and Shopify confirmation authorize the connection.
Shopify limits the picker to products published to this sales channel. If the list is empty, check Publishing in Shopify first.
A pending owner sees the current options directly when choosing products. Opening the picker does not replace any existing draft.
A first edit saves privately and later edits check the draft revision. An approved owner must still review and explicitly share the selection.
No billing, stock adjustments, order export or checkout activation occurs during signup.

A maker can finish their profile and resume the selected market application without Shopify. Verify the date after sign-in,
then save the application before leaving. Only the approved shop can submit it.
For regression checks use BringShopTest, BasketEventApplicationTest, EvergroveChannelInstallationTest and the
Shopify onboarding browser fixtures in MarketManagementTest. A local signed-return fixture cannot verify Shopify app distribution.

Keep these two registrations separate. Never paste client secrets in the repository or in command arguments.

| Registration | Dashboard | Shopify config | Runtime |
| --- | --- | --- | --- |
| Existing store organization and QA | [QA app](https://dev.shopify.com/dashboard/238629026/apps/457023356929) | `shopify.app.toml` | Default, with `EVERGROVE_MARKET_CHANNEL_CLIENT_SECRET` |
| Evergrove Partner organization | [Partner app](https://dev.shopify.com/dashboard/255342948/apps/461063225345) | `shopify.app.partner.toml` | `EVERGROVE_MARKET_CHANNEL_PARTNER_APP=true` and a dedicated `EVERGROVE_MARKET_CHANNEL_PARTNER_SECRET` |

Use the Partner configuration with `--config partner` in an isolated test environment first. Set its launch and webhook URLs to that environment before testing. One deployment serves one registration. Switching registration changes the session audience, signature key and shop connection identifiers. Existing QA tokens cannot be carried across. Keep production on the existing configuration until owner verification, channel extension deployment, webhook validation and distribution approval are complete. Leave paid checkout disabled during setup. Verify both configurations locally with `shopify app config validate --json` and `shopify app config validate --config partner --json`.

## Merchant data and consent

Before connecting, the active shop owner must separately accept the [merchant data agreement](https://marketsandmakers.com/policies/merchant-data). The same rule applies from Shopify and the maker workspace. The server checks the permanent domain, owner and document digest. Opening the form, starting setup and agreeing to commission terms never create data consent. The encrypted receipt contains the exact accepted version and is available in Shopify settings. For changed terms, the original owner can resume an existing connection there or use a fresh Shopify handoff. Disconnect remains available.

Follow [privacy operations](../../docs/operations/Markets-and-Makers-submission-checklist.md#privacy-operations) for the 30-day workflow. For material changes, add a new immutable agreement document, change the version and test renewal. Never generate acceptance on a merchant's behalf.

## Connect a maker

1. From maker signup, choose **Connect Shopify** or open Markets & Makers in Shopify admin and choose **Connect my maker profile**. Sign in or create a maker profile, choose the correct profile for the displayed shop and return to Shopify to confirm. Direct connections support pending or approved profiles. Existing Everbranch retail owners still need an approved profile for **Connected store products**.
2. The embedded channel checks the signed launch and App Bridge identity token. It verifies the shop, installed app and granted scopes. It creates or reuses the maker’s US channel connection and matches that channel ID to its catalog publication. Offline grants and refresh tokens are encrypted independently of the existing retail integration.
3. Standalone makers use Shopify Products → Publishing to select the Markets & Makers channel. Signed product notifications and a five-minute reconciliation read the exact channel publication, including price, photo, variants and withdrawals. Only an approved maker with an active channel appears publicly. Existing retail-integrated makers can still select individual variants in their workspace. Checkout requires separate fee terms. Shopify must make each variant available to the channel for it to appear in a buyer’s cart.
4. Shopify hosts checkout and pays the merchant. The cart sets the `markets-and-makers` attribution source and carries a private checkout reference. Shopify sends order and refund callbacks to the order reconciliation endpoint. The merchant handles fulfillment and returns.

A renewed grant stays tied to the same permanent shop and maker. An uninstall clears the dedicated credentials. Shopify privacy deliveries appear in Everbranch’s existing privacy review queue for follow-up. The US maker account determines the channel even when the same app also has channels for other regions. An ambiguous US assignment or publication requires resolution by the merchant.

## Private catalog during maker review

A direct installation started by a pending owner enters `preview`. The signed channel page exposes a link to the authenticated picker, with no profile details or credentials. Only the consenting owner can see the preview. The catalog reader tracks the options the store publishes to the channel. It skips product feedback writes and does not issue Storefront credentials. The picker shows the last successful check, suppresses rows older than one hour and leaves untracked quantities unknown. It never adds mirrored stock to a Shopify count.

Maker approval alone keeps the selection private. When the owner chooses to share, check the active ownership, current agreement, original shop, publication and reviewed options before changing the installation to `connected`. Only then obtain the channel Storefront token. Billing and checkout retain their own checks. A disconnect clears the affected draft and catalog snapshots. Loss of owner access or consent blocks preview and sync.

Before wider use, rehearse a real disposable channel install and disconnect. In a test store, change a tracked option from 2 to 1 to 0 and restock it. Verify the private quantity, absence from public results before explicit sharing and correct availability afterward. Repository fixtures exercise the provider boundary with simulated responses. They do not establish distribution approval or live access.

## Direct shop commissions

Direct channel checkout defaults to discovery only. Shopify App Pricing is enabled with the USD usage meter `markets_makers_commission_cent` priced at $0.01 per unit with no flat fee, tiers, free allowance or discount. Configure the actual Partner ID and token (`MARKETPLACE_SHOPIFY_PARTNER_ID` and `MARKETPLACE_SHOPIFY_PARTNER_TOKEN`). The separate `MARKETPLACE_SHOPIFY_PAID_ENABLED` flag defaults off. Confirm the maker has accepted the correct active pricing contract before opening paid sales. Development stores remain test-only. Commercial release requires Shopify distribution and metering approval.

For an attributed, verified paid receipt, the service calculates commission on net merchandise. New Shopify checkout snapshots set the additional per-item fee to zero. The usage worker posts only the delta for that receipt. Retries use the same permanent Shopify billing idempotency key. Partial and full refunds can generate negative usage. Tax-inclusive or ambiguous refunds stay in review. An App Events HTTP 202 is a submitted event. Verify the billing result in Shopify and reconcile partner payouts before recognizing cash. [Shopify App Pricing usage billing](https://shopify.dev/docs/apps/launch/billing/shopify-app-pricing/subscription-billing/setup-usage-charges)

The published Partner plan is `markets-makers` with no subscription fee. The invoice event is **Sales commission**. One unit represents one calculated commission cent. At the standard 10% rate, a $40 eligible sale produces 400 units ($4). At the verified Retail rate of 7.5%, the same sale produces 300 units ($3). A $10 merchandise refund reduces those figures by 100 and 75 units respectively. Confirm the active policy and agreement match the listing before enabling paid checkout. Development-store orders bypass the usage worker, so a successful test refund alone cannot prove metering.

## Shopify admin experience

The embedded account card uses the marketplace wordmark. The app icon is the transparent monochrome tent in `navigation-icon.svg`, rendered at 1200 × 1200 as a charcoal PNG for the Dev Dashboard. Shopify adapts it to the sidebar theme. Keep the app name **Markets & Makers**.

A signed admin visit shows setup, expiry, or the connected maker’s dashboard. The published count comes from [Shopify’s publication count](https://shopify.dev/docs/api/admin-graphql/2026-10/queries/publishedProductsCount) with an authenticated shop token. The visible count uses distinct products that have a current, shared variant. Unknown counts remain unavailable until a successful retry. Publishing and payment readiness are independent.

**Check the catalog with a development store.** Publish a uniquely named active product to Markets & Makers in Shopify and open the channel. The name comes directly from that store’s Shopify publication, even while the option sync is pending. Use **Refresh products** after the worker runs. New products stay private unless covered by a prior sharing choice. **Choose products** opens the connected store’s options. If the maker has a draft for another store, switch explicitly and review before replacing it.

Share one option and return to Shopify. Check the count and **View product** link against that exact option. Rename the product in Shopify, then withdraw it from the channel. Verify the new title, its subsequent removal and the absence of unrelated samples at each step. A failed read must clear previous product rows. Confirm that an unrelated shop linked to the same maker keeps its own products. No checkout or payment is needed for this check.

Verify that a Retail installation opens **Choose products** in the workspace catalog. Standalone installations open **Bring your shop**. Review the seller setup and the commission statement for the same maker. The bulk editor reads batches of up to 50 products from the current publication. On a direct Partner install, verify the `write_resource_feedbacks` grant, an out-of-stock warning in Shopify, and its removal after replenishment and synchronization.

On a disposable installation, verify that **Connection settings → Disconnect maker account** requires the maker owner to confirm. Verify the channel and feed disappear, the app remains installed, and an unrelated Retail connection stays active. Check reinstall and delayed webhook delivery separately. Shopify handles the uninstall confirmation.

## Partner review checks

1. Use an isolated Partner runtime and a disposable merchant with a dedicated, approved maker identity. Verify a first install, a signed embedded session, app reopening, removal and reinstallation. Keep the production QA registration and credentials separate.
2. Verify signed deliveries of `customers/data_request`, `customers/redact` and `shop/redact` on the review host. Expect 2xx for valid requests and 401 for invalid signatures. Check the privacy queue, duplicate delivery handling and fulfillment. When a customer ID is missing, the queue stores the email lookup encrypted in `customer_email_encrypted`. Never print decrypted lookups in logs or tickets.
3. Exercise publishing, bulk edits, checkout, attribution and a refund through the review installation. Confirm the reduced order webhook fields still identify the checkout. Review the protected customer data request against actual operating controls.
4. The published plan passed the development subscription and meter checks. Repeat the test when pricing changes. Confirm a real paid subscription only after production authorization.

### Reviewer checkout

Set `MARKETPLACE_SHOPIFY_REVIEW_SHOP_GID` to the permanent Shopify shop ID of the approved Partner development store on the isolated SQLite review deployment. The app also checks that the connected shop still has Shopify's development plan when it creates or reopens a cart. Leave paid channel billing disabled in that environment.

Connect as the review maker, accept the merchant agreement, share one published test variant and accept its commission terms. Open the item from **View my shop** and select **Continue to Shopify checkout**. Confirm the development store's test gateway before placing the order. Check the maker's sales statement, refund the test order in Shopify and verify stock and the fee balance. Test orders record a statement without sending billable usage. The Shopify-hosted plan selector can be tested separately with a no-charge development approval.

## Development store verification

Use `evergrove-markets-makers-channel-qa.myshopify.com` (Shop ID `101596627251`) for QA. The app ID is `457023356929`. The existing QA connection is named `markets-and-makers-qa` and uses publication `gid://shopify/Publication/324272455987`. Its external account is the dedicated QA fixture. A live maker must authenticate their own marketplace account.

The development preview granted `read_product_listings` and `read_publications`, established the US channel, generated an app-owned Storefront token and returned a preloaded checkout on the QA store with the expected variant, amount and currency. The free digital sample is variant `gid://shopify/ProductVariant/68204823413043`. The customer browser reached the development store’s password screen. Confirm the checkout in an authorized QA storefront session, then verify Shopify’s paid order, attribution and signed webhook delivery before treating a live merchant as tested end to end.

`shopify app config validate` checks the app configuration locally. `shopify app dev --store evergrove-markets-makers-channel-qa.myshopify.com` applies a preview to that development store. The QA configuration includes the four order and refund topics. Release the matching merchant-facing app version through the normal release process when the receiving endpoints are available. Public Shopify distribution and protected customer data approvals follow the app’s Shopify account settings.

Modern Forestry’s catalog is live for browsing through its existing Retail connection. Its channel checkout and paid billing remain off. Modern Forestry uses the standard 10% merchandise commission as of December 17, 2026. Its store connection is separate from seller fee eligibility and the QA installation.

[Shopify channel configuration](https://shopify.dev/docs/apps/build/sales-channels/channel-connections) · [Order attribution](https://shopify.dev/docs/apps/build/sales-channels/order-attribution) · [Managed app permissions](https://shopify.dev/docs/apps/build/authentication-authorization/manage-access-scopes)

## Maker workspace and browse-only sharing

The [workspace guide](../../docs/markets-and-makers/README.md#managing-products-customers-and-orders)
describes Orders, Pickups, Products, Customers, Booth fees and private order messages. The Retail picker can share explicitly
reviewed physical variants for browsing. The Products list groups public options
by maker, domain and source product. Shopify controls the options, prices and online inventory of connected items.
The authorized seller can see the count per shared variant and its last check.
Unknown counts stay unknown. Public cards expose availability only. Markets &
Makers manages inventory for local listings. The Maker desk and Vendor desk use
market reservations separately from Shopify stock and customer order payments.
The Customers list reads eligible Markets & Makers purchases for that maker only.
It does not import Shopify buyers or grant marketing permission.

A shared product is separate from an installed sales channel. Keep checkout closed
until the [submission and activation checks](../../docs/operations/Markets-and-Makers-submission-checklist.md)
pass. An existing Retail connection does not authorize channel orders or billing.

Marketplace orders stay visible in Markets & Makers. Group eligible local goods
for the same event after each maker’s terms are accepted. Keep Shopify fulfillment
in the connected store and retain the linked channel receipt in the marketplace.
Never send a second order to Shopify for a marketplace pickup.
