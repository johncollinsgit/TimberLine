# Store checkout retest

December 16, 2026 · [Everbranch change set](https://github.com/johncollinsgit/TimberLine/pull/840)

## December 17 provider retest

An isolated, in-memory Everbranch store used a temporary EasyPost Test key. A simulated paid order entered the shipping service. Stripe did not process that payment.

- The packing quote endpoint returned 11 test rates. Three USPS options qualified in the store. Ground Advantage cost $8.35 in this test. A change to the destination ZIP invalidated the quote.
- EasyPost completed a street name and added ZIP+4 after issuing the label. The original code rejected the response. The retest accepted the correction on the same delivery-verified USPS address. The buyer’s order retained the original address. A retry returned the same label with one purchase request and verified its linked tracker. Fulfillment remained open.
- EasyPost accepted an unused-label refund request. The app retired the label and obtained a replacement quote without purchasing another label. Final refund confirmation, signed webhook delivery and physical handoff remain open.
- All 82 shipment lifecycle cases passed, including 19 new regressions. An overlapping eight-suite run passed 419 checks. These local suites use simulated provider responses.
- SendGrid accepted 15 sample messages in sandbox mode. The configured SMTP transport authenticated over TLS, and the sender domain and DKIM records matched. The deployed Store mailer then sent a fictional receipt and inquiry reply to an approved business mailbox. Both reached the inbox and passed SPF, DKIM and DMARC. The receipt showed $31.13 with a direct link to the public homepage. No customer or order was created. Automated private links and inbound routing remain unverified.

## December 16 browser run

**16 test checkouts produced 16 payments and 16 distinct order confirmations.** The browser sessions used a fictional store on a local server. Test responses replaced the card and carrier services. The application handled the requests, signature checks, database writes, inventory and receipts.

## What the shopper and merchant saw

- Six orders used pickup, three used local delivery and seven used shipping. Staff completed one pickup and one delivery. The shopper could reopen each receipt to see the handoff. Each transition queued one update.
- The selected Fern variant fell from 60 to 44 units. The other variant stayed at 60. Replaying the signed payment event did not duplicate purchases, stock changes or confirmation records.
- A $24 mug plus $5.25 test postage and $1.88 simulated tax produced a $31.13 receipt. Editing the apartment number required a fresh quote. An expired quote could not authorize checkout.
- The two designs share a checkout form. The cart offers the enabled delivery methods, keeps valid input after a failed submission and shows the selected variant on the receipt. Cart edits and rate requests have separate limits so they cannot exhaust the first checkout attempt.
- Switching themes had disabled shipping. Another stale save could reset the merchant’s free-shipping threshold. The editor now reads the current draft, preserves the private carrier settings and keeps them out of published versions. A regression test keeps the threshold at $83 through a theme change and publication.
- The temporary store, orders and checkout sessions were removed. The separate MySQL database had zero businesses, users, orders and payments before shutdown.

## Test results

These runs overlap. The browser count includes four Shop Pay state tests.

| Scope | Passed | Assertions |
| --- | ---: | ---: |
| Checkout, fulfillment, notifications and storefronts on SQLite | 620 | 4,539 |
| Commerce on MySQL | 432 | 3,305 |
| Themes, shipping, editor and storefronts on SQLite | 209 | 2,090 |
| Shipping, storefront and theme follow-up on MySQL | 111 | 924 |
| Chromium, WebKit and Shop Pay | 20 | — |
| Modern Forestry regression suite | 183 | 959 |

[Payment evidence](PAYMENT_RETEST.md) covers incomplete charges, disputes, refunds and retries. [Shipping evidence](SHIPPING_RETEST.md) covers rate changes, label purchases, lost responses, tracking and cancellation. [Messaging evidence](MESSAGING_RETEST.md) includes seven tests with a local SMTP listener. It captured the rendered replies and order notices, including a disconnect after receipt. A retry could not send a duplicate.

## What still needs a verified pilot

| Check | Remaining evidence |
| --- | --- |
| Payments | A connected Stripe test account, hosted checkout, signed provider delivery, provider tax totals and recorded refunds |
| Shipping | Signed EasyPost webhook delivery, final refund confirmation and a physical carrier scan |
| Email | Delivery from an actual test order, private link verification and a customer reply back into the Store inbox |
| Mobile | Physical iPhone and Android checks for touch, keyboards, autofill and provider handoff. Windows WebKit rendered variable font weights inconsistently in a separate font check. |
| Usability | Timed first-time merchant sessions using the same task on Shopify and Everbranch |

The December 16 run used no live charges, external mail, postage purchases or production feature switches.
