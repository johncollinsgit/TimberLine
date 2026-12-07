# Selected maker store products

A marketplace maker owner opens **Manage connected store products** to browse the linked Everbranch tenant’s installed USD retail Shopify catalog. Sharing one published variant authorizes its display on the maker page and the marketplace shop. Each selected variant keeps its source shop, product, inventory item and variant identities. The owner can revoke a selection immediately, including during a provider outage.

Markets & Makers displays the source photo, label, price and online availability. A click rechecks the exact source variant and links to its canonical product option. The maker’s checkout owns the payment, receipt, stock and fulfillment. The marketplace records no paid sale, fee, customer or reward for this referral. Marketplace checkout listings and the private attributed-order pilot have independent agreements and readiness checks.

## Source synchronization

The app uses Shopify Admin GraphQL 2026-10 and the retail installation’s product and inventory permissions. It reads the current online store URL, status, variant-specific photo or fallback product photo, USD price and sellable online units. Untracked inventory has no quantity. A tracked variant may remain available for preorder when the source allows continued selling. The storefront omits unpublished or deleted variants, stale reads older than one hour and revoked or reassigned tenant/store associations.

After sharing a variant, its owner can choose **Enable or verify updates**. This checks the installed retail store and registers missing product update/deletion and inventory level update/connect/disconnect subscriptions for the HTTPS landlord callback. Only resource IDs and update times are requested. A retry reads existing subscriptions before resuming. No wholesale subscription is created. Confirm a signed delivery for the intended shop before treating live synchronization as verified.

The receiver verifies the raw-body HMAC against the exact store installation’s app secret, de-duplicates the Shopify event and topic per store, and invalidates only selected rows with the relevant product or inventory item ID. A queue worker rereads the current provider data under a per-variant lock. Duplicate, delayed and out-of-order deliveries cannot restore an old payload or an opted-out row. The five-minute scheduler recovers invalidated rows and queues periodic verification after twenty minutes. The queue and scheduler should run normally. Delivery or reconciliation delays can temporarily hide items.

Validate changed source photos, prices, quantities, public-to-draft changes, deletion, duplicate delivery, provider failure and ownership changes with the selected-catalog test suite. Protected MySQL CI exercises recovery after missing lookup and deduplication indexes. A live acceptance needs a seller-approved public source selection and confirmed callback delivery. The Modern Forestry private draft SKU stays in its separate private pilot.

[Shopify variant data](https://shopify.dev/docs/api/admin-graphql/2026-10/objects/ProductVariant) · [Shopify webhook verification](https://shopify.dev/docs/apps/build/webhooks/verify-deliveries)

## Wix and Squarespace handoff

The maker workspace accepts a public address for either provider and records the sharing identity. A shared address gives the operator a place to follow up. It grants no private catalog or order permissions. No Wix or Squarespace installation has been verified for this feature.

- **Wix** needs a merchant-authorized app instance and installed Wix Stores. Resolve the site's V1 or V3 catalog version before reading its selected product and variant IDs. Verify the corresponding version’s product and stock events. A separately authorized and replay-tested Wix eCommerce order operation is needed for paid-order handoff. [Catalog versions](https://dev.wix.com/docs/api-reference/business-solutions/stores/catalog-versioning/introduction) · [Wix inventory](https://dev.wix.com/docs/api-reference/business-solutions/stores/catalog-v3/inventory-items-v3/introduction)
- **Squarespace** needs a merchant grant for that site’s Commerce products and inventory. Confirm visibility, variant IDs, price and current inventory through the provider. Use periodic catalog reconciliation with the documented order and uninstall event coverage. Verify Orders access and any external order import separately before offering handoff. [Squarespace Commerce APIs](https://developers.squarespace.com/commerce-apis/products)
