# Maker Plus billing

Paid enrollment ships **off**. When enabled, verified owners of pending shops can subscribe to private planning tools before approval. Approval still controls selling and public shop visibility. The price is **$8 USD per shop per month plus applicable tax**. The first month starts on payment, with no free period. Each shop can have one active subscription. Keep existing access grants until their recorded end date. They never convert to paid access automatically. The owner sees the full amount before confirming payment in [Stripe Checkout](https://docs.stripe.com/api/checkout/sessions/create). Only that owner, while authorized, can open the [Stripe billing portal](https://docs.stripe.com/customer-management/integrate-customer-portal) to change payment details or stop renewal at period end.

One subscription includes market research, fees, deadlines, alerts, private tracking, booth tools and the AI application assistant. Keep the public calendar, saved answers and hosted applications free under the usual approval rules.

See the [Maker Plus design and value review](maker-plus-value-plan.md) for the usability, listing accuracy and renewal tests.

## Joining from the homepage

Use the same counting rule on phone and desktop. The six-plus-three target counts navigation and confirmations on the [first-shop email path](maker-workspace.md#first-shop-by-email). Record typing, field focus, switching to a mailbox, opening the message and any retries separately. An optional **Open Gmail** tap belongs in that separate count.

| Stage | Actions in order | Result |
| --- | --- | --- |
| Join | 1. **Start a shop** · 2. **Continue with email** · 3. Open the emailed link · 4. **Confirm sign-in** | Verified member session |
| Apply | 5. Accept the community promise · 6. **Submit & preview Maker Plus** | Free application and private offer for that shop |
| Choose payment | 7. **Continue to Stripe** · 8. **Card** if prompted | Review the final total with tax |
| Purchase | 9. **Subscribe** | Stop before this action in a live rehearsal. Payment still needs verification. |

The standard **Submit application** path goes to setup. **Explore Maker Plus** adds one action. Expanding the sample and opening markets are optional. A saved method can skip **Card**. Other payment options, saving details or bank authentication may add steps. Record the actual path and last completed action separately for each device. Never report an unpressed button as a completed purchase.

For existing owners **Add another shop** goes directly to the import and manual setup choices. Back returns to the shop list. This route keeps the first-shop duplicate guard and existing store handoffs separate.

## Personalized preview

**Benefits** opens in the price panel. **Continue free setup** takes a pending shop straight to onboarding. The welcome film and setup screen skip the repeat Plus offer on this visit. The ordinary setup link keeps the planning shortcut.

The public `/maker-plus` page describes the offer. The private shop workspace uses the submitted shop town. Match an unambiguous regional town center to venue coordinates or a known venue town center. Show a count of distinct markets within 25 miles over the next four months, with links to at most two public listings. Repeated dates under the same market name count once. Skip closed, unopened, canceled or already tracked opportunities. Show **Browse all markets** when the town cannot be matched or there are no new nearby options.

An exact match between the maker’s explicit category and a hosted application category takes priority. Otherwise rank by visible deadline, distance and event date. The first card can show a public hosted deadline. External guide deadlines, private notes and booth fees stay gated. The offer cannot promise a booth or eligibility.

When applications and checkout are available, **Preview** expands a sample using only this owner’s available shop name, town and description. Show the number of populated fields. Opening the sample sends no application or payment request. A verified pending owner can buy private planning access while the shop still awaits approval to sell.

## Payment handoff and verification

Check the shop name and **$8 per shop per month plus applicable tax**, with no trial, before leaving the workspace. New Checkout sessions include the shop name and monthly base beside Stripe’s button. A retry keeps the original request, including any earlier label. Use **Resume checkout** for an open session. Returning to the workspace cannot grant paid access. If the webhook is late, the return screen checks status up to three times, then leaves **Check status** available.

After verified payment, **Your planner is ready** can link to a market on the current planner page, respecting saved filters. With no local match, check **Start a draft** or **Find markets**. For a pending shop, confirm the review notice remains and selling stays blocked.

Run `MakerPlusPreviewTest` for ranking, radius, dates and gated details. Run `MakerPlusBillingTest` for answer isolation, pending-owner access, consent, duplicate attempts and payment confirmation using simulated Stripe responses. Test the actual provider handoff and signed callbacks separately in the dedicated sandbox. Public page checks alone cannot verify the owner preview, a charge or planner access.

Compare [Night Watch](night-watch.md) against verified records. Viewing the offer never counts as starting checkout. A resumed live checkout counts once for that shop. Only linked, verified payments count toward checkout conversion. Keep test activity and live outcomes separate.

## Before changing the offer

1. Inventory both the app and the dedicated Stripe account with read-only access. Group `maker_plus_subscriptions` by account, mode, price and status. Check open and pending Checkout attempts, active and past-due subscriptions, cancellations at period end, unresolved reviews and remaining paid or promised periods. Match the original session, subscription, customer and latest paid invoice for each shop. Resolve duplicates or missing evidence before opening enrollment. Keep personal identifiers out of reports.
2. Keep original Price IDs available for pending payments. The original `monthly-v1` offer is $5. Its frozen request predates offer metadata. The new `monthly-v2` offer is $8. Both use one licensed unit, monthly, in USD plus applicable tax. Each new request carries the accepted version on Checkout and the subscription. An outdated form requires a fresh review. Never repoint an existing subscription at the new Price.
3. Honor the original price on renewals, old receipts and pending attempts. Explain any future price change and effective date to affected owners in advance and obtain any required consent separately. This release does not change an existing agreement. A new enrollment after cancellation requires fresh consent.
4. Check the published pilot policy. A saved override remains in effect until the owner publishes a change. Enrollment requires 800 cents. Keep billing paused until the public offer, workspace, assistant access and Checkout agree.

Run these read-only counts in each intended environment. The first separates pending attempts from paid terms. The second finds shops with more than one unresolved or active attempt. Review anomalies against the provider before proceeding.

```sql
SELECT livemode, price_id, status, cancel_at_period_end, COUNT(*) AS attempts,
       COUNT(DISTINCT maker_id) AS shops
FROM maker_plus_subscriptions
GROUP BY livemode, price_id, status, cancel_at_period_end;

SELECT COUNT(*) AS shops_to_review
FROM (
    SELECT maker_id, livemode FROM maker_plus_subscriptions
    WHERE status NOT IN ('expired', 'canceled')
    GROUP BY maker_id, livemode HAVING COUNT(*) > 1
) AS overlaps_in_billing;
```

## What makers say

Approved shop owners with active Plus can open market notes from **Find an event**, **Maker Plus → Markets** or a matching event card. Every read, including the popup, rechecks ownership and current access. Previously promised access works through its original end date. No member content belongs in the free calendar, static assets, previews, emails or event applications.

Modern Forestry highlights are selected verbatim excerpts, with the event month and year. They are not a representative score. Keep the reviewed list in `resources/data/marketplace/maker-highlights.json` server-side. Omit contacts, internal links, staff names, booth prices and all financial details. Check the edition against the original vendor note and use a stable reviewed guide binding. Never match by town or event name alone.

An approved shop owner can add, update or remove their own booth note without a subscription. Require a completed market, an approved booth, the current edition and the maker’s confirmation that they sold there. Store one set of predefined tips per shop and date. A quiet crowd or difficult setup is just as eligible as a positive experience. Other owners see only the shop name, public event, month and selected tips. Recheck blocks, current booth status, owner access and cancellations before displaying a note. Future event cards only carry notes across explicitly linked series or reviewed guides.

## Prepare an isolated sandbox

Prepare the [private application assistant](maker-dashboard-applications.md) and test the PDF worker. The new checkout requires the assistant flag, configured question matching and an independent $8 Price. Without them new enrollment pauses. Preserve management of existing plans and the original configuration for outstanding attempts.

1. Use the [dedicated US marketplace account](../operations/markets-and-makers-connect.md) and a separate Stripe sandbox. Keep shopper checkout, seller transfers, bank deposits, Everbranch billing, Evergrove operations and other businesses separate. Retain the existing marketplace platform account, mode and signing checks. The verified store must belong to the `markets-and-makers` tenant with its original ready direct payment account. Sandbox calls require local or testing mode.
2. Store a restricted key in the existing platform secret store. Verify account, Price, Product, portal configuration, subscription, invoice, invoice payment, PaymentIntent, charge, Radar early fraud warning and tax read access. Allow creation of Checkout and portal sessions. No connected-account header or saved shopper Customer is used. Keep unrelated credentials out of this flow. Maker Plus pins its own Stripe requests to `2026-12-16.endive` and leaves existing provider request versions unchanged.
3. Set `MARKETPLACE_MAKER_PLUS_PRODUCT` to the dedicated active Product ID with [Stripe Tax code](https://docs.stripe.com/tax/tax-codes) `txcd_10103001` for software as a service (SaaS), business use. Set `MARKETPLACE_MAKER_PLUS_PRICE_V2` to a new active recurring [Price](https://docs.stripe.com/api/prices/object). Leave `MARKETPLACE_MAKER_PLUS_PRICE` on the original $5 Price. For new sales, use USD 800 cents per month, quantity one, licensed usage and `tax_behavior=exclusive`. Exclude trials, discounts, metering and quantity transformations. Check the published offer is $8 plus applicable tax with no free period. Changing the offer pauses new enrollment. Each existing subscription keeps its original price and product references.
4. Set `MARKETPLACE_MAKER_PLUS_PORTAL` to a dedicated active portal configuration ID. Enable payment method updates and end-of-period cancellation. Disable subscription changes, retention offers and the public login page. Verify the portal shows only the subscribing shop's dedicated Customer. No portal URL, card, login email or billing address is saved in the app's subscription row.
5. Configure the signed callbacks below before enabling `MARKETPLACE_MAKER_APPLICATIONS=true` and `MARKETPLACE_MAKER_PLUS_BILLING=true` in the sandbox. Leave both live verification flags off in the sandbox.

## Signed callbacks

Use the existing **platform account** snapshot destination at `https://app.theeverbranch.com/webhooks/marketplace/stripe` with `MARKETPLACE_STRIPE_PLATFORM_WEBHOOK_SECRET`. Preserve the existing event list, version and key. Add missing subscriptions to the following [Stripe lifecycle and risk events](https://docs.stripe.com/billing/subscriptions/webhooks). Verify the destination supplies subscription details under the invoice parent. The operator test destination and connected-account secret cannot admit Maker Plus payments.

| Object | Event suffixes |
| --- | --- |
| `checkout.session` | `completed`, `async_payment_succeeded`, `async_payment_failed`, `expired` |
| `customer.subscription` | `created`, `updated`, `deleted`, `paused`, `resumed` |
| `invoice` | `paid`, `payment_failed`, `payment_action_required`, `voided`, `marked_uncollectible` |
| Charge and fraud | `charge.refunded`, `charge.dispute.created`, `charge.dispute.closed`, `radar.early_fraud_warning.created` |

The application re-reads the original Checkout, Customer and Subscription references, the current invoice and charge. Each paid period requires the agreed Product and Price, a single monthly service period and a completed automatic tax calculation. The [invoice](https://docs.stripe.com/api/invoices/object) and line must both show the accepted base amount ($8 for new enrollment or $5 for the original offer). The nonnegative exclusive tax amounts on the invoice and line must agree. The first invoice must match Checkout. Each renewal uses that month's tax calculation, which can change. The invoice total, payment and captured charge must all equal that base plus that tax. An unresolved mismatch, refund, dispute or fraud warning blocks access.

Browser returns cannot unlock tools. Access ends at the verified period boundary even if another event never arrives. The app creates no shopper order, inventory reservation, maker transfer or reward. Use the Stripe invoice and charge for financial reconciliation. Marketplace audits retain consent and the verified subtotal, tax and total in cents. Multiple events can refer to the same invoice. Payment history shows the original subtotal, tax and total only to the subscribing owner. Night Watch counts each verified live invoice once at its original subtotal, reports tax separately and excludes invoices under review.

## Verify before live enrollment

- Run [MakerPlusBillingTest](../../tests/Feature/Marketplace/MakerPlusBillingTest.php) and [NativeMarketplaceTest](../../tests/Feature/Marketplace/NativeMarketplaceTest.php) against isolated SQLite. Run the Maker Plus recovery case in [MarketplaceMySqlRecoveryTest](../../tests/Integration/MarketplaceMySqlRecoveryTest.php) on disposable local MySQL. These tests simulate provider responses.
- Rehearse in the dedicated sandbox with a new shop and a second shop whose legacy access has expired. Verify a previous $5 receipt, resumption of a pending $5 checkout, a $5 renewal and a new $8 signup on a different shop. Check a taxed and a zero-tax sale, the taxability reasons, and a renewal with a different applicable tax amount. Check a declined and recovered payment, a lost response and duplicate click, a paid renewal, failed renewal, refund, dispute, early warning and scheduled cancellation. Verify replay and out-of-order delivery, no page-return grant, no shop crossover, no second charge and no impact on native orders. Check owner revocation, eligibility at the exact end time, and portal access while new enrollment is paused.
- Confirm the live store and account pins, signed sandbox evidence bound to the dedicated live account, `MARKETPLACE_STRIPE_LIVE_VERIFIED`, live delivery and [protected marketplace funds](../operations/markets-and-makers-funds.md). Keep the invited shopper pilot and its limits intact. Review the live product and portal independently of test mode. Verify [Stripe Tax](https://docs.stripe.com/billing/taxes/collect-taxes) settings and active registrations for the jurisdictions where collection is required. Automatic tax alone cannot establish registration. Review a representative invoice preview and its taxability reason. Checkout blocks live enrollment without active Tax settings and at least one active registration.
- Only after approval and those checks, set `MARKETPLACE_MAKER_APPLICATIONS=true`, `MARKETPLACE_MAKER_PLUS_LIVE_VERIFIED_V2=true` and `MARKETPLACE_MAKER_PLUS_BILLING=true` for production. Verify the first authorized opt-in against the original invoice, charge, signed event, paid-through date and cancellation controls. The original `MARKETPLACE_MAKER_PLUS_LIVE_VERIFIED` flag only permits verified $5 retries. Deployment alone cannot enable $8 payments.

## Pause and recover

Set `MARKETPLACE_MAKER_PLUS_BILLING=false` to stop new checkouts. Existing Stripe subscriptions continue to renew until canceled. Keep the original account, callbacks, credentials, portal and reconciliation available. If ownership changes or a shop closes, verify the payer through support and resolve renewal on the original account before transferring responsibility. Never expose a former owner's portal.

Review `maker_plus` payment events in operations. A failed read records `maker_plus_reconciliation_required` and returns a retryable response. The existing `marketplace:reconcile` job retries stored events against the original account. A verified mismatch or risk hold records `maker_plus_payment_review`. Investigate the subscription and current charge in Stripe and reconcile again after resolution. Review historical charge issues in Stripe separately. Do not manually extend a term or mark an invoice paid.

A retry resumes a known open Checkout. If the provider response was lost, retries use the same request and key for up to 22 hours. After that, review the original request and delivery history by attempt UUID in Stripe. Recover an existing session through its signed events. Never issue a replacement while payment is uncertain. Preserve subscription rows and event history through rollback.
