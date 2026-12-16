# Store shipping retest

December 16, 2026 · Local changes from `27527cd5`

## Evidence

174 tests passed with 1,079 assertions across eight suites. The changes added 31 regression cases. All six changed PHP files passed syntax checks and Laravel Pint.

| Area | Observed result |
| --- | --- |
| Address and rates | A normalized apartment and ZIP+4 survived the quote. Changing the unit required a new quote. Malformed input stopped before HTTP. Returned parcel or address mismatches, existing postage, invalid prices and mixed modes could not become customer rates. |
| Label approval | A changed rate, currency, service, shipment, mode, delivery address or cancelled order stopped the buy request. Restoring the approved rate allowed a single purchase. Lost responses recovered through retrieval. |
| Carrier events | The webhook route rejected altered request bytes. Duplicate signature values failed validation. A simulated 503 left the event available for retry. Another parcel or tracker could not claim the event. Replaying a verified delivery produced one delivery notification record. |
| Handoff and loss | A first scan preserved the staff handoff timestamp. Repeated loss reports produced one exception record. The accepted parcel remained fulfilled and blocked unused-label refunds and replacement. A later delivery cleared the exception. |
| Refunds and cancellation | A confirmed refund survived a lost response. Missing postage evidence or unreadable carrier scans blocked stale actions. A cancelled label stayed on hold after a later pre-transit scan. |
| Labels and access | Thermal, Letter and A4 documents, stored reprints, cross-workspace credentials, permissions, readiness and audit records passed their existing suites. |

## Scope

The six managed website suites were `WebsiteShipmentLifecycleTest`, `WebsiteShippingPlanTest`, `WebsiteLabelPrintingTest`, `WebsiteShippingAuditTest`, `WebsiteShippingSurfacesTest` and `WebsiteShippingReadinessTest`. The account suites were `WorkspaceEasyPostAccountTest` and `EasyPostDirectoryTest`.

No approved EasyPost sandbox was available. Local tests used fictional workspaces, in-memory SQLite, simulated HTTP responses, an isolated view cache and fake label storage under `eb_ship_new`. No live account, carrier charge, actual refund, customer communication or physical printer was involved. The in-memory database ended with the test process. The scoped view cache and generated label fixtures were removed.

Provider interoperability, actual deliverability, carrier refund approval, paper output and simultaneous database workers still need separate verification. The race tests interleaved requests in one process.
