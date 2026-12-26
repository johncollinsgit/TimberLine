# Paid orders in Wix and Squarespace

This guide covers the separate paid order delivery service. [Squarespace inventory connections](marketplace-squarespace.md) use stock adjustments only. Exclude those listings from order delivery to avoid deducting the same units twice.

Markets & Makers collects through its existing native checkout, settles the maker’s marketplace ledger and sends the maker’s portion of the paid order to the selected store. An exported order does not trigger another charge or a second payout. A merchant handles its returns through the marketplace’s existing return process. Event pickup requires the customer’s original pickup confirmation.

## Current verification

Automated provider fixtures cover an explicit maker opt-in, product and stock checks, one paid handoff per maker, a lost acknowledgement, matching an existing order, recording external funds in Wix, delivery updates and pickup protections. Real Wix and Squarespace store verification is pending. The Modern Forestry Shopify test remains parked.

## Connecting a store

1. Connect the maker’s tenant-owned Wix or Squarespace installation in Everbranch. Squarespace needs an OAuth grant with product and inventory reads and order write access. Wix needs product and inventory reads and Manage Orders. A public shop link is sufficient for a profile link only.
2. Use an isolated provider test site in a nonproduction marketplace. Verify the permanent website or app-instance identity and use test payment credentials. Set a test-mode entry as described below with the acceptance run reference. Reserve one native listing and match its exact provider product and variant. Capture once, confirm the remote order, line quantities, shipping, tax, order reference and payment, then fulfill it. Repeat delivery after a simulated interrupted response. Verify the provider's inventory movement and the native customer receipt, maker statement and refund handling. Keep the evidence with that connection.
3. The operator’s deployment setting MARKETPLACE_VERIFIED_ORDER_CONNECTIONS is a JSON object keyed by the numeric IntegrationConnection ID. Each entry contains provider, account (the existing connection's external_account_id hash), mode (test or live), and verification_receipt (the operator's evidence reference). A Wix entry also lists the specific granted Manage Orders permission identifiers in order_permissions. Store OAuth credentials in the encrypted connection. Keep production entries absent until that merchant’s identity and capabilities are verified.
4. The owner opens **Maker workspace → Store order delivery**, chooses an approved listing and the verified store, enters the exact product and variant IDs and accepts fulfillment. The provider must confirm the site, USD price, availability, quantity and exact variant identity. Pausing the binding prevents new purchases. A later binding change applies only to new checkouts.

## Delivery and recovery

The native payment reconciliation creates a durable operation with an immutable checkout and maker reference. Every five minutes the scheduler runs **marketplace:deliver-maker-orders**. Each outbound payload carries one maker’s products and delivery details. Shipping and tax follow the settled checkout allocations. The customer receipt and maker orders display the handoff status. A matching receipt from the authenticated provider API updates shipping fulfillment.

Squarespace receives its marketplace reference and an idempotency key. Wix searches for the exact external order ID and records the externally collected payment once. A Wix order may exist briefly before the separate payment record is confirmed. Ambiguous results stay in confirmation. A stale Squarespace handoff requires identifying its original remote order.

To reconcile a known remote order, run the following against its original store. The command verifies the maker, site, variant quantities, total and external reference before accepting the order.

    php artisan marketplace:deliver-maker-orders --receipt=<marketplace-operation-uuid> --remote-order=<provider-order-id>

Review held or refunded orders with the maker before resuming fulfillment. A maker’s remote fulfillment never confirms physical pickup. For an expired or revoked grant, reconnect the same provider account. Reassigning the original sale to a different merchant is unsupported.

[Squarespace Orders API](https://developers.squarespace.com/commerce-apis/orders) · [Wix Create Order](https://dev.wix.com/docs/api-reference/business-solutions/e-commerce/orders/orders/create-order) · [Wix Add Payments](https://dev.wix.com/docs/api-reference/business-solutions/e-commerce/orders/order-transactions/add-payments)
