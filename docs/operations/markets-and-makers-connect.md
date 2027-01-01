# Markets & Makers checkout and maker payouts

## Account and fee decisions

Start with the [marketplace funds runbook](markets-and-makers-funds.md) before configuring any live account. Its dedicated account, bank schedule and settled refund balance checks apply in addition to the transfer checks below.

Evergrove Software LLC owns the businesses. Evergrove project work and Everbranch subscriptions share one billing account. The landlord transaction ledger labels recognized invoice and agreement categories, including mixed work, without adding payments or granting refund authority from labels. Search for either brand. Unknown charges remain uncategorized.

Markets & Makers uses its dedicated US merchant account as the Stripe Connect platform. One native bag group creates one [platform charge with separate transfers](https://docs.stripe.com/connect/separate-charges-and-transfers). Each seller fulfills its lines independently. Keep Shopify-hosted purchases, other pickup groups and other payment providers separate. Preserve the original account, API version, currency, mode, seller terms and checkout identifiers on every retry and refund. A previously connected merchant being able to receive funds does not establish its authority to pay other accounts.

Keep standard native commission at 10% of merchandise plus 3% and 25¢ processing per paid order. The fixed amount is shared across the order by merchandise value. Retain the verified Retail benefit, negotiated agreements and organizer terms. No buyer surcharge. For $50 and $30 of merchandise at the standard rate, plus $6 shipping per maker, seller credits are $49.35 and $32.00. A simulated $6.44 tax brings the buyer total to $98.44. Sales tax, postage obligations, maker earnings and organizer amounts are separate from platform earnings. Stripe charges, Connect costs, disputes, refunds and shipping adjustments still need reconciliation against provider statements.

## Maker agreement and setup

Choose **Markets & Makers** or **Both checkouts** in Shop setup. The owner can
review the effective shop rate and any product-specific rates before picking a
delivery method. Each offer uses the published fee schedule, the shop's verified
Retail benefit where eligible, or the applicable negotiated override. Only an
active owner of an approved shop can accept. Saving a path or setting up a bank
account never signs a contract.

The rate acceptance and its `maker.agreement_accepted` audit record commit together.
The record identifies the maker, signing identity, acceptance, checkout
provider, version, text and digest. Setup and checkout require a matching
signature for versioned offers. A legacy Shopify cart signature cannot
authorize a native order. Increment `MakerAgreement::VERSION` when publishing
revised terms requiring new consent. Each signature is retained, even if its
rate ID stays the same. Replays do not add a second signature. Agreements
predating versioned receipts retain their original eligibility. Review prior
signed copies in **Maker agreement**. Cancellation cost recovery requires
its own approved optional addendum and the original checkout receipt.

**Finances** resumes [Stripe-hosted onboarding](https://docs.stripe.com/connect/hosted-onboarding).
Stripe collects identity and bank information. After the redirect, check the
provider status before treating a bank as connected. A completed setup does
not authorize checkout, fulfillment, transfers or live sales. Transfer timing
uses the configured schedule and bank arrival remains separate. An absent
calendar blocks new live native signatures. Verify the third-banking-day
schedule and per-sale first deposit hold before inviting pilot makers.

If Finances shows **Payout setup paused**, review the dedicated account's live
Connect settings. Stripe's `platform_registration_required` means the
marketplace must finish live Connect registration. A completed sandbox setup
or access to the live Stripe Dashboard does not complete that registration.
Use the maker's support reference to find the application log and its Stripe
request ID. Open that request in the correct account's Workbench.

After correcting the platform, have the same maker owner select **Retry setup**
in Finances. The application retries the saved request with its original
idempotency key during the retry window. Do not create a replacement recipient
in the Dashboard or change the saved request to bypass the failure. If the
request has expired, inspect the original request and account in Stripe before
deciding how to continue. **Check status** reads the current state of an
existing recipient and can recover a missed browser return. If the maker
returns signed out, sign back in from the same browser to open that shop's
payout setup. Check the status there before continuing.

For Shopify-hosted sales, review the separate Shopify agreement and billing in
the connected catalog. The legacy central Shopify cart retains its published
rate agreement without native Stripe payout clauses.

## Studio pickup and Shopify stock

Check an approved maker's pending, unallocated Everbranch listing against
its retail store before showing availability. Use the verified workspace
manager's user ID. The location is the numeric Shopify location ID.

```sh
php artisan marketplace:shopify-stock MAKER_SLUG LISTING_SLUG LOCATION_ID --owner=MANAGER_ID
```

1. Check the source product, option, inventory item, USD price, store and
   location. Confirm the studio's address and Google Maps listing. Record
   the review date, local time zone, regular hours and special closures
   under the maker's reviewed studio pickup settings. The display hides
   regular hours after 30 days. Review again after holiday changes.
2. Repeat with `--bind` to save the source and audit record. The command
   leaves the listing pending and moves no inventory. Availability uses the
   lower of the live location count and the online quantity. A failed read
   suspends purchasing. Confirm the public item, the private count and the
   absence of a second native allocation. No buyer, seller or billing consent
   is implied. Shopify checkout still requires separate channel approval.
3. Show pickup hours only for confirmed pickups. Wait for a ready notice
   before inviting the shopper to visit. Verify carrier quotes separately.
   Never activate pickup across a whole store to display a studio address.
4. For a future handoff, stop sharing the Shopify option, reconcile open
   orders and carts, archive the Shopify product and reconcile the old
   mirror to zero. Run the command with `--release` only after confirming
   the archived source. A retired source stays closed. Verify a new physical
   count and allocate it to the original draft before native approval.

### Inventory-only studio pilot

To prepare a pickup-only draft, keep **both checkout switches off**.
The actor must manage the maker’s workspace and be a verified marketplace
operator. Use the existing inactive studio pickup ID from the reviewed
profile. The pending listing must be in the maker/listing pilot allowlist
and already bound to its retail source.

```sh
php artisan marketplace:stage-studio-pickup MAKER_SLUG LISTING_SLUG PICKUP_ID --owner=USER_ID
```

The preview reads Shopify stock. Check the displayed draft, revision and
address, then repeat the same command with the printed `--apply=...` value.
Changed reviews require a fresh preview. An identical replay is a no-op.
This activates only the reviewed location for that listing and saves it
as a pending pickup-only draft. It does not grant Shopify access, copy
inventory, choose a preparation time, accept terms or open checkout.
Keep the ready notice as the pickup instruction unless the maker supplies
a specific preparation time.

Leave `MARKETPLACE_SHOPIFY_STOCK_PILOT` unset until rehearsing one reviewed
studio listing. Set it to `MAKER_ID:LISTING_ID:PICKUP_ID` using local IDs.
The separate invited buyer, maker/listing, payout, seller approval and manual
card checks still apply. Repeat the pickup rehearsal after changing the
binding or listing. Only that product can prove the studio rehearsal.

In **Shop setup**, the invited maker sees the reviewed item and its current
status. A pickup-only invitation leaves the maker's saved shipping preferences
intact. Review the selling agreement, confirm the pickup details and review
the product before using **Test pickup**. The test reads the available units
at the bound Shopify location. It places no hold. The owner must confirm
media rights and accept the current community promise once per shop.

Check the studio or event tax address when activating pickup. An active
location needs a US street address, city, postal abbreviation and ZIP or
ZIP+4. An inactive location can be saved without an address for tax.
The same checks run during pickup testing and before a card tax quote.
A rejected pickup tax quote releases the hold before card payment begins.

In Operations → Payments, verify invited sign-in and blocked guest checkout.
Use **Studio pickup only** after checking the named item's location, hours,
preparation time and handoff. If the studio is missing, check the approved
listing, active location, stock binding and pilot lists before proceeding.
Save both checks explicitly. Changes to invitations, eligible products,
payout makers or pickup configuration require another review. General
shipping and guest checkout each require separate approval outside the pilot.

- The retail app declares [optional inventory access](https://shopify.dev/docs/apps/build/authentication-authorization/manage-access-scopes).
  A Forge deploy does not publish a Shopify app version or grant the permission.
  Review the retail app version separately, including its extensions. After
  publishing the optional scope, ask the store owner to grant only
  `write_inventory` using [Shopify’s optional scope flow](https://shopify.dev/docs/apps/build/authentication-authorization/app-installation/manage-access-scopes).
  Open `https://admin.shopify.com/store/{store_handle}/oauth/install?client_id={retail_client_id}&optional_scopes=write_inventory`
  for the reviewed store and app. Verify the grant with
  `currentAppInstallation.accessScopes` using that installation. A regular
  reinstall will not request it. Leave the wholesale and sales channel apps alone.
- Use a Shopify partner development store with its own test app and
  separate callbacks for a local Stripe test run. Check the shop's
  `plan.partnerDevelopment` value first. The CLI default can point at a live store.
  Verify the retail installation has product and location reads plus
  `write_inventory`. Use Shopify Admin GraphQL 2026-10. A production sale
  requires production mode and a non-development retail store.
- Check the last unit with two competing buyers. One confirmed
  [inventory adjustment](https://shopify.dev/docs/api/admin-graphql/2026-10/mutations/inventoryAdjustQuantities)
  must reduce `available` at the bound location before Stripe opens a card.
  Each change compares [the previous quantity](https://shopify.dev/docs/api/admin-graphql/2026-10/input-objects/InventoryChangeInput)
  and uses a persisted idempotency key. Markets & Makers owns the order.
  Verify capture leaves the deduction in place, creates zero Shopify orders
  and leaves the Everbranch mirror untouched.
- Exercise expiry, a partial cancellation and a full cancellation. Check
  the recovery job returns only confirmed canceled units once, including
  after clearing the pilot setting. Keep the original installation and
  mapping available until all operations reconcile.

`php artisan marketplace:recover-shopify-stock` runs every minute, including
while sales are paused. It can write inventory for outstanding operations.
A failed run requires checking the encrypted `shopify_studio_hold` and
`shopify_studio_return` records against the original Shopify location and
reference URI. Replays use the same request. Only a definitive stale
comparison can trigger a fresh return request. Unresolved writes stop for
review after one hour or three stale returns. Verify the original adjustment
history before intervening. A stock count alone cannot prove a sale or return.
Shopify can return a null `quantityAfterChange` on an accepted adjustment.
Check the original reference, item, location and signed change to available
units. A missing field or conflicting count still requires reconciliation.

### Pickup deadlines and directions

The maker chooses when quantities should be final in market local time.
Use the earliest event, maker or product preparation limit. Close new event
checkouts 45 minutes before that instant. With a 5 pm limit, shoppers must
start before 4:15 pm. The marketplace card form gives each shopper 15 minutes
to pay and 30 minutes from authorization to cancel. Reloads preserve the
original clock. A retry with the same checkout ID, shopper, session, bag
and pickup terms can resume a valid reservation across the cutoff. A fresh
checkout cannot. Keep the agreed final deadline in the order snapshot.

Keep `MARKETPLACE_EVENT_CARDS` off in production until event pickup has
its own payment approval. This switch cannot enable checkout or bypass
invitation, listing, funding, tax, account or sales limits. Studio inventory
is restricted to its reviewed location. Other pickup locations require a
separate stock allocation.

Verify an approved maker with active pickup, valid hours, an active offer
and stock can take a reservation before a booth is assigned. Assign, move and
clear the booth and check that only affected shoppers receive each change once.
Keep buyer pickup codes private. Confirm cancellations, venue changes and
withdrawals continue to trigger review. Reconcile uncertain payments before
adding their quantities to packing lists.

Open **Pack pickups** to check paid units by event and product. The amount
to pack excludes units already ready and units under review. In **Operations →
Orders → Payment links needing review**, match overdue references with the
original Stripe account before releasing stock or taking another payment.
For a canceled Shopify hold, verify the return against the original store,
item and location even if the listing price or publication status changed.

## Rollout plan

1. **Isolate the platform.** Use the verified Markets & Makers store and a dedicated US Stripe account. For local tests use only a disposable database, test merchant binding and sandbox credentials. Keep public checkout and live payments off. Never put provider credentials in fixtures, receipts, logs or Git.
2. **Enroll a maker.** Only an approved shop owner can request [Stripe-hosted Express onboarding](https://docs.stripe.com/connect/accounts-v2). New recipients use Accounts v2 with an Express dashboard and transfer capability. Existing recipients retain their original API family. Bank and identity data stay with Stripe. Confirm fresh requirements, owner, account metadata, capabilities, US dollars and automatic daily bank payouts. Check interrupted returns and pending verification. The redirect itself grants no privileges.
3. **Verify buyer payments.** Confirm Stripe Tax head office, product codes, applicable jurisdictions and the merchant's delivery terms. Test one order across two makers, one shipping selection, common pickup, separate fulfillment groups, an expired link, a decline and a lost response. Verify the original provider total, lines, tax, address, stock and customer receipt. Test partial refunds both before and after settlement. Test duplicate, missing and delayed callbacks.
4. **Prove settlement.** Fulfill one maker first and leave the second pending. Verify ledger credits against accepted terms and fees, wait out the first-payment hold, then run settlement twice. Check the two transfer destinations and amounts against a single payment. Reconcile each destination payment to the actual automatic payout and test late failure. Confirm refund and dispute holds, unavailable balance, mismatched recipient and timeout recovery. Test the operator stop and recovery path.
5. **Release separately.** Require the above evidence, a signed sandbox callback bound to the intended live merchant, live verification, adequate platform balance and a reviewed merchant pilot before opening general sales. No production access or payout authority follows from this document.

## When Stripe pauses maker setup

If Stripe returns `account_creation_losses_collector_unavailable`, the maker sees **Payout setup paused**. Check the platform account and mode in Stripe Connect → Platform profile. For this integration, buyers pay the marketplace, payouts can be split between sellers, and sellers use Express with Stripe-hosted onboarding. Confirm that the authorized business representative has approved the refund and chargeback responsibilities. Stripe's acknowledgment can apply to relevant live transactions even from a sandbox.

After the platform resolves the block, the original signed-in owner can use **Retry setup** in Finances. The app reuses the reserved request, account binding and idempotency key. After 29 days, review the original operation against Stripe before starting another. Do not replace the owner, change liability settings on the request or create a second account to clear the warning.

A manual test payout can exercise a bank connection. Only a paid, unreversed automatic bank payout with completed reconciliation and the matching destination payment and amount proves the first deposit.

## Configuration

### Delivery checks

Register separate Stripe **own-account** snapshot destinations for the operator test and the marketplace platform. Use the Everbranch application host at `https://app.theeverbranch.com/webhooks/marketplace/stripe`. The public shopping host serves buyer routes only. Pin the snapshot API version to `2025-06-30.basil` to match the payment client.

| Destination | Events | Signing secret |
| --- | --- | --- |
| Operator sandbox | `checkout.session.completed` | `MARKETPLACE_STRIPE_TEST_WEBHOOK_SECRET` |
| Marketplace platform | `checkout.session.completed`, `checkout.session.expired`, `payment_intent.amount_capturable_updated`, `payment_intent.succeeded`, `payment_intent.canceled`, `charge.refunded`, `refund.updated`, `charge.dispute.created`, `charge.dispute.updated`, `charge.dispute.closed`, `transfer.reversed` | `MARKETPLACE_STRIPE_PLATFORM_WEBHOOK_SECRET` |

Verify each destination in its own account and mode. A duplicate copy of a sandbox operator checkout or payment event can reach a test platform destination. Its acknowledgment never counts as the operator check. A payment containing both order and operator markers is invalid. Keep legacy connected-account signing material separate. Local forwarding proves the receiver works in isolation. Complete the deployed operator check again after binding the intended merchant and verify delivery at the registered endpoint.

### Platform and settlement settings

#### First live pilot

Keep public sales and automatic transfers closed through deployment. The approved live settings are `MARKETPLACE_REFUND_RESERVE_CENTS=50000` and `MARKETPLACE_PILOT_GROSS_CAP_CENTS=40000`. The settings default to those values for the live platform. Editing configuration moves no money.

Follow the [invited pickup checklist](../markets-and-makers/launch-checklist.md#before-the-first-charge). Keep these checks independent.

1. **Callbacks.** Verify genuine signed live delivery to the marketplace's own [Workbench destination](https://dashboard.stripe.com/workbench/webhooks) at `/webhooks/marketplace/stripe`. Match the account, mode, event ID and delivery status. Use a private, expired setup session for a no-charge delivery check. Reuse signed sandbox payment, cancellation, refund and replay evidence for the handler. Reconcile actual payment events when the invited order runs. The [business route](self-service-payments.md#stripe-callbacks-and-bank-payments) at `/webhooks/website-stripe` has its own approval. Leave its shared verification switch unchanged when preparing the dedicated card pilot.
2. **Tax.** Match the issued state registration and effective date with the dedicated account’s [Tax locations](https://dashboard.stripe.com/tax/locations). Confirm the live item calculation at the saved pickup tax address with no shipping fee. The head office setting and the fictional tax used by tests are separate from this proof.
3. **Admission.** Match the original approval, price, stock location, recipient and invitation before enabling manual card capture. Check the same settings on the web and queue workers. Save the operator’s access and delivery checks for the current scope only. Leave other channels closed.

#### Funding and verifying the $500 reserve

1. Confirm the live marketplace platform and the business bank. In Stripe, open **Balances → Add funds → Refunds and disputes balance → USD**. Follow the [bank transfer instructions](https://docs.stripe.com/get-started/account/add-funds) for that balance. Check for existing incoming transfers before sending money. Linking a payout bank alone does not fund the reserve.
2. Verify that the funds have settled on the same live platform. For dedicated refund funding, count only USD in `refund_and_dispute_prefunding.available`. Stripe excludes this balance from automatic bank payouts. Never count pending amounts, other currencies or `connect_reserved`. A fully funded refund balance requires no second $500 hold in Payments.
3. Before new live card starts and maker transfers, the app retains any shortfall in available USD Payments funds. Protect that shortfall from bank sweeps if using Payments to cover the reserve. The Payments balance must also cover every unresolved outgoing claim and the proposed transfer. Excess refund funding cannot pay makers.
4. Reconcile the transfer audit's `balance_check` against the [Stripe balance](https://docs.stripe.com/api/balance/balance_object). It records the target, refund prefunding, remaining Payments hold, available Payments funds and in-flight claims in cents. For a $49.35 transfer in progress plus a new $32 transfer, Payments needs $81.35 with $500 prefunded, $101.35 with $480 prefunded, or $581.35 without prefunding.

#### Incoming payments during a Stripe Tax debit

The pilot and Maker Plus can accept payments in the `sales_only` state. This requires a reconciled ledger with zero outstanding obligations, no pending orders or transfers in flight, full settled refund prefunding and a Payments deficit of at most $1. The latest consecutive settled USD Stripe Tax calculation fees must match that deficit exactly. Unknown debits, stale checks and larger gaps require review. The app checks coverage again before starting a payment. The operator still sees the shortfall. Keep maker payouts paused until the full funds check returns `protected`. The reserve and all transfer checks remain independent.

#### Pilot capture and limits

Use manual capture for the pilot. Only options with a fixed gross quote before authorization can start. The pilot counts authorized amounts including tax and shipping, then counts captured gross once. Unknown responses retain capacity. Confirmed cancellation or expiry releases it. A partial refund, fulfillment, payout or elapsed time alone does not release captured gross. A full refund needs matched provider records and applicable tax reversals. Review the cap before expanding the pilot. Keep the original account and credentials available to reconcile existing attempts and refunds when admissions pause.

Turning off cancellation-term approval stops new checkouts from attaching receipts. Keep accepted receipts and apply the original terms to earlier orders.

#### Private card pilot

The live native marketplace platform requires three explicit lists in addition to the gross cap. Record the approvals before opening checkout. Use IDs from the same environment as the checkout.

| Setting | Required value |
| --- | --- |
| `MARKETPLACE_PILOT_BUYER_IDS` | Active marketplace identity IDs, comma separated. For example, `41,52`. |
| `MARKETPLACE_PILOT_MAKER_LISTINGS` | Exact approved maker and listing ID pairs, such as `7:93,8:94`. |
| `MARKETPLACE_PILOT_PAYOUT_MAKER_IDS` | Makers approved for settlement, such as `7,8`. A pilot sale needs the maker on this list even while weekly transfers are off. |

For setup before a sale, use `MARKETPLACE_STRIPE_ENROLLMENT_PAIRS` with comma-separated `maker_id:owner_identity_id` pairs. Verify the approved shop and its active owner. Apply through the normal configuration release and confirm **Set up payouts**. This grants only the owner's Stripe enrollment and leaves checkout, settlement, and the reviewed pilot scope unchanged. Remove the pair when moving to the separately approved payout list.

Makers on the payout list already have enrollment access. Removing both forms of admission blocks new recipient creation and retries without a saved Stripe account. Existing Stripe recipients can still finish verification and manage their accounts. Sandbox enrollment remains independent.

These examples are fictional. Check each listing's current maker and approved status. Each participating maker needs an approved delivery setup and a distinct, ready Stripe recipient tied to an active owner. Confirm the publishable key belongs to the selected Stripe account and mode. The app rechecks saved recipient readiness and delivery eligibility on checkout. Transfer processing separately verifies each recipient at Stripe.

Anyone on the buyer list can buy any allowed pair. A missing, empty or malformed list closes admissions. The buyer must sign in to the invited marketplace account. An email entered at checkout grants no access. Every item in the submitted delivery group must qualify. Only manual cards can start a native pilot checkout. Independently hosted stores retain their own checkout policies.

1. Keep checkout disabled while applying the lists to web and worker processes. Refresh cached configuration and restart workers through the deployment process. Resolve any outstanding hosted payment links and earlier unconfirmed test checkouts before enabling the pilot. Retain the original account configuration for reconciliation.
2. Rehearse in a separate test database with dedicated sandbox credentials. Setting either buyer IDs or maker/listing pairs enables restricted sandbox checkout. Supply the payout list separately to test settlement restrictions. Leave all three unset for unrestricted sandbox checks, including guests. Verify rejection of a signed-out buyer, a different account, a wrong maker pair and a mixed bag. Verify one authorized low-value order, the 30-minute cancellation window, final shipping and tax, capture, receipt and maker balances.
3. The browser requests a fresh server check immediately before Stripe confirmation. The server verifies that a new charge was initiated within two minutes of that check and rechecks eligibility when admitting the hold. A stale Stripe form can still result in a temporary bank hold. The worker voids an ineligible hold through the original PaymentIntent's cancel endpoint and releases stock only after confirmation. A delayed webhook uses charge creation time. Keep card processing and signed callbacks running.
4. To pause, disable marketplace checkout and refresh all processes. To narrow access, remove the corresponding IDs or pairs and refresh all processes. The payout list independently limits new weekly claims, including when sales are closed. Removing a maker prevents new pilot checkouts and new automatic claims for that maker. Resolve any unpaid earnings before removing a maker. Existing admitted holds, adjustments, captures, refunds and bank reconciliation continue. Do not remove credentials or switch to a different merchant during a pause.

#### Apple Pay and Google Pay

Wallets authorize the same Stripe card PaymentIntent as card entry. The saved
pickup location or shipping quote, receipt identity, pilot checks, stock
reservation and cancellation period still apply. Shopify-hosted Shop Pay is
configured separately by the maker.

1. On the marketplace platform, register the exact HTTPS checkout host under
   [payment method domains](https://dashboard.stripe.com/settings/payment_method_domains).
   Check the sandbox and live account separately. Each wallet must also be
   enabled in the platform's [payment methods](https://dashboard.stripe.com/settings/payment_methods).
2. In the sandbox, open checkout on an eligible wallet device. Confirm the
   quoted total, dismiss the sheet and check that card entry still works.
   On a device without a wallet, verify the card form appears by itself.
3. Approve a sandbox order. Verify one authorization, the signed event, the
   30-minute cancellation window and one final capture. Cancel a second
   order and confirm the hold and stock reservation are released. An offline
   browser test exercises the callbacks but cannot verify a device wallet.

#### Activation

- Keep the marketplace's public, store and provider checkout controls independent. Use the native everbranch checkout provider. Configure MARKETPLACE_STRIPE_PLATFORM_ENABLED, MARKETPLACE_STRIPE_PLATFORM_ACCOUNT_ID, MARKETPLACE_STRIPE_PLATFORM_SECRET, MARKETPLACE_STRIPE_PLATFORM_LIVE and MARKETPLACE_STRIPE_PLATFORM_WEBHOOK_SECRET together. The platform secret must belong to the account collecting the payment. Keep it distinct from billing. A live key is accepted only in production. Test keys for this path are confined to local and testing environments.
- Use the platform's **own account** endpoint at /webhooks/marketplace/stripe for Checkout completion and expiration, refunds and disputes. Keep a separate signing secret for legacy connected-account callbacks. Event signatures, account scope and mode must match. API versions are pinned independently for payments and Accounts v2. Verify the credential can read its own account and balance, create and read Checkout, list line items, handle refunds and disputes, manage recipients and hosted account links, inspect connected balance settings, create and list transfers, and read connected payouts and balance transactions.
- For the operator's $1 test under **Operations → Payments**, set MARKETPLACE_STRIPE_TEST_OWN_ACCOUNT=true, MARKETPLACE_STRIPE_TEST_STORE_ID to the verified store, MARKETPLACE_STRIPE_TEST_CONNECTED_ACCOUNT_ID to the sandbox platform, and MARKETPLACE_STRIPE_TEST_BOUND_LIVE_ACCOUNT_ID to the intended live merchant. Use MARKETPLACE_STRIPE_TEST_SECRET_KEY and MARKETPLACE_STRIPE_TEST_WEBHOOK_SECRET from the sandbox, with a distinct own-account Checkout completion endpoint on the app host. This separate signed verification creates no supplier earnings. A legacy connected-account test cannot satisfy the new gate. A new binding requires fresh proof. Keep MARKETPLACE_STRIPE_LIVE_VERIFIED off until verified independently.
- Keep MARKETPLACE_AUTOMATIC_PAYOUTS off pending acceptance. The banking-day schedule below replaces the original weekly transfer plan. MARKETPLACE_INITIAL_HOLD_DAYS defaults to 14 with a 14-day production minimum on **each** sale until a bank deposit is verified for the same maker, platform, mode and recipient. An older order cannot release a newer one. Protect the refund reserve, pending claims and unpaid maker earnings.
- Every 30 minutes marketplace:reconcile-maker-payouts checks enrolled accounts and existing payments. Match the transfer destination payment to the automatic bank payout by balance transaction. Continue checking confirmed deposits for late failures for 14 days. A transfer alone cannot mark a bank deposit complete.

### US banking-day releases

The approved default is `MARKETPLACE_MAKER_BUSINESS_DAY_PAYOUTS=true`. Setting it to false restores the original Monday 08:00 Eastern schedule with one claim per week. This setting controls release timing alone. It cannot start sales, enable automatic payments, change Stripe settings or override any existing hold. Pause new transfers while switching schedules and reconcile outstanding claims first. Keep the historical operation kind so previous payouts remain traceable.

Count capture as day zero in America/New_York. A fulfilled sale qualifies on the third [US banking day](https://www.frbservices.org/about/holiday-schedules/), subject to the initial hold and existing reviews. A Friday capture normally qualifies Wednesday. From 08:00 Eastern through 23:45 on banking days, marketplace:settle-makers picks up eligible earnings every 15 minutes. Late fulfillment qualifies at the next run. Keep one claim per maker per Eastern date. A second sale after a claim waits for the next banking day and the bank confirmation. Negative adjustments still reduce earnings immediately. An in-progress deposit pauses the next transfer. The maker estimate is a release date. Stripe and the receiving bank control arrival.

Before admitting sales, confirm how the platform keeps net sale proceeds available through the hold. Stripe warns that [automatic bank payouts may interrupt transfers](https://docs.stripe.com/connect/marketplace/tasks/accept-payment/separate-charges-and-transfers). Review any platform-wide payout change with the owner, especially when the same account receives other revenue. Leave each maker’s daily bank schedule separate. Dedicated refund funds cannot cover maker earnings. Test with insufficient available USD, then retain both makers’ amounts and repeat the release and reconciliation checks.

## Read-only sandbox check

Run `php artisan marketplace:check-sandbox <maker-id-1> <maker-id-2>` in an isolated local or testing environment after enrolling two fictional makers. With no arguments it can also identify missing configuration. The command rejects live mode. It checks the store and owner bindings, test account, balance, Stripe Tax settings and distinct v2 recipients with active transfers and daily bank payouts. It only reads provider state. Separate evidence is required for the signed callback, tax jurisdiction, actual sandbox payment, transfers and deposit matching. Keep keys in secure environment configuration.

## Shopper cancellations

- Leave MARKETPLACE_MANUAL_CARDS off until rehearsed. For an isolated test use the dedicated marketplace account's matching MARKETPLACE_STRIPE_PUBLISHABLE_KEY and private test credentials. The new flow uses Stripe Elements, a manually captured US card PaymentIntent and the [Stripe Tax custom integration](https://docs.stripe.com/tax/payment-intent/custom). Verify registrations, product classification and the account default product tax code before testing. The pilot assumes the account default applies to all eligible products. Exclude goods that need another code.
- Use the marketplace platform endpoint for payment_intent.amount_capturable_updated, payment_intent.succeeded, payment_intent.canceled, charge.refunded, charge.dispute.created, charge.dispute.updated, charge.dispute.closed, refund.updated and transfer.reversed in addition to historical Checkout events. Keep the platform secret distinct from billing, legacy callbacks and the $1 test. Neither a browser return nor a webhook alone settles an order.
- Applies to new dedicated platform cards with a selected EasyPost FedEx quote or ordinary pickup. Dated event reservations, legacy hosted sessions, flat-rate test shipping, Shopify, Shop Pay and PayPal retain their own flows. See the [shipping handoff](markets-and-makers-shipping-handoff.md).
- Once authorized, the buyer can reduce quantities or remove items for 30 minutes. The original hold can remain visible until the bank releases it. On a partial change, check the same destination and service, carrier costs for affected makers, discounts, subsidies, revised seller shares and Stripe Tax. A change requires confirmation before the server deadline. If a valid request cannot be priced safely or raises the total, cancel the authorization and return the shopper to their bag. Release the entire reservation only after definitive evidence of cancellation. Never authorize a label or fulfillment before capture.
- Keep `marketplace:process-cards` running every minute even if new sales are stopped. It handles abandoned attempts, stalled quotes, due captures and interrupted responses. The capture claim and cancellation claim are mutually exclusive. Match the original intent, mode, nonce, amount and charge before finalizing inventory. Record the final tax calculation exactly once. A refund needs its own item and shipping tax reversal before earnings can be released. Recover failed operations on the same account and original identifiers. Investigate `card_reconciliation_required` and unresolved setup older than 22 hours against Stripe. Never send a replacement payment or free uncertain stock.

### Other payment windows during the pilot

Only platform cards can start a native payment during the restricted pilot.
Unsubmitted Shop Pay and PayPal windows can return to the bag and release
their reservation. Keep original callbacks, receipt checks and refunds running
for payments already sent. Shopify-hosted sales stay with each approved shop
and have their own checkout, fees and refund process.

## Refund responsibility

Stripe debits the platform for [refunds](https://docs.stripe.com/refunds) and [disputes](https://docs.stripe.com/connect/disputes). A maker transfer is independent of a shopper refund. Ordinary buyer cancellations leave the processor expense with Markets & Makers. Refunds reverse the original maker credit. Retain every existing agreement and order. Review the new optional cancellation addendum before enabling MARKETPLACE_REFUND_TERMS_APPROVED in production. Only new standard or Retail orders carrying the maker's accepted receipt can incur a reviewed cost for a maker-caused cancellation or incorrect item.

Use Orders → Refund review to record the reason and evidence. Review the actual unrecovered processor fee after credited fees, prorated by refunded item value including item tax and excluding shipping. A negative adjustment stays with that maker. A separately verified transfer reversal tagged with `metadata.marketplace_recovery` equal to the review UUID credits the corresponding recovery to avoid collecting twice. Review unmatched or ambiguous reversals, negative balances and disputes before further transfers. No automatic external bank debits. Recovery and reserves reduce exposure but cannot guarantee collection.

## Recovery

Pause new transfers with MARKETPLACE_AUTOMATIC_PAYOUTS=false. Leave the platform connection active for reconciliation. Stop new sales separately. Keep historical merchant credentials and callbacks available for refunds. If a transfer response is lost, look up the original transfer group. Do not issue a second transfer or use a manual bank payment. A definitive rejection for insufficient balance or capabilities can be resolved in HQ after checking Stripe, the recipient and the empty original transfer group. The weekly claim remains in place. A failed deposit requires investigation on the connected account. Resolve returns, unallocated refunds, disputes and negative balances before release.

## Rehearsal evidence

### Dedicated US sandbox, December 18, 2026

All 11 platform event types listed above were observed across the signed local rehearsals, including the operator's Checkout completion. Stripe rejected `automatic_tax[enabled]=1` on the hosted session. Serialize the literal form value `true` and verify the outgoing request body. A fresh session then returned tax enabled and unpaid. Expiry restored stock once under replay. A signed refund metadata update produced no second debit or tax reversal. Reversing a separate 50¢ test transfer restored both balances and credited the matched recovery once across two deliveries.

Signed Stripe CLI deliveries exercised the Laravel receiver against isolated SQLite. The operator's hosted $1 check verified once, rejected a modified body and created no shop order. In the card window, a decline retried against the same payment. Full cancellation restored both items with zero charged. The app advanced its test clock to the 30-minute deadline, captured $92 once for two makers and captured $56 after dropping the vase in a separate run. The app used two simulated $6 shipping quotes and Stripe returned zero tax. The two-maker credits were $49.35 and $32. The single-maker credit was $49.25. Refunds of $30 then $62 cleared the full order. Refunding $56 cleared the reduced order. Shipping credits remained blocked until operator allocation. Repeating allocation produced no second debit.

Use [Stripe's dispute object](https://docs.stripe.com/api/disputes/object) in fixtures. The sandbox returned a `du_` identifier, which exposed an incorrect `dp_`-only check. Real test dispute creation, update, closure and duplicate deliveries held earnings during review and cleared the dispute hold only after the original merchant reported a win. A closed event alone cannot resolve a loss or a separate review.

In a separate transfer rehearsal, two original sale transfers appeared in recipient balances. Both manual probes reached Stripe Test Bank. Running the reconciliation service twice on sandbox responses while the automatic payouts were outstanding left both first-deposit holds intact. Recheck the actual automatic payout records before acceptance. Local forwarding does not verify deployed credentials, production delivery, tax collection, actual carrier rates, real bank deposits or outgoing email.

### Earlier provider and fixture checks

On December 18, 2026, a temporary US Stripe sandbox using the marketplace's pinned 2025-06-30.basil API rejected both full and reduced captures with `final_capture=true` on ordinary single-capture cards. Omit the multicapture option. With the corrected request, separate $98.44 authorizations produced one $98.44 capture and one $59.92 capture. Stripe retained the original authorized amount on the reduced PaymentIntent, and reported $59.92 received and zero still capturable. Replaying each capture with its original key returned the same charge. A $38.52 partial refund and $59.92 remainder refunded the full charge. A $59.92 refund cleared the reduced charge. Refund retries returned the same IDs. A separate authorization canceled with zero received and a declined test card returned `card_declined`.

These direct Stripe API tests used supplied totals. The temporary sandbox could create and expire an unpaid US shipping Checkout session with two items and $12 shipping, but lacked a Stripe Tax head office and Connect permissions. It cannot prove the marketplace's tax setup, signed callbacks, maker transfers or deposits. Local Chromium and WebKit tests at 320, 390 and 1280 pixels exercised item removal with simulated providers. Keep public payments and automatic transfers off pending the dedicated platform rehearsal.

In the Evergrove Stripe sandbox, Workbench rejected v1 account creation. Accounts v2 created a fictional US Express recipient and opened hosted onboarding through the test bank review step. Both Stripe-provided example accounts rejected transfers with insufficient capabilities. V2 reads and dashboard-link creation in Workbench returned permission errors. An active provider account and a ready bank payout still require independent proof.

Stripe-hosted guest Checkout accepted a $50 mug, $30 vase and $12 shipping with no tax due in the initial sandbox configuration. The $30 and $62 refunds succeeded. A separate test-mode $98.44 payment was refunded in full. A simulated decline returned card_declined. A temporary South Carolina test jurisdiction calculated $6.44 tax on $92 and was expired after the test. These were provider exercises in Stripe Workbench. They did not exercise application credentials, signed delivery to the application, a successful transfer or bank delivery.

For local evidence run Pest on tests/Feature/Marketplace and tests/Feature/Billing/LandlordTransactionLedgerTest.php with isolated SQLite. Set MARKETPLACE_CONSOLE_FIXTURES=1 after a frontend build, then run node scripts/qa/marketplace-buyer-checkout.mjs and the marketplace Playwright management tests. Run the native `card window` tests with MARKETPLACE_CONSOLE_FIXTURES=1, then `node scripts/qa/marketplace-card-window.mjs`. Those tests use two simulated $6 FedEx shipments. A full $98.44 charge should produce $49.35 and $32.00 credits, two independently fulfilled transfers, and two separately matched simulated bank deposits. Removing the vase before capture should leave a single $59.92 charge. Recheck both cases against the dedicated Stripe sandbox with real signed delivery before a pilot.

The local payment tests intercept provider traffic and cover mode and account mismatches, replay, order reconciliation, holds, settlement and late failures. Keep local evidence separate from provider acceptance.

The settlement audit also checks bank attribution across every payout page, including a valid match on a later page, conflicting matches and a missing continuation cursor. A maker suspension, revoked owner or changed recipient during the balance check prevents a transfer claim. Claims use the New York banking date, or the ISO week for the prior schedule, across UTC midnight. These isolated tests add regression coverage without establishing an automatic bank deposit or live settlement approval.
