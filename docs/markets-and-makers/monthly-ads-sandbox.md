# Monthly ads sandbox

A maker can set a monthly view or click target and a maximum spend for a previously reviewed product spotlight. The pilot runs one Home or Maker Feed placement at a time per placement type. The maker previews the approved creative and explicitly agrees to renewal before opening Stripe Checkout.

## Run the pilot

1. Use a disposable marketplace database in a local or testing environment with the dedicated US Stripe sandbox connected. Set `MARKETPLACE_MONTHLY_ADS_SANDBOX=true` and `MARKETPLACE_MONTHLY_ADS_SANDBOX_CENTS=2500` for the test price.
2. Give an approved test shop an in-stock product and a completed, approved Local Ad. Open Advertising → Monthly ads as the shop owner.
3. Preview a goal and budget. Pay with a Stripe test card and let Stripe forward the signed Checkout event to the marketplace webhook on the application host. Without the signed event and a matching captured receipt, there is no placement.
4. Open the placement from a separate shopper session. A qualified view and a product click go through the existing Local Ad measurement endpoints.
5. Run the scheduler past the end of the first period. It closes the report, captures at most one renewal and opens the next placement only when the listing can still be promoted. Pausing or ending a plan stops delivery and renewal. A captured payment that cannot open a placement is reconciled and refunded in sandbox.

The report goes to the current campaign owner through Laravel's array mailer. It includes results against the target, views, clicks, click-through rate, charges and refunds. Sales appear when attribution has supporting evidence. The report link takes signed-out makers through sign-in and checks current ownership before opening the report. The sandbox sends no external email.

## Invited live pilot

Keep live enrollment off until the owner approves the first shops, the fixed USD monthly rate, the recurring billing and cancellation terms, and the reviewed advertising-service tax treatment for those buyers. The $25 rehearsal price is a test amount. The maker's budget caps the fixed charge. The report compares actual delivery with the maker's goal.

Set `MARKETPLACE_MONTHLY_ADS_LIVE_CENTS`, the approved maker IDs in `MARKETPLACE_MONTHLY_ADS_LIVE_MAKERS`, and the immutable approved terms revision in `MARKETPLACE_MONTHLY_ADS_LIVE_TERMS`. Only set `MARKETPLACE_MONTHLY_ADS_LIVE_TAX_TREATMENT=reviewed-no-tax` if the invited sales are confirmed to require no tax collection. If collection is required, leave enrollment off while tax calculation and reconciliation are added for both initial charges and renewals. Shopify or Maker Plus tax settings do not establish the advertising treatment.

Verify the dedicated US marketplace Stripe binding, its successful sandbox verification, and its platform-owned live webhook subscriptions for Checkout completion, asynchronous success, and expiry. Check live key access to Checkout, PaymentIntents, Charges and Refunds using the normal controlled acceptance process. Confirm the configured transactional mailer and scheduled job, then enable `MARKETPLACE_MONTHLY_ADS_LIVE_ENROLLMENT` for the invited pilot after approval. Use an expressly authorized maker and amount for the first live receipt and check delivery, a signed payment event and the maker's private report.

A pause hides the ad immediately and stops renewals. Resuming during the prepaid period restores delivery for the remaining days, at the same price on the next eligible renewal. Cancellation stops delivery and future charges, retains results, and does not automatically refund previously delivered service. An unavailable placement after a verified charge goes through automatic refund reconciliation. Report delivery can be turned off by the maker while reports remain available in the workspace.

To halt new charges during the pilot, turn off `MARKETPLACE_MONTHLY_ADS_LIVE_ENROLLMENT` and leave the original billing account and webhook active so pending payments can be reconciled. Inspect campaigns and periods in the `review` or `refund_pending` states against their Stripe receipt before any manual adjustment. Inspect reports left in `sending` or `review` against the transactional provider's delivery activity before resending. Keep the original campaign, receipt and approval audit records.

## Pilot approval and acceptance

John approved $25 per month, a maximum of two makers, and the refund terms above. Identify the two shops and finish their reviewed spotlights before entering shop IDs. The production eligibility check found zero makers with a completed, eligible spotlight.

The dedicated live Stripe endpoint is enabled and subscribes to Checkout completion, asynchronous success and expiry. The production Laravel scheduler runs every minute. The release candidate's scheduled job is due every 15 minutes and produced one renewal and one report under a repeated dispatch in the isolated test. Confirm the monthly ads job appears in the production schedule after deployment.

Stripe Tax returns zero sales tax for a $25 standalone Website Advertising line (`txcd_10701000`) billed to an Easley, South Carolina address in sandbox. The sandbox and live accounts have active South Carolina registrations. The calculation returned `product_exempt`. This is a provider result for that product classification and location.

[South Carolina Regulation 117-308.9](https://dor.sc.gov/resources-site/lawandpolicy/Documents/117-308-Professional.pdf#page=4) covers professional advertising services. [Revenue Ruling 17-2](https://dor.sc.gov/sales-use-tax-communications-ways-or-means-transmission-voice-or-messages-and-other-communications-1) discusses taxable website access and communications services. Confirm the treatment of this specific offer with the tax adviser or [SCDOR Sales Tax](https://www.dor.sc.gov/sales-use-tax-index/sales-tax) before collecting payment.

> Evergrove Software LLC plans to sell a $25 monthly sponsored product placement on its marketplace to South Carolina businesses. A maker selects an existing product and a view or click goal, and the marketplace displays the ad to shoppers. The dashboard and optional email show ad performance. The fee is separate from marketplace access, merchandise and sales commissions. Does South Carolina sales and use tax apply to this fee?
