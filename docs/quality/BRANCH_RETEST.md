# Branches, checkout and fulfillment

December 16, 2026 · Private Store release candidate · [Review changes](https://github.com/johncollinsgit/TimberLine/pull/840)

[December 17 acceptance checks](STORE_ACCEPTANCE.md) · [December 16 checkout, shipping, messaging and mobile results](CHECKOUT_RETEST.md)

## Results

Each of the 29 Branch examples has at least one mapped local test suite. All rows below have **partial** end-to-end evidence. The passing counts apply to the named suites. A passing suite cannot establish that every role, customer claim, phone and external connection works in production.

| Run | Passed | Assertions | Scope |
| --- | ---: | ---: | --- |
| Branch coverage | 798 | 6,603 | 56 distinct suites mapped below |
| Checkout and fulfillment | 486 | 3,211 | 18 suites covering payment, stock, refunds, order notices, pickup, freight, labels and shipping |
| Disposable MySQL | 355 | 2,782 | Order screens, payment recovery, refunds, credit, delivery, operations, permissions and integrations |
| Marketplace and Branch management | 111 | 1,847 | Includes fixture exports, route names, permissions and purchase gates |
| Directory browsers | 26 | — | Chromium and WebKit, rendered fixture interactions |
| Markets & Makers browsers | 36 | — | Operator and maker views, mobile navigation, filters and fulfillment paging |
| Modern Forestry | 183 | 959 | Existing customer regression suite |

Runs overlap. Each suite contributes once to the Branch coverage total even when it appears in several rows. Browser checks of the directory and market console use isolated rendered fixtures. No checkout or credit-card authorization is implied by those clicks.

## What changed

- [Checkout and rewards](SALES.md) now reserve eligible credit with stock. Confirmed refunds reverse previously earned credit even during a rollout pause. The tests covered duplicate callbacks, a failed ledger write and a retry. Spending credit requires separate owner approval. Mixed or already-spent credit cases can require review.
- The local handoff flow now records readiness, departure and completion. A pending refund pauses pickup and delivery invitations. A cancelled label stays blocked across later error and pre-transit scans. The delivery destination appears beside the action and on the packing slip. A pickup slip omits the tax address.
- [Class enrollment](OPERATIONS.md) confirms the last seat, honors opt-outs and stops cancelled reminders. Opening a class page no longer consumes a registration attempt. Job files remained accessible after signing in again and were denied outside the workspace.
- [Accounting](BUSINESS.md) keeps audit and close status together across failures and retries. A mobile subscription pause request reached its merchant without changing the contract.
- [Advanced Diagnostics](DIAGNOSTICS.md) exports filtered email failures with private fields removed. [Additional Channels](CHANNELS.md) separates Shopify connections and isolates disconnects. New purchases remain under review.
- The Markets & Makers pickup link now opens the event queue. The location form retains its own POST endpoint. Route caching, view compilation and PHP formatting passed.

## Browser verification with saved orders

A signed-in fictional merchant used local form submissions against a disposable SQLite database. Paid status was seeded. Pickup at 320 pixels in WebKit, delivery at 390 pixels in Chromium and pickup at 1,366 pixels in Chromium retained state across reloads. Each run checked the packing slip and completion. The preparation button fit above the fold and was at least 44 pixels tall. The final browser database had six orders with one fulfillment each. All twelve notification records stayed blocked with no sender configured. The database was removed after inspection. Type appeared lighter in the Windows WebKit simulation than in Chromium. Confirm weight and contrast on an actual iPhone before sign-off.

## Evidence by Branch

Links point to the application tests. Some rows also reference results from the separate runs described above. The final column identifies the next acceptance check.

| Branch | Verified locally | Still to verify | Test files |
| --- | --- | --- | --- |
| Website | Saved trial catalog and preview, including a refresh and private access restrictions. | Domain and live ordering | [WebsiteTrialCatalog](../../tests/Feature/ManagedWebsite/WebsiteTrialCatalogTest.php) · [ConnectedWebsite](../../tests/Feature/ManagedWebsite/ConnectedWebsiteTest.php) · [WebsitePaymentReliability](../../tests/Feature/ManagedWebsite/WebsitePaymentReliabilityTest.php) · [WebsiteShipmentLifecycle](../../tests/Feature/ManagedWebsite/WebsiteShipmentLifecycleTest.php) · [WebsiteOrderNotifications](../../tests/Feature/ManagedWebsite/WebsiteOrderNotificationsTest.php) |
| Customers | Verified customer links, purchase snapshots, scoped history, profile edits and trial limits. | External identity and sync | [CustomerCommerceSnapshot](../../tests/Feature/Marketing/CustomerCommerceSnapshotTest.php) · [CustomerCommerceAccount](../../tests/Feature/Marketing/CustomerCommerceAccountTest.php) · [ConnectedCustomerProfile](../../tests/Feature/Marketing/ConnectedCustomerProfileTest.php) · [MarketingCustomersManagementExperience](../../tests/Feature/Marketing/MarketingCustomersManagementExperienceTest.php) · [WeeklyRecapActivity](../../tests/Feature/Marketing/WeeklyRecapActivityTest.php) · [StoreMarketingAccess](../../tests/Feature/Marketing/StoreMarketingAccessTest.php) · [StoreTrialCustomer](../../tests/Feature/Marketing/StoreTrialCustomerTest.php) |
| Rewards | Opted-in earnings and redemption, daily limits, duplicate events, refunds and ledger rollback. | Real payment and redemption pilot | [SquarePurchaseEffects](../../tests/Feature/Marketing/SquarePurchaseEffectsTest.php) · [CandleCashChannelPolicy](../../tests/Feature/Marketing/CandleCashChannelPolicyTest.php) · [CandleCashDailyRedemptionLimit](../../tests/Feature/Marketing/CandleCashDailyRedemptionLimitTest.php) · [WebsitePaymentReliability](../../tests/Feature/ManagedWebsite/WebsitePaymentReliabilityTest.php) · [WebsiteRewardRehearsal](../../tests/Feature/ManagedWebsite/WebsiteRewardRehearsalTest.php) |
| Reviews | Review submission, moderation and visibility checks. | Live submission and moderation | [WebsiteProductReviews](../../tests/Feature/ManagedWebsite/WebsiteProductReviewsTest.php) · [ProductReviewSystem](../../tests/Feature/Marketing/ProductReviewSystemTest.php) |
| Wishlists | Sign-in return, private saves, product relationships and CSV import. | Cross-device sign-in | [WebsiteWishlist](../../tests/Feature/ManagedWebsite/WebsiteWishlistTest.php) · [WishlistSystem](../../tests/Feature/Marketing/WishlistSystemTest.php) · [MarketingImportWishlistCsv](../../tests/Feature/Marketing/MarketingImportWishlistCsvTest.php) |
| Messaging | Inquiry association, replies, read state and queued order updates. | Inbox delivery and sender verification | [WebsiteInbox](../../tests/Feature/ManagedWebsite/WebsiteInboxTest.php) · [MessagingResponsesInbox](../../tests/Feature/MessagingResponsesInboxTest.php) · [WebsiteOrderNotifications](../../tests/Feature/ManagedWebsite/WebsiteOrderNotificationsTest.php) |
| Field Service | Job creation and assignment, crew access, materials and attachment retrieval. | Field use on a physical device | [FieldServiceWorkspace](../../tests/Feature/FieldService/FieldServiceWorkspaceTest.php) · [FieldResourceOperations](../../tests/Feature/FieldService/FieldResourceOperationsTest.php) · [MaterialEvidence](../../tests/Feature/FieldService/MaterialEvidenceTest.php) · [OperationalBranchJourney](../../tests/Feature/Operations/OperationalBranchJourneyTest.php) |
| Everbranch Billing | Readiness, deposits and balances, invoice previews and payment simulations. | Provider approval, collection and receipt | [TenantPaymentsReadiness](../../tests/Feature/Billing/TenantPaymentsReadinessTest.php) · [WebsiteInvoicePayment](../../tests/Feature/ManagedWebsite/WebsiteInvoicePaymentTest.php) · [DirectStripeInvoice](../../tests/Feature/Billing/DirectStripeInvoiceTest.php) · [FieldServiceInvoicePreview](../../tests/Feature/Mobile/FieldServiceInvoicePreviewTest.php) |
| Class Scheduling | Filled the last seat, checked duplicate signup and opt-out, then cancelled. Reminders stopped. | Live reminder delivery | [FrontYardFoodsScheduling](../../tests/Feature/ClassScheduling/FrontYardFoodsSchedulingTest.php) · [OperationalBranchJourney](../../tests/Feature/Operations/OperationalBranchJourneyTest.php) |
| Birthdays | Annual issuance, claim windows and customer ownership. | Live scheduling and delivery | [BirthdayRewardEngine](../../tests/Feature/Marketing/BirthdayRewardEngineTest.php) · [ConnectedCustomerProfile](../../tests/Feature/Marketing/ConnectedCustomerProfileTest.php) |
| Lead Capture | Recorded inquiries, retried requests and checked links to customer records. | Real embedded form submission | [ConnectedWebsite](../../tests/Feature/ManagedWebsite/ConnectedWebsiteTest.php) · [WebsiteInbox](../../tests/Feature/ManagedWebsite/WebsiteInboxTest.php) |
| Campaigns | Edited drafts, linked an audience and filtered consent. | Approved send and delivery | [MarketingCampaignWorkflow](../../tests/Feature/Marketing/MarketingCampaignWorkflowTest.php) |
| Reporting | Confirmed order totals by sales channel and compared periods. | Reconcile against actual provider reports | [SalesChannelSummary](../../tests/Feature/Reporting/SalesChannelSummaryTest.php) · [AnalyticsTimeComparisonFramework](../../tests/Feature/Reporting/AnalyticsTimeComparisonFrameworkTest.php) |
| Advanced Diagnostics | Scoped email issues by date and customer. Checked redaction, pagination and CSV export. | Large delivery history under load | [MarketingCampaignDeliveryDiagnostics](../../tests/Feature/Marketing/MarketingCampaignDeliveryDiagnosticsTest.php) · [AdvancedDiagnostics](../../tests/Feature/Marketing/AdvancedDiagnosticsTest.php) |
| Integrations | Credential protection, expiry, duplicate handling and connection selection. | Real provider lifecycle | [IntegrationConnection](../../tests/Feature/Integrations/IntegrationConnectionTest.php) · [WorkflowCommerceConnections](../../tests/Feature/WorkflowCommerceConnectionsTest.php) |
| QuickBooks | Import preview, contact preservation, pagination and simulated sync. | Authorized sandbox company | [QuickBooksApiSync](../../tests/Feature/FieldService/QuickBooksApiSyncTest.php) |
| Documents | Attached a file to a job, signed in again, retrieved it, checked other-workspace denial and deletion. | Cloud storage and device upload | [QuickBooksReportingDocumentsEstimator](../../tests/Feature/FieldService/QuickBooksReportingDocumentsEstimatorTest.php) · [OperationalBranchJourney](../../tests/Feature/Operations/OperationalBranchJourneyTest.php) |
| Automations | Checked calendar mappings, trigger processing and replay handling. | External calendar and order provider | [AutomationRunWorkflowsCommand](../../tests/Feature/AutomationRunWorkflowsCommandTest.php) · [WorkflowStudioV2EndToEnd](../../tests/Feature/WorkflowStudioV2EndToEndTest.php) |
| SMS | Sender checks, opt-out handling, duplicate prevention and attribution. | Approved sender and handset | [MarketingSmsExecutionAndAttribution](../../tests/Feature/Marketing/MarketingSmsExecutionAndAttributionTest.php) · [MessagingResponsesInbox](../../tests/Feature/MessagingResponsesInboxTest.php) |
| AI | Turned an embedded recommendation into an editable draft. | Live model quality and cost | [ShopifyEmbeddedAiAssistant](../../tests/Feature/ShopifyEmbeddedAiAssistantTest.php) |
| Bulk email | Verified HTML approval and invalidation after content changes. | Approved bulk delivery | [MarketingCampaignHtmlApproval](../../tests/Feature/Marketing/MarketingCampaignHtmlApprovalTest.php) |
| Subscriptions | Membership reviews and request protection. A separate mobile pause request reached the merchant without billing. | Provider contract changes and billing | [SubscriptionMembershipReview](../../tests/Feature/Subscriptions/SubscriptionMembershipReviewTest.php) |
| Additional Channels | Checked store allowance, connection, reconnection and selective disconnect with simulated Shopify responses. | OAuth callback authorization and live sandbox | [IntegrationConnection](../../tests/Feature/Integrations/IntegrationConnectionTest.php) · [WorkflowCommerceConnections](../../tests/Feature/WorkflowCommerceConnectionsTest.php) · [AdditionalShopifyChannels](../../tests/Feature/Integrations/AdditionalShopifyChannelsTest.php) |
| Wholesale Operations | Checked account history, net payment snapshots, stale records and pagination. | Real order sync | [WholesaleReportingSnapshot](../../tests/Feature/Wholesale/WholesaleReportingSnapshotTest.php) |
| Accounting Command Center | Checked ledger boundaries, repeat close, failed audit rollback and workspace separation. | Review a real close against the ledger | [AccountingCommandCenter](../../tests/Feature/Accounting/AccountingCommandCenterTest.php) |
| Email | Domain ownership and mailbox grants. | Live inbound and outbound mail | [TenantMailbox](../../tests/Feature/TenantMailboxTest.php) |
| Team Work | Assignment, comments, completion, reopening and retries. | Multi-person live use | [TeamWork](../../tests/Feature/Team/TeamWorkTest.php) |
| Trajectory | Signed import, workspace separation and goal reserve limits. | Live data source and timed sync | [TrajectoryIntegration](../../tests/Feature/Trajectory/TrajectoryIntegrationTest.php) |
| Markets & Makers | Maker visibility, plan changes and market listings. Separate browser checks cover management and order paging. | Live marketplace settlement and pickup | [MakerMarketPlan](../../tests/Feature/Marketplace/MakerMarketPlanTest.php) · [MakerProfilesAndAdvertising](../../tests/Feature/Marketplace/MakerProfilesAndAdvertisingTest.php) |

## Before a live pilot

1. Confirm a verified merchant's provider sandbox, approved OAuth callback and signed webhook processing. Test a paid order, inventory change, tax result, partial refund, full refund and retry against provider records.
2. Confirm one checkout for each enabled delivery method. Verify the carrier rate, actual label, first scan, tracking, notification receipt and cancellation with the provider.
3. Check setup-fee and recurring approvals, access after payment, provider receipts and cancellation. Additional Channels purchases remain gated.
4. Use physical devices and first-time merchants to validate the ten-minute goal. Run the same scenario on Shopify before claiming parity.

The release keeps the existing sales and provider gates. No production client, purchase, message, label or agreement was used.
