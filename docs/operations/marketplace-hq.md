# Markets & Makers HQ

Open /marketplace/operations/hq on the Everbranch application host with the existing operator permission. The public app and tenant staff without that permission cannot open it.

## Reading business performance

- **Marketplace today** stays current when you change the sales period. The shop count includes pending and approved shops with an active owner membership and an active account. Approved organizers count once per active account across market claims. These records include internal users. Verify independence separately before reporting acquisition.
- **Market dates** includes published dates that have not ended, excluding replacements and active cancellation notices. Applications count submitted records for these dates, excluding drafts and withdrawals. Assigned booths count approved roster entries and separately confirmed outside vendors with booth locations. An offer alone does not count.
- **Products** separates approved direct listings from public checkout. When public checkout is closed, invitation-only pilots count as zero publicly purchasable products. Otherwise follow the launch link and check stock and purchase eligibility. Opening HQ never requests a provider inventory refresh.
- **Direct orders** includes paid orders with subsequent refunds. Gross merchandise uses unit prices before discounts and refunds. Fulfillment requires every retained line to pass the verified purchase checks. Repeat customers placed qualifying fulfilled orders on two or more local dates in the period. Guest orders, pilot buyers and purchases from a member’s own shops are excluded from repeats.
- **Commission** uses the original marketplace fee for fulfilled orders. A missing or inconsistent fee breakdown or a partially refunded line leaves the total unverified. Review those orders before using the figure. The contribution estimate below uses a different calculation.
- **Complaints and services** require manual review. Support messages have no complaint category. The [Evergrove inquiry process](markets-makers-advertising.md#evergrove-promotional-videos) records interest only. Verify paid invoices separately. Use the Carolina Barrel Co. referrals report to review qualifying orders, agreement dates and the return window. No estimated referral fees enter direct earnings.

## Existing reports

HQ reads live USD orders by creation date in the marketplace timezone. Retained amounts reflect the current refund state. Contribution equals net merchandise less the maker's retained share, organizer accrual, recorded processor costs, shipping subsidies and the platform portion of shipping refunds. Tax, shipping collections and test orders stay out. Orders under review and unknown processing fees are identified. Track externally hosted commission receivables separately from cash. Subscription income, payroll, taxes, ads and fixed overhead are outside this estimate.

Current saves and follows, public posts, attributed products, invitations, sales and reports come from their own records. Video plays and product clicks are lifetime counters. Sales use the chosen period. A missing community promise or a filed report does not change approval by itself. Check the original content before intervening.

Use /invite on the marketplace host. The general code works from the cached public card after installation. Only the public invitation and brand assets are stored by the worker. Personalized invitations and user data are never placed in this cache. Do not infer attendance, entitlement or consent from an invitation. Only the tagged link is measured. Completion uses the same browser session within a day. Direct links, mail opened on a second device, and phone camera scans without a page load cannot all be attributed.

The Retail comparison shows the published 1.5 percentage point difference on eligible merchandise. It does not alter fees, subscribe a business, or issue credits.

For private local checks run FieldHqTest with MARKETPLACE_CONSOLE_FIXTURES=1 after building assets, followed by node scripts/qa/marketplace-field-browser.mjs. Use fictional data only. The protected migration baseline includes the integration of the organizer, social and account changes.

The December regional import uses resources/data/marketplace/southeast-2026-12.json with the existing marketplace:import-market-events preview and operator-controlled apply command. Shared photos require permission covering the series. Historical venue photos are labelled and credited, with source URLs in public/images/marketplace/README.md.
