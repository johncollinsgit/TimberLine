# Markets & Makers · Shopify submission checklist

[Pilot checklist](../markets-and-makers/launch-checklist.md) · [Mac handoff](../../START-HERE.md) · **December 21, 2026**

**Submitted.** Shopify acknowledged the App Store submission. Keep the review and protected customer data decision open until Shopify confirms each one. Preserve the existing submission and review environment. The retail inventory connection for studio pickup is independent.

In Chrome open [Shopify Partners](https://partners.shopify.com/) with the Evergrove Software organization. Choose **Markets & Makers** (public Partner app, handle `markets-makers-1`) and open **Distribution → App Store**. Use the same app in the [Dev Dashboard](https://dev.shopify.com/dashboard) for versions, logs and protected customer data. Version 3 targeted the isolated review environment. Keep the separate QA registration and retail storefront intact.

## Previously verified in the review environment

| Area | Verified result |
|---|---|
| Install and open | The embedded channel opened from a development shop, including on return from plan selection. |
| Reviewer access | A fresh reviewer sign-in succeeded. Use Shopify's private reviewer fields for account access. |
| Product sharing | Connected Juniper Clay Studio, browsed products, selected a $20 test item and saw one shared product in Shopify. Its shopper page and the sales statement opened. No order was placed in this test. |
| Disconnect | The owner disconnected the development shop. Shopify offered a new connection, the product page became unavailable and the review database showed zero connected installations, visible products and saved catalog snapshots. |
| Catalog upkeep | The five-minute development-shop refresh retrieved 23 variants and left all unselected options private. Confirm again after agreement acceptance. |
| Listing | A 30-second promo and a 3:41 reviewer walkthrough persisted after reload. The earlier image recommendation cleared. |
| Privacy intake | Signed synthetic data access, customer deletion and shop deletion requests returned HTTP 204. An invalid signature returned 401. The synthetic queue was reviewed and closed. The local request drill also verified duplicates, retrieval, scoped deletion and replay safety. |

**The review account is for catalog testing.** The seller’s **Test Shopify** button checks paid-sales readiness and cannot pass with billing disabled. The walkthrough shows a separate development-store purchase and refund. It does not prove automatic billing on this release.

## Pricing and billing

The published `markets-makers` plan has no monthly fee. The sales commission meter `markets_makers_commission_cent` charges $0.01 per unit, one unit per cent of calculated commission. The [seller fees](https://marketsandmakers.com/seller-fees) cover eligible merchandise at 10% standard or 7.5% while a verified Everbranch Retail fee benefit is active. As of December 17, 2026, Modern Forestry uses the **standard 10%** rate. Its Retail catalog connection stays active. Exclude shipping and tax, account for card processing separately and reduce commission for merchandise refunds.

| Example | Standard 10% (Modern Forestry) | Active Retail benefit 7.5% |
|---|---:|---:|
| $40 merchandise sale | $4.00 | $3.00 |
| $10 merchandise refund | −$1.00 | −$0.75 |
| Net commission | $3.00 | $2.25 |

The Partner development store approved the free test subscription and returned to the app. The temporary, owner-approved Partner API client confirmed the subscription and was revoked. The development subscription has zero effective charges. A zero-priced test entitlement cannot authorize live billing.

- [x] Verified the Partner API check against 2026-10 and the [migration checklist](https://shopify.dev/docs/apps/launch/billing/shopify-app-pricing/migrating-to-shopify-app-pricing). No public or private legacy plans were configured.
- [x] The $20 test sale and refund restored inventory from 3 to 2 to 3. The local commission went from $2 to zero. In the [billing event log](https://dev.shopify.com/dashboard/255342948/apps/461063225345/logs), the corresponding +200 and −200 test events each showed SUCCESS once, net zero. Exact retries on the 2026-10 endpoint returned 202 without additional ledger entries. Test orders are deliberately excluded from the commercial worker.
- [x] Enabled Shopify App Pricing and saved the English listing. Verified one public plan, the invoice name, Sales commission, both rates, refunds and the seller fees URL on reload. No outside billing approval was claimed.
- [x] Automated tests with simulated provider responses cover the signed checkout-to-worker path, duplicates, rate eligibility, stale proof and reversals. These tests do not establish actual settlement.
- [ ] Before paid activation, use an approved, securely managed production Partner credential and verify the real shop, app, cycle, currency, no trial or discount and exact $0.01 meter. Reconcile an actual statement before treating an event as collected revenue. Never reuse test credentials.

## Protected customer data

[Shopify’s form](https://dev.shopify.com/dashboard/255342948/apps/461063225345/settings/protected_customer_data) requests Level 1 app functionality only. Leave name, address, phone and email access unrequested. Six verified answers persisted after reload on December 17. Check the dashboard for current status before changing or submitting the draft.

| Question | Evidence and next check |
|---|---|
| 1. Minimum data | Use order and refund references for attributed checkouts. Drop unrelated notifications. Request no additional customer fields. |
| 2. Merchant disclosures | [Privacy notice](https://marketsandmakers.com/policies/privacy#shopify) and [agreement](https://marketsandmakers.com/policies/merchant-data) describe store linking, receipts, fees and optional video reporting. |
| 3. Purpose limits | The business owner confirmed service-only use, with no sale or unrelated advertising. Check any new recipient or purpose before deployment. |
| 4. Agreements | The authorized owner must accept the exact version for each store. A stale or absent agreement pauses access, while disconnection stays available. Verify the signed receipt in Shopify settings. |
| 5. Consent | Reporting starts off. Verify opt-in, withdrawal, a 30-minute expiry and Global Privacy Control. Marketing and SMS consent are independent. |
| 6. Opt-out | The owner confirmed customer choices are honored and Shopify customer data is never sold. |
| 7. Automated decisions | Not applicable. The owner confirmed there are no automated decisions with legal or similarly significant effects. |
| 8. Retention | Follow the [30-day workflow](#privacy-operations). Verify daily cleanup, backup rotation and closure of real requests. |
| 9. Encryption | Verify client HTTPS, production local socket, encrypted sessions and protected fields. Require evidence for disk, logs, temporary files, snapshots, encrypted backup transfer and storage. Restricted listing and seven daily backups alone do not prove encryption. |

### Privacy operations

John Collins owns access and erasure through [Markets & Makers support](https://marketsandmakers.com/help). Check the restricted privacy queue daily, including the review installation while active. The scheduler reports counts only. Resolve Shopify requests within 30 days of receipt or sooner if required. Escalate unresolved cases by day 25.

1. Verify the signed topic, exact shop, request and entitlement to the response. Use the protected summary for matching. Never paste identifiers, keys or request contents into logs or support tickets.
2. Match only this store’s channel checkouts using `ChannelPrivacy::orderReferences` and the encrypted snapshot domain. Include related receipts, payment events and corrections. Check membership, support records and service providers where applicable. A customer ID alone may require confirmation from the merchant.
3. Return the minimum verified data securely or remove the requested data. Resolve open fulfillment, disputes and required financial records individually. Record a legal basis, expiry and responsible owner for every exception. Delete unnecessary identifiers within 30 days of the last required activity. Review retained agreement records on shop redaction and clear them when no longer required.
4. On completion use the event model to record completed status. It clears the store, order and customer lookup fields, stamps review time and retains the delivery fingerprint to suppress retries. Confirm by replay in an isolated test environment. Never close an unresolved request just because it is old.
5. The daily `marketplace:shopify-channel-privacy` task limits abandoned checkout and processed event data. It leaves paid or unsettled orders and failed items for review. Check the daily job, purge aged logs and rotate backups within 30 days. Reapply erasures in isolation before restoring service.

[Shopify’s protected data requirements](https://shopify.dev/docs/apps/launch/protected-customer-data#requirements) explain when each control applies. No actual customer data was used in the review tests.

## Final review

The earlier local self-review covered 45 checks, with 37 likely passes and eight items to investigate. The focused test suite passed 117 tests with 2,168 assertions at `843e8299`. Those results cover a subset of the [App Store requirements](https://shopify.dev/docs/apps/launch/shopify-app-store/app-store-requirements). See the [combined build results](../../START-HERE.md#four-failing-tests) before using those numbers.

- [x] Reinstalled the QA store with third-party cookies blocked and tested disconnect. Repeat the connection after the owner accepts the current data agreement.
- [x] Verified a full scheduled refresh on the development shop with unselected products private.
- [x] Development billing, ordinary purchase and refund were rehearsed. A separate two-unit cart reached ordinary checkout at $40. No supported wallet was returned.
- [ ] On the [Partner development shop](https://admin.shopify.com/store/evergrove-makers-partner-qa/settings/payments), finish Shopify Payments setup, verify test mode and Shop Pay eligibility, then check the express handoff and return to the original bag. Leave the retail shop in its existing mode.
- [ ] Verify signed privacy callbacks and complete the manual follow-up workflow. Resolve pricing and all applicable privacy questions before confirming the final requirements.
- [ ] Rehearse the entire reviewer journey against the listing, test account and current version. Confirm that the intended registration, callback URLs and webhook destinations match the environment.
- [x] Record Shopify’s submission acknowledgment.
- [ ] After review and data approval, verify the production channel install, billing consent, inventory restoration, commission on the invoice, actual Partner payout and fee reversal before enabling hosted sales.

The [review changes in #841](https://github.com/johncollinsgit/TimberLine/pull/841) are already in the handoff branch. Follow the repository's protected release process for the public site.
