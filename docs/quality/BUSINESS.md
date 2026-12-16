# Business and premium Branch verification

The tests below used isolated SQLite in memory, fictional records, a separate compiled-view path per run, array mail, simulated provider responses and `TEST_TOKEN=eb_multi_new`. No production accounts, payments, messages or provider operations were used. The counts refer to local application behavior.

## Accounting recovery

[MonthlyCloseService](../../app/Services/Accounting/MonthlyCloseService.php) previously overwrote a completion timestamp on a repeated PUT, left an item completed if its audit event failed and followed a malformed cross-workspace link to the wrong period. All three cases failed in [AccountingCommandCenterTest](../../tests/Feature/Accounting/AccountingCommandCenterTest.php) before the fix. The service now locks the workspace period before reading the current item. It commits status, audit and counts together, ignores repeated same-state transitions and returns only items belonging to that workspace.

An authorized owner opened a dashboard with a saved, fictional QuickBooks snapshot, completed every task through the update route, reloaded the full count and reached `ready_for_owner`. Repeated completion preserved the timestamp and audit count. Reopening twice produced one reopening event and restored the open count. The saved ledger snapshot was unchanged. A simulated audit failure rolled back the status and allowed a single clean retry. A member, another workspace's task and an item linked to the wrong period were denied. MySQL concurrent writes and a live ledger close remain unverified.

## Customer subscription handoff

[SubscriptionFoundationTest](../../tests/Feature/Subscriptions/SubscriptionFoundationTest.php) posted a one-month pause request through the authenticated mobile API. The authorized merchant's signed embedded page showed the latest action as a pause request recorded for review. The saved details remained encrypted, the contract stayed unchanged and no billing attempt was created. Revoking workspace membership produced a 403 on the next signed page request. The HTTP fake recorded zero outgoing requests.

## Coverage by Branch

All test names below are under `tests/Feature`.

| Branch | Local evidence | Remaining boundary |
| --- | --- | --- |
| Everbranch Billing | TenantPaymentsReadinessTest, PublicWebsiteInvoiceTest and WebsiteInvoicePaymentTest exercised approval gates, issued-version acceptance, protected links, discounted deposit and balance, stock committed once, lost checkout responses, uncertain refunds and replay. DirectStripeInvoiceTest covered platform-issued invoices. FieldServiceInvoicePreviewTest covered mobile previews. | Issuing a branded merchant invoice to a real recipient and collecting a real payment were outside this run. |
| Subscriptions | SubscriptionMembershipReviewTest, SubscriptionModuleTest, SubscriptionFoundationTest and SubscriptionProviderSurfacesTest checked membership review, scoped contract evidence, mobile eligibility, stale and revoked access, encrypted events, duplicate webhooks and blocked checkout. | The embedded view only lists the latest event for up to 100 active Candle Club contracts. Provider-side changes, successful private-file apply on Linux and comprehensive request history remain unverified. |
| Accounting Command Center | AccountingCommandCenterTest exercised the complete checklist cycle, failed audit recovery, role denial, malformed links and separation of operational data from the ledger. | Read-only evidence from a synthetic saved snapshot. No ledger writes or final owner sign-off. |
| Wholesale Operations | WholesaleReportingSnapshotTest and EmbeddedWholesaleOperationsTest checked the qualified account list, customer detail, net payment timing, pagination, stale history, same-tenant retail denial, missing mapping and audited manual classification. | Real Shopify data freshness and live merchant sessions remain unverified. |
| Team Work and Teams wholesale | TeamWorkTest, TeamWorkspaceSwitchTest and TeamMobileWorkspacesTest exercised assignment, completion, reopen, comments, replay, workspace switching, mobile discovery and revocation. TeamOperationsTest checked entitled wholesale area creation, denied financial access, version conflicts, failed reads and cross-workspace ownership. PremiumProductSummaryTest checked the separate entitlement display. | Two simultaneous physical devices and real connected data sources were outside this run. |
| Trajectory | TrajectoryIntegrationTest and TrajectoryScopeEndpointsTest checked signed imports, account filters, cross-space boundaries, atomic failed pagination, goal reserves capped at the remaining target, non-posting simulations and undo. | Native goal progress after a newly synced transaction still needs a physical-device check. |

## Test runs

The four non-overlapping final groups passed 396 tests with 2,688 assertions across 19 feature suites.

- Billing and invoices passed 87 tests with 636 assertions.
- Team Work, mobile discovery, workspace switching, Trajectory and premium summaries passed 108 tests with 788 assertions.
- Accounting, subscription provider surfaces and Team Operations passed 75 tests with 594 assertions.
- Wholesale, subscription membership, request and module suites passed 126 tests with 670 assertions.
- Pint passed for the changed service and both changed feature suites.
