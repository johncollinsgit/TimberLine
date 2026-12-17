## November 3 Mac recovery source candidate

Recovered the unpublished invoice/packing-slip documents, staff instructions,
freight-only variant option, customer shipping-charge choice and US state policy
onto the current shipping lifecycle. The older whole service and JSON cast were
not copied over newer original-account purchase, print, refund, replacement,
packing, handoff and notification protections.

- `/website/orders/{order}/print?document=invoice` requires financial access;
  `document=packing-slip` excludes prices. Both require tenant/module access and
  reject POS simulation orders. Printouts preserve draft/unpaid/cancelled truth,
  use private no-store responses and never create an issued billing request.
- Product variants and CSV support `shipping_mode=parcel|ltl`. Missing CSV cells
  preserve the current choice. Freight requires merchant arrangements or pickup;
  no automatic parcel rate, card payment for parcel delivery or truck booking is
  implied. Staff instructions distinguish uncertain purchases and retired labels.
- Existing `shipping.mode=test|production` continues to select the carrier
  environment. Optional `shipping.charge_mode=calculated|free` and `shipping.states`
  are separate audited financial settings. Carrier services/packages and their
  existing keys are preserved. An empty state selection is rejected.
- New unpaid quotes bind the customer policy in their plan fingerprint. Changing
  it requires a new quote. Paid orders retain the original plan. Quote records and
  postage approval keep the real carrier cost even when customer shipping is zero;
  only the customer-facing quote/order/Stripe shipping charge is reduced.
- The existing Website/shipping/merchant/tax/launch gates remain. No credentials,
  rollout, legacy Shopify fulfillment or Enterprise behavior changes are included.

Local acceptance uses fictional providers and private synthetic printouts. Normal
exact-head GitHub/Forge release and merchant-specific physical label/packing/
handoff acceptance remain distinct. Carrier links point to official USPS/FedEx
pickup/drop-off instructions and require their current eligibility checks.

# Native Website Commerce Shipping Operations

## Scope

This is native Website Commerce only: US-domestic shipping, pickup, and local
delivery orders. It does not operate Shopify, Modern Forestry, or a connected
commerce source.

## Carrier lifecycle

### Reviewed parcel and rate setup

Save explicit test/production mode and approved USPS services in Native shipping
setup, then a complete US state/DC origin. Review package outside dimensions,
usable inside dimensions after protective packing, box/packing tare, maximum
packed weight, and maximum physical item count. Tare is added once to measured
item weights. The preferred supported preset is tried first, then alternatives
by outside volume. Existing unreviewed presets are skipped.

Measured items must fit a conservative vertical stack with rotation. To use
variants without dimensions, explicitly select a physically tested product mix
and confirm every combination up to the capacity. This approval never supplies
invented measurements or overrides a known oversized item. Mark items that must
ship alone in the product editor. Unsupported carts stop before a carrier request.

Rates use the tenant's EasyPost account and official `shipment` envelope. Only
approved USD services in the configured mode are offered. A cart/address,
catalog/packing, origin/account, service-policy, or free-shipping-threshold change
requires new rates. Checkout also requires matching Stripe and carrier modes.

Cart edits expire quotes but retain their evidence. Checkout copies a complete
shipping plan to the order; labels use the order's accepted parcel and address
even after cart/quote deletion. An unrelated rate, modified address, or different
carrier credential is rejected. Old quotes without a plan must be replaced;
old orders without a reviewed plan need staff review. Original-account postage
recovery, refund states and signed canonical tracking are described below.

### Catalog readiness

Products shows missing-weight warnings for non-archived physical products with
available variants. Use **Add weights** to update several variants, or edit an
individual product. Ounces, pounds, and grams are accepted and rounded upward
to whole stored ounces. Use the weight of one item with its retail packaging;
box tare and packing material belong in package setup.

Missing item weights stop quoting and shipping payment without removing the
product from the catalog or preventing configured pickup. Do not fill guessed
weights to clear a warning. Weight completeness alone does not verify carrier,
package, payment, tax, or signed webhook readiness.

Catalog CSV exports now contain one row per variant and include variant IDs,
names, weights, and dimensions. Import IDs must belong to the target product,
site, and tenant. Omitted or blank measurement cells preserve existing values;
clear a weight in the product editor. Each import is one transaction, at most
1,000 variant rows. Active-product imports respect the publishing freeze.

The staged launch sequence and acceptance criteria are in
retail-shipping-launch-plan.md.

### Provider workflow

For a tenant-allowlisted Pirate Ship manual workflow, use the separate CSV bridge in `sawyer-naturals-demo-and-pirate-ship.md`. It exports paid orders and imports tracking after staff buy the label in Pirate Ship. It cannot quote rates or purchase labels by API.

1. A shopper supplies a US address and chooses an accepted EasyPost rate.
2. Checkout stores the selected rate and address snapshot before Stripe
   payment. No client price is trusted.
3. After verified payment, staff approve postage from the tenant-owned EasyPost
   account. The native attempt and line allocation exist before external calls.
   A preflight outage leaves Resume approved postage available. Once a buy POST
   may have started, Check shipment uses GETs against that same shipment only.
4. Print or download the protected label. Use the no-postage calibration and
   actual-size driver settings in `website-label-printing.md`. A print failure
   retains postage; neither print nor purchase marks an order shipped.
5. Mark packed, then explicitly record physical carrier handoff. Canonical
   carrier acceptance can also confirm fulfillment. Signed account-specific
   events and bounded polling update tracking with precise timestamp ordering.
6. Request an unused-label refund only for an unused, unaccepted label. It is
   retired immediately for local use, while provider approval remains pending.
   Check shipment reconciles submitted/refunded/rejected states. A replacement
   needs a separate rate/cost approval and a fresh check that the old parcel was
   not accepted. A postage refund never refunds the shopper automatically.

Do not reset an ambiguous buy to prepared or create another label to work around
a timeout. If canonical evidence cannot resolve an attempted POST, retain the
attempt and review the original provider account. Ambiguous replacement creation
without a saved provider shipment ID also requires operator/provider review.
Existing recovery, documents and servicing use the original credentials while
new checkout/shipping is paused. Credential rotation saves a new encrypted row;
it never overwrites the key bound to an existing attempt.

`website:reconcile-shipments --limit=100` runs every five minutes. It processes
durable events and original-account GETs only. A missing/altered key, mismatched
provider evidence, or unresolved purchase reports a retry/review failure. It
never activates shipping or initiates a postage purchase.

### Transactional customer updates

`website_order_notifications` is an encrypted, native-only outbox. Payment,
packing, handoff, delivery and exception transitions record deterministic unique
updates in their transaction. The after-commit job carries only a row ID;
`website:dispatch-order-notifications --limit=100` runs each minute to recover
missed queue dispatches. The existing persistent queue worker sends messages.

The global notification gate, tenant allowlist, explicitly approved transactional
mailer/sender, published Website and verified public host must all be ready.
The separately enabled, canonically registered and currently paid self-service
Website collection cohort is an alternative to the legacy notification tenant
list; it does not enable the notification global switch or approve a sender.
Jobs use the dedicated `website_order_notifications` database connection and
`website-order-notifications` queue by default, reusing the existing jobs table.
Its 150-second lease exceeds the 90-second one-attempt job timeout; the default
connection and unrelated backlog are unchanged. A nonblank queue/connection,
actual persistent driver and verified longer lease are required in production.
Existing SQS admission is preserved; its external visibility timeout requires
operator review and is not proved by application configuration. Drain only the
dedicated queue during bounded receipt
acceptance; do not process the default queue or unrelated historical backlog.
The normal dedicated worker command is:

`php /home/forge/backstage.theforestrystudio.com/current/artisan queue:work website_order_notifications --queue=website-order-notifications --sleep=3 --tries=1 --timeout=90`

Marketing/Shopify resolvers, customer consent and messaging credits are excluded.
Disabled historical rows stay blocked even after configuration is enabled.

Before the worker sends a native order confirmation or packing notice, it checks
the order's current fulfillment eligibility. A pending card refund delays these
notices without spending a send attempt. Cancellation, payment review or a
confirmed refund supersedes a stale promise to fulfill. Actual carrier handoff
and delivery notices continue to follow the shipment evidence.

In the Website inbox, a conversation appears under Unassigned when the
previous assignee no longer has permission to handle that item. Read state
stays intact. A manager can reassign it to a current member.

Confirmed Stripe refunds record a separate receipt in the same accepted native
transaction, keyed to the original payment and provider refund. It freezes that
refund amount and the cumulative confirmed refunds, labels the original order
total separately, and never claims a pending/unknown refund or a new payment.
Duplicate callbacks/readbacks cannot add another receipt. A delayed original
payment notice is superseded if confirmed refunds increase after its frozen
snapshot; a later accepted installment receipt can retain earlier refunds. Existing succeeded
refunds are not automatically backfilled or resent when this code is released;
the ordinary sender, tenant rollout, queue and explicit retry rules still apply.

Accepted means the transport accepted a message, not that it reached the inbox.
An uncertain send or expired send lease becomes Unknown and never auto-resends.
On the order, a scoped manager records actual provider acceptance/nonacceptance
evidence. Confirmed nonacceptance does not send: a separate reviewed retry is
required. Local render failures can retry with bounds; stale shipping stages are
superseded so delayed workers cannot announce preparation/shipping after delivery
or an active delivery exception.

The guest tracking link binds the verified store host, tenant/site, order and
56-character token. Keep it private. Customer tracking omits address-bearing
labels, staff notes, billing details and provider payloads.
Native order mail explicitly disables SendGrid click tracking in HTML/text and
open tracking with its per-message `X-SMTPAPI` header. Private bearer links remain
direct in both MIME parts; ordinary marketing/account tracking defaults are
unchanged. Local MIME checks prove the emitted header and links, not that a
provider honored the header: verify that with one separately authorized clearly
TEST inbox copy after release, without a new financial request.

### SendGrid delivery evidence

Set WEBSITE_ORDER_DELIVERY_SENDGRID_TENANT_IDS to the verified pilot tenant IDs
after reviewing the signed SendGrid Event Webhook and dedicated SMTP mailer.
The default is empty. Enable delivered, bounce and dropped events on the
existing signed endpoint, then send one approved test order notice to a mailbox
you control. Confirm the saved notification shows the separate provider outcome.
An event with no matching attempt and recipient leaves the outcome unknown.
Some SendGrid bounces do not include SMTP unique arguments, so confirm those
in Email Activity. Delivery means the destination mail server received the
message. Check the mailbox to confirm where it landed.

The webhook does not change the SMTP acceptance status, queue a retry, modify
sales, or apply native delivery events to marketing consent.

### Replies to Website Inbox messages

Choose a dedicated receiving hostname under a SendGrid-authenticated domain.
For Evergrove, use replies.theeverbranch.com if approved for the pilot.
Add priority 10 MX to mx.sendgrid.net at the dedicated hostname. Preserve all
existing mail records and leave the root domain's MX in place.

On the canonical Everbranch app host, point the SendGrid Inbound Parse host at
HTTPS /webhooks/sendgrid/website-inbox. Keep Send Raw off and enable spam
checking. Attach a SendGrid OAuth security policy using the HTTPS token URL
/webhooks/sendgrid/website-inbox/token, client ID everbranch-website-replies,
and scope website_inbox:receive. Set the same randomly generated OAuth client
secret in the provider and MANAGED_WEBSITE_INBOX_REPLY_OAUTH_SECRET. Enter
credentials through the provider and application secret settings. The URLs
contain no credentials. The token lasts five minutes and secret rotation
invalidates it.

Set MANAGED_WEBSITE_INBOX_REPLY_DOMAIN to the new hostname and
MANAGED_WEBSITE_INBOX_REPLY_TENANT_IDS to the reviewed pilot tenant ID after
provider and DNS checks. The default empty settings leave the feature off.
Once authorized, send one website inquiry from the approved mailbox and reply
from the store. Respond to that message in the shopper's mailbox, check that
the same store's Inbox item becomes unread, and confirm replay adds no duplicate.
Website Inbox keeps its existing assignment. The receiving service currently
records plain-text replies with Message-ID and In-Reply-To. HTML-only replies
and attachments need separate acceptance. Order receipts use a separate
delivery path and do not start an Inbox reply thread.

### Release and activation

Phases 1–3 deployed disabled through PR #397, Forge `80340808`, exact commit
`88bda81a`. Phase 4 adds the outbox table; its migration independently repairs
retained MySQL constraints/indexes after interrupted DDL. Generate/verify the
data-free schema baseline in disposable MySQL and pass the named release checks.
Do not bypass the protected migration gate.

Keep checkout, shipping and notification activation separate from code release.
Phase 5 needs a configured merchant test account, signed-event evidence, real
tax/fee/payout verification, and an explicitly authorized real shipment with
physical printer/barcode, carrier acceptance/delivery and postage reconciliation.
Return-label automation, customs and international service remain excluded.

## Daily checks

Review failed/exception shipments, rate availability, labels without tracking,
and webhook verification. Never work around a native Website shipping issue by
altering legacy orders, the Modern Forestry Shopify app, rewards, or its
shipping queue.
