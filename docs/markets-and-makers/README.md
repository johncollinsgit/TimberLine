# Markets & Makers

**Seller pilot guide · December 13, 2026** · [Done and outstanding by area](launch-checklist.md) · [PR #815](https://github.com/johncollinsgit/TimberLine/pull/815)

The site connects people with local makers through public profiles, market dates, conversations, videos and shopping. Public discovery, Studio access, paid orders, carrier labels and organizer billing have separate switches. Allow creative participation while payment options are closed.

The checklist distinguishes the production inspection from local development. This guide supersedes older rollout assumptions for seller approval, pickup, carrier quotes and Studio. Use the [operations manual](../operations/markets-and-makers.md) for detailed commands and existing deployment controls. Never copy secrets, real address data or banking evidence into this guide.

## Start a pilot

1. Invite three to five makers to try a profile and a post. Have one person unfamiliar with the product start at the QR code, choose a shop and return through Google and email on a physical phone. Verify the maker promise, account boundaries, moderation and a genuine Studio upload.
2. Pick one channel and one delivery method for the first commerce rehearsal. Use independent test credentials and a disposable catalog. Compare the checkout, fulfillment record, maker statement, commission and refund against the provider, with no public sales enabled.
3. Use HQ **Seller readiness** to match the rehearsal reference to the method. A passing automated check alone is insufficient. Approve or pause each participating maker and method separately. Open global payment controls only after merchant, tax, support, callback and payout verification. Never mark an unverified carrier or wallet live.
4. With authorization, make a supervised paid purchase, fulfill it, trace the money to the bank and handle a return. Before a larger regional beta, reconcile a full market day including cancellations, held transactions and damaged shipments. Start with 20–30 sellers only after the first cohort is stable.

## Workflows

| Who | Start here | Boundaries |
|---|---|---|
| Customer | Menu, Feed, Watch, Shop, Markets, Your orders | Discover and save before purchasing. Receipts and pickup codes are private. Purchases do not opt a buyer into sponsored offers. |
| Maker | Shop setup at `/maker/{id}/launch`, then Products, Pickup & shipping and Studio | Owner chooses profile only, Shopify, marketplace or both. Choose a method, accept applicable terms, complete its checks, preview and submit. Only HQ verifies. |
| Organizer | Approved organizer workspace, event details, applications and venue | Directory-only markets can opt out of applications. A maker’s planned visit does not confirm a vendor space or constitute a pickup offer. Staff confirm organizer claims. |
| Operator | Everbranch HQ, `/marketplace/operations/sellers`, Orders, Watch review, support | Review each seller, proof, unresolved payments, label deficits and content separately. Do not enable commerce to fix a visibility issue. |

Shop setup saves committed steps server-side. Selected measurements and choices can survive a same-tab reload. Addresses, stock, bank details and approvals are excluded from browser drafts. A changed setup can require another rehearsal. Use `MARKETPLACE_SELLER_CHECKS=true` in nonproduction to exercise the gates. Production enforces them independently.

### Catalog and delivery

Connected Shopify stores keep their own checkout by default. Review products and variants before including them. For local sales allocate separate stock for each shipping or pickup location. Compare SKU, price, image, stock and weight with the source. Imported quantities are references. A product's weight is insufficient to determine its shipping box. Confirm dimensions and empty weight for each preset, then capacity, units and restrictions per variant. Review local overrides after synchronization.

**Delivery** offers shipping, ordinary pickup and dated markets. A buyer can change one line in the bag. A common market is offered when every eligible marketplace line can be collected there in the requested quantity. The buyer accepts each maker’s displayed terms before the group moves. Hosted stores remain independent. A stale selection cannot move part of the group. Existing payment holds cannot be redirected. The original checkout rechecks stock, agreement and eligibility. Separate locations and shipping are separate payment groups. If the same variant is already split between locations, consolidate manually to avoid overwriting the other line.

A maker can override shop preparation days per variant. A blank value inherits the shop default. Zero means same-day preparation. An earlier market cutoff always wins. Work backward from opening in the market’s local time using Monday through Friday. Holidays are not automatically excluded. Free-text estimates remain display information. Personalized items may require explicit maker approval. Keep the earliest item deadline in a shared order. A payment option may need additional time to complete before the cutoff.

Missed pickup terms allow 24 to 168 hours in daily steps, default 48. Freeze the accepted terms on the order. Process maker absence, organizer cancellation, alternate pickup, weather closure and buyer no-show separately. Use the private QR or manual code for collection. Inspect refunded goods before restoring any stock.

### Who receives the money

| Route | Payment and evidence |
|---|---|
| Shopify hosted | The connected store receives the order. Require a valid store, accepted fees and correct active billing meter. Reconcile attributed receipts, submitted usage, invoicing, cash and reversals separately at `/marketplace/operations/channel-commissions`. Evidence entry is manual. |
| Markets & Makers | The marketplace receives native checkout funds. Use dedicated stock. Allocate fees and credit each maker separately, approve statements and record the actual bank transfer reference. A statement does not transfer funds. |
| Booth sales and invoices | Participating makers receive their own in-person sales. The organizer receives booth fees. Keep customer checkout, organizer invoices, benefit tracking and cash closeout separate. |
| Shop Pay and PayPal | Prove each merchant, domain, callback, tax and refund path independently. The existing wallet is separate from Shopify commission collection. The FedEx pilot uses Stripe cards. |

Standard US native terms are 6.5% of merchandise, or 5% with a verified Retail benefit, plus 20¢ per unit and 3% plus 25¢ once per paid order. Allocate processing by merchandise value. Apply accepted negotiated exceptions and preserve the original per-line amounts for refunds. Hosted fees exclude native processing. Eligible confirmed event handoffs can earn a 2% organizer share capped by available commission. Track shipping, tax, liabilities, paid sponsorships and actual cash separately. HQ contribution estimates exclude overhead.

### Carrier and exception handling

For shipping use a funded, approved FedEx account through the configured EasyPost integration. Set `MARKETPLACE_EASYPOST_KEY` and `MARKETPLACE_FEDEX_ACCOUNT` privately, with `MARKETPLACE_FEDEX_ENABLED` and `MARKETPLACE_FEDEX_LABELS` for controlled testing. Leave `MARKETPLACE_FEDEX_LIVE_VERIFIED` off until funding, permissions, label, tracking and void tests are complete. A blocked or unconfigured carrier must not silently fall back to an estimated price.

- US shipping uses the confirmed delivery address and a maximum of 12 parcels per group. Stack compatible items conservatively by maker and box. Fragile or separate items get their own packages. Confirm physical fit and dimensions before inviting that seller.
- The quote defaults to eligible ground service. Show a faster option when available. The 15-minute quote is bound to the cart and package configuration. Checkout has a separate payment window of up to 45 minutes. Do not infer failed payment from time alone.
- Buy and reprint a private label, produce a packing slip, then confirm handoff. Check 4×6 and standard paper at actual size. Verify a void before replacement. An item refund needs its own postage decision. Do not rebuy after a timeout. Review the original request in `/marketplace/operations/labels`.
- Credit shipping, deduct actual postage and adjustments, and apply carrier credits once. A negative maker balance carries forward, flags review and stops more label purchases. The scheduled `marketplace:fedex-tracking` job checks verified live handoffs every 15 minutes.
- Proven pre-session failures can release stock. Ambiguous attempts retain their reservations. Use the original merchant, customer and provider references to reconcile. Never create a second charge to recover an uncertain first one. Check the HQ Orders exception list.

### Studio, social and markets

Newly approved pilot owners receive Studio access unless explicitly revoked. Confirm media rights. Review uploads until HQ grants trusted publishing. Test removal, re-edits, scheduling and trust revocation. Public playback, private originals, unlisted links and members-only content have different boundaries. Verify storage and the dedicated media worker with FFmpeg and FFprobe. Provider-backed live pages and text threads are separate from native live shopping and persistent group chat.

Use a referrer-restricted `MARKETPLACE_GOOGLE_MAPS_KEY`, optional `MARKETPLACE_GOOGLE_MAP_ID` and, if provisioned, `MARKETPLACE_GOOGLE_MAPS_PLACES=true` for explicit place suggestions. Test denial and fallback with the key absent. Check 5–100 mile filtering, clusters and date changes. Keep organizer-confirmed coordinates separate from imported data. Route material venue moves to HQ, check affected pickups and notify outside vendors. Venue pins do not replace the booth editor.

## Verification and rollout

Run against isolated test data. Build Vite first. Use the Marketplace feature tests under [tests/Feature/Marketplace](../../tests/Feature/Marketplace) and the [browser specs](../../tests/e2e/marketplace). The fixture exports require `MARKETPLACE_CONSOLE_FIXTURES=1` or `MARKETPLACE_DELIVERY_FIXTURES=1` in a test-only environment. Use synthetic buyers and a network-isolated browser for the HTML exports.

Local evidence includes Chrome desktop, 320- and 360-pixel Chrome layouts and 390-pixel mobile WebKit. Tested two makers with four parcels, rate switching, stale quotes, the bag’s shared market consent, withdrawal after selection, single-item reassignment, multiple maker deadlines, shipment accounting, account isolation, moderated uploads and local map behavior. The earlier Free Range Apparel handoff reached a Shopify cart. A password barrier stopped full shipping and payment verification. Provider fixtures, PDF output and browser emulation do not prove production callbacks, physical printing or real customer devices.

For incidents, pause the affected seller or method and keep callbacks, reconciliation and customer support running. Preserve pending orders and prior terms. Recheck the deployed revision, workers and caches before re-enabling purchases. See the [50-area launch checklist](launch-checklist.md) for outstanding tests and feature gaps.

## References

- [Selected catalog](../operations/marketplace-selected-catalog.md), [Shopify channel](../../apps/markets-and-makers-channel/README.md), [Wix and Squarespace delivery](../operations/marketplace-maker-order-delivery.md) and [Shop Pay readiness](../operations/shop-pay-wallet-readiness.md)
- [Market applications](../operations/marketplace-applications.md), [Google sign-in](../operations/marketplace-google-sign-in.md), [HQ](../operations/marketplace-hq.md) and [advertising](../operations/markets-makers-advertising.md)
- [Shopify billing](https://shopify.dev/docs/apps/launch/billing/shopify-app-pricing/subscription-billing/setup-usage-charges), [Shop Pay](https://shopify.dev/docs/api/commerce-components/pay), [EasyPost shipments](https://docs.easypost.com/docs/shipments) and [Google draggable markers](https://developers.google.com/maps/documentation/javascript/advanced-markers/draggable-markers)
