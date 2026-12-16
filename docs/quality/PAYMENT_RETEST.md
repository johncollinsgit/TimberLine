# Store payment retest

## Scope and limits

The approved local test configuration contained no populated Stripe variables or sandbox credentials. No provider account was contacted. Tests ran in Laravel on SQLite in memory with fictional businesses, local test configuration, array mail, simulated payment endpoints, a dedicated `TEST_TOKEN=eb_payment_retest` and isolated compiled views. The tests exercised request signing, routing, the checkout transaction, persisted order and stock records and retries. They do not establish hosted-checkout behavior, tax accuracy for a real address, actual Stripe event subscriptions or delivery, real settlement, bank payouts or MySQL concurrency.

## Reproduced failures

- A direct charge showed a full $21.37 refund before the first paid event. The refund list was unavailable. The order still became paid and eligible for pickup.
- A paid session could override contradictory evidence from the expanded charge. A later charge refund or dispute could leave an unfulfilled order eligible for pickup.
- Ordinary USD card checkout accepted a $0.49 total, below the $0.50 floor already enforced for invoices and Store reward redemption.

## Changes and regression evidence

[WebsitePaymentService](../../app/Services/ManagedWebsite/WebsitePaymentService.php) checks the expanded charge against the original payment intent, currency, mode, captured amount and payment status. A charge event triggers a fresh read of the saved checkout. Refund balances and credit restoration still depend on confirmed provider refund records. A newly observed refund or dispute blocks fulfillment and new refund requests pending reconciliation. A confirmed full refund releases an uncommitted reservation. It does not put already sold stock back on the shelf.

[WebsiteCheckoutService](../../app/Services/ManagedWebsite/WebsiteCheckoutService.php) and [WebsiteRewardRedemption](../../app/Services/ManagedWebsite/WebsiteRewardRedemption.php) use the same USD card minimum. Rejected checkouts leave no customer, order, payment or stock hold. A $0.50 pickup checkout reached the simulated provider.

[WebsitePaymentReliabilityTest](../../tests/Feature/ManagedWebsite/WebsitePaymentReliabilityTest.php) posts signed JSON to the real Store webhook route. The new direct-account scenarios checked the following outcomes.

| Case | Observed result |
| --- | --- |
| Wrong signing secret, wrong connected account or mismatched payment mode | No accepted payment or processed event. |
| Failed provider read, retry of the same event and delayed expiry | A single payment and stock deduction. The canonical read supplied $1.37 tax on $20.00 merchandise. |
| $5.00 partial refund, lost response for the final $16.37, repeated refund and checkout events | Exactly $21.37 refunded, two distinct refunds, no restock and no second sale. |
| Full refund before payment confirmation and a failed refund-list read | Pickup blocked during uncertainty. The next signed retry released the hold, left one item available and recorded zero sale movements. |
| Charge currency, capture amount, intent, paid state, capture state, mode or excessive refund mismatch | Payment review with the original stock hold intact. |
| Later refund or dispute on a previously accepted direct payment | Duplicate events preserved the block. Confirming the partial refund permitted only the remaining balance to be refunded. Disputes require staff review. |

## Results

The two disjoint runs passed 202 tests with 1,812 assertions. WebsitePaymentReliabilityTest passed 121 tests with 1,180 assertions. WebsiteInvoicePaymentTest, WebsiteRewardRehearsalTest, StoreMerchantJourneyTest, WebsiteCommerceSafetyTest, WebsiteCommerceOperationsTest and WebsiteShopPayCheckoutTest passed 81 tests with 632 assertions. The final change to route charge events through checkout readback was verified by the payment reliability run. Pint passed on all five touched PHP files and the scoped whitespace check passed. Dedicated test views and the empty merchant fixture directory were removed.

## Follow-up on missing charge data

With an incomplete paid checkout response, the previous implementation could approve a payment and consume stock before the refund list failed. Native Stripe checkout now requires an expanded charge with a valid identifier, matching intent, USD amount, capture and mode evidence, plus typed refund and dispute fields. Missing, empty, ID-only or partial expansion returns HTTP 502 so delivery can retry. The original hold and payment are preserved. A complete response containing contradictory values enters payment review. Settlement fee and balance transaction data may arrive later. This rule affects native card checkout only.

The [shared test fixture](../../tests/Support/WebsiteStripeFixture.php) now supplies the expanded charge. The updated payment reliability suite passed 135 tests with 1,295 assertions. The related invoice, commerce, Shop Pay and shipping suites passed 144 tests with 773 assertions. A subsequent focused run of 22 tests with 158 assertions overlaps the payment suite and includes an additional test preserving an already verified receipt across missing charge data. The isolated follow-up used `TEST_TOKEN=eb_charge_verify`. No Stripe calls were made.

## Remaining checks

A genuine Stripe test-mode handoff requires independently authorized sandbox credentials, a connected test merchant and endpoint signing configuration. Confirm the connected endpoint sends the relevant charge and dispute event types. The local tests exercise receipt of those events and cannot verify provider-side subscription settings. No account configuration was changed.
