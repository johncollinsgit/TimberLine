# Markets & Makers · Shopify submission checklist

[Back to the Mac handoff](../../START-HERE.md) · **Review snapshot from December 16, 2026**

**Draft.** Shopify's automated common-error checks passed. The English listing still flagged **Pricing plans**, the protected data form had 0 of 9 answers certified, and the final requirements box was unchecked. **Submit for review** was disabled. Live channel billing and checkout remained off. Recheck Shopify before acting on this snapshot.

In Chrome open [Shopify Partners](https://partners.shopify.com/) with the Evergrove Software organization. Choose **Markets & Makers** (public Partner app, handle `markets-makers-1`) and open **Distribution → App Store**. Use the same app in the [Dev Dashboard](https://dev.shopify.com/dashboard) for versions, logs and protected customer data. Version 3 targeted the isolated review environment. Keep the separate QA registration and retail storefront intact.

## Previously verified in the review environment

| Area | Verified result |
|---|---|
| Install and open | The embedded channel opened from a development shop, including on return from plan selection. |
| Reviewer access | A fresh reviewer sign-in succeeded. Use Shopify's private reviewer fields for account access. |
| Product sharing | Connected Juniper Clay Studio, browsed products, selected a $20 test item and saw one shared product in Shopify. Its shopper page and the sales statement opened. No order was placed in this test. |
| Disconnect | The owner disconnected the development shop. Shopify offered a new connection, the product page became unavailable and the review database showed zero connected installations, visible products and saved catalog snapshots. |
| Catalog upkeep | The review copy has a five-minute refresh limited to the test maker and verified development shops. Configuration and an idle run passed. A full scheduled refresh with a connected shop has yet to be observed. |
| Listing | A 30-second promo and a 3:41 reviewer walkthrough persisted after reload. The earlier image recommendation cleared. |
| Privacy intake | Signed synthetic data access, customer deletion and shop deletion requests returned HTTP 204. An invalid signature returned 401. The three synthetic requests were marked for manual follow-up. |

**The review account is for catalog testing.** The seller’s **Test Shopify** button checks paid-sales readiness and cannot pass with billing disabled. The walkthrough shows a separate development-store purchase and refund. It does not prove automatic billing on this release.

## Pricing and billing

The draft `markets-makers` plan has no monthly fee. The sales commission meter `markets_makers_commission_cent` charges $0.01 per unit, one unit per cent of calculated commission. The [seller fees](https://marketsandmakers.com/seller-fees) cover eligible merchandise at 10% standard or 7.5% while a verified Everbranch Retail fee benefit is active. As of December 17, 2026, Modern Forestry uses the **standard 10%** rate. Its Retail catalog connection stays active. Exclude shipping and tax, account for card processing separately and reduce commission for merchandise refunds.

| Example | Standard 10% (Modern Forestry) | Active Retail benefit 7.5% |
|---|---:|---:|
| $40 merchandise sale | $4.00 | $3.00 |
| $10 merchandise refund | −$1.00 | −$0.75 |
| Net commission | $3.00 | $2.25 |

The development shop approved a free test subscription and returned to the app. Shopify logged success for manual +1 and −1 meter events, net $0. Automated order-to-meter billing still needs verification.

- [ ] Check the [Partner API subscription query](https://shopify.dev/docs/api/partner/2026-07/active-subscription) and [pricing migration](https://shopify.dev/docs/apps/launch/billing/shopify-app-pricing/migrating-to-shopify-app-pricing) against Shopify's currently supported version. No Partner API client was available at the last check. Get specific owner approval for any organization-wide **Manage apps** access. Use secure storage and revoke temporary access when finished.
- [ ] Verify `activeSubscription` server-side for the actual shop, plan, billing cycle, currency, unit amount and event handle. Verify trial and discount handling. Keep paid checkout unavailable when proof is missing or stale.
- [ ] Verify the ongoing subscription check and seller flow before any pricing migration. Check the published plan, rate explanation and listing error afterward. Use test billing only during QA.
- [ ] Verify exactly-once commission posting and reversal through the app, including duplicate or delayed webhook deliveries. Record the resulting meter and ledger balances.

## Protected customer data

Open **Settings → Protected customer data** for the Partner app. The draft requested Level 1 access for app functionality. It did not request separate buyer names, addresses, emails or phone numbers. Order access still needs review. Verify every answer with the responsible owner and supporting evidence. Keep private evidence outside Git.

| Shopify question | Evidence | Still needed |
|---|---|---|
| 1. Minimum data | Order notifications are limited to identifiers, update time and note attributes. Refunds include order identifiers. | Check unrelated order attributes and refund IDs processed before the app verifies attribution. |
| 2. Merchant disclosures | The review policy covered Shopify access, checkout, order matching, commissions, video attribution and privacy requests. | Compare the [public policy](https://marketsandmakers.com/policies/privacy) against the review copy. Publish approved, accurate disclosures and verify the listing link. |
| 3. Purpose limits | The code checks store and order references and uses matched receipts for commissions and reporting. | Verify that logs, service providers and analytics use the data only as disclosed. |
| 4. Merchant agreements | The commission terms and a link to the privacy notice are visible. | Supply an applicable privacy agreement or terms covering data handling and evidence of how merchants accept them. No executed agreement was located. |
| 5. Customer consent | A product link can attribute a purchase to a video for 30 minutes. Playback preferences do not establish consent to attribution. | Confirm when consent is needed and test that declining it prevents the relevant processing. |
| 6. Sale or sharing opt-outs | Some reporting uses aggregate data and rotating session identifiers. | Confirm recipients and purposes, document whether this applies, and show enforcement of applicable opt-outs. |
| 7. Automated decisions | No customer eligibility or similarly significant decision was identified in the commission flow. | Confirm the full scope before selecting “Not applicable,” or document the customer’s opt-out process. |
| 8. Retention and deletion | Synthetic tests covered deduplication, lookup minimization and removal of a revoked installation and snapshot. | Check residual identifiers, retention periods, named ownership, access and deletion completion, logs and backups. Verify manual follow-up through completion. |
| 9. Encryption | The review checked HTTPS, session protection and selected encrypted fields. | Verify transport and storage coverage across application data, database connections, identifiers in privacy records, logs and backups. Document controls privately. |

[Shopify’s protected data requirements](https://shopify.dev/docs/apps/launch/protected-customer-data#requirements) explain when each control applies. No actual customer data was used in the review tests.

## Final review

The earlier local self-review covered 45 checks, with 37 likely passes and eight items to investigate. The focused test suite passed 117 tests with 2,168 assertions at `843e8299`. Those results cover a subset of the [App Store requirements](https://shopify.dev/docs/apps/launch/shopify-app-store/app-store-requirements). See the [combined build results](../../START-HERE.md#four-failing-tests) before using those numbers.

- [ ] Reinstall with third-party cookies blocked. Verify owner confirmation, stale uninstall handling, warning recovery, suspension and disconnect.
- [ ] Confirm the five-minute scheduled refresh with a connected development shop. Show that unselected products remain private.
- [ ] Test Shop Pay handoff and ordinary checkout independently. Repeat the development purchase, refund, inventory restoration and commission checks on the combined build.
- [ ] Verify signed privacy callbacks and complete the manual follow-up workflow. Resolve pricing and all applicable privacy questions before confirming the final requirements.
- [ ] Rehearse the entire reviewer journey against the listing, test account and current version. Confirm that the intended registration, callback URLs and webhook destinations match the environment.
- [ ] Record the actual submission status and any outstanding Shopify decision. Track approval, retail installation, subscription proof and seller checkout activation separately.

The [review changes in #841](https://github.com/johncollinsgit/TimberLine/pull/841) are already in the handoff branch. Follow the repository's protected release process for the public site.
