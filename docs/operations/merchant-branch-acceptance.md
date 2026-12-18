# Merchant Branch acceptance · 17 December 2026

**419 local cases passed across 36 suites after retesting.** The 29 rows below cover the public catalog, signed-in directory and separate offers. Each row is partial for live acceptance. The counts describe selected suite coverage, including supporting setup and permission checks. They do not certify every claim, device or provider.

The tests used isolated SQLite databases, fictional fixtures, separate storage tokens and simulated integrations. The Team Work retest confirmed that a conflicting resource command receives 404 and leaves the task untouched. Trajectory's signed-event fixture passed after pointing OpenSSL at the PHP installation's bundled configuration.

| Branch | Passed | Suite names | Local evidence | Still to verify |
| --- | ---: | --- | --- | --- |
| Website | 4 | WebsiteTrialCatalog | Private product, photo, expiry and capacity | Owned domain and real sale |
| Customers | 24 | ConnectedCustomerProfile, CustomerCommerceSnapshot | Linked purchases, totals, balances and identity | External identity sync |
| Rewards | 19 | WebsiteRewardRehearsal, CandleCashDailyRedemptionLimit | Discount and return arithmetic, wallet rehearsal and daily caps | Verified shopper redemption and a live return |
| Reviews | 11 | WebsiteProductReviews | Verified submission, owner moderation and public visibility | Production submission and moderation |
| Wishlists | 14 | WebsiteWishlist | Private saves and one-use sign-in links | Two physical devices |
| Messaging | 16 | WebsiteInbox | Inquiry, reply, consent and staff reassignment | Real inbound thread and triggered notices |
| Field Service | 16 | FieldServiceWorkspace, FieldResourceOperations, MaterialEvidence | Create jobs, deploy crews and record material photos | Field use on a physical phone |
| Everbranch Billing | 15 | DirectStripeInvoice | Drafts, payment events, ACH state and invoice voids | Approved collection and receipt |
| Class Scheduling | 12 | FrontYardFoodsScheduling, OperationalBranchJourney (1) | Last seat, duplicate signup, cancellation and reminder suppression | Live reminder delivery |
| Birthdays | 7 | BirthdayRewardEngine | Annual limit, claim window and catch-up | Scheduled delivery |
| Lead Capture | 13 | ConnectedWebsite | Idempotent inquiry intake and identity matching | External embedded form |
| Campaigns | 4 | MarketingCampaignWorkflow | Draft editing, audience links and consent | Approved delivery |
| Reporting | 8 | SalesChannelSummary, AnalyticsTimeComparisonFramework | Sales totals and period comparisons | Provider reconciliation |
| Advanced Diagnostics | 12 | AdvancedDiagnostics | Redacted delivery report and filtered multi-page CSV | Production-scale load |
| Integrations | 7 | IntegrationConnection | Account selection, storage and uniqueness | Provider reconnect and expiry |
| QuickBooks | 15 | QuickBooksApiSync | Import, field preservation and simulated sync | Authorized sandbox company |
| Documents | 3 | OperationalBranchJourney (3) | Retry, private retrieval after session reset and deletion | Cloud storage and phone upload |
| Automations | 15 | WorkflowStudioV2EndToEnd, AutomationRunWorkflowsCommand | Delayed workflows, receipt reuse and calendar mapping | Calendar and order callbacks |
| SMS | 21 | MarketingSmsExecutionAndAttribution | Consent, execution and attribution | Approved sender and handset |
| AI | 17 | ShopifyEmbeddedAiAssistant | Recommendation to editable draft, access and approval | Live output quality and cost |
| Bulk email | 38 | MarketingCampaignHtmlApproval | HTML approval, content changes and send retries | Approved delivery |
| Subscriptions | 19 | SubscriptionMembershipReview | Membership review, replay and original billing authority | Provider changes and billing |
| Additional Channels | 9 | AdditionalShopifyChannels | Shopify connection, rechecks and disconnect | Live sandbox OAuth |
| Wholesale Operations | 11 | WholesaleReportingSnapshot | Net orders, customer boundaries and reporting periods | Provider order sync |
| Accounting Command Center | 9 | AccountingCommandCenter | Reopen, repeat close and audit rollback | Real ledger reconciliation |
| Email | 7 | TenantMailbox | Domain ownership, transport checks and mailbox grants | Inbound and outbound delivery |
| Team Work | 24 | TeamWork | Assignment, completion, reopening and access | Multi-person use |
| Trajectory | 30 | TrajectoryIntegration | Signed events, allocations and review conflicts | Live source and scheduled sync |
| Markets & Makers | 19 | MakerMarketPlan, MakerProfilesAndAdvertising | Market participation, plan updates and maker visibility | Settlement and pickup |

To reproduce, append `Test.php` to each suite name and select the matching files under `tests/Feature` in Pest. Run `OperationalBranchJourneyTest.php` once. Its first case covers class signup and the remaining three cover document handling. For concurrent runs give each process a unique `TEST_TOKEN` and compiled view directory.

The separate `BranchMenuAndBillingTest.php` regression checks that the paid Store owner can reach purchase reward settings directly. The directory reports paused earning when rollout is disabled. The shortcut does not activate rewards, change a price or send an email.

The 36 suites above recorded 3,836 passing assertions. A separate run of `branch-settings.spec.ts` passed all 26 Chromium and WebKit checks, including 390, 820 and 1440 pixel layouts, menu permissions, purchase review and search recovery. Those browser checks used synthetic rendered pages and intercepted form submissions. Payment, delivery and cancellation still need provider confirmation.
