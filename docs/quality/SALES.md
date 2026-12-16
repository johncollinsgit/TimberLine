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
| Refund and receipts | A lost refund response produced no premature receipt. Reconciliation, a retry and a later payment event left one $21.50 refund and no automatic restock. The local database worker produced one accurate paid receipt and one refund receipt. A refund before the first receipt was delivered suppressed the outdated confirmation. |
| Shipping | Fake USPS, UPS and FedEx quotes exercised dimensions, weights, zones, allowed services and accepted price evidence. Buying a label twice produced one purchase and left the order unfulfilled until pack and handoff. Separate tests exercised lost label responses, tracking replay, replacement and postage refund review. |
| Customer account | A verified shopper saved a product, bought it, earned once, collected it and submitted a review. Publication required moderation. A full refund removed the review from public display and reversed the credit. The shopper could still remove their saved product. |
| Inquiry | An unrelated host previously reached validation for a foreign page. Contact submission now requires the right public host, published page and contact block. Duplicate attempts created one inquiry. A confirmed fake reply went only to its original address and created no marketing profile. The contact test substituted local RFC validation for DNS lookup. Production email validation remains unchanged. |

## Rewards controls

**Website → Taking orders → Store purchase rewards** requires a verified owner and eligible paid Store with Rewards access. Opt-in starts off. A saved published program supplies its own purchase rate. Without a configured rate, an eligible Store owner can explicitly choose a percentage just for that Store. The setting cannot override a disabled, draft or test program and never changes Shopify terms. The separate EVERBRANCH_STORE_REWARDS_ENABLED rollout defaults off.

- Only new eligible native Stripe checkouts capture terms. A signed-in, verified shopper also needs the existing owner-reviewed customer link. An email match, guest form, practice order, test-mode payment or later opt-in cannot earn. A change to the linked identity requires review.
- The payment retains its original rate and wallet ceiling. A fictional Store set 4.25% and then changed to 1.50% while a $20 checkout was open. That order earned $0.85 once. No shared policy was created. Fractional legacy balances round down to whole available cents when checking the cap or a proposed debit.
- Eligible physical merchandise excludes discounts, shipping and tax. The existing card checkout rejects unexpected provider discounts. Discounted examples test arithmetic separately.
- Confirmed merchandise-only refunds recalculate the amount retained. A mixed partial refund waits for review because the provider receipt carries one aggregate. Full refunds resolve the remaining amount. Spent credits require review even after a later deposit. Stopping new earning does not cancel reversals for previously credited purchases.
- Merchant order details show the amount and review reason. The wallet transaction and the reward status on the payment change together. An injected wallet failure rolled both back while preserving the verified payment and inventory movement. Replaying recovered one award.
- A separate rollback-only test used the existing rewards fixture and wallet API to reserve, retry, cancel, restore and reverse credit. Store checkout redemption remains unimplemented. The exercise grants no authority to apply credit to a shopper’s cart.

## Remaining evidence

Before approving sales, confirm a provider test order on an approved merchant account, the actual tax result and payout routing, signed webhook delivery and recovery, receipt delivery to the intended mailbox, the accepted address and packing plan, carrier tracking and a real pickup or carrier handoff. Verify a full and a mixed partial refund with staff. Check the shopper’s history, stock movements, review status, wallet and accounting records. A first merchant should repeat the journey without assistance. No live readiness or Shopify parity claim follows from these fixtures.

## Local verification

Across 28 PHP feature test files, 596 tests passed with 4,049 assertions. SQLite skipped two MySQL-only billing checks. All 19 touched PHP files passed Laravel Pint.

Use an isolated database and a distinct Laravel TEST_TOKEN for each concurrent test process. Two processes sharing the fake local disk can invalidate each other’s upload and label fixtures. Repeating the label suite with its own token passed all 23 cases.

Principal test files are [WebsitePaymentReliabilityTest](../../tests/Feature/ManagedWebsite/WebsitePaymentReliabilityTest.php), [WebsiteRewardRehearsalTest](../../tests/Feature/ManagedWebsite/WebsiteRewardRehearsalTest.php), [SelfServiceWebsiteTrialTest](../../tests/Feature/ManagedWebsite/SelfServiceWebsiteTrialTest.php), [WebsiteRetailStorefrontTest](../../tests/Feature/ManagedWebsite/WebsiteRetailStorefrontTest.php), [WebsiteShippingPlanTest](../../tests/Feature/ManagedWebsite/WebsiteShippingPlanTest.php), [WebsiteShipmentLifecycleTest](../../tests/Feature/ManagedWebsite/WebsiteShipmentLifecycleTest.php), [WebsiteInboxTest](../../tests/Feature/ManagedWebsite/WebsiteInboxTest.php) and [WebsiteDomainRelayTest](../../tests/Feature/ManagedWebsite/WebsiteDomainRelayTest.php).
