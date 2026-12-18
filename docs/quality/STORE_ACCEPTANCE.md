# Store acceptance checks · December 17, 2026

[Change set](https://github.com/johncollinsgit/TimberLine/pull/840) · [29 Branches](BRANCH_RETEST.md) · [Earlier checkout and fulfillment checks](CHECKOUT_RETEST.md)

**The scoped local reruns passed.** The results below use saved fictional records and isolated databases. No live charge, label, customer message or provider switch was used. A connected pilot and a first-time merchant study are still required.

## What the team observed

| Workflow | Evidence |
| --- | --- |
| [First store](STORE.md) | Two fresh touch-browser runs saved a product, edited it, reloaded it and reached private preview. Automated times were 19 and 24 seconds. The signup action is visible at 320 × 640. A short viewport no longer places the save control over the description. |
| [Themes and URLs](SITES.md) | ZIP import, restore and a second URL change preserved the public business name, the current $83 free-shipping threshold, the original page count and the live URL redirect. The intermediate private URL stayed at 404. |
| [Store and add-on billing](BRANCHES.md) | Eleven new denial cases now pass. Both standalone and bundled add-on checkout enforce finance access, plan restrictions and provider price consistency. Old agreements are unchanged. The MySQL-only trial clock and both frozen quote versions passed. |
| [Payments and rewards](PAYMENT_RETEST.md) | A refund retry with different UUID capitalization had refunded $10 instead of $5. One request now produces a single refund. Disputed or incompletely itemized charges cannot create premature rewards. Contradictory payment data holds stock and fulfillment for review. |
| [Carrier and fulfillment](SHIPPING_RETEST.md) | A simulated signed payment and carrier sequence reached a delivered receipt with one purchase of postage and four distinct notices. Timeouts recover without a second buy. Cancelled orders, replaced labels and unresolved payments restrict staff actions. |
| [Team Work and Documents](BUSINESS.md) | Retested handoff, interrupted uploads, relogin, role loss and attachment protection. A failed second file no longer leaves the first file in storage. |
| Advanced Diagnostics | A 5,001-row report matched the complete CSV in order, including page 137. Other tenants, mismatched profiles, dry runs and private message contents were excluded. |

## Shopper and merchant sessions

- A real local contact form submission in WebKit reached the merchant inbox. A Chromium merchant replied and reloaded the conversation. One answer reached the isolated recipient capture. The [separate SMTP tests](MESSAGING_RETEST.md) also cover dropped acknowledgments.
- A Chromium shopper saved a product. A WebKit shopper signing into the same fictional account using a separate captured link saw and removed it. Before the fix the second browser got HTTP 429 because several endpoints shared an allowance. Each email-link request still counts toward the original five per minute.
- A shopper with a seeded paid and fulfilled purchase submitted a review. A logged-out browser saw no review before approval. A merchant published, hid and republished it. The public page showed the review without the buyer email or order number.
- A changed email invalidates the Store session for account, order and profile access. A link must be claimed once. Mail overrides, log delivery and cancelled sends cannot leave usable sign-in links. The confirmation page requests no storage, indexing or referrer transmission.
- For an uncertain reply, the owner or an admin can check the message ID after five minutes and record provider evidence. Confirmation uses the original saved reply. Confirmed rejection permits a separate deliberate send. Saving a review never sends mail. Quote matching reads the latest locked record before updating attribution.
- The customer, workspace, seed order, sessions, private links and mailbox were removed. A separate MySQL check found zero tenants, users, orders and payments before shutdown.

## Retest record

These runs overlap. Do not add them together. The seven in-memory-only website journeys ran in SQLite. All three MySQL-only subscription and trial cases ran on disposable MySQL. The Team Work rollback test now uses a real MySQL failure without a trigger that would commit fixture data.

| Local run | Passed | Assertions |
| --- | ---: | ---: |
| MySQL commerce, shipping, notifications, diagnostics and customer tools | 417 | 3,269 |
| MySQL payment, wishlist, shipping, label and tracking follow-up | 318 | 2,532 |
| MySQL trial, subscription, hosted billing, Team Work, operations, shopper and Inbox | 184 | 1,585 |
| SQLite account, Inbox, storefronts, reviews, themes and website journeys | 133 | 1,876 |
| SQLite final quote attribution, Inbox, connected sites, orders and payment | 180 | 1,772 |
| SQLite Advanced Diagnostics | 12 | 121 |
| SQLite Team Work rollback and handoffs | 24 | 208 |
| Modern Forestry regressions | 183 | 959 |
| Browser journeys, retail controls, shipping and wallet behavior | 21 | — |

Laravel Pint passed on 39 PHP files. The views and route cache compiled successfully. These checks do not validate external provider settings, Linux-only checks, physical devices or a production release. No comparative speed claim is supported by automation alone.
