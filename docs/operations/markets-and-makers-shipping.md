# Markets & Makers shipping

**Keep paid checkout and live postage off.** Two FedEx Wallet sandbox purchases produced conflicting prices. Reconcile them with EasyPost before considering live postage. The separate USPS proposal in [#852](https://github.com/johncollinsgit/TimberLine/pull/852) is paused.

## Maker workflow

1. Choose US shipping in **Pickup & shipping**. Save physical US origin and return addresses, box sizes, empty weight including packing material and safe capacity. Confirm each native listing's dimensions, weight and shipping stock. Fragile and separately packed units each get their own box.
2. Use **Shop setup** for a sample quote. The packing limit is 12 boxes per delivery group. The [FedEx Service Guide](https://images.fedex.com/content/dam/fedex/us-united-states/services/Service_Guide_2026.pdf#page=156) informs the 150 lb, 108 inch and 165 inch length plus girth checks. Round each side up for that limit. Send measured dimensions and packed ounces to EasyPost.
3. After verified capture, open **Orders** and review each box, origin, destination, item count, service, shipping credit and label cost. The maker pays actual postage from their balance. Reprint from the same operation. Confirm handoff only after giving all packages to FedEx. The buyer can then track each box in their order.

## Contract with checkout

Verified against [#853](https://github.com/johncollinsgit/TimberLine/pull/853) at `731b40999`. See [checkout and seller payouts](markets-and-makers-connect.md) and the [shipping handoff](markets-and-makers-shipping-handoff.md). No change to the checkout snapshot, checkout clock, cancellation, tax, stock, payment or maker allocation logic.

- One native shipping group can contain several makers. Each parcel belongs to a single maker and preserves its listing quantities, origin, return address, dimensions, weight, carrier shipment, service, rate and integer USD cents. The group stores the destination and carrier account binding. Pickup, dated events and Shopify fulfillment stay in their own flows.
- `MarketplaceFedEx::pack`, `rate`, `selected` and `stripeAddress` keep their calling conventions. An [EasyPost shipment](https://docs.easypost.com/docs/shipments) used for quotes never requests a label. Only the bound FedEx account and matching mode qualify. Ordinary quote selection expires after 15 minutes. Never substitute a flat rate after a carrier failure.
- During the card window, `MarketplaceCardPricing::reduced` uses the same packing and rating services only for affected makers. `MarketplaceCardWindow` owns the 30-minute deadline, cancellation and capture. A change must preserve destination, speed and merchant terms. On a failed calculation or higher buyer total, checkout requests cancellation. Never fulfill a superseded or pending authorization.
- Shipping reads the final paid snapshot. It checks lines, per-maker quantities, prior parcel maps, speed, shipping credits and the separately funded shipping subsidy. It reconciles the original payment and verifies ownership, refund quantities, financial holds and the current parcel under lock. A rate, browser return or webhook alone cannot start a label purchase.

## Recovery

- A unique purchase claim binds the carrier account to the exact shipment. After a lost response, use **Refresh status**. Recovery reads that shipment and never repeats the purchase. An unresolved claim holds fulfillment. HQ may retire an unused transport claim only after the waiting period, provider evidence and a fresh check that no label exists.
- If the approved amount, selected rate and charged postage disagree, keep the original shipment on review. Do not print, dispatch, debit an assumed amount or buy a substitute. Compare the rate, shipment, fee and provider invoice with EasyPost. Only matching evidence clears review. Keep credentials, private PDFs, addresses and tracking identifiers out of tickets and source control.
- Request an [unused label void](https://docs.easypost.com/docs/refunds) within the eligible window. A submitted request remains pending. Credit postage once on confirmed refund. Resolve unused labels before repacking a partial refund. Record a separate invoice adjustment with its unique carrier reference and evidence. Shopper refunds remain a checkout operation.
- Keep existing tracking verification and handoff separate from payment, settlement and carrier adjustments. A scan by itself cannot authorize a label.

## Verification on December 17, 2026

**Simulated providers, isolated database.** The cart held a $50 mug and a $30 vase with $6 postage per maker. At the fictional 7% tax rate the total was $98.44. Removing the vase and its parcel left $59.92. No order existed at 29:59. At 30 minutes the app captured the reduced amount once. Only the mug was labelable, and two attempts produced one $6 postage entry. Reducing two mugs in one box to one mug issued a new shipment for that box. A higher total and a rate outage each canceled the hold. No real payment or tax service was used.

**EasyPost test mode.** A rate-only request returned FedEx Wallet rates under `FedExDefault` without a label. Two separate sandbox purchases produced tracking and PDF documents verified directly at the provider. Each purchase was blocked in the app. Both test voids were submitted separately to EasyPost. Credit confirmation is outstanding.

| Sandbox service | Quote and PostageFee | Selected rate |
| --- | ---: | ---: |
| Ground Home Delivery | $13.70 | $23.92 |
| FedEx Ground | $18.05 | $20.96 |

Before live use, obtain an explanation and a clean test purchase through the app, verify a duplicate request, print and scan a sample, confirm the void credit, match an adjustment to an invoice and complete integrated payment verification with the payments owner. No production purchases, messages, activation or deployment were performed for this branch.
