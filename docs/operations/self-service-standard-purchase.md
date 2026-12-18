# Everbranch Store and existing self-service subscriptions

This is Everbranch's platform subscription lane. It is separate from tenant-owned website checkout, Stripe Connect merchant onboarding, and legacy signed agreements. Existing agreements, old tier mappings, customer payment accounts, and provider-specific activation gates are preserved.

## Offer and launch boundaries

The direct Store path starts at `/platform/start?intent=store`. After verification, provisioning records `self_service_offer=store` in the new account’s access profile. The signed-in tenant’s saved profile selects the offer. Query parameters cannot reprice an existing account. Store quotes use version 3, one recurring line in USD and no setup line. Website, customers, rewards, wishlist, reviews and direct messaging are included. Order management uses the native website. Marketing, SMS, paid integrations and usage charges remain separate.

New merchant workspaces, production requests and assisted launches require the owner to confirm a U.S. business. Save the declaration and timestamp separately from billing information. It does not establish payment or tax eligibility or restrict storefront visitors.

[StorePricing](../../app/Services/Billing/StorePricing.php) switches from `store-24-v1` to `store-39-v1` on February 1, 2027 at 00:00 America/New_York (05:00 UTC). A verified Store trial started before that instant keeps $24/month, even after expiry. Account registration alone does not start the trial. Never extend the trial or replace a pending or accepted purchase to apply a different rate. The pricing countdown uses the same deadline and never authorizes a charge.

Use `EVERBRANCH_STORE_SUBSCRIPTIONS_ENABLED` for plan purchases. It defaults to false and takes precedence over the legacy `EVERBRANCH_STORE_CHECKOUT_ENABLED` setting. Leave the legacy setting unset during rollout so earlier releases keep new purchases closed on rollback. Set `EVERBRANCH_STORE_PORTAL_CONFIGURATION` to the dedicated Stripe portal configuration ID for the same account and mode. Verify invoice history, payment method changes and cancellation at the end of the paid period. Keep plan switching off. The app checks the portal with Stripe before creating or resuming checkout. Live Store subscriptions require a non-default configuration. The portal check never blocks payment reconciliation. Keep the configuration when pausing new purchases so existing customers retain access. Standard purchases continue to use the default portal. The existing purchase, webhook, account and tax checks still apply independently. With Store activation closed, owners can use their private trial. A trial never auto-converts. Keep versionless and v2 Standard quotes, receipts and subscription renewals at their original accepted terms.

## Enterprise pricing inquiries

Everbranch Enterprise is quoted per department workspace, with unlimited seats per department. The [managed deployment](enterprise-client-provisioning.md) uses a separate database and private storage per organization. Departments within the same organization share that database and use role and workspace permissions. Quote migrations, custom connectors and replacements for existing software after reviewing scope. The public form records a pricing request only. It cannot provision a client, grant access, promise an integration or create a payment.

## Assisted launches

[Pricing and support terms](../../config/product_surfaces.php) for new inquiries are independent of the Standard billing offer. The public consultation records the selected terms on the inquiry. A request cannot activate Branches, authorize development, change an existing agreement or create a customer login. Existing offers retain their written scope.

| Plan | Setup | Monthly | Scope |
| --- | ---: | ---: | --- |
| Everbranch Store | $0 | $24 through Jan 31, 2027, then $39 for new trials | Self-service with account and product support. Quote hands-on setup or changes separately. |
| Solo Trades | $150 | $100 | One tradesperson, a website and a customized web app. Up to 30 minutes with John each month for small changes after launch. Agree on team pricing before granting additional seats. |
| Everbranch Signature | $499 | $299 | A website and customized web app, guided launch and up to two hours of private development with John each month after launch. |

Confirm scope and collect the setup fee before starting the build. Record the website and app handoff separately from monthly work. Quote larger work and optional services for approval in advance. For a move to Store, review custom workflows, integrations, outstanding work and paid services before changing access, preserve customer records and end the included time on the agreed effective date. Manual agreements and time records govern assisted work. No automatic downgrade, extra charge, credit bank or developer time tracker is provided.

For Solo Trades, confirm the one owner and the Website, Customers, Field Service, Documents and Uploads permissions in the agreement. Verify job and attachment access before handoff. Do not promise unapproved payment processing, SMS, bookkeeping sync or estimates.

## Merchant sales

On a Store website, `/website#store-launch` distinguishes private draft, website published, checkout ready and accepting orders. The owner can rehearse a catalog item, confirm it and simulate pickup or shipment. Rehearsal data stays in the access profile. It creates no live order, stock movement, payment, tax, postage or notification. Changing the fulfillment method clears the rehearsal.

Before admitting a pilot merchant, independently verify paid platform activation, merchant account and tax setup, signed payment events, stock, origin and transactional mail. Shipping also requires weights, reviewed packaging, available destinations and a verified production carrier rate. A local rehearsal cannot establish provider acceptance. The existing commerce operations allowlist, live billing evidence, completed rehearsal and explicit verified-owner action are all required for Store sales. Pausing blocks new orders. Existing payment attempts and refunds retain their original provider lifecycle.

## Native Store sales and rewards

The independent `EVERBRANCH_STORE_SALES_ENABLED` switch defaults to false. Leave Store sales off until the pilot evidence above and the outstanding award and refund decisions are reviewed. An existing operations allowlist entry alone cannot open Store checkout.

For a Store purchase, a consumed, site-specific shopper sign-in link can supply identity evidence. A matching active shopper, the same verified address, a single canonical customer link and the retained review by an active owner are required. The new order’s encrypted service request stores the association identifiers and timestamps. Guests and incomplete associations receive no evidence. A retry preserves the original decision. No sign-in token, address digest or profile identifier goes to the payment provider through this handoff.

This association covers purchase history only. Automatic native rewards remain unimplemented. Existing purchase terms and linked profiles alone do not establish when a native sale earns, which merchandise qualifies, which version of terms applied, or how to allocate a partial refund across merchandise, tax and shipping. The current refund evidence records amounts without that allocation. Prior to activation, define and test those rules, including full reversal, prior redemption, disputed charges, retries, wallet caps and conflicting links. A future reconciler must verify the live paid order, committed inventory and current identity before using the existing idempotent shared ledger. This change neither writes rewards nor grants marketing consent.

## New account and purchase

The public setup starts with photo cards for business templates. Each template resolves its included tools from the current safe public catalog; client module lists cannot override it. Template selection grants no access and starts no provider connection. The saved template continues to `/platform/signup` for email registration. New accounts are active but have no tenant or paid access until their addressed account's signed email verification is completed. Passwords use the existing application rules and hashing. Email delivery failure preserves the account and exposes a throttled resend. Google first-time accounts use the same path; only an explicit verified provider claim for the matching stored address skips email verification. `EVERBRANCH_SELF_SERVICE_REGISTRATION_ENABLED` independently controls enrollment (default true); legacy account-request and existing tenant flows remain available.

New verification emails use the canonical app host and existing `/email/confirm`
flow. A fresh browser confirms the addressed email before asking the owner to
sign in; it never logs in or switches accounts automatically. Inactive self-service
accounts cannot confirm. Previously sent `/platform/signup/verify` links remain
signed, expiring and throttled; a different signed-in account is still rejected.
Expired or changed signatures stay forbidden and show a private, noncached
recovery page. Recovery never looks up the URL's target: only the current active
unverified account can request its own email, or the visitor signs in first.
Verification grants no workspace, trial, paid branch or publishing capability.

Self-service verification SMTP messages disable click and open tracking through
their own `X-SMTPAPI` header, keeping HTML and plain-text signed links direct.
The verification-only plain-text alternative is branded Everbranch. This changes
no SendGrid account setting, marketing message, suppression or delivery policy.
See the provider's [SMTP filters](https://www.twilio.com/docs/sendgrid/for-developers/sending-email/smtp-filters)
and [click-tracking troubleshooting](https://www.twilio.com/docs/sendgrid/for-developers/sending-email/smtp-errors-and-troubleshooting).

After verification, the chosen template is shown once with the business-name form; it is not requested again. A missing template returns to the chooser. The template and business name create one provisional base workspace under a user lock. Included website addresses fit DNS label limits and avoid configured platform hosts. Only this fresh path assigns the owner membership and server cohort marker. The template and safe tool selection survive authentication and provisioning. The purchase page displays the canonical setup/monthly total and acceptance, with tool details collapsed; returning unpaid owners resume this page on login. The workspace guide retains a Your plan link. A URL return displays pending status until the server confirms actual paid evidence.

Only a verified active tenant owner in the self-service cohort (`tenant_access_profiles.metadata.self_service_registration`) can buy. That registration marker grants no paid access. The selected offer supplies setup, monthly cost, currency, included branches and usage disclosure. The review page accepts a server quote hash and current terms version before payment. For existing Standard accounts the first charge is $499 setup plus $299 first month before provider-calculated tax. Subsequent invoices charge the frozen $299 monthly amount.

Before the first provider request, a tenant-serialized intent stores the exact accepted quote, actor, acceptance timestamp/IP/user agent, platform account, test/live environment, checkout request and stable idempotency key in the existing commercial billing mapping. A corresponding existing fulfillment row records its lifecycle. It contains no API credentials. Existing signed billing orders retain their non-null agreement/version/acceptance requirements; self service never fabricates a signature or reuses an unrelated agreement.

Safe public included branches can be selected. Public dependencies are included automatically; hidden/internal connectors and mailboxes retain existing setup/provider controls and cannot be selected or activated through a crafted purchase. Paid owners can add more included branches without another payment. Explicit non-self-service entitlement overrides are retained.

## Provider readiness

- `EVERBRANCH_SELF_SERVICE_PURCHASE_ENABLED=true` enables this purchase lane.
- `EVERBRANCH_SELF_SERVICE_WEBHOOK_VERIFIED=true` is an operator assertion of actual signed callback acceptance; it is not paid evidence.
- Supply the platform `STRIPE_SECRET`, `STRIPE_ACCOUNT_ID` and `STRIPE_WEBHOOK_SECRET` server-side. Test and live accounts stay distinct; rotating a key within the original account/environment does not change the purchase identity.
- Before Checkout creation the app retrieves the authenticated Stripe account, confirms its frozen ID and charges capability, and checks Stripe Tax settings are active. Automatic tax is required. Checkout collects the billing address and displays the provider's final tax. The application does not decide a tax jurisdiction or tax obligation.
- API requests use Stripe version `2024-06-20`, ensuring the tested invoice/payment-intent fields remain stable. Checkout redirects are limited to HTTPS `checkout.stripe.com`.

The existing `/webhooks/stripe/events` endpoint verifies the raw body signature and timestamp before dispatching this lane. Configure Checkout completed/async payment success, invoice paid/payment succeeded/payment failed, subscription updated/deleted, charge refunded and dispute created/closed events. Real provider acceptance must validate the exact account/environment and endpoint signing secret; passing source tests or having a key alone does not establish live readiness.

## Confirmation and recovery

The pending plan page polls the owned read-only status endpoint with the existing
24 scheduled-check limit. A confirmed paid status or an explicitly ended pending state reloads
that same plan GET; an ended attempt is never treated as payment or a reason to
submit another checkout. The server then chooses the current paid, billing-recovery
or review screen. An expired 401/419 session stops polling and offers a sign-in GET
through the saved plan. Network errors, unreadable data, forbidden responses and
unknown outcomes retain their bounded retry behavior. At the limit, Check payment
opens the same saved plan. None of these browser recoveries posts, replaces the
original purchase, resets a trial clock or grants access.

Each status request, including its response body, has a ten-second deadline;
unused error bodies are closed immediately.
Aborting a stalled read leaves payment unknown and resumes only the existing
same-intent read schedule. It cannot escape or extend the 24-check limit, create
another checkout, or turn an interrupted response into payment evidence.

`self-service-purchase-recovery.test.mjs` executes the actual inline production
script over fictional loopback HTTP. It covers paid/nonpending refresh, explicit
401/419 recovery, held-response deadlines and bounded transient/403/invalid-state
handling with zero writes.
The existing trial browser entry point imports it. It is client protocol proof,
not provider acceptance or a new payment; the normal backend purchase/authorization
suites remain authoritative.

Manage billing opens Stripe's hosted portal for the original verified customer, account and environment. The server uses historical signed purchase evidence and an active owner membership; browser fields and legacy customer mappings cannot select another customer. New-purchase flags may remain paused while an existing owner reviews invoices or updates a payment method. Stripe portal configuration controls available subscription actions. An expired paid account is shown billing recovery rather than a second setup purchase.

A redirect, signup, arbitrary session ID, or copied paid flag never activates service. The server retrieves the original Checkout session, subscription, invoice and succeeded PaymentIntent in the original account. Purchase UUID, quote hash, tenant, environment, initial subtotal, currency, customer, monthly unit amount/interval/quantity, invoice association and actual received amount must match. Paid-out-of-band invoices, discounts, pending payments, connected-account events and mismatched references fail closed. Refund/dispute evidence prevents new grants. Renewal refunds and disputes resolve through authenticated charge/invoice/subscription/customer relationships; copied metadata cannot rebind another tenant. The signed receipt, immutable original paid receipt, subscription coverage and applied fulfillment jointly establish eligibility.

Checkout and webhook fulfillment use the same tenant lock. Duplicate webhooks reuse their receipt and fulfillment. A lost Checkout response retries the same frozen request/idempotency key within its safe window. Unknown outcomes are never replaced after that window. A known original session can be resumed; only an authenticated retrieval proving expired + unpaid + no subscription/invoice/payment intent permits archiving it and starting a new attempt. Old attempts remain in purchase history and cannot fulfill the replacement.

`billing:reconcile-self-service` retries retained signed receipts whose remote verification failed. It also refreshes expiring/past-due subscription coverage from retained original signed evidence and current authenticated provider reads, covering missed renewal callbacks. It creates no synthetic Stripe event and never initiates another charge. Schedule every five minutes with overlap protection; retain the original authorized platform credentials for recovery even if new purchases are paused.

`SelfServicePurchaseEligibility::paidForTenant()` is read-only and requires current active paid-period coverage. `hasVerifiedPurchase()` separately establishes historical verified purchase for preserving an already published snapshot. Expiry/cancellation stops new publishing while snapshots and records remain intact. Explicit canonical module restrictions and global publication freezes retain authority. A missing schema, copied registration flag or unconfirmed intent returns false.

## Acceptance

Scoped tests cover canonical prices, all public branch selections, hidden dependency exclusion, explicit terms, signed confirmation, account/mode isolation, manual/unpaid rejection, webhook replay, legacy preservation, branch additions without recharge, renewal/cancellation, expired-session replacement, lost-response idempotency and retained-receipt recovery. The cross-subsystem journey exercises actual signup routes, mailed signed verification, provisioning, checkout, signed webhook, real eligibility, publishing and public subdomain rendering with fictional Stripe responses. Before live launch also complete an actual provider test purchase, signed callback, receipt/subscription matching, workspace entitlement, publish and expiry/retry exercise. No source test should be reported as a real payment or a live published customer site.
