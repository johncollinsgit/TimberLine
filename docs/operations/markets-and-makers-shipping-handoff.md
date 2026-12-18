# Codex handoff for Markets & Makers shipping

Work on **Markets & Makers marketplace shipping** in Everbranch. Coordinate with [checkout and seller payouts PR #853](https://github.com/johncollinsgit/TimberLine/pull/853), branch `codex/mm-stripe-1217`. Review its current diff and `docs/operations/markets-and-makers-connect.md` before editing. Use a separate branch for shipping. Leave checkout, Stripe, seller earnings, tax and cancellation ownership with the payments session. Do not change other brands’ shipping or billing.

## What to own

- Improve maker shipping setup, packing, EasyPost FedEx quotes, label purchase, tracking, voids and carrier adjustments. Start with `MakerShippingSetup`, `MarketplaceFedEx` and `MarketplaceLabels`. Keep the existing compact, mobile-first Markets & Makers watercolor design. Show one clear next action.
- The buyer pays once per compatible delivery group. Each maker ships independently from their own US origin. Preserve the per-maker parcel map, listing quantities, origin, return address, destination, weight, size, selected speed, rate ID, shipment ID, carrier account binding and exact USD cents. Never pool boxes across makers. Keep pickup, dated events and Shopify-hosted orders separate.
- Keep `MarketplaceFedEx::pack($entries)`, `rate($boxes, $destination)`, `selected($request, $entries, $uuid)` and `stripeAddress($destination)` compatible. A successful quote may create an EasyPost shipment for rates only. It must never purchase a label. No silent fallback to a flat price if live rates fail.

## Payment boundary

New eligible native card orders get a 30-minute authorization hold. During that window buyers can remove quantities or entire items. Checkout owns the clock, captures, cancellations, stock, Stripe Tax and maker allocations. It reuses the existing packing and rate services for affected makers, keeps the same destination and speed, and drops parcels for removed makers. Quote failures or a higher total must never result in an increased charge or an old label. Keep seller shipping credits and marketplace-funded free shipping distinct.

Only fulfill the final captured, reconciled order. Recheck financial review, refunds, maker ownership, final quantities and the final paid parcel map before purchase. A checkout redirect, authorization, rate or webhook alone never authorizes shipment. Handle retries without duplicate postage. If a purchase response is lost, reconcile the exact shipment before another attempt. Record label voids separately from shopper refunds and maker adjustments. Coordinate any checkout snapshot changes with the payment session.

## Acceptance evidence

Use fictional makers, isolated databases and test-mode carrier credentials. Exercise a $50 mug and $30 vase from two makers at $6 shipping each. With the test scenario's 7% tax the buyer total is $98.44. Removing the vase and its parcel before capture leaves $59.92. Verify only the mug’s final parcel is purchasable. Also test a partial quantity in a shared box, fragile goods, rate expiry, unavailable services, changed packaging, free shipping, pickup, duplicate buys, timeouts, refunds, tracking and mobile layouts. Report simulated tests separately from actual provider evidence. No production purchases, new live settings, live customer notifications or deployment.
