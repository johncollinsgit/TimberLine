# Branch directory and purchase review

Checked December 16, 2026 in an isolated local build with fictional workspaces.

## Changes

- A full-width category picker replaces the partly visible row on phones. It lists only categories available in the selected tab. Search clears immediately on a tab change. A delayed input previously hid pending requests.
- The directory distinguishes ready, setup, included, optional, limited and pending tools. Members can review guides without seeing purchase or activation controls. Four upgrade links that returned to the same directory now open a workspace-specific plan review request. A submitted request returns to its pending card.
- Product pricing and workspace selection carry through to the right next step. Account owners can review eligible recurring purchases. The directory checks the persisted billing plan key, enabled add-ons, configured recurring lookup and checkout readiness. A setup fee, absent mapping or plan mismatch leads to an assisted review where permitted. The existing hosted add-on flow contains a recurring line only.
- Assisted requests keep the selected Branch or named premium software and ask for a short note. Generic custom requests keep their existing form. A request does not start a subscription.

## Evidence

- 39 tests passed with 641 assertions across BranchSettingsTest, MarketingModuleStoreControllerTest, BranchMenuAndBillingTest, ModuleAppStoreProductizationTest and CustomModuleRequestWorkflowTest. SQLite in memory exercised owner and member access, tenant isolation, matching or missing billing mappings, setup fees, Store package conflicts, approved request paths and a pending legacy upgrade. No provider checkout or outbound delivery occurred.
- 26 Playwright cases passed using the branch-settings.spec.ts assertions in Chromium and WebKit. The local harness served test HTML and static resources through route interception. Fixtures covered owner, member, premium rollout and unknown access. Tests exercised keyboard focus, cancellation, price review, mobile search and filtering.
- Additional checks at 320, 390, 820 and 1440 CSS pixels in both engines found no horizontal document or tab overflow. The SMS review link preserved the workspace and selected tool. Pending and member guides exposed no submit action. No browser POST or script error occurred.

## Final retest

With browser fixture export enabled, 71 tests passed with 1,149 assertions across the Branch tests and the adjacent catalog, commercialization, hosted billing and fulfillment suites. All 26 browser tests passed again. New Additional Channels purchases now require review. An eligible legacy workspace received a request action and a direct checkout attempt returned no URL or entitlement. Existing agreements were unchanged. The Advanced Diagnostics description now covers the verified customer email troubleshooting task.

See the [follow-up verification](BRANCH_RETEST.md) for pickup links, additional stores, diagnostics, subscriptions and cross-Branch behavior.

## December 16 limits

These tests did not verify provider prices, payment, webhook fulfillment, live approval, real email delivery or physical phones. The December 17 follow-up below closes the direct checkout gaps. Setup-fee services still require assisted review.

## December 17 checkout and access retest

- **Store trial and subscription** · 93 local tests passed with 693 assertions across `SelfServiceStandardPurchaseTest`, `SelfServicePurchasePublishJourneyTest` and `SelfServiceTrialTest`. Three native MySQL cases were skipped in this SQLite run. January 31 trials retained $24 after expiry. New trials switched to $39 at midnight Eastern on February 1, 2027. The checkout kept one monthly line and no setup fee. Tests covered pending and paid replays, unverified payments, inactive owners, cancelled subscriptions, renewal reversals, agreement retention and included Branches.
- **Branch checkout** · 121 tests passed with 1,035 assertions across hosted checkout, Stripe confirmation and fulfillment, Branch settings, menu and billing, module productization, embedded storefront readiness, marketing module management and subscriptions. Five of these cases exported temporary browser fixtures. All eleven new negative cases failed before the fix and passed afterward.
- The standalone and plan-bundled add-on endpoints now require an active financial decision maker and a server-approved monthly add-on with no setup fee. SMS and Managed Website require assisted review. Tests rejected changed prices, wrong currency or interval, disabled prices and mode mismatches. Duplicate selections produced one add-on line. Checks ran before session creation and did not grant Branch access on failure.
- No agreement, existing subscription, provider price or production setting was changed. The legacy base-tier pricing rules and historical fulfillment flow remain separate. This pass used simulated Stripe responses. A connected test account is still needed to confirm hosted pricing, election of each add-on, payment, receipt, webhook activation and cancellation against provider records.
