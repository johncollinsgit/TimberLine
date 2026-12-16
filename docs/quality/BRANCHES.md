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

## Limits

These tests did not verify provider prices, payment, webhook fulfillment, live approval, real email delivery or physical phones. Direct hosted billing endpoints and plan rules were unchanged. The assisted review route covers setup-fee products in this directory only. A provider-side setup-fee implementation and direct-endpoint safeguards still need billing review before self-service setup-fee checkout can be advertised.
