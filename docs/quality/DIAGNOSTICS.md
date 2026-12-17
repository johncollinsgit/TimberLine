# Advanced Diagnostics and customer communications

## Merchant workflow

A workspace owner can open **Branches → Advanced Diagnostics → Review diagnostics** or **Review delivery issues** beside a customer's email history. The report opens to the last seven UTC days of recorded email problems. Choose a 1–31 day range, a status and optionally a customer number. **Download CSV** includes the entire filtered set, including matches beyond the current 25-row page.

The [report](../../app/Services/Marketing/AdvancedDiagnostics.php) reads saved delivery evidence. It shows a delivery reference, UTC attempt time, status, recorded sender setup and a suggested next step. The [download](../../app/Http/Controllers/Marketing/AdvancedDiagnosticsController.php) uses the same fields. Recipient addresses, subjects, raw errors, payloads and provider identifiers stay out of both. This report does not send, retry, change access or check a live provider.

The [routes](../../routes/advanced-diagnostics.php) require the active workspace and both Reporting and Advanced Diagnostics. The report also checks verified active membership, management roles and blocked setup. Unpaid Store trials are excluded. Customer filtering additionally requires Customers. A delivery must belong to the workspace, as must any linked profile, campaign and campaign recipient's profile. Simulated sends flagged as dry runs are excluded.

## Local evidence

Tests ran against isolated in-memory SQLite with fictional data, a separate compiled-view directory and `TEST_TOKEN=eb_diagnostics_new`. The diagnostics tests prevent stray HTTP requests and assert zero HTTP requests, email and notifications. The broader suites exercise application services with simulated providers. File names below refer to `tests/Feature`.

| Branch | Observed in local tests | Coverage |
| --- | --- | --- |
| Advanced Diagnostics | Opened both customer and Branch links, matched the visible failures against a streamed CSV, downloaded all 28 matches from page two, checked empty filters and denied another business, foreign customer, restricted member, disabled dependency, blocked setup and unpaid trial. | [AdvancedDiagnosticsTest](../../tests/Feature/Marketing/AdvancedDiagnosticsTest.php), MarketingCampaignDeliveryDiagnosticsTest |
| Reporting | Normalized confirmed sales without duplicating Website orders, checked tenant isolation, period comparisons, currencies, refunds, costs, attribution and missing-source guidance. | SalesChannelSummaryTest, AnalyticsTimeComparisonFrameworkTest, MarketingResultsTest |
| Customers | Created, edited and deduplicated profiles, replayed imports, withdrew consent and checked explicit purchase links, shared reward balances, source ownership, practice-sale exclusion, recap actions and disabled access. | CustomerCommerceSnapshotTest, CustomerCommerceAccountTest, ConnectedCustomerProfileTest, MarketingCustomersManagementExperienceTest, WeeklyRecapActivityTest, StoreMarketingAccessTest |
| Lead Capture | Submitted a tenant-owned inquiry, retried without duplication and verified exact contact matching for follow-up. | ConnectedWebsiteTest, WebsiteInboxTest |
| Messaging | Checked assignment, read state, permitted replies, older purchase lookup, workspace separation and inbound STOP and HELP handling. | WebsiteInboxTest, MessagingResponsesInboxTest |
| Birthdays | Saved a visual email draft, guarded annual issuance, checked claim windows and scoped catch-up to one workspace. | BirthdayRewardEngineTest, BirthdayEmailComposerServiceTest |
| Email | Checked exclusive domains, mailbox grants, existing MX preservation and exact signed inbound mailbox matching with message deduplication. | TenantMailboxTest |
| Campaigns | Created and edited a segmented campaign, materialized a consent-filtered audience, assigned a variant and rendered profile variables. | MarketingCampaignWorkflowTest |
| SMS | Blocked invalid senders, checked selected sender payloads, delivery failure handling and attribution using simulated requests. | MarketingSmsExecutionAndAttributionTest |
| Bulk Email Marketing | Invalidated approvals after HTML changes, preserved attempted recipients and checked single delivery claims under competing workers. | MarketingCampaignHtmlApprovalTest |
| AI and Marketing Desk | Created and edited approval-controlled campaign drafts in the embedded assistant. Verified scoped audiences, inactive native workflow drafts, budget controls and human takeover in Marketing Desk. Direct Store campaign drafting remains a separate acceptance check. | ShopifyEmbeddedAiAssistantTest, MarketingDeskTest |
| Additional Channels | Kept new setups by request. An authorized existing Shopify owner gets **Manage Shopify stores** through the dedicated channel access check. The card uses `shopify-channels.index`, separate from sales analytics. | BranchSettingsTest, [AdditionalShopifyChannelsTest](../../tests/Feature/Integrations/AdditionalShopifyChannelsTest.php) |

## Verification limits

- Eighteen related business suites passed 187 tests with 1,465 assertions. The assistant, Marketing Desk and birthday composer suites passed 60 tests with 362 assertions. The local push test fixture used PHP's bundled OpenSSL configuration.
- The directory and diagnostics regression run passed 80 tests with 1,152 assertions. The focused diagnostics and campaign delivery run passed 14 tests with 139 assertions. These runs overlap the customer and campaign suites. Five manual browser-fixture generators were excluded. Pint passed on the five dedicated PHP files.
- Chromium and WebKit loaded locally rendered owner HTML at 320, 390 and 1366 pixels. Expanded filters fit without horizontal scrolling. Changing the status selector preserved the current report's CSV link until applying the filter. Network requests were intercepted. PHP integration tests exercised the actual routes and streamed response. Temporary browser fixtures and captures were removed.
- No real email, SMS, social publishing, push delivery, production database, physical phone or billing was tested. The report scans the chosen date range in batches of 200 to interpret stored provider events. Large production windows still need a load check.
