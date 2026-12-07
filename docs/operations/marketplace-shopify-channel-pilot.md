# Private Shopify channel pilot

An approved marketplace maker linked to an Everbranch tenant can import one
selected private draft variant from that tenant’s installed retail Shopify store.
An active maker owner opens **Open private Shopify channel** in the maker
workspace. The private page reads the selected SKU’s current title, option and
price from Shopify on each visit. Publishing, changing the SKU or removing the
variant makes the details unavailable. Importing it adds no public listing.

## Retail store and channel permissions

The pilot is disabled until the operator configures
`MARKETPLACE_CHANNEL_PILOT_MAKER_ID`, `MARKETPLACE_CHANNEL_PILOT_SHOP` (the
permanent myshopify.com domain), `MARKETPLACE_CHANNEL_PILOT_VARIANT_ID` (numeric
variant ID) and `MARKETPLACE_CHANNEL_PILOT_SKU`. The retail installation needs
product read access. A workspace connection and a link to a seller’s store are
separate from authorization to create attributed Shopify orders.

For the Modern Forestry pilot, use the retail installation on
`modernforestry.myshopify.com`, which serves `theforestrystudio.com`. A
December 7, 2026 check of the installed Modern Forestry Backstage app found
order-write access and zero approved order attribution definitions. An approved
Markets & Makers sales channel installation is needed for named channel attribution.
Shopify requires a channel-configured app for those definitions.
[Shopify order attribution](https://shopify.dev/docs/apps/build/sales-channels/order-attribution)

Install Evergrove’s dedicated **Markets & Makers** app. Open it in the retail
Shopify admin and choose **Connect retail store**. The server verifies the
public client ID and store with Shopify, then stores the app’s expiring offline
grant and refresh token encrypted. The pilot uses that grant for its product
read and order handoff. Every handoff rechecks the shop, granted scopes, and the
provider’s approved `markets-and-makers` attribution.
[Dedicated app setup](../../apps/markets-and-makers-channel/README.md)

## One test order

Use a dedicated draft SKU priced at USD 0.00. Before enabling
`MARKETPLACE_CHANNEL_PILOT_ORDER_ENABLED`, verify that the shop’s own
fulfillment and notification automations exclude test orders marked
`markets-and-makers-private-pilot`. A maker owner imports the variant, then
chooses **Create $0 test order**. Shopify receives one unit, a test flag,
the approved source handle, a stable source identifier, no customer or payment
transaction, disabled receipt options and inventory bypass. No discount or
customer address is required for a zero-price variant.

A durable marketplace operation claims the send before the provider request.
If the response is lost, **Reconcile original order** searches the same shop by
the original source identifier. A missing, ambiguous or mismatched result
remains unresolved. Duplicate clicks use the original operation. Confirmed
evidence includes the order ID, zero USD total, expected variant, unfulfilled
status and exact attribution handle.

The normal Shopify retail ingestion path supplies the order to Everbranch
Shipping. The pilot separately checks the originating tenant, retail store and
Shopify order ID. It displays **Waiting for the retail order import** until
the matching row exists. No shipping label, inventory transfer or fulfillment
action is part of the pilot.

Run `php vendor/bin/pest tests/Feature/Marketplace/ShopifyChannelPilotTest.php`
against the disposable test database to exercise changed product data, lost
responses, duplicate handoffs and duplicate delivery to the real order ingestor.
