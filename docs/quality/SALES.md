# Store sales and rewards acceptance

Checked December 16, 2026 with fictional merchants and shoppers on a local build. The tests use in-memory SQLite, fake payment and carrier responses, and local mail transports. No real payment, refund, postage purchase, reward or message was issued.

## Owner rehearsal

Open **Website → Taking orders → Private test order**. Choose pickup or US shipping, an item and a quantity. Review the unit price, item subtotal and estimated stock after a sale. Place and fulfill the test order. Start over if the item became unavailable, the price changed or the quantity is no longer available.

- The rehearsal uses the current tenant’s catalog and excludes active reservations. A tracked item without a stock count has no sellable units. Untracked items are labeled. A draft can be rehearsed but must be active before opening checkout.
- The rehearsal leaves orders, stock, reservations, payment records, receipts and rewards untouched. It does not verify tax, payment, refunds, mailbox delivery, shipping rates, labels or carrier handoff.
- Publishing, checkout readiness and accepting orders remain separate. Existing sales approval, account, site, inventory, fulfillment and owner checks still apply. A customer who already reserved the last unit can resume their original checkout subject to the existing checks.

## What the local tests proved

| Journey | Observed result |
| --- | --- |
| Inventory and storefront | The two shopping designs and product quantity controls exclude held stock and missing tracked quantities. Cart changes and the locked checkout check the same availability. A local timer alone cannot release a unit. Confirmed cancellation releases it. |
| Payment and pickup | A signed fixture replayed the same payment. Provider readback supplied $1.50 tax on $20.00 merchandise. One order, payment, sale movement and pickup remained. A duplicate handoff was blocked. |
| Refund and receipts | A lost refund response produced no premature receipt. Reconciliation, a retry and a later payment event left one $21.50 refund and no automatic restock. The local database worker produced one paid receipt, one pickup completion and one refund receipt. A refund before the first receipt was delivered suppressed the outdated confirmation. |
| Shipping | Fake USPS, UPS and FedEx quotes exercised dimensions, weights, zones, allowed services and accepted price evidence. Buying a label twice produced one purchase and left the order unfulfilled until pack and handoff. Separate tests exercised lost label responses, tracking replay, replacement and postage refund review. |
| Customer account | A verified shopper saved a product, bought it, earned once, collected it and submitted a review. Publication required moderation. A full refund removed the review from public display and reversed the credit. The shopper could still remove their saved product. |
| Inquiry | An unrelated host previously reached validation for a foreign page. Contact submission now requires the right public host, published page and contact block. Duplicate attempts created one inquiry. A confirmed fake reply went only to its original address and created no marketing profile. The contact test substituted local RFC validation for DNS lookup. Production email validation remains unchanged. |

## Rewards controls

**Website → Taking orders → Store purchase rewards** requires a verified owner and eligible paid Store with Rewards access. Opt-in starts off. A saved published program supplies its own purchase rate. Without a configured rate, an eligible Store owner can explicitly choose a percentage just for that Store. The setting cannot override a disabled, draft or test program and never changes Shopify terms. The separate EVERBRANCH_STORE_REWARDS_ENABLED rollout defaults off.

- Only new eligible native Stripe checkouts capture terms. A signed-in, verified shopper also needs the existing owner-reviewed customer link. An email match, guest form, practice order, test-mode payment or later opt-in cannot earn. A change to the linked identity requires review.
- The payment retains its original rate and wallet ceiling. A fictional Store set 4.25% and then changed to 1.50% while a $20 checkout was open. That order earned $0.85 once. No shared policy was created. Fractional legacy balances round down to whole available cents when checking the cap or a proposed debit.
- Eligible physical merchandise excludes discounts, shipping and tax. Card checkout sends reduced unit prices to automatic tax and rejects an additional provider discount. An unexpected subtotal or incorrect tax arithmetic holds the payment for review.
- Confirmed merchandise-only refunds recalculate the amount retained. A mixed partial refund waits for review because the provider receipt carries one aggregate. Full refunds resolve the remaining amount. Spent credits require review even after a later deposit. Stopping new earning does not cancel reversals for previously credited purchases.
- Merchant order details show the amount and review reason. The wallet transaction and the reward status on the payment change together. An injected wallet failure rolled both back while preserving the verified payment and inventory movement. Replaying recovered one award.

## Using credit at checkout

**Website → Taking orders → Store purchase rewards → Accept reward credit at checkout** requires a second owner confirmation. Turning on earning alone cannot spend credit. Acceptance requires a matching active storefront reward, a valid rate, compatible product rules and an eligible Store. Both the sales and rewards gates still apply. No rollout was enabled by this work.

- A verified shopper with an owner-reviewed customer link can choose credit on a native card checkout of eligible physical goods. The cart shows the exact reduction and net merchandise price. The test posted to the public checkout endpoint with local RFC email validation in place of the DNS lookup. The order total and merchant and shopper pages reflected the reduction. An unverified session could neither resume nor cancel the held checkout.
- The server checks the merchant, shopper, cart, merchandise, wallet history, current balance, owner approval, minimum spend, open reservations and daily allowance. It reserves stock and debits the existing wallet together. A canceled form cannot be reused after the balance returns. A lost response holds both reservations until confirmation. Repeated attempts reuse the original payment.
- The order stores gross merchandise and a separate positive discount. On $20 of goods, $10 of credit left $10 before a simulated $1.50 tax and earned $0.30 at the fictional 3% rate. Three $7 items after a $10 credit became one $3.66 unit and two $3.67 units. Provider readback used the actual submitted prices. Shipping eligibility and charges still use gross merchandise.
- Confirmed unpaid cancellation or expiry restores the original debit once. A contradictory captured payment intent kept both holds under review. A confirmed full refund restores the debit once even after a partial refund or merchant opt-out. Partial refunds leave the redeemed credit for review. Check the order before any manual adjustment because a later full refund returns the original amount. A lost refund response created no early restoration. A changed shopper link or inventory tracking change at capture blocked fulfillment.
- Credit uses whole wallet dollars within the existing online reward limits and respects configured partial redemption. At least $0.50 of items must remain payable by card. No credit offer appears for a free order, a cart requiring a zero-priced unit, a provider split exceeding 100 lines, unsupported external exclusions, or mixed services. Shop Pay, portable codes and multiple stacked discounts are outside this flow.

## Fulfillment and refunds

For paid native pickup and local delivery orders, an authorized merchant can record readiness or departure, reload and confirm completion. A pending card refund holds the invitation without consuming a delivery attempt. A failed refund allows the current invitation to resume. Late notices cannot send once the order is completed or refunded. Printouts and the local delivery action use the same confirmed destination. Pickup slips omit the tax address.

A carrier hold blocks label printing, packing and handoff. A newer pre-transit scan can resolve a temporary exception. A cancellation followed by failure, error, unknown and pre-transit scans still blocks use of the label. A positive carrier acceptance scan is handled separately.

Confirmed refunds reduce previously posted earnings inside the refund transaction, even with new awards paused or the refund-list lookup unavailable. The tests include a failed ledger write, rollback and replay. A full refund restores eligible redeemed credit once. Partial credit restoration and spent earnings remain review cases.

See the [retest and outstanding pilot steps](BRANCH_RETEST.md) for the database and browser evidence.

## Remaining evidence

Before approving sales, confirm a provider test order on an approved merchant account, the actual tax result and payout routing, signed webhook delivery and recovery, receipt delivery to the intended mailbox, the accepted address and packing plan, carrier tracking and a real pickup or carrier handoff. Verify a full and a mixed partial refund with staff. Check the shopper’s history, stock movements, review status, wallet and accounting records. A first merchant should repeat the journey without assistance. No live readiness or Shopify parity claim follows from these fixtures.

## Local verification

The native redemption run passed 295 tests with 2,400 assertions across 12 files. The run covered storefronts, preview, private trials, payment reliability, checkout readiness, commerce operations and safety, notifications, Shop Pay, wallet rehearsal, and daily and channel rules. All nine changed PHP files passed Laravel Pint. An injected failure after debiting a wallet rolled back the entire checkout. Retrying then reserved once. With partial redemption enabled, a $5.75 balance covered $5, preserved $0.75 and returned to $5.75 after a full refund.

The earlier 28-file run passed 596 tests with 4,049 assertions. SQLite skipped two MySQL-only billing checks. This baseline preceded native redemption.

Use an isolated database and a distinct Laravel TEST_TOKEN for each concurrent test process. Two processes sharing the fake local disk can invalidate each other’s upload and label fixtures. Repeating the label suite with its own token passed all 23 cases.

Principal test files are [WebsitePaymentReliabilityTest](../../tests/Feature/ManagedWebsite/WebsitePaymentReliabilityTest.php), [WebsiteRewardRehearsalTest](../../tests/Feature/ManagedWebsite/WebsiteRewardRehearsalTest.php), [SelfServiceWebsiteTrialTest](../../tests/Feature/ManagedWebsite/SelfServiceWebsiteTrialTest.php), [WebsiteRetailStorefrontTest](../../tests/Feature/ManagedWebsite/WebsiteRetailStorefrontTest.php), [WebsiteShippingPlanTest](../../tests/Feature/ManagedWebsite/WebsiteShippingPlanTest.php), [WebsiteShipmentLifecycleTest](../../tests/Feature/ManagedWebsite/WebsiteShipmentLifecycleTest.php), [WebsiteInboxTest](../../tests/Feature/ManagedWebsite/WebsiteInboxTest.php) and [WebsiteDomainRelayTest](../../tests/Feature/ManagedWebsite/WebsiteDomainRelayTest.php).
