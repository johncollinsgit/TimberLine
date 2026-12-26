# Selected maker store products

## Bring your shop

The [Squarespace connection](marketplace-squarespace.md) lets a maker import all eligible products or selected options into private drafts. This opt-in connection updates stock in both directions. Website and CSV copies have no live inventory connection.

Owners of pending or approved makers can open **Bring your shop** from the maker dashboard. An optional website on the maker application takes the applicant here after the community promise. The website address stays in the encrypted maker record. No website request runs until the owner asks for a preview.

Signed-in applicants can choose **Fill from my website** before applying. Public shop metadata supplies editable suggestions for the business name, town, story and product category. A suggested image remains private. An encrypted preview is tied to the signed-in account for 20 minutes. Submitting the matching website transfers available collection and product details into an unselected private preview. Larger product sets can be loaded from the website again after applying. A default category fills gaps only in website and CSV drafts.

* The website preview reads one public HTTPS page, with a pinned public IPv4 address, a six-second request deadline and a 1.5 MB response limit. It accepts structured USD products and Open Graph price metadata. It skips redirects and JavaScript. Use a direct product link or CSV if a storefront needs either. The page alone does not establish store ownership or authorize live synchronization.
* Product exports support common columns from Shopify, Wix, Squarespace, Square, WooCommerce and Etsy. A plain CSV with Title, Variant, Price, Collection, Image URL, Description and SKU also works. Use up to 800 options and a 4 MB file. Retail prices must be USD. Export formats vary. Review skipped rows and confirm prices, descriptions and image rights before proceeding.
* Each maker has one encrypted, resumable private preview. A new preview starts empty. Choose individual variants, tap a photo for its visible options, filter by collection or search, select or exclude all matches and undo the last change. A revision token prevents stale tabs from overwriting new choices. Changing sources requires explicit replacement.
* Website and CSV selections create editable marketplace drafts, one per chosen option, with no stock or delivery enabled. Repeat imports of the same source and identifier preserve the existing listing. Maker approval, product approval, pricing acceptance, delivery and inventory remain separate.
* A connected Everbranch website supplies the entire published catalog or a single active collection. A direct Shopify store supplies recent variants published to its channel. Confirming a selection replaces the corresponding connected display after maker approval. A changed source requires a new preview. Future additions stay private unless the owner explicitly opts in for that source. Exclusions survive synchronization. **Stop sharing** works locally without waiting for the provider. The older workspace collection action explicitly shares an entire collection, including future additions.

Run the isolated feature tests in BringShopTest, EverbranchShopCollectionTest and EvergroveChannelInstallationTest. Set MARKETPLACE_BRING_FIXTURES=1 during BringShopTest to generate synthetic pages for node scripts/qa/marketplace-bring-browser.mjs. The browser check intercepts all requests and runs the photo picker at three widths in Chromium and WebKit.

## Private shopper history

**Makers Iâ€™ve bought from** groups active paid marketplace orders and signed-in Shopify channel receipts. Tests, fully refunded items and unresolved marketplace payments are excluded. An external receipt request requires the customer to select the approved maker, enter their receipt reference, product and date, and explicitly agree to share the account email and receipt details for matching. The maker checks a paid purchase against their own records before confirming. The marketplace discards the reference and email binding after review. Customers can cancel or remove their own requests.

Maker-confirmed notes are private and are distinct from provider-verified receipts. They grant no badges, stamps, fulfillment access, advertising audiences, commissions or rewards. They never charge a card or create an order. PurchaseHistoryTest covers isolation, refunds, repeat requests, consent and deletion.

## Native Everbranch collection sharing

From the maker dashboard, open the Everbranch connection and authorize the workspace as a current owner or administrator. The connected catalog lets that manager preview one active collection and share it. An existing Everbranch manager can also start from the websiteâ€™s Collections screen. Replacing or removing a collection updates the maker shop on its next load. Pending applicants may prepare a selection before their maker page is approved.

The public maker shop reads the selected collection from the published native website on each request. It follows the sourceâ€™s product visibility, variant prices and stock, product photos, and current collection membership. The maker, tenant, site and collection must still match. Product links go to the source website. This discovery flow creates no marketplace checkout listing, stock allocation or fee. The registered Everbranch connected renderer can share its published catalog under its existing origin, version and access checks. Its product cards link to the original quote pages. Shopify-selected variants retain their own flow.


A marketplace maker owner opens **Manage connected store products** to browse the linked Everbranch tenantâ€™s installed USD retail Shopify catalog. Sharing one published variant authorizes its display on the maker page and the marketplace shop. Each selected variant keeps its source shop, product, inventory item and variant identities. The owner can revoke a selection immediately, including during a provider outage.

Markets & Makers displays the selected source photo, variant, price and availability. Ordinary products open an internal preview and can be saved privately. A selected product can offer checkout after the maker installs the dedicated Markets & Makers channel, connects its publication and Storefront token, and accepts fee terms. The site checks the exact variant, quantity and price when creating a Shopify cart. The buyer continues to the makerâ€™s Shopify checkout, where the maker collects payment and handles fulfillment and returns. Signed provider events and a matching order reread establish the receipt and marketplace fee. A saved product or a visit earns no commission. The Modern Forestry live acceptance test remains parked.

## Shop Pay for a connected maker

From **Getting paid**, choose **Set up Shop Pay**. The owner who linked the
Shopify sales channel can choose **Check and show Shop Pay** for that store or
**Hide Shop Pay** to remove its express button. This preference works for both
direct and retail workspace installations. It does not turn on paid orders.
The maker manages the underlying wallet in Shopify Payments. Shopify still
determines whether each buyer can use Shop Pay.

The control saves a choice on the current installation. A change in maker,
store, channel, app, agreement or installation requires a fresh choice. The
buyer page checks the exact shop, app and [supported digital wallets](https://shopify.dev/docs/api/admin-graphql/latest/objects/PaymentSettings)
before offering the shortcut. Check again on a new request. When Shopify cannot
confirm wallet support, keep ordinary eligible Shopify checkout available.
On a retry or a return from a receipt, read the original Shopify cart, verify
its attribution, items, prices, availability and checkout domain, and never
create a replacement. The receipt remains accessible after disconnect.

One Shopify checkout belongs to one shop. The marketplace's separate
[Shop Pay Wallet](https://shopify.dev/docs/api/commerce-components/pay)
requires its own authorized merchant and acceptance tests. Keep native wallet
collection off during the Stripe card pilot. The 30-minute authorization,
combined exposure limit, tax and maker settlement checks must be covered
before any other payment method can join that flow.

## Existing Modern Forestry pilot

The hosted pilot pairs the approved maker slug with its permanent retail domain in `marketplace.hosted_shop_pay_shops`. An expired, never-connected workspace request for that pair can restart through Shopify. The owner must authorize the same store and maker, then confirm from the same Shopify staff account. Previously installed accounts stay on their existing connection. Choose products in the linked store catalog and review the commission terms. Retail and direct sales channels both require verified billing and launch approval. Sharing a product does not release checkout.

For approved products, **Buy with Shop** requests [Shop Pay as the cart wallet](https://shopify.dev/docs/api/storefront/2026-10/input-objects/CartPreferencesInput) on the same attributed Shopify checkout. **Other payment methods** leaves the wallet preference unset. Shopify decides availability and shows delivery and pickup choices. Button artwork comes from [Shopifyâ€™s checkout assets](https://help.shopify.com/en/manual/payments/shop-pay/assets). Keep the separate marketplace Wallet flag off for this pilot.

Before launch, confirm seller approval, the tested installation, a current retail benefit at 750 basis points, and active Shopify billing. Rehearse a selected variant, a multi-item bag, eligible pickup and shipping, a payment and its refund. Check the signed receipt and fee against the merchandise subtotal. Never substitute an untracked product link when a check fails.

## Source synchronization

The public shop and maker page paginate connected products in groups of 12. Each product has one card per maker and source shop. Choosing a published option updates its photo, price, stock and preview link. The selected variantâ€™s existing checkout eligibility still controls purchase.

The app uses Shopify Admin GraphQL 2026-10 and the retail installationâ€™s product and inventory permissions. It reads the current online store URL, status, variant-specific photo or fallback product photo, USD price and sellable online units. Untracked inventory has no quantity. A tracked variant may remain available for preorder when the source allows continued selling. The storefront omits unpublished or deleted variants, stale reads older than one hour and revoked or reassigned tenant/store associations.

After sharing a variant, its owner can choose **Enable or verify updates**. This checks the installed retail store and registers missing product update/deletion and inventory level update/connect/disconnect subscriptions for the HTTPS landlord callback. Only resource IDs and update times are requested. A retry reads existing subscriptions before resuming. No wholesale subscription is created. Confirm a signed delivery for the intended shop before treating live synchronization as verified.

The receiver verifies the raw-body HMAC against the exact store installationâ€™s app secret, de-duplicates the Shopify event and topic per store, and invalidates only selected rows with the relevant product or inventory item ID. A queue worker rereads the current provider data under a per-variant lock. Duplicate, delayed and out-of-order deliveries cannot restore an old payload or an opted-out row. The five-minute scheduler recovers invalidated rows and queues periodic verification after twenty minutes. The queue and scheduler should run normally. Delivery or reconciliation delays can temporarily hide items.

Validate changed source photos, prices, quantities, public-to-draft changes, deletion, duplicate delivery, provider failure and ownership changes with the selected-catalog test suite. Protected MySQL CI exercises recovery after missing lookup and deduplication indexes. A live acceptance needs a seller-approved public source selection and confirmed callback delivery. The Modern Forestry private draft SKU stays in its separate private pilot.

[Shopify variant data](https://shopify.dev/docs/api/admin-graphql/2026-10/objects/ProductVariant) Â· [Shopify webhook verification](https://shopify.dev/docs/apps/build/webhooks/verify-deliveries)

## Wix and Squarespace handoff

The maker workspace accepts a public storefront address from either provider. Live order delivery requires a store-specific verification receipt and maker approval for the listing. The delivery worker sends an already-paid marketplace order to the selected store for fulfillment and records its provider order ID. The public address alone grants no catalog or order access. The provider fixture tests cover recovery and pickup protections. The owner has parked both live store checks. See the [maker order delivery runbook](marketplace-maker-order-delivery.md) for the verification procedure.

- **Wix** needs a merchant-authorized app instance and installed Wix Stores. Resolve the site's V1 or V3 catalog version before reading its selected product and variant IDs. Verify the corresponding versionâ€™s product and stock events. A separately authorized and replay-tested Wix eCommerce order operation is needed for paid-order handoff. [Catalog versions](https://dev.wix.com/docs/api-reference/business-solutions/stores/catalog-versioning/introduction) Â· [Wix inventory](https://dev.wix.com/docs/api-reference/business-solutions/stores/catalog-v3/inventory-items-v3/introduction)
- **Squarespace** needs a merchant grant for that siteâ€™s Commerce products and inventory. Confirm visibility, variant IDs, price and current inventory through the provider. Use periodic catalog reconciliation with the documented order and uninstall event coverage. Verify Orders access and any external order import separately before offering handoff. [Squarespace Commerce APIs](https://developers.squarespace.com/commerce-apis/products)

### Buyer bag and separate shop receipts

An eligible variant can be added to the bag or checked out directly. Items from the same maker and connected store use one Shopify checkout. Each store sets its shipping, taxes, delivery and returns at checkout. Native marketplace shipping and pickup continue through their own fulfillment groups. A change in one store's stock or price leaves the other stores' checkouts intact.

Once a store checkout opens, use its existing receipt to continue. Shoppers can move that attempt to Store receipts and start a new bag. A verified store payment clears only the matching shop group. The copied item prices, approved commission terms, fulfillment, discounts and refunds remain associated with the original checkout.
