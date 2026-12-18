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

## December 17 merchant and shopper retest

The nine local suites passed **193 tests and 1,407 assertions** on SQLite. This repeats the eight suites above and adds `CompactPackingOrderTest`. The run includes 11 new cases. Laravel Pint passed all nine changed PHP files.

- A shopper added a $20 notebook, selected a $5.25 test rate and checked out through the public routes. Changing the apartment number invalidated the rate. Replaying the signed payment left one $25.25 payment. Staff bought one simulated label, packed the order and recorded handoff. An unused-label refund was then blocked. Replaying the signed delivery and worker left one notification record per transition. The shopper reopened the delivered receipt without staff-only data.
- A carrier timeout used to cause HTTP 500 during rate lookup, label preflight, purchase and refund. Rate lookup now returns an actionable temporary error. Staff return to the order, where they can resume an unsubmitted attempt or check an uncertain purchase. The tests observed one purchase and at most one refund per parcel. An interrupted replacement quote cannot turn into an approval on replay.
- Cancelled sales and pending refunds no longer offer postage or handoff. The order retains unused-label recovery. A cancelled sale blocks previously generated label files. The shopper no longer sees a retired tracking number.

The tests used synthetic merchant records, RFC email validation without external DNS, simulated Stripe and EasyPost HTTP responses, and a local queue fake with the delivery job run explicitly. No external delivery or live financial result is implied.

### Pilot evidence still needed

Connect a pilot merchant’s EasyPost **test** account in the secure setup screen with its signed `/webhooks/website-easypost` callback. Pair it with Stripe test mode, a US origin, approved services, package dimensions, tare and product weights. Verify rate, postage, tracking callback, queue processing and unused-label refund against the provider’s records. Print the built-in no-postage calibration at 100% on the actual stock. Confirm a one-inch square and four unclipped borders before testing a label. See [shipping operations](../operations/website-commerce-shipping-operations.md) and [printer acceptance](../operations/website-label-printing.md).
