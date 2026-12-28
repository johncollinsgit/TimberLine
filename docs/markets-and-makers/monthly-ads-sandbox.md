# Monthly ads sandbox

A maker can set a monthly view or click target and a maximum spend for a previously reviewed product spotlight. The pilot runs one Home or Maker Feed placement at a time per placement type. The maker previews the approved creative and explicitly agrees to renewal before opening Stripe Checkout.

## Run the pilot

1. Use a disposable marketplace database in a local or testing environment with the dedicated US Stripe sandbox connected. Set `MARKETPLACE_MONTHLY_ADS_SANDBOX=true` and `MARKETPLACE_MONTHLY_ADS_SANDBOX_CENTS=2500` for the test price.
2. Give an approved test shop an in-stock product and a completed, approved Local Ad. Open Advertising → Monthly ads as the shop owner.
3. Preview a goal and budget. Pay with a Stripe test card and let Stripe forward the signed Checkout event to the marketplace webhook on the application host. Without the signed event and a matching captured receipt, there is no placement.
4. Open the placement from a separate shopper session. A qualified view and a product click go through the existing Local Ad measurement endpoints.
5. Run the scheduler past the end of the first period. It closes the report, captures at most one renewal and opens the next placement only when the listing can still be promoted. Pausing or ending a plan stops delivery and renewal. A captured payment that cannot open a placement is reconciled and refunded in sandbox.

The report goes to the current campaign owner through Laravel's array mailer. It includes results against the target, views, clicks, click-through rate, charges and refunds. Sales appear when attribution has supporting evidence. The report link takes signed-out makers through sign-in and checks current ownership before opening the report. The sandbox sends no external email.

The feature requires a local or testing environment, the sandbox flag and test-mode Stripe credentials. Before a production launch, decide the public price and duration, tax treatment, paid placement terms, email delivery and opt-out handling, and reconciliation for manually handled cases.
