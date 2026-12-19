# Markets & Makers shipping

**Keep paid checkout and live postage off.** Use USPS Ground Advantage and Priority Mail for independent makers when the USPS Wallet account is enabled. FedEx Wallet remains a separate carrier. EasyPost is investigating two FedEx sandbox price conflicts in ticket 655094. The earlier [USPS draft #852](https://github.com/johncollinsgit/TimberLine/pull/852) has been superseded by the shipping review in [#854](https://github.com/johncollinsgit/TimberLine/pull/854).

## Maker workflow

1. Choose US shipping in **Pickup & shipping**. Save physical US origin and return addresses, box sizes, empty weight including packing material and safe capacity. Confirm each native listing's dimensions, weight and shipping stock. Fragile and separately packed units each get their own box.
2. Use **Shop setup** for a sample quote. The packing limit is 12 boxes per delivery group. The [USPS Wallet guide](https://docs.easypost.com/carriers/usps-wallet-guide) lists a 70 lb limit and length plus girth limits of 130 inches for Ground Advantage and 108 inches for Priority Mail. The [FedEx Service Guide](https://images.fedex.com/content/dam/fedex/us-united-states/services/Service_Guide_2026.pdf#page=156) covers 150 lb, 108 inch and 165 inch limits. Round each side up for the size check and send exact dimensions and packed ounces to EasyPost.
3. After verified capture, open **Orders** and review each box, origin, destination, item count, service, shipping credit and label cost. The maker pays actual postage from their balance. Reprint from the same operation. Confirm handoff only after giving all packages to the carrier. The buyer can then track each box in their order.

## Contract with checkout

Verified against [#853](https://github.com/johncollinsgit/TimberLine/pull/853) at `1ce7768c5`. See [checkout and seller payouts](markets-and-makers-connect.md) and the [shipping handoff](markets-and-makers-shipping-handoff.md). The checkout clock, capture, cancellation, inventory, taxes and allocations stay in the payments flow. The card preview validates the updated parcel map with shipping before it requests a revised tax total.

- One native shipping group can contain several makers. Each parcel belongs to a single maker and preserves its listing quantities, origin, return address, dimensions, weight, carrier shipment, service, rate and integer USD cents. The group stores the destination and quote account binding. New mixed-carrier plans bind the specific EasyPost account to each box. Legacy FedEx orders use their original group binding. USPS-only groups can quote to a US PO box. Both carriers require physical US origin and return addresses. Pickup, dated events and Shopify fulfillment stay in their own flows.
- `MarketplaceFedEx::pack`, `rate`, `selected` and `stripeAddress` keep their calling conventions. An [EasyPost shipment](https://docs.easypost.com/docs/shipments) used for quotes never requests a label. Only rates for the box’s bound account and matching mode qualify. Treat USPS Priority Mail as the faster choice internally so the existing checkout speed field and partial cancellation contract remain compatible. Ordinary quote selection expires after 15 minutes. Never substitute a flat rate after a carrier failure.
- During the card window, `MarketplaceCardPricing::reduced` uses the same packing and rating services only for affected makers. `MarketplaceCardWindow` owns the 30-minute deadline, cancellation and capture. A change must preserve destination, the selected speed, each retained maker’s carrier and account, origin, return address, and merchant terms. On a failed calculation or higher buyer total, checkout requests cancellation. Never fulfill a superseded or pending authorization.
- Shipping reads the final paid snapshot. It checks lines, per-maker quantities, prior parcel maps, speed, shipping credits and the separately funded shipping subsidy. It reconciles the original payment and verifies ownership, refund quantities, financial holds and the current parcel under lock. A rate, browser return or webhook alone cannot start a label purchase.

## Recovery

- A unique purchase claim binds the carrier account to the exact shipment. After a lost response, use **Refresh status**. Recovery reads that shipment and never repeats the purchase. An unresolved claim holds fulfillment. HQ may retire an unused transport claim only after the waiting period, provider evidence and a fresh check that no label exists.
- If the approved amount, selected rate and charged postage disagree, keep the original shipment on review. Do not print, dispatch, debit an assumed amount or buy a substitute. Compare the rate, shipment, fee and provider invoice with EasyPost. Only matching evidence clears review. Keep credentials, private PDFs, addresses and tracking identifiers out of tickets and source control.
- Request an [unused label void](https://docs.easypost.com/docs/shipments/shipping-refund) within the eligible window. For sandbox checks, submit the request in the [first minute](https://support.easypost.com/hc/en-us/articles/360044353831-Refunds) before the test tracker advances. A submitted request remains pending. Credit postage once on confirmed refund. Resolve unused labels before repacking a partial refund. Record a separate invoice adjustment with its unique carrier reference and evidence. Shopper refunds remain a checkout operation.
- Keep existing tracking verification and handoff separate from payment, settlement and carrier adjustments. A scan by itself cannot authorize a label.

## Verification on December 17, 2026

**Simulated providers, isolated database.** The cart held a $50 mug and a $30 vase with $6 postage per maker. At the fictional 7% tax rate the total was $98.44. Removing the vase and its parcel left $59.92. No order existed at 29:59. At 30 minutes the app captured the reduced amount once. Only the mug was labelable, and two attempts produced one $6 postage entry. Reducing two mugs in one box to one mug issued a new shipment for that box. A higher total and a rate outage each canceled the hold. No real payment or tax service was used.

**EasyPost test mode.** A rate-only request returned FedEx Wallet rates under `FedExDefault` without a label. Two separate sandbox purchases produced tracking and PDF documents verified directly at the provider. Each purchase was blocked in the app. Both test voids were submitted separately to EasyPost. Credit confirmation is outstanding.

| Sandbox service | Quote and PostageFee | Selected rate |
| --- | ---: | ---: |
| Ground Home Delivery | $13.70 | $23.92 |
| FedEx Ground | $18.05 | $20.96 |

Before live use, obtain an explanation and a clean test purchase through the app, verify a duplicate request, print and scan a sample, confirm the void credit, match an adjustment to an invoice and complete integrated payment verification with the payments owner. No production purchases, messages, activation or deployment were performed for this branch.


## USPS verification on December 18, 2026

A local SQLite rehearsal used fictional orders with simulated payment reconciliation and the existing USPS Wallet test account. EasyPost returned a $6.83 Ground Advantage rate and a $9.96 Priority Mail rate on a 17.2 oz parcel. Each label purchase returned the original rate, matching postage fee, tracking and a verified PDF. Two attempts per shipment resulted in one purchase. Both test void requests were made within seconds of purchase and returned `submitted`. A confirmed credit is still outstanding. Local provider doubles separately verified post-void credit, lost-response recovery, tracking, mixed-carrier quotes and a partial cancellation through the card hold.

To reproduce in an isolated test environment, use a USPS Wallet test key and its own carrier account ID in `MARKETPLACE_USPS_EASYPOST_KEY` and `MARKETPLACE_USPS_ACCOUNT`. Enable `MARKETPLACE_USPS_ENABLED` and `MARKETPLACE_USPS_LABELS` for the rehearsal. Paid checkout and `MARKETPLACE_USPS_LIVE_VERIFIED` stay off during testing. The sandbox results do not establish live rate, payment, scan or refund behavior.
