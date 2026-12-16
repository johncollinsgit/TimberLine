# Store checkout retest

December 16, 2026 · [Everbranch change set](https://github.com/johncollinsgit/TimberLine/pull/840)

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
| Shipping | EasyPost test credentials, an actual test rate and label, provider tracking and a confirmed void or refund |
| Email | An authenticated test sender and controlled mailbox to check routing, delivery, links and sender authentication |
| Mobile | Physical iPhone and Android checks for touch, keyboards, autofill and provider handoff. Windows WebKit rendered variable font weights inconsistently in a separate font check. |
| Usability | Timed first-time merchant sessions using the same task on Shopify and Everbranch |

No live charges, external mail, postage purchases or production feature switches were used.
