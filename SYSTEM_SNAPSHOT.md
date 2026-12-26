## Trajectory business account funding (source candidate)

The business cash forecast models operating and materials cash, debt minimums, savings distributions and account reserves. A saved scenario can publish dated allocation targets to the native monthly Budget. See the [Trajectory runbook](docs/operations/trajectory-runbook.md#business-cash-forecast) for the onboarding and budget workflow.

## Teams show texts (source candidate)

Teams event managers can review a show-based SMS audience, attach an MMS photo,
queue an approved message, and see delivery and replies through the existing
marketing inbox. See [Teams show texts](docs/operations/team-show-texts.md) for
pilot setup and audience coverage checks.

## Shared Events reporting (November 15; source candidate)

Browser Everbranch Events reuses Teams event identities and canonical customer
commerce evidence for linked event, team-member, customer and weekend views.
Reviewed historical occurrence/source scopes include inactive Square locations;
sales-only assignment access remains distinct from payroll and customer access.
Background indexed reporting separates whole-cohort totals from paginated rows.
Original Pay/Square IDs deduplicate revenue; missing coverage stays unknown.
The Pay history surface consumes the same occurrence report. See
`docs/operations/events-central.md` for metrics, source mapping, performance targets
and protected-release/live-source acceptance. Source installation alone does not
prove completed Modern Forestry history or an installed signed Pay update.

## Shared property workspace (November 11; source candidate, disabled)

The tenant-owned `/rentals` application uses encrypted property aggregates,
serialized/versioned commands and immutable request receipts for owner weeks,
maintenance, journals, dues evidence and private teams/files. Global availability,
an explicit tenant allowlist and canonical module entitlement all default off.
Hi-Lo public cutover remains held; the separate demo is fictional/browser-local.
See `docs/operations/hi-lo-rentals-workspace.md` for boundaries and acceptance.

## Freight setup before orders (November 10; source candidate)

`/website/commerce/freight` provides saved tenant/site freight account setup
before an order exists. It reuses the original encrypted credential sets and
financial/shipping/editor authorization; setup only reads provider accounts and
never enables booking. See `docs/operations/website-freight-setup.md` for account
requirements, launch evidence and maintenance responsibilities.

## Immutable release pinning (November 10; source candidate)

The protected production workflow rejects superseded candidates and passes an
explicit approved SHA to the installed Forge script. Only the inactive candidate
checkout may switch to that commit; build/migration/activation require verified
HEAD and unchanged tracked source. Readiness is derived from actual Git HEAD.
The Forge deployment-history label is not a source pin. Installation and live
exact-SHA acceptance are required; see `docs/operations/forge-atomic-release-runbook.md`.

## Parallel and presentation release validation (November 8)

Protected PR checks retain their names. Unknown/behavioral changes run six PHP
shards, three browser groups and four isolated MySQL groups. A trusted base policy
admits only small, proven copy/visual edits to production build, compiled views,
auth/tenant safety tests and desktop/mobile Chromium/WebKit smoke. Full coverage
also runs nightly; only policy-proven skips satisfy the aggregates.
Schema and CI changes retain production
migration rehearsal and exact-SHA Forge readiness. Routine local verification
is scoped to the change. `README_FOR_AGENTS.md` is the concise entry point;
detailed domain contracts are preserved in `docs/agents/operating-reference.md`.
See `docs/operations/parallel-release-validation.md` for coverage and operation.

## Event detail workspace and company setup (November 8)

Event details use a wider card layout and sticky update composer, with protected
photo/file uploads, clickable contacts/maps, permitted sales comparisons and
reviewed travel estimates. Source IDs and hashes stay out of the tenant detail
presentation. Native companies can initialize Teams and create events without
Asana; existing Modern Forestry source authority is preserved.

Owner/admin setup reuses encrypted tenant drafts, versioned area settings,
Studio cost-policy drafts and durable operation receipts. Company travel defaults
are snapshotted by explicit event reviews; later default changes do not alter
saved event estimates or frozen budgets. Current source edits retire stale ETAs.
Updates preserve exact retry identities and distinguish provably unsent drafts
from claimed/unknown source posts. Files have explicit event/task targets and
retain current-access, integrity and scanning gates.

Require protected release and live event-photo acceptance before rollout sign-off.
The November 8 host scanner and actual Laravel client checks passed; see the
scanner runbook. Actual isolated MySQL 8.4.11 validation passed 225 tests /
1,835 assertions plus ten real concurrency scenarios. See
`docs/operations/teams-event-details-and-setup.md` for architecture, limits and
evidence; local protocol tests do not establish a live scanner or Asana post.

## Stable idle event refresh (November 8; candidate)

Visible event views retain their current contents without fading during the
one-minute access refresh. Interactions remain blocked until fresh admission
finishes; failures clear the unverifiable records. Timer ticks do not overlap
in-flight loads, disrupt an open editor/detail or replace focused event controls.
Account/session loss stops polling and requires original-account verification.
Hidden-tab invalidation and fresh detail admission remain unchanged. See
`docs/operations/everbranch-team-connected-operations-runbook.md` for diagnostics.

## Native Website freight API (November 8; candidate)

The freight workspace now has a ShipStation v2 quote/booking adapter with
encrypted tenant-owned accounts, reviewed pallet/accessorial specifications,
exact cost approval, a durable single-send booking claim, original-account GET
recovery, protected BOL/pallet PDF downloads, tracking and cancellation. Actual
booking stays behind its independent global/tenant gates, paid-order checks and
an explicit shipment/cost confirmation. Provider acceptance and physical freight
evidence are outstanding. See `docs/operations/native-ltl-quote-book.md`.

## Upcoming event browsing and search (November 8; candidate)

The main Events Board and List default to the next 30 local dates, including
ongoing occurrences. Controls exposes explicit From/Through dates and an
Upcoming 30 days reset; older years stay available through date selection and
search. Calendar reads its selected month. All matching transport batches load
automatically; no Board page controls or whole-history DOM is needed. Within a
loaded calendar window, day/view/color changes repaint locally. Leaving that
window fetches its bounded collection. Visibility, account/access changes,
refresh and periodic rechecks retire or revalidate retained data; details always
perform fresh admission. Resolved work-area timezone determines the local day.

Event names lead cards with quieter dates. The wider green universal search keeps
optional filters behind Filters and shows active-filter counts. Search renders
currently permitted Teams matches first, then merges other app matches without
blocking those first results; ordinary pagination and fresh selection admission
remain shared. Wholly undated events stay searchable outside the upcoming grid.
Event search
prefers relevant ongoing/upcoming occurrences before older occurrences; explicit
historical dates remain searchable. Unknown dates remain unknown. Source history
coverage is separate from loading all matches in the selected dates.

## Unified Teams work views (November 8; candidate)

The main work toolbar exposes List, Board, Calendar, an authorized universal
search, More views and Controls. Secondary filters, source/project choices,
saved views, work areas, workspace tools and refresh stay inside Controls.
Home uses the same authorized Events surface for each work layout when an Events
area exists; explicit task/project views retain task semantics. Event schedule
evidence, source freshness and incomplete coverage remain distinct from Asana
task due dates. Browser acceptance and protected release are required before
claiming this candidate live.

## Dedicated Teams app access (November 7; release candidate)

The dedicated Teams client has its own exact OAuth callback and a public,
read-only availability check. Native workspace discovery returns only currently
authorized Teams companies, rather than the general mobile company's first
alphabetical result. Existing tenant allowlists, entitlements, verified active
memberships and per-user source permissions remain authoritative.

The shared Teams Studio/event APIs include frozen budget revisions, reviewed
calendar sessions, event intelligence, read-only commerce comparisons and the
paired browser package. Macon remains one source identity across its two Asana
memberships. Asana is authoritative during 2026; full migration and automatic
cutover remain disabled. These interfaces are not completion of the full Teams
acceptance backlog.

Production native activation uses the existing protected Teams launch workflow's
explicit `enable_mobile` option after exact-release readiness verification. See
`docs/operations/everbranch-team-connected-operations-runbook.md`. Release and
physical login/Macon acceptance must be recorded separately; source tests alone
do not establish live readiness. This release does not activate Square customer
imports, customer outreach, Pay collection or rewards policy changes.

## Tenant rewards, event attribution and physical counts (November 6; source candidate)

The November 11 connected event extension adds cash/internal receipts, audited
staff confirmation for existing rewards, a photo/manual physical-count wizard,
server-backed receipt attribution, and shared confirmed event Sales/Customers views.
Canonical customer reporting and exact dynamic event/series/product/scent/location
audiences connect the newer Marketing desk to original retained sources. Original
Pay/Square IDs deduplicate revenue; absent source/refund/customer evidence remains
visible. Source-only Square reads and an independently enabled authenticated
webhook queue preserve journals and require explicit tenant enrollment. See
`docs/operations/connected-event-sales.md` for rollout, reconciliation, indexed
reporting and physical acceptance. This source description does not assert live
phone/count/payment acceptance or enable campaign sending.

Pay can recommend an already authorized event register from the signed-in user's
current Asana Events or native Teams assignment. Shared customer history includes
recorded locations and products. Tenant policy supports optional percentage
purchase earning and a separate verified-member redemption cap. Receipt email
and text are explicit choices; contact suggestions alone do not request delivery.
New event customer records retain first-capture provenance for later online and
membership reporting. Original subscription dates are required for join metrics.

A newly reviewed POS binding can require counted stock per pool while older pools
retain their untracked policy. Owners can adjust available products through the
product menu. Read `docs/operations/pay-tenant-rewards-and-events.md` for current
source coverage and remaining release work. QR and saved-contact redemption,
explicit wallet-link finalization, coordinated policy publication, owner membership
review and zero-tender wallet/stock completion are implemented. The shared durable
identity fence covers import/merge writers and final descriptor admission. Phone
installation and physical acceptance remain outstanding.

## Contractor management in the public campus demo (November 5)

The paired standalone dashboard has a Contractors main tab, concise copy and the
canonical Enterprise sidebar logo. Existing vendor IDs/certificates/invoices are
retained. Additive schema2 enriches companies once; explicit contractor assignment
uses work.assign, ticket scope/revisions, UUID receipts and an internal staff lead.
Current accepted insurance is required by default through a separate configurable
assignment rule. Company archive retains history. No external contractor access,
messages or native/provider records are created. See the campus Facilities runbook.

## Configurable campus walkthrough (November 5; source candidate)

The public Facilities demo now has named fictional operational roles and additive
crew, scheduling, vendor-renewal, finance, quarterly-report and pilot examples.
Demo settings edit people, simulated capabilities, review routes/thresholds,
time zone/buffers, report template, certificate rules, training, team labels and
role shortcuts. Existing tickets, photos, registrations and provider quotas are
retained on first upgrade; three linked sample jobs are added once. Public role
switching is still a simulation, never real authentication. No campus, calendar,
accounting or payment integration is activated. Read
`docs/operations/campus-facilities-demo.md` before changing these workflows.

## Native wholesale Gmail sender (November 5; source candidate)

Owner direction replaces manual paste as the preferred customer follow-up flow.
Read `docs/operations/wholesale-native-gmail.md`. Review/Send uses a store-bound
Google connection and accepted alias, exact server-rendered HTML, fresh Shopify
operator verification, current order/suppression checks and durable per-order
send claims. Accepted Gmail IDs do not prove delivery; pending/uncertain sends
never retry automatically. Tokens and private reviews stay encrypted. Separate
Google client approval, consent, controlled acceptance and protected release
remain necessary. Connection/send flags default off; no live grant or send is
created by this source work. The cold campaign/Macon authorization is unchanged.

## Store locator replacement (November 5; source candidate)

The isolated stockist locator reuses StockistLocation/StockistLocatorSetting from
September's unpublished replacement work. This release contains only locator
management/public rendering; it does not activate the broader replacement center.
Owner/admin operations are freshly Shopify verified and tenant/store scoped.
Draft edits/imports never alter an existing published snapshot. Publishing and
previous-publication restore lock one store and reject stale revisions. Public
reads use the existing signed app proxy; short-lived private draft grants are
store/revision bound. Google browser keys are encrypted at rest and never returned
in staff JSON. No automatic location prompt or shopper-coordinate persistence.
Read `docs/operations/stockist-locator.md` before import or cutover. Keep Omnium
installed through observation and retain the original Shopify page body/template.
The November 5 reviewed source has 38 current locations; do not reintroduce the
September 44-location archive. Source files and credentials stay outside Git.

## Campus overview banner (November 5; source candidate)

The public Facilities overview starts with the campus/job photo banner above the
personal greeting. This is the paired standalone frontend package, not the
Enterprise reviewer shell. Preserve shared demo storage, gallery/persona scope
and existing provider permissions. The public demo does not yet demonstrate
all Andrew-attributed requirements; see the November 5 coverage addendum in
`docs/architecture/enterprise-requirement-traceability.md`.

## Branded wholesale customer drafts (November 5; source candidate)

Monday draft buttons now open a Shopify-authenticated branded customer preview,
rechecking current eligibility. Public photos and wholesale destinations match
the latest order's product IDs; deleted/unpublished media is not guessed.
Original order IDs/dates and personal-message context remain intact. Reviewers
can edit the subject/message, copy the HTML and paste it into Gmail. Clipboard
denial preserves the draft and offers manual copy. No customer send, native
Gmail draft API write or new mailbox scope is introduced. See the wholesale
email messenger and reporting/outreach runbooks.

## Wholesale reporting and Monday outreach (November 4; source candidate)

Dedicated-store sales cards now use ShopifyQL. Full private history preserves
original processed sales dates for Matrixify imports and reads provider payment
facts separately. No historical orders are imported as production work. Native
Analytics reconciled exactly for the owner’s selected period; private totals
remain in local audit evidence. Creation-date/payment aggregation was an invalid
sales comparison.

Positive reorder intervals, original-sale dates, current payment/review states,
stable latest-order suggestions and retained staff decisions govern outreach.
The current queue separates historical decisions; chosen follow-up/snooze dates
use Eastern time with UTC persistence and cannot reactivate superseded advice.
Follow-Ups includes audited completion/rescheduling controls, and wholesale forms
refresh Shopify verification on submit while preserving entries on failure.
The requested internal digest is Monday 8 a.m. Eastern to
info@theforestrystudio.com, with up to ten reviewable Gmail drafts. Protected
release and live refresh/acceptance are separate from these source changes.
See `docs/operations/wholesale-reporting-and-outreach.md`.

## Wholesale email photos, draft URLs and home navigation (November 4)

The wholesale messenger seeds the current Shopify hero asset and canonical
wholesale destinations. Exact retired seed values in existing drafts are repaired
idempotently without replacing merchant artwork, copy, or custom destinations.
The saved live draft and backend source release are separate verification steps.
See `docs/operations/wholesale-email-messenger.md`.

Wholesale/birthday image controls now select one Shopify photo with a thumbnail;
the server resolves its ID against the verified store. Selection preserves other
blocks and requires an explicit save. The embedded header receives its workspace
home target, keeping wholesale logo navigation inside Wholesale Operations.

## Retired Forestry Backstage entry (November 4)

`cloudflare/forestry-backstage-entry` provides an edge-only public welcome and
fixed current entry redirects for `backstage.theforestrystudio.com`. It preserves
the canonical-only Laravel host contract, passes unknown/mutating requests to
the origin unchanged, and drops stale query context on its four entry redirects.
See the Worker README for activation/rollback and verification evidence.

## Events My Tasks and phone web app (November 4; source candidate)

OAuth compatibility correction: section reads use Asana's registered
`projects:read` scope. The unsupported `sections:read` request is removed from
both Teams connection entry points; optional `tasks:write` remains separate.
The native and Operations callbacks share validation of Asana's token `data`
identity. An absent/invalid account ID cannot create a connected record.
Enterprise CI uses Ubuntu 24.04 and validates documented Azure/EC2 mirror forms
before selecting official HTTPS fallbacks. All original lanes and guards remain.

Premium Teams Events now has identity-scoped Asana My Tasks, original event notes,
paged checklist/comments/attachment links and separately gated reviewed task
write-through. Asana remains authoritative. The tenant-bound installable web app
opens My Tasks on iPhone and Android; private data is not cached offline. No new
migration or campus storage change. Runtime OAuth, protected release and physical
phone acceptance remain necessary. See `docs/operations/teams-events-app.md`.

## Teams settings containment (November 4; local candidate)

The local review ports the isolated Settings change onto deployed release
`2db6f506ae5dfc9cb5f9188c9c1c2b23507a9ee2`. Premium Teams keeps profile,
work-area connections and admin reminder navigation within its current page.
Current search, graph permissions and campus facilities code remain intact.
This is a local candidate, not a production release or an Asana migration.
See `docs/operations/teams-settings-local-review.md` for verification and limits.

## Retail Shop Pay Wallet (November 3; source candidate)

Every retail owner/admin can open Shop Pay setup and choose Shopify-managed
checkout or an independently connected native Website Wallet. Merchant secrets
and original attempts are encrypted. Native stock reservations, server tax,
captured-payment verification, signed event-triggered reconciliation and
original-store refund/tax recovery retain their independent authority. A browser
return never proves payment. Existing Website entitlement and launch checks
remain; native Wallet collection also defaults off. Live acceptance, merchant
setup and protected deployment are distinct from source tests. See
`docs/operations/retail-shop-pay-wallet.md`.

## Recovered native shipping controls (November 3; source candidate)

Native order invoices and packing slips can be printed privately; freight-only
variants block parcel checkout. Owners/admins can choose customer-paid or free
shipping and allowed US states while retaining the existing carrier environment,
approved services, packing rules and durable label/refund lifecycle. Free buyer
shipping preserves the actual postage cost in the accepted plan. Existing paid
orders retain their original terms. No carrier or checkout rollout is activated.
See `docs/operations/website-commerce-shipping-operations.md`.

## Everbranch Pay checkout and rewards (November 1; source candidate)

Tenant administrators can draft and review checkout rules, customer enrollment
wording and register tax locations; the new online discount and tax publishing
gates default off. Discount add-ons share one qualifying regular unit per add-on;
new add-ons default to excluding additional item/sale discounts, with a seller
setting to allow them. Protection follows selected units even when regular units
of the same variant share a line. Existing rules without that setting retain
their legacy behavior until explicitly changed. Tax is calculated after ordered
discounts on the resulting unit prices. Shopify online publishing supports a
restricted public, non-combining whole-sale code, not full cross-channel parity.
Customer enrollment records separate affirmative text/email choices and does not
automatically link identities. Account-attested customer reward proofs and holds
are source work behind disabled gates, not a production acceptance claim. A
tenant administrator may draft the in-person cap through a separately gated
screen; publication is hard-disabled until it shares a verified payment-start
fence. Existing-wallet review is only an attestation, never a completed link. A
zero-tender sale is not supported. New owned-stock pre-handoff claims can be
cancelled or expired under the disabled-by-default durable-claims gate; legacy
claims and any journaled/issued attempt remain in original-payment recovery.

Birthday deactivation and annual-fence code are source-only, default-off and do
not authorize in-person redemption. Provider usage counts can lag and uncertain
online or payment outcomes require review. Do not equate evidence of an inactive
Shopify code with exclusive redemption. Phone installation and physical Square
acceptance were deferred. See `docs/operations/everbranch-pay-birthday-channel-fence.md`
and `docs/operations/everbranch-pay-processor-and-zoho-review.md`.

Partial-refund review and resolution are separately default-off. The candidate
staff screen records explicit owner-attested cumulative item/tax allocation,
and retains an uncertain request on the device for exact retry. Square evidence
and post-write verification are point-in-time; later provider changes need
observation. A stale or conflicting saved request cannot yet be cleared safely
in-app and requires administrator reconciliation. Refunds do not restock goods.

## Uncharged basket cancellation (November 1 UTC; source candidate)

Cancel of an uncollected quote clears its basket and customer selection, retains other
saved payment reviews, and returns directly to Products. It must not quote the
same basket again on the busy-state callback. A warm guest basket requests its
server total directly without a workspace/catalog reload or an extra Review total
menu. Lost quote responses and pending availability retain explicit basket
recovery; payment-status recovery appears after collection starts. The debug-only
checkout UI transport intercepts every request and uses no provider or real API.

## Pending payment navigation (October 31; source candidate)

Close returns to the register without erasing a pending payment; Account remains
accessible. After the SDK interaction ends, the original operator/device may
explicitly confirm no card was presented and leave that attempt for review.
Fresh Square retrieval is required. An empty result is not financial cancellation:
the original remains unknown, with its stock reservation and immutable request.
An audited parked event allows a different sale; the original can never receive
a replacement descriptor. Saved reviews remain accessible and late provider
confirmation still reconciles the original receipt once. The SDK watchdog treats
an active payment handle as presentation, including Apple's system scene.
Opening a warm basket reuses the chosen register/catalog, and known payment
recovery makes one fresh reconciliation request. Background work uses a compact
progress banner; unresolved status reads Payment not confirmed, never a permanent
Checking label. Server quote/payment verification and mutation locks remain.

## Everbranch Pay: finished goods and guest checkout (October 31; source candidate)

The owner follow-up preserves the original mountain/photo styling, completes
keypad and mix-and-match selling, and scopes Columbus to the pictured scents in
8oz/16oz cotton wick and wax melts plus their reviewed bundles. No mugs, wood
wicks or 4oz variants belong in that register. Explicitly untracked stock keeps
remaining balances unknown; original packing boxes do not establish today's
stock. Per-register `catalog_item_ids` does not deactivate the full tenant catalog.

The owner explicitly requested removal of Everbranch rehearsal dollar/time and
single-sale limits on the exact registered phone. `pos:activate --registered-owner`
requires private owner-request evidence in addition to the unchanged installed
build, signing, merchant, membership and device checks. Apple publishing approval
remains unverified and no extra devices are authorized. Read the follow-up section
in `docs/operations/everbranch-pay-owned-inventory.md` before changing these gates.

The new explicitly assigned `everbranch_inventory_v1` lane keeps finished-goods
stock, in-person sales and receipts in Everbranch, with Square financial authority
and no new Shopify order mirror. The native register uses Products/Favorites/
Keypad, photo grids, variant/bundle sheets and labeled pills. Guest checkout
precedes optional customer lookup/association and original-term rewards.

Existing event/retail plans mean **to produce**; confirmed ready units, physical
counts and transfers establish goods available to sell. Modern Forestry uses
separate event pools; Columbus is the reviewed October 30–November 1 Asana event.
After earlier show sales, begin from remaining physical counts, not original
packing totals or guessed deductions. Owners can count a few pilot products on
the phone; uncounted products remain visible and unavailable. Materials and
historical production remain intact.

All tenants retain this included capability with their own merchant/program/pool
setup. Shared Shopify stock requires a reviewed opening baseline, exact mappings,
matching current commitments, tracked DENY policy and permissions. Unknown online
bundle behavior blocks activation. Native Website stock/subscriptions retain
existing adapters; do not claim a native Website shared-stock cutover. Both new
inventory flags default off. Legacy attempts retain original-provider recovery.

Read `docs/operations/everbranch-pay-owned-inventory.md` and
`docs/architecture/finished-goods-stock.md` before setup or release. Protected
migration/build release, exact signed installation, physical payment/refund/rewards
and settlement acceptance remain required. Apple registered-device development
access does not establish distribution approval or normal commercial readiness.

## Native customer payment verification (October 31; source candidate)

The default-off `replacement_customer_payment_recovery_enabled` gate now connects
an already-started native attempt's documented payment challenge to the private
member portal. `SubscriptionCustomerPaymentRecoveryService` rereads/reconciles
only the original attempt, presents its frozen amount and rechecks current
profile, canonical access, original owner/credential and exact cycle before an
explicit POST can return Shopify's current HTTPS authentication URL. The signed
link-issuance audit is idempotent and does not claim issuer completion or payment.
Raw provider URLs stay out of the member page, ordinary DTO and audit payload.

Unknown/unsafe/changed challenges cannot redirect. A completed original payment
returns its verified receipt instead, without another billing attempt. Verification
after a future pause/cancel retains that stop and schedule even when new collection
or editing is frozen. The bank redirect/return never marks payment successful;
original-attempt/order/transaction and source coverage still do. API fields/types
match the retained original-app 2026-10 capture. No DDL or native app change.
Braintree authentication, reviewed dunning/refunds and actual acceptance remain.

## Native delivery review operations (October 31; source candidate)

`subscriptions:shopify-amend --action=inspect` now reports the bounded local
signed journal and a current owner/admin-specific review hash without provider
requests or private customer/method details. `--action=close-review` previews
the same inspection; applying requires the exact hash/revision and a private
reason/reference/explicit no-provider-change acknowledgement. The existing
append-only aborted phase records the actual operator and original requester
separately, without rewriting agreement, source, cycle or original action state.

Current verified owner/admin and fresh canonical Subscriptions access are
required. Positive rollout, editing, profile and credential withdrawal do not
strand an unsent local draft. Missing/corrupt history or an uncertain sent commit
cannot be closed; definite signed rejections and proven pre-HTTP failures can.
Member/agreement locks serialize closure with customer confirmation. Exact
closure retries retain their original audit and preserve later stops. No DDL,
provider call, deployment, activation or collection change occurs.

Recharge private credential-draft replay now compares canonical identity objects
so MySQL JSON key ordering does not reject an unchanged request. Merchant values,
value types, original actor and secret must still match exactly. Feature fixtures
explicitly retain tenant-1 bindings and supported relative timestamp windows;
production tenant/authentication and entitlement checks are unchanged.

## Native authenticated customer delivery (October 31; source candidate)

The branded private portal now supports original Shopify delivery/scents reviews
through the native update journal. `SubscriptionShopifyCustomerActor` binds the
authenticated customer/profile and separately signed merchant policy. Native
calculate sends `CUSTOMER`; requested/quoted/approval/send/result and accepted
terms retain `shopify_customer`, original method and exact quoted total. Current
profile, policy, owner/reviewer, credentials, future-cycle and editing/apply gates
are rechecked before one commit. Signed dispatch evidence cannot start a new
interactive request. Original merchant commands retain their `MERCHANT` path.

Known pending calculations have a private status view and bounded auto-refresh;
status GET never starts a new calculation or commit. Exact review has a required
customer checkbox and no payment entry. Unfinished reviews can be explicitly
closed; an uncertain dispatched commit can only recover. Customer ownership and
original profile bind every status/confirmation/discard route. Later pauses and
editing withdrawal survive original commit recovery, and signed historical policy
validation needs no current editing authority. Native future collection still
requires its fresh accepted-total tax check. No DDL, live mutation or rollout.
Actual original-method/source/merchant/customer/Shopify/two-tester acceptance remains.

## Original-provider dispatch transaction boundaries (October 31; source candidate)

New original Shopify adoption calculations/commits and Shopify/Braintree payments
reject enclosing transactions before provider work. Their one-send markers must
commit before HTTP/SDK dispatch, including calls directly to the transport.
Already-dispatched adoption and payment recovery remains available. Braintree
recovery inside a caller transaction can confirm the original payment but defers
a new Shopify receipt until a top-level pass; existing receipt recovery stays
available. The replacement receipt bridge independently guards new sends.

Eight workflow suites now run under `tests/Integration/SubscriptionRuntime` on
guarded disposable MySQL without RefreshDatabase transactions. Provider replies
remain fictional; independent connections verify durable adoption/payment/receipt
markers before dispatch. Current-test created tenant/user IDs scope cleanup.
MySQL also exposed reordered JSON keys in stored Braintree merchant acceptance;
canonical comparison now retains exact values/types without depending on key
order. No DDL or live change. Actual merchant/source/customer/Shopify/two-tester acceptance remains unfinished.

## Initial Shopify adoption calculation identity (October 31; source candidate)

Initial adoption retains the first provider calculation ID for polling and a
separate immutable `terminal_calculation_id` only after a successful result proves
the original adoption UUID, saved method and exact terms/totals. Concrete pending,
success and failure IDs are retained as returned; no ID is rewritten or invented.
One commit targets only the verified successful ID bound to the exact review hash.
An unsent prepared commit rereads that reviewed ID; older generic intents can gain
terminal evidence only from a fresh response matching their immutable commit ID
and review. Already-dispatched commits still recover without resending. Source
stop, original app/credential and rollout gates remain. No DDL or live change.
Original dispatch boundaries and native customer confirmation are implemented
above; actual acceptance remains outstanding. See the replacement runbook.

## Native amended billing tax preflight (October 31; source candidate)

Accepted native delivery terms now collect only after a fresh original-app
calculation verifies exact accepted subtotal/shipping/tax/total, no discounts or
warnings, original line IDs/prices/policies/method/note and current contract
version. `SubscriptionShopifyTaxProtocol` and `SubscriptionShopifyTaxService` keep
signed encrypted request/send/provider-handle/proof actions. The send claim
commits before bounded HTTP; tax-only metadata is never committed to the live
contract. Changed totals or authority stop before payment. Freshness is bounded
to three minutes from dispatch and proof observation; rereading an old completed
calculation cannot extend it. Expired checks get a separately recorded generation
without replaying a calculation or payment. No native tax rate/line data is invented.

The tax-only worker runs each minute for due allowed active Everbranch native
members; the existing collection/reconciliation cadence stays five minutes.
Short bounded original-ID reads and the minute worker handle asynchronous results.
The collector rechecks the proof before cycle creation and final payment dispatch,
re-reads the exact contract version and freezes the used proof with the attempt.
Unsent cycles can refresh their proof only under the same frozen authority;
already-started attempts retain their independent original-ID reconciliation.
Editing freezes do not withdraw separately accepted collection authority.
Real original-method/provider/customer/backend/two-tester acceptance and native
customer confirmation still remain; no live billing/deployment/source change occurred.

## Native update approval, commit and term history (October 31; source candidate)

The preview-first `subscriptions:shopify-amend` CLI now supports original-owner
calculation, exact quote/continuing-authority approval, one contract commit,
reconciliation and explicit pre-commit closure. General/native amendment and
apply gates remain default-off. Current provider version/calculation, original
saved method and complete fresh Recharge stop coverage precede one signed commit
claim committed before HTTP. Enclosing transactions are rejected. A lost result
is never resent; recovery reads only the owned contract and checks its unique
amendment marker, original line IDs, prices, method, policies and note. Concrete
calculation IDs from Shopify's documented state types are retained as returned;
the initial poll ID stays immutable and a terminal success must prove the intent.

Signed native term history links original authority, exact approval, send/result
and intervening signed stops. Application advances the current revision while
preserving newer status/date/resume state; old retries do not restore old terms.
Historical validation is local even after credentials are withdrawn. Pending
approval/commit blocks resume/skip/new collection, with owned-contract pause and
cancellation still available. Finite customer pauses survive only an unbroken
signed terms-only revision chain, for Braintree and native agreements. The
reconciliation worker can finish an already approved native update without
submitting another commit. No source mandate or old cycle/order is rewritten.

Native amended collection now uses the fresh tax preflight described above;
positive provider synchronization retains its separate authority gates. Native authenticated customer confirmation is implemented above; actual original-method/provider/customer/Shopify/two-tester acceptance remains unfinished. No DDL, live provider mutation, charge, source
cancellation, deployment, notification or rollout occurred. See the runbook.

## Durable native update calculations (October 31; source candidate)

`SubscriptionShopifyUpdateService` now prepares and dispatches an original-contract
update calculation behind separate default-off native amendment and existing
servicing/rollout gates. Encrypted signed append-only actions retain the immutable
intent, one send claim, provider ID and calculated quote. Enclosing transactions
are rejected: the send record commits before a second member/agreement/current
owner/credential locking transaction holds authority through bounded HTTP. No
mutable agreement pointer can erase that claim. A response lost without an ID
stays unknown and is never resubmitted; known IDs are polled. IDs commit before
quote validation, so warnings, user errors and stale reviews retain recovery
evidence. Pre-commit closure is explicit and audited. A finite local pause may
retain an older valid paused provider date without changing either schedule.

The owner commit/history/CLI and reconciliation worker are described above.
Reconciliation after an editing freeze preserves later status/date/revision state.
Fresh collection tax preflight and native customer confirmation are described above; actual acceptance remains pending.
Real MySQL durability/worker races exercise the path; no live mutation occurred.

## Original-app schema and native update builder (October 31; source candidate)

A read-only original retail app probe returned pinned Shopify 2026-10 with the
documented create/update calculation and commit types. All 21 existing/new native
operation documents and sample create/update variables validate against that
actual schema. A small type-only projection with provenance now runs in CI;
the bundled toolkit snapshot still fails/skips the new API and is not a pass.
Read-only method visibility also found Jennifer's one unrevoked, active, unexpired
Shop Pay agreement; Rynda has no Shopify method visible. Exact source association,
merchant acceptance and continuing authority remain unproven.

`SubscriptionShopifyUpdateProtocol` builds and validates an original-contract
update intent, projected quote and applied snapshot without HTTP or local writes.
It retains actual provider line IDs, fixed member prices, pricing policies,
selling-plan metadata, original note/method/anchors and source IDs. Address-only
updates omit lines; scent-only updates omit delivery replacement. Ambiguous line
binding, repricing, warnings, method/date/status or retained-evidence drift fail
closed. The protocol class remains pure; the calculation journal described above
now retains durable dispatch/calculation and commit recovery with signed future
terms. Fresh collection tax preflight and native customer confirmation are now connected in source; actual acceptance still gates launch. No live provider mutation or
rollout occurred. See the replacement runbook.

## Authenticated customer future delivery (October 31; source candidate)

The existing private member portal now offers Braintree address/scents review and
confirmation behind a separate default-off customer-delivery gate, exact rollout
and a signed merchant-reviewed shipping/scent policy. Preview-first
`subscriptions:delivery-policy` records explicit original-member coverage without
changing billing terms or the original mandate. Customer reviews are encrypted,
expire after ten minutes and bind the real customer/profile, revision, exact
input/quote/total and merchant policy. A fresh calculation and current locking
reads precede one signed future-term action with the true Shopify customer actor;
the continuing-authority merchant reviewer is recorded separately. Pauses,
revoked policies/owners/profiles and claimed payments stop stale acceptance.
Accepted replay never undoes later stops. No payment entry, source/default-address
edit, charge, old-order change, DDL or deployment occurs. Real MySQL races and
rendered branded desktop/phone views accompany the private HTTP path. Native
Shopify amendments and real hosted/provider/two-tester acceptance remain pending.

## Original-store history and actual rollout check (October 31)

Braintree method verification, merchant acceptance, activation and collection now
require the original Shopify app's `read_all_orders` plus order read/write scope
in the same response as the original order proof. A readable recent order alone
cannot establish continuing historical access. Missing/revoked scope stops before
method evidence is accepted or a new cycle/payment/order is created.

A fresh read-only production check found two prepared Recharge-owned testers,
zero pilot enrollments/cycles, no replacement billing tables and no Braintree API
connection. The original retail Shopify credential successfully read pinned
2026-10 permissions, including historical orders, own contracts and saved methods.
Connected Shopify reads confirmed the expected Braintree reference/subscription
attributes on Rynda's October order and Shopify Payments/subscription linkage on
Jennifer's. These facts do not prove vault reuse, source-stop coverage, actual
customer/backend parity or rollout acceptance. No production write occurred.
The source candidate remains undeployed. See the replacement runbook.

## Accepted Braintree future terms (October 31; source candidate)

The preview-first `subscriptions:amend` CLI can separately accept a freshly quoted
owner-reviewed delivery/scents change for an activated allowed member. A new
independent apply gate defaults off. One encrypted signed action links exact
before/after terms to original authorization; current collection validates the
complete chain. Original customer, method, pricing/quantities, fixed shipping,
anchor/schedule, member/source evidence and existing cycles/orders remain intact.
Current owner/member/agreement/cycle locks reject duplicate/conflicting requests,
later pauses, revoked owners and already claimed cycles, including old MySQL
snapshots. Amended collection rechecks tax before money movement and uses the
accepted breakdown in one original-method Shopify receipt. Drift requires review.
No schema, source stop, live payment, deployment or customer distribution changed.
Braintree customer confirmation is described above; native Shopify contract
amendments and actual two-tester acceptance remain outstanding. See the runbook.

## Subscription delivery quote foundation (October 31; source candidate)

A preview-first owner CLI can explicitly fetch a pinned original-store calculation
for proposed Braintree delivery addresses or 16oz scent swaps. It retains member
unit prices, source line IDs/quantities and owner-reviewed fixed shipping, checks
provider tax lines/totals and refuses currency, discount, bundle or warning drift.
The independent amendments gate defaults off; both graph documents validate
against the pinned schema. Owner/store/terms/rollout changes stop subsequent reads.
No billing terms, authorization, order, customer/default address, source or payment
are saved by quoting. Separate owner acceptance is described above; customer
confirmation, Shopify contract updates and actual provider acceptance remain
outstanding. See the replacement runbook.

## Existing subscription membership review (October 31; source candidate)

A preview-first owner CLI appends a separately reviewed Candle Club membership
supplement for an existing agreement without rewriting original payment authority.
Exact original customer/source IDs, controlled rollout, keyed review and revision
precede one encrypted immutable action. The billing agreement and its revision,
terms, anchor, payment binding and gates remain unchanged. Real MySQL workers
retain one action for concurrent identical/competing requests, including older
snapshots. Corrupt originals cannot be backfilled; activation and entitlement
still gate benefits. No provider, customer notification, production mutation or
schema change occurred. See the replacement runbook.

## Candle Club membership after cutover (October 31; source candidate)

Reviewed Candle Club membership now retains polls, voting history, chosen/monthly
scents and private scent notes after the imported source contract is cancelled.
It uses the original authenticated customer and activated Everbranch agreement,
with an explicit original membership review; a saved payment method or matching
email alone grants no club benefits. New ballots use a separate processor-neutral
table, with one ballot per member/poll, encrypted source evidence and shared
totals. Exact source subscription/customer IDs retain legacy ballots without
rewriting mirrors or fabricating Shopify contract IDs. Ambiguous history requires
review. Locking reads prevent duplicate ballots and honor a pause committed after
an initial membership read. Poll closure also uses a current locking read; scent
note retries retain one record across concurrent requests. Legacy requests lock
the original membership before the poll, rejecting cutover after an older read.
Existing pending comments survive unchanged retries
across cutover. Reads/writes create no payment, provider mutation or message.
The additive table has real MySQL recovery/concurrency and a regenerated verified
data-free schema baseline. Broader member/commitment/operator parity, future-term
amendments and actual two-tester acceptance remain outstanding.

The original store binding compares canonical typed content: MySQL's JSON key
ordering no longer rejects an unchanged installation. Changed identity types,
store/app values and cross-tenant routing still require review; replay adds no
binding event or provider call.

## Native Shopify subscription billing (October 30; source candidate)

The replacement now includes original-account Shopify activation, current-day
billing attempts, bounded original-attempt recovery and native paid-order
reconciliation. It records Shopify's own order and payment once; it never uses
the external order-create bridge for these attempts. Fresh source-stop, exact
saved-method/contract/cycle review, merchant acceptance and independent default-off
collection gates precede dispatch. Pending/challenged/unknown results retain the
original request. Refunds/disputes and duplicate coverage block later collection.
Accepted pause/cancel/skip/resume schedules sync through the reconciliation worker;
local stops retain already-started attempts. Native production receipts and
fulfillment project into existing read-only reporting; sandbox receipts remain
excluded from production totals. The pinned billing documents validate locally;
the original-app captured schema now validates calculations as described above.
Real store/provider acceptance remains unresolved. No live billing, source
cancellation or deployment occurred.

## Original subscription authorization evidence (October 30; source candidate)

New replacement preparations retain an encrypted, immutable snapshot of the
original reviewed terms, hash and continuing-authorization review. Braintree and
Shopify historical payment/source checks use that snapshot. Arbitrary current
terms edits cannot authorize another collection or contract adoption, including
when an old reviewed hash is retained. Existing attempted cycles still reconcile
using their immutable terms. Missing/corrupt original snapshots require review;
they are never reconstructed from current terms or silently backfilled.
Reviewed Braintree owner and customer amendments are described above;
native Shopify amendments remain outstanding. No DDL, live
billing or customer rollout changed. See the replacement runbook.

## Shopify paused-contract adoption (October 30; source candidate)

The replacement Shopify command now has offline planning and separately gated
calculation/adoption/recovery steps. It verifies original saved-method/source
mapping, exact calculated terms/totals, current original-app write permission and
the pinned account's actual calculation API capabilities before writing. Source
billing must be verified stopped before one durable contract commit. Lost results
recover only the original app/customer/adoption UUID; empty, duplicate or partial
reads never authorize another commit. The created contract is paused and its first
billing instant is confirmed. Local activation, billing ownership and collection
remain unchanged in the adoption command. Separate billing execution source is
described above; actual store/provider acceptance remains outstanding. The bundled
offline schema lacks documented calculation fields; the later captured original
app schema validates the protocol types. Actual mutation/merchant acceptance is
still mandatory. See the runbook.

## Modern Forestry reward channel limits (October 30; source candidate)

New Modern Forestry staff-issued Square Candle Cash codes debit $5; online codes
remain $10. Persisted tenant ownership selects these rules. Issued value/channel
snapshots, open-code reuse, original-value cancellation refunds and shared
tenant/order reconciliation locks preserve one code per in-person purchase.
Staff still applies the discount at the Square register and records the order ID;
this source does not install a Square POS extension or mutate Square checkout.
Old issued codes retain their value. Online discounts exclude subscription items,
and recurring Everbranch Candle Club terms continue to disallow Candle Cash.
Native rewards describe both channels and exclude in-person codes from bag reuse.
The $10 annual Birthday Club benefit also appears in the native overview and
Modern Forestry roadmap; it reuses the existing yearly program without issuing a
second gift or wallet credit. Unconfigured birthday programs remain Coming soon.
No deployment, balance backfill or live billing change has been performed.

Shopify/Shop Pay original-method verification now has a preview-first owner CLI.
Exact original installation credentials, paid order, source subscription/address
and full saved-method identity must agree; last-four matching is insufficient.
This proves current access only, leaving contract adoption, reauthorization need
and collection unproven. See `docs/operations/subscriptions-recharge-replacement.md`.

## Replacement customer schedule access (October 30; source candidate)

Activated Everbranch members now use their original verified Shopify identity for
pause/resume/skip/cancel and a short private member page. Shared locks, revisioned
UUID actions, accepted finite-pause resumes and original payment retention keep
schedule changes separate from collection. Safe stops remain available during a
merchant freeze/lost entitlement; resumption requires exact current rollout.
The paired native source opens a fresh original-host private page and refreshes
on return. No new payment authorization, live activation or distribution occurs.
Address/scent amendments, membership parity and actual customer acceptance remain
outstanding. See `docs/operations/subscriptions-recharge-replacement.md`.

## Recharge replacement ledger and customer gateway history (October 30; source candidate)

The owner wants Everbranch to replace Recharge while retaining supported existing
payment authorizations. The examined baseline and staged acceptance plan are in
`docs/operations/subscriptions-recharge-replacement.md`. New encrypted agreement,
cycle and action tables separate processor from billing owner. Preview-first
commands prepare exact allowed members and change only activated Everbranch
schedules, retaining the original anchor and original provider attempts. There
is a separately gated Braintree executor and five-minute reconciliation worker.
Exact original method/source mapping, merchant acceptance and fresh source-stop
coverage precede individual activation and one durable recurring sale. Unknown
results never resubmit. The generic Shopify bridge records the original external
payment once; owned order/fulfillment projection and production-only payment
charts remain separate. Sandbox collections are excluded from real totals.
Customer address/scent amendments and membership parity, Shopify-vaulted adoption, operations and actual two-member
acceptance remain outstanding; no production activation has been performed.

Everbranch customer purchase history shows icons and text for recorded gateways,
including split payments. Existing Shopify ingestion captures minimal gateway
evidence. An explicit bounded owner/manager command can enrich one customer's
history through original-store reads, rechecking identity and credentials before
metadata-only persistence. Opening the profile remains offline. Unknown methods
remain unknown; generic PayPal or Shopify Payments never implies Braintree/Shop Pay.

## Braintree account verification (October 30; source candidate)

An exact tenant rollout adds Braintree account verification to the existing
owner-only Accept payments page. The official PHP SDK reads the selected active
merchant account; tenant-owned credentials are encrypted and hidden, excluded
from flash input and bound to an immutable connection identity/revision. Exact
customer/method lookups return masked proof only. This connection flow performs
no charge, verification hold, vault mutation or billing-owner switch. The separate
replacement executor has its own exact rollout, source-stop and collection gates.
See `docs/operations/self-service-payments.md`. Keep collection and source-stop
acceptance separate from connecting the merchant.

## Candle Club authorization and scent notes (October 30; source candidate)

The private subscription page uses Modern Forestry branding only for that exact
workspace, displays immutable recurring terms, and separates Stripe card consent
from a clearly labelled Coming soon preview of voting, scent choices, scent
notes, addresses, skips and account management. Other merchants retain their
own name and do not receive the Modern Forestry roadmap. The page keeps private
cache/referrer headers, required consent and the original setup-only flow.

The paired native app adds a star rating and scent-note composer for eligible
members using the existing feedback endpoint. Comments remain private/pending
for review; request UUIDs make unchanged retries converge without rewriting an
accepted comment. No schema or billing changes are included. Release the backend
before the native update and validate the hosted page separately. Braintree vault
reuse now has separate default-off replacement source; real merchant/source
acceptance and customer activation remain unproven. Provider-to-provider Stripe
migration is not performed by this source. See `docs/operations/subscriptions-pilot.md`.

## Facilities mobile controls (October 30; source candidate)

The paired public frontend adds whole-card work-order menus, a docked ticket
comment composer and always-visible live voice at the top of the opened Ask
Everbranch panel. Menus and photo job cards use the current persona projection;
AI cards resolve only server-verified ticket IDs. Ticket details and posted
comments scroll above the composer, with keyboard-viewport handling and retained
drafts. Voice still starts only by explicit tap and uses the existing cleanup,
read-only lookup and usage limits. Home Screen standalone launch avoids Safari's
URL pill; the iOS keyboard accessory controls remain OS-owned. No API, schema,
provider or release-gate changes are included. This is a source candidate until
protected release and live verification. Physical installation, acoustic voice,
camera and received inbox delivery remain outstanding. See
`docs/operations/campus-facilities-demo.md#mobile-controls-and-photo-job-answers-october30-source-candidate`.

## Public Facilities app migration (October 30; release candidate)

The public Lees-McRae URL now has a paired standalone React dashboard candidate
with Blaine default, campus-photo banner, status/team charts, photo cards and
yellow transparent Everbranch AI controls. Its dedicated Laravel API persists
public fictional tickets, history, verified photos and separately consented mention profiles in Forge shared
storage. Local file locking and revision checks serialize phones; no tenant
business tables or private proposal workspace are used. Official map/directory
refresh runs on this server. The old per-tab prototype remains available at
`/platform/demos/lees-mcrae/classic`. Source, protected release, provider setup
and actual hosted/mobile acceptance remain separate. Buildings → Jobs adds 36 fictional cross-team jobs without replacing existing ticket history, verified building reference photos and per-job galleries. Live Realtime uses a dedicated demo server secret, three five-minute sessions/day, one concurrent call and scheduler-driven cleanup; unknown provider outcomes remain held. The bottom-right Ask Everbranch conversation reads current role-scoped jobs and official campus context, with text and spoken options. Job questions select validated read-only filters; server-calculated counts and canonical ticket rows replace model arithmetic, and spoken lookup refreshes the permitted snapshot on each question. Ticket comments have compact role controls, self-entered confirmed email and branded mention mail using the existing verified Everbranch sender; no client provider credentials are copied. See
`docs/operations/campus-facilities-demo.md`. Do not create Cloudflare resources
or copy Enterprise/Collins/Modern Forestry provider credentials into this demo.

## Public campus photo galleries (2026-10-29; source candidate)

The standalone public sample embeds a reviewed, checksum-pinned stock photo
catalog with covers, row thumbnails and accessible optional slideshows. Galleries
read only the current persona projection and preserve existing drafts and DOM
handlers. Shared search embedding also regenerates the media assets; no native,
private-edition, storage or provider behavior changes. See
`docs/operations/enterprise-campus-media.md` for builds, checks and hosted acceptance.

## Native Teams global search (2026-10-29; source candidate)

Teams has a first-party centered instant search/command palette behind default-off
`TEAM_WORK_SEARCH_ENABLED`. A tenant-keyed token index and encrypted display payloads
support current-authority results, source generation checks, historical project
updates and resumable reconciliation. The public campus demo embeds the shared
palette without provider access. Existing view filters, private editions and draft
guards remain. See `docs/operations/teams-global-search.md` for backfill, verification
and rollout; source checks do not establish production activation.

## Wren registration notification correction (2026-10-29; source candidate)

Organizer summaries separate confirmed places, temporary unpaid reservations,
saved applications without reservations and waitlists using a season-locked
snapshot. Parent offers explain payment confirmation and reservation expiry.
Summary MIME is UTF-8/base64 with per-message SendGrid click/open tracking
disabled to preserve encoding through downstream rewriting. The preview-first correction command targets one
accepted original organizer delivery and recipient with durable replay/unknown
outcome protection. No registration, payment or provider configuration changes.
Follow `docs/operations/wren-soccer.md`; normal protected CI/release, current live
evidence and one received correction remain separate acceptance requirements.

## Private proposal conversation simulation (source candidate)

Current private browser-sample editions can demonstrate context-aware job
conversation, optional browser voice, editable department email drafts and an
explicit simulated outbox. This mode is separate from paid AI and shared-server
workspace mode. Drafts and simulated deliveries stay in page memory; existing
proposal review names and page comments retain their server persistence. Nothing
is actually sent. Native/public authority and provider gates remain unchanged.
Normal source checks, independent review, deployment and a separately published
new private edition remain required; old links and editions are preserved.
See `docs/operations/proposal-reviewer-ai.md`. Physical microphone and mobile
acceptance are separate from synthetic speech and viewport checks.

## Reviewed comparison and new fictional edition basis (source candidate)

A saved, compatible Lees-McRae proposal can explicitly include a far-left
Compare options tab. Its trusted snapshot binds the reviewed commercial terms;
ordinary saves preserve those terms, and unflagged old editions retain their
tabs and content. Activity recognizes the new section only for a valid snapshot.

Preparation and initialization separately admit `reviewed_new_fictional_baseline`
for an explicitly reviewed NEW fictional workspace. Its provenance is not a
browser capture or recovery. Existing edits, links, passwords, comments, archives
and workspaces remain untouched. All actual-owner, source, seed, predecessor,
new-workspace and original-intent recovery checks remain. Source changes do not
publish, initialize, activate providers or create a budget. See
`docs/operations/proposal-comparison-tab.md` and the reviewer preparation and
initialization runbooks. Normal exact-head CI/review and explicit runtime stages
remain required.

## Birthday Club consolidation (2026-10-28; source candidate)

Modern Forestry's prospective tenant policy can publish one Birthday Club page,
retire new signup bonuses and preserve all original gifts and balances. Durable
annual coverage spans reward types and verified aliases; owned history includes
previous-year usable coupons. Optional issuance selection, effective expiry,
canonical email links and once-only primary/belated sends remain compatible with
existing proxy routes. Follow `docs/operations/birthday-club-consolidation.md`;
normal schema/CI/release and live acceptance are required before activation.

## Campus shell reconciliation (source follow-up)

Persistent header search and the retained bottom-right Campus assistant reuse
the existing surface-specific adapters. Public lookup and guided intake remain
fictional and provider-free; native and shared reviewer authority stays separate.
Known map building names are distinct from job IDs; J05/custom associations remain
unspecified. Existing drafts, file references, receipts, comments and history are
retained. Financial leads with the existing usage example and collapsed
adjustments without changing prices, terms, calculations or selections.

This source does not upgrade archived private v5, publish a replacement, activate
AI/scanning or initialize a budget. Exact-head checks, protected release and
actual hosted acceptance remain separate. See
`docs/operations/enterprise-campus-shell-reconciliation.md`.

## Everbranch Field installable web standard (2026-10-28; source candidate)

The shared Field client now has an installable `/field/` web package using existing mobile sign-in, tenant/resource guards and operational data. Personal job order, high-quality checked photo chunks, multiline message/gallery improvements, task photos and My Hours charts are included. The read-only crew assistant has a separate per-workspace rollout with a shared monthly reservation cap and the existing provider transport; Collins alone has user approval for $25/month. Physical phone installation and production activation require the recorded release checks. See `docs/operations/everbranch-field-web.md`. Field web.3 adds bounded conversational browser voice, current-scope explicit job/page navigation, three-column document previews, persistent bottom navigation in chat and a four-second permitted-job-photo banner. Admin materials get a paginated photo board, employee Home adds View Jobs, and clock/hours questions reuse canonical scoped operational reads; broader redesign and durable assistant history remain paused. Field web.4 separates Dictate from Voice conversation, isolates its existing10/minute throttle from startup reads, and provides deliberate rate/auth recovery with drafts retained. Field web.5 identifies its updater by release fingerprint and checks a fresh public descriptor, preventing an old CDN-cached worker or stale waiting state from repeating the update banner.

## Public guided campus assistant (source follow-up)

The separate public sample can find/open current fictional jobs, projects,
tasks and requests, report recorded status/rank and guide a new ticket draft.
It is explicitly simulated and provider-free. Missing facts remain unknown;
event work is not a separate event schedule. Fresh projection and mounted
persona checks fence navigation. A bounded persona draft leads to a summary
and the existing form's explicit Submit; prior files/drafts/unknown intents
are preserved. No native/private bridge, provider or edition change. See
`docs/operations/enterprise-public-requests.md`.

## Shared fictional ticket policy (source follow-up)

The existing Demo admin perspective alone edits submitted ticket fields,
classification and assignment. Requester and Worker keep ticket creation;
ordinary Manager keeps unrelated task/project/plan authority. Actual linked
task priority, assignee and building changes cannot bypass this boundary.
Unchanged values preserve otherwise permitted task edits and independent
conversation/task-status permissions. No native identity, grant, provider,
runtime activation or immutable edition changes. See
`docs/operations/proposal-reviewer-workspace.md`.

## Public campus identity and map controls (October 28 source follow-up)

The separate public sample uses the official college SVG and displays the
existing Admin perspective as Blaine · Demo admin. Facilities Manager and
read-only Leadership retain their separate permissions; no real account or
saved identity changes. Demo details is reachable on desktop and phone.
Map labels use exact currently projected IDs and explicit known locations;
unknown/custom locations stay unspecified. Per-instance immediate zoom fixes
the reproduced delayed callback after rapid perspective changes. Selection,
keyboard access, drag preview and explicit save remain.

Existing Requests interaction/placement guards and all fictional saved records
remain intact. This changes neither native persisted work nor the immutable
private review edition, providers, credentials or runtime flags. The full local
comparator, final-source tour, new exact-head CI and source-bound hosted checks
are separate required evidence. See
docs/operations/enterprise-public-campus-identity-map.md.

## Controlled Stripe subscription pilot (2026-10-28; source candidate)

- Selected members can authorize a new Stripe card without charging. Independent
  default-off setup/collection/handoff and tenant gates preserve Recharge primary.
  Fresh source-stop, queued/collected charge checks, real callback proof and
  individual owner activation precede current-day collection.
- Each monthly cycle retains one original PaymentIntent request and one paid
  external-payment Shopify handoff. Unknown results reconcile original objects;
  no replacement charge/order is created. Shopify still owns shipping/fulfillment.
- Offline readouts distinguish payments, orders, fulfillment and time-bounded
  duplicate coverage. Native original Shopify identities can pause/cancel selected
  Stripe subscriptions; other Recharge customers retain their existing behavior.
  Prepaid, general Branch purchasing and native management-link UI remain gated
  future work. Follow `docs/operations/subscriptions-pilot.md`.
## Public Requests placement ownership (October 28 source follow-up)

Queued layout restoration now respects newer input, focus, pointer and keyboard
intent within the same Requests body. Session-local interaction/latest-placement
epochs and exact connected/open dialog ownership fence scroll, focus and caret
restoration; denial also invalidates pending placement. Center/Side retains the
same editor and local File objects. Drafts, simulated records, permissions,
private editions and provider/runtime configuration are unchanged. Controlled
local source scheduling demonstrates the old stale-Close focus defect; it does
not establish the cause of either earlier hosted phone failure. Normal new-head
CI, protected release and hosted phone/tour acceptance remain separate gates.
See docs/operations/enterprise-public-requests.md.

## Public reports, material examples and task Timeline (source candidate)

The separate public fictional sample adds projected phase/estimate charts, with
selected job sums separate from whole-project totals and absent fields retained.
Timeline uses authorized recorded dates/dependencies; due-only tasks are
milestones, with missing/invalid dates visible and no invented scheduling.
Demo admin can explicitly review and confirm fixed example material lines on an
empty permitted job. Strict local receipts and a retained application marker
preserve retries, edits and removals; no automatic saved-session upgrade occurs.
This changes no native campus authority, immutable private edition, inventory,
purchasing or provider. Normal CI/release and any new owner publication remain
separate gates. See docs/operations/enterprise-public-reports-timeline.md.

## Wholesale custom labels (October 27; additive release candidate)

The Shopify wholesale lane adds a private customer artwork library, buyer wizard,
Backstage import/proof approval, immutable purchase references and production holds.
New setup/reuse fees are one per order; regular candles and wax melts remain in
multiples of three. Customer artwork never becomes public Shopify media. Buyer
submissions and the separate Thank you request form remain default off until the
complete development-store flow passes. Preserve protected deployment, private
shared storage and pinned VTracer 0.6.5. See `docs/operations/wholesale-custom-labels.md`.

## Subscription pilot reporting (2026-10-27; release candidate)

- `/subscriptions/pilot` and the existing Subscriptions/Backstage screens share
  tenant-scoped pilot payment, order, fulfillment and duplicate-charge readouts.
  Attributed merchant observations are encrypted, append-only and distinct from
  owned Shopify reads. Missing Stripe/Recharge coverage is never a verified zero.
- Explicit manager-triggered Shopify queries and the existing order ingestor
  update only reviewed pilot customer/subscription identities. Imported external
  payment records do not become additional charges; stale provider revisions do
  not replace newer evidence. Preparation keeps Recharge primary and sends no
  messages, cancels nothing and cannot charge a card.
- Modern Forestry's production Subscriptions entitlement was already enabled and
  included. Production has no recorded merchant Stripe account or Recharge API
  source at inspection. Jennifer DeWeil and Rynda Baker were selected for the
  November 2 cycle. Follow `docs/operations/subscriptions-pilot.md`; source
  reconciliation and customer authorization still gate any future Stripe billing.

## Public fictional Requests follow-up (October 27; source candidate)

The separate public static sample retains its v3 session and current fictional
record access. Requesters create requests; only Demo admin can edit submitted
title/details, priority, building or assignment, with actual changed-field audit.
Restricted linked tasks remain denied and missing jobs are not manufactured.
Request-only comments and local JPEG/PNG/PDF references retain their separate
capabilities. Center/Side uses one dialog; mobile cards share the same permitted
rows. File bytes stay in tab memory, unscanned and unshared; reload may require
reselection. This does not change native campus authority or the private immutable
review edition. Preserve all normal CI, release and publication gates. See
[the public Requests contract](docs/operations/enterprise-public-requests.md).

## Notification readiness follow-up (source only; October 27)

A separate local candidate reports native in-app, own-mailbox email and SMS
readiness without provider IO. Each channel retains its existing authorization
and sending gates; provider setup and hosted acceptance remain separate. The
public campus prototype presents an institution-wide phased platform, with
Operations as the entry point and AI/recruitment as future buildable expansion.
No frozen release, runtime, provider or immutable publication was changed. See
`docs/operations/enterprise-notification-readiness.md`.

## Modern Forestry mobile catalog and website presentation (2026-10-27; release candidate)

- Retail browsing includes Winter, Room Sprays, and Sale. Room Sprays can use the active product catalog when Shopify has no dedicated collection. Product search accepts bounded scent tokens, including variant titles, and preserves customer-visible retail filtering.
- ModernForestryStorefrontPresentationService reads the fixed published retail homepage, preserving banner order and collection order. It caches for 120 seconds, uses an Eastern-calendar quarter key, and retains a last-good snapshot for one day during brief outages. MOBILE_CATALOG_WEBSITE_SYNC_ENABLED disables this sync for rollback.
- Release the catalog service, controller, presentation service, and configuration together through the existing GitHub/Forge gate. The native app update adds server search, refresh, scroll cues, and source-order rendering. No Shopify catalog, checkout, customer, or reward writes are included.

# SYSTEM SNAPSHOT

## Reviewed campaign photos and HTML (November 13; source candidate)

Approval-based SMS campaigns can pin one tenant/store-owned public image and
deliver it as MMS through the existing provider path. Actual bytes, size, MIME,
and the exact approved image revision are rechecked; invalid or changed media
cannot silently become a text-only send. Approval-based email campaigns preserve
their configured branded HTML with a text alternative and existing unsubscribe
handling. No audience, consent, runtime enablement or sender registration is
changed by these capabilities. See
`docs/operations/marketing-campaign-mms-attachments.md`.

## SMS disclosures and consent evidence (2026-10-26)

Evergrove/Everbranch public privacy and terms now link `/sms-terms` and identify
Evergrove Software LLC. Wren's matching Sites release adds public `/privacy`,
`/terms` and `/sms` pages and an optional, sender-specific registration choice.
New affirmative Wren choices must carry `wren-operational-sms-2026-10-26`;
server-owned wording, normalized phone, purpose, source and time are retained in
encrypted append-only soccer events. Repeated unchanged saves do not renew
consent. Outbound soccer SMS identifies Wren and includes STOP/HELP.
STOP works without an existing conversation; HELP returns program
support, deferring keyword replies to Advanced Opt-Out when present.
This release does not activate SMS, alter sender registrations, migrate Modern
Forestry resources or change the working email notification mode. Deploy backend
first, then matching Sites source. See `docs/operations/wren-soccer.md`.

## Signed legacy campus archive preparation (October 26; source candidate)

The fixed v5 archive keeps its exact signed bytes and strict renderer checks.
Forge candidates must run `scripts/proposals/prepare-legacy-campus-v5.py` before
runtime cache preparation and activation. The helper validates all 126 files and
25 directories before removing group-write only; unknown bytes, modes, aliases,
links, ownership or inventory fail closed. It derives its own candidate, refuses
the active release and performs no runtime, database, provider or content writes.
The private release hook installation and any one-time correction of an active
archive require separately reviewed, specifically approved host operations.
Partial or uncertain outcomes stop for readback without automatic retry/rollback.
The existing native renderer refusal remains unchanged. See the proposal review
release runbook for this deployment prerequisite.

## Personal letter as the first proposal tab (October 26)

An explicit owner draft choice snapshots the approved Lees-McRae personal letter,
Everbranch Enterprise logo and Free Range Humanity family image into a future
immutable review edition. From John is its first/default panel; all other panels
remain available. Existing editions without this descriptor retain their original
content and data. Publication remains an explicit owner action; installing
source does not retrofit old snapshots or activate providers.

## Wren editable saved applications (October 25, 2026; source candidate)

The family portal can reopen unsettled registrations through Edit application &
coaching. Signed own-family amendment quotes preserve current holds and recheck
expired applications against capacity and queue order. Saving reviews the revised
amount, preserves confirmed siblings and existing receipts, retires prior Stripe
checkout before replacing an unpaid invoice, and reuses exact retry results.
A racing paid or uncertain provider outcome prevents repricing; the payment stays
recorded. Draft edits survive leaving and signing in again. See the Wren runbook.

## Shared private fictional workspace (October 24; source integration)

A future immutable review edition can opt into an encrypted, server-held fictional
workspace in the proposal-owner silo. Independent unlocked sessions see committed
jobs and tickets after reload. One fixed transport supplies project/queue/Roll Call,
scoped people/contractors, exact building links, official map markers and month
views; forms retain opening versions and once-only unknown-edit receipts.
Shared AI reads current server facts and rejects browser snapshot substitution.
Short follow-ups and explicit voice controls use the same text service; no native
employee identity or persistent AI memory is inferred.

Source integration now includes target-free publication admission for separately
approved file/image descriptors, current-record file controls in the same centered
or side detail, and private exact-byte JPEG/PNG metadata/thumbnail/full-image
reads. Ready images require an actual approved scanner plus authentic matching
engine/definition evidence; local tests use fakes only. Separate default-off PDF-original download source is integrated: exact-target
private octet-stream attachments require their own immutable policy and clean
scanner evidence. No inline PDF or public fallback is offered. Shared scan leases
protect originals during image/PDF scans; rejected PDF hashes remain rejected
within the exact workspace. No actual scanner or hosted download is activated.

Local mounted Chromium/WebKit checks cover the core and full official fictional
fixture; separate mounted shared-AI checks use only a fake provider. Real MySQL,
final exact-head CI/review, legacy-edition compatibility, current-edit preservation,
cleanup and hosted/provider/mobile acceptance remain separate gates. Default-off
shared comments passed actual local Chromium/WebKit persistence/access checks,
including the centered phone-width composer. The combined native source suite
passes290 tests/4982 assertions plus278 JavaScript contracts; this is local
PHP8.5/SQLite, not targetPHP8.4 or MySQL concurrency acceptance. Real-HTTP local
image/file checks passed8 scenarios in each browser engine with fake scanner
evidence only. Local PDF download checks pass9 cases per engine, including390x844 viewports;
Chromium uses retained pre-NFC evidence plus verified predicate equivalence,
WebKit the full corrected script. Exact-head CI still requires both engines.
Authenticated real-owner maintenance has bounded preview/explicit apply routes
with fresh account/membership checks inside erasure; no schedule, runtime values
or operational retention acceptance is installed. Resource/manual-workflow parity
remains design-only. All independent runtime/provider/scanner gates remain off.
All runtime/provider gates remain off; the current published review is unchanged.
See [shared workspace](docs/operations/proposal-reviewer-workspace.md) and
[reviewer AI](docs/operations/proposal-reviewer-ai.md).

The default-off owner initializer adds authenticated preview/apply/status for
one already-published future exact Version and reviewed current-edit import pins.
Original-intent recovery preserves later shared edits. It does not capture
browser work, assemble a publication, provision identities or enable a provider.
No runtime initialization or new publication occurred in this source milestone.
See [owner initialization](docs/operations/proposal-reviewer-workspace-initialization.md).
Focused root integration passes 27 tests/545 assertions, including the retained
independent adversarial cases and current source/asset closure. This is local
PHP 8.5/SQLite evidence; target PHP 8.4/MySQL and exact-head CI remain required.

A separate default-off real-owner draft-preparation flow now creates one new
encrypted read-only draft from exact reviewed commercial/source/import pins. It
adds trusted workspace/comment descriptors before immutable publication hashing;
the private preparation marker is excluded from recipient content. Normal Publish
remains a separate actual owner action with recipient password and original request
key. New publication refuses expired descriptors or a requested lifetime shorter
than their fixed expiry. Exact original receipt recovery cannot create another
Version, renew expiry or reset work. The original draft, publication, grants and
comments remain unchanged. Focused root integration passes29 tests/559 assertions
on PHP8.5/SQLite, including current source/asset closure. Three retained
independent authority cases separately pass44 assertions. Actual MySQL lifecycle,
targetPHP8.4, current-edit capture/reconciliation, host/runtime approval and normal
exact-head CI remain separate requirements. No actual publication or activation
occurred. See [draft preparation](docs/operations/proposal-reviewer-workspace-preparation.md).
The new preparation/publication MySQL lifecycle gate is registered after the
workspace/initializer gates. Only its local refusal guard has run; actual
independent native sessions, row waits and concurrency remain NOT RUN until CI.

A separate default-off real-owner local export now preserves one tab's exact
legacy fictional storage text/UTF8/base64/hash without uploading or importing it.
Actual owner login, fresh membership/Version checks and a short same-origin CSRF
authorization precede the explicit fixed-key read. The complete approved module
snapshot is reused for rendering/CSP; display names cannot supply authority.
Missing is not zero; schema, authorship, edition provenance and all-tabs completeness
remain unverified. Root verified29 JavaScript cases and21 distinct native/source/
asset cases across retained results and targeted setup/fixture corrections. All
assertions and the256 source cap remain; the positive fixture is170 entries plus
fixed dependencies, while257-entry/oversize refusal is unchanged. Both
engines passed6 synthetic real-login/download cases before the server-only module
pin correction; executed JS is byte-identical and final native guard regressions
pass. Do not claim those engines ran final PHP or physical devices. No real data
was captured. Host config/activation and current-edit conversion/reconciliation
remain separate. See [local export](docs/operations/reviewer-legacy-capture-screen.md).
The Enterprise-only capture metadata parser/overlay now has a closed default-off
ENV seam; root config remains literal disabled. Focused root parser/config and
current source-bound checks pass13/388 on localPHP8.5. No host values, flags or
config cache were installed; actual capture permission/fresh checks remain
independent. See [capture configuration](docs/operations/reviewer-legacy-capture-configuration.md).

## Enterprise CI performance candidate (October 23, 2026)

The isolated Enterprise workflow keeps the `enterprise-runtime` required result
as an always-run aggregate over complete native/MySQL, contracts/build and every
browser matrix entry. Same-run, exact-commit dependency/public-build reuse excludes
ENV files and runtime/private state. Operations helpers split across fresh runners
with unchanged `all` flags and pacing; both engines and all existing guards remain.
This changes source verification only. Production GitHub-to-Forge authority,
atomic activation and rollback remain unchanged. Actual candidate CI timings are
required before acceptance; see [Enterprise CI](docs/operations/enterprise-ci.md).


## Private review activity (October 23, 2026)

Lees-McRae private review publications now have an owner-only activity view for
link opens, successful password unlocks, chosen display names, proposal/campus
pages, PDF downloads, saved-comment actions and browser-reported tour scenes or
playback completion. Current active owner/admin membership gates each view;
known owner browser tests are hidden by default. Self-selected names are not
verified identities, and page opening is not proof of reading.

The private runtime stores a separately encrypted, tenant/version-scoped journal
under private shared storage, with file locking and fixed event/byte limits. No
passwords, IP addresses, user agents, form text or sample work content enter the
journal. A separate rate limiter prevents activity reports from consuming the
review/comment request budget. Recipient reports require the exact current
password grant and version; campus/tour reports also require the bound build.
A small exact-hash script is permitted only on tracked proposal pages; public
samples have no activity endpoint or additional network authority.

Tracking starts at release; previous visits cannot be reconstructed. Browser
blocking, expired access or a full/unavailable journal can leave gaps. Campus
source changes require a fresh immutable publication and review link. See
[review activity](docs/operations/proposal-review-activity.md).

## Private reviewer AI (October 23; future source candidate, default off)

The source candidate adds explicitly confirmed questions over a closed fictional
browser snapshot to one approved private proposal edition. It uses a pinned
owner-local lifetime ledger, durable once-only dispatch and content-free recovery,
with bounded encrypted-content cleanup. Public/native paths and other paid
features stay separate. This is not hosted or provider acceptance; current
shared publications remain unchanged. See [the contract](docs/operations/proposal-reviewer-ai.md).

## Campus review presentation follow-up (October 23; source candidate)

The follow-up prepares mobile navigation menus and a visible ticket-routing
summary while retaining desktop controls and existing proposal access. A small
fixed local menu controller requires its exact CSP hash; other scripts and
network authority remain blocked. It also repairs the fictional contractor fixture
into the adapter's canonical planning collection through a separate once-only,
edit-preserving browser-state
upgrade. It changes no native database, provider, account or grant.

These source changes are not live while the existing review is presented.
Campus publications bind to the exact source manifest; deploying the follow-up
requires a coordinated fresh immutable review edition, without rebinding old
comments. See [the follow-up release notes](docs/operations/enterprise-review-presentation-followup.md).

## CI Ubuntu package mirrors (October 23; source candidate)

Both browser CI jobs remove the exact Azure entry from the runner's validated
mirror-file list before PHP setup, retaining the official HTTPS Ubuntu archive
and security entries. Unknown formats fail rather than falling back silently.
Tests, browser engines, time bounds and MySQL safeguards are unchanged; OS
packages still install and cold-runner performance requires actual observation.
See [Enterprise CI](docs/operations/enterprise-ci.md).

## Reviewer AI tools deferred (October 23; source candidate)

The fictional reviewer demonstration shows compact Coming soon placeholders for
Chats, Assistants and Voice. Its chat, microphone, generated workflow drafting,
Home AI summary and AI usage controls are unavailable. The native signed-in
workspace keeps its existing record-backed Ask and separately gated capabilities.
The proposal/PDF/workspace review release activates no provider; future reviewer
AI remains a separate source and acceptance milestone. See
[the release contract](docs/operations/enterprise-proposal-review-release.md).

## Enterprise work controls and scoped views (October 23; source candidate)

Native work management reuses current graph permissions, department checks,
versions, transaction locks and exact retry receipts. It creates assigned jobs,
routes incoming tickets and edits permitted projects/tasks without replacing
their comments, files or history. Multi-project tasks and incomplete or ambiguous
links require native review. The fictional Blaine role and browser demo records
remain separate from real accounts and operational database records.

Roll Call shows permitted projects, people and contractors. A shared Center/Side
dialog retains unsent drafts and active uploads; private quarantine remains.
Campus map markers use explicit current saved building links on the official
plan. Work due-date months stay separate from Eastern resource bookings. Layout
and intake preferences belong in Settings. See
[jobs and ticket queue](docs/operations/enterprise-job-workspace.md),
[Roll Call](docs/operations/enterprise-roll-call.md),
[work details](docs/operations/enterprise-work-detail-placement.md),
[map and calendar](docs/operations/enterprise-campus-map-calendar.md) and
[request classification](docs/operations/enterprise-request-classification.md).

## Private proposal planning (October 23; source candidate)

Financial supports private session comparisons using exact saved quoted scope,
dated reference rates and editable illustrative departmental volumes. University
or department management and payment preferences remain explicit; unknown costs
remain pending. Scenarios change no proposal, agreement, budget or provider state.
See [the planning contract](docs/operations/proposal-financial-planning.md).

## Private proposal PDF download (source candidate, October 23)

A top-of-reader download generates a PDF from the exact saved draft or immutable
publication. It reuses current owner/recipient authority and private no-store
responses; changing tabs does not omit PDF sections. Rendering uses a pinned
local library with remote resources, scripts and PHP disabled, bounded input and
private per-request temporary storage. It activates no provider or agreement.
See [the proposal contract](docs/architecture/reusable-proposals.md).

## Proposal section panels and college graphic (October 23; source candidate)

Generic proposal previews, client/reviewer pages and selection summaries use
independent native section controls with one visible panel. Switching preserves
unsent form values within the document; print reveals every panel. The exact
Lees-McRae client password gate and Overview reuse the approved inline 2.8-second
college graphic, with static reduced-motion/print rendering. The gate receives
only a branding boolean; proposal content stays locked. No media, script, CSP, publication,
provider, stored commercial text or campus-build boundary changes. See the
[proposal contract](docs/architecture/reusable-proposals.md#proposal-section-panels).

## Reviewed proposal commercial snapshot (October 23; source candidate)

Proposal previews render the financial, implementation, support, usage and renewal
sections from their saved payload. A reviewed draft can retain explicit catalog
origins with draft-only term overrides; ordinary Save preserves its commercial
snapshot and rejects scope changes until a new commercial review. Existing
published versions keep their stored text and prices. See the
[proposal contract](docs/architecture/reusable-proposals.md). Applying the exact
saved-draft revision, publication and hosted acceptance remain separate operations;
this source changes no catalog, billing, provider or permission state.

## Typed private memory candidate (October 23; disabled, not live-verified)

The existing Ask pane has separately gated explicit typed formatting preferences
and bounded source observations, with encrypted per-account/department storage,
provenance, versioned confirmation/edit/delete and 1/7/30-day retention. No free-text
facts or automatic chat capture are accepted. Every observation is rechecked
against current canonical source/access and can reach a model only after explicit
opt-in and only when that source already belongs to the selected check. Expiry
withholds values immediately; activation additionally requires approved bounded
cleanup. No paid route, credential, provider connection or schedule is activated.
See [the memory contract](docs/operations/enterprise-assistant-memory.md).

## Saved assistant configuration candidate (October 23; disabled, not live-verified)

A separate default-off flag adds private purpose/instructions/fixed read-check
configuration to the existing Ask pane. Current actor/department/object policies
remain authoritative; profile selection never changes provider/model authority.
Versioned confirmed saves/deletes use encrypted storage and content-free audit.
Profile edits and access loss invalidate short-session reuse. Persistent scoped
preference/fact memory and two-way voice are separate milestones. See
[the saved assistant contract](docs/operations/enterprise-saved-assistants.md).

## Text conversation UI candidate (October 23; disabled, not live-verified)

A separate default-off UI gate exposes setup/availability in the existing Ask pane,
not a second chat product. Explicit approved sends use the bounded backend;
read-only recovery checks current scope/source stamps without redispatch. Browser
storage holds receipt IDs only. Stop/navigation fence late replies, and explicit
clear preserves all spend evidence. Matching tour guidance distinguishes generated
text, deterministic record checks and queued voice. Local managed-runtime browser
acceptance uses fake provider HTTP and fictional records only. See
[the text UI contract](docs/operations/enterprise-conversation.md#text-ui-milestone-separate-from-connection-activation).

## Text conversation backend candidate (October 23; disabled, not live-verified)

The separate Conversation route can send a bounded, current authorized evidence
snapshot to an exactly approved OpenAI Responses connection. It uses the existing
single campus TrialBudget lifetime $5 ledger, with full model-context reservation,
durable single dispatch, verified bounded usage settlement and uncertainty holds.
All other Enterprise billable routes stay server-off while this trial is enabled;
retail provider routes are unchanged. Current record checks remain explicitly
deterministic. The separately gated text UI reuses the existing Ask pane and
read-only recovery. Saved configuration is separately gated; long-term memory,
audio input/output, sending and business-record tools remain unavailable. Its local
HTTP provider responses are simulated; actual provider acceptance is still gated.
See [the conversation connection and acceptance contract](docs/operations/enterprise-conversation.md).

## Read-only COO record assistant (October 23; separate source candidate)

`ENTERPRISE_READ_ONLY_ASSISTANT_ENABLED` defaults off. When explicitly enabled,
the private Ask pane can check current briefings, saved-building request links,
and owner/admin-only recorded costs versus estimates through a dedicated
zero-provider endpoint. Its integer subtotals are bounded checked-record
comparisons, not approved budgets or staffing capacity. Each input has a current
server-generated source link; no memory, sends or work mutations are added.
See [the read-only assistant contract](docs/operations/enterprise-read-only-assistant.md).
This candidate is separate from the current Enterprise deployment freeze.

## Enterprise usability follow-up (October 23; source candidate)

The shared Enterprise renderer now uses full-width project/request tables and
native dismissible detail drawers, with scoped sorting and retained drafts.
Buildings keeps adjacent authorized tickets and details with a secondary map.
Explicit saved-building request links require current same-workspace facility
identity/version checks; typed labels remain unverified text. Concise tours and
responsive placement use the actual controls. See the
[UI changelog](docs/ui/UI_CHANGELOG.md) and
[building-link contract](docs/operations/enterprise-request-building-links.md).

Blank completion notes retain prior progress; resource revision timestamps are
serialized as UTC without rewriting stored audit evidence. Runtime grants,
private reviewer publication and actual hosted/device acceptance remain their
own verified operations. No COO dashboard, role projection, paid provider,
message delivery or payment activation follows from this source candidate.

The compact header uses the current workspace identity and existing authorized
published-review context for Proposal. The approved Rooted Peak horizontal logo
retains its exact SVG/PNG artwork and proportions. Guided table navigation clears
selection; opening a native detail drawer temporarily hides outside guide
controls until Close/Escape. See
[the header/tour contract](docs/operations/enterprise-workspace-header-tour.md).

## Wren saved-application recovery (October 23; source candidate)

Wren's public family portal is card-only. Expired unpaid checkout reservations
become `payment_pending`, preserve their saved registration/release/pricing, and
release capacity only after original provider checkout reconciliation. A signed,
own-family `resume` action rechecks eligibility, prior receipts, current capacity,
queue order and sibling reserves under the season lock, reusing a current invoice
or issuing a fresh short reservation without duplicate players or releases.
Actual capacity waitlists remain separate. Pending applications do not block the
queue. Daily email reminders are default-off behind
`WREN_SOCCER_PAYMENT_REMINDERS_ENABLED` and must only activate after verified old
receipts are recorded. Delivery rechecks payment, capacity and season state.
Verified expired Venmo invoices may restore available places through the reviewed
reconciliation command, without duplicating receipts. See the Wren runbook.

## Unified Enterprise and proposal review candidate (October 22; not released)

The isolated source candidate now imports proposal PR475 into current-main
Enterprise. Real server-persisted review names/comments bind to an immutable
proposal version and exact fictional campus build/page; they never grant campus
membership. Dedicated client and owner runtimes preserve singleton database,
key/storage/session boundaries. Hosted provisioning and operational acceptance
have not run; client and owner destinations require independent release gates.
See [the unified review runbook](docs/operations/enterprise-proposal-review-release.md)
for source, generated MySQL baseline, browser, protected release and hosted
acceptance gates. Provider activation remains separate.

## Earlier Enterprise integration rehearsal

The isolated release candidate combines current main `084bbb1` with reviewed
Enterprise source `904ebe7`. Fleet application files match main; Enterprise
application files match their reviewed source. Package scripts retain both the
broader Fleet tests and Enterprise builds. No Enterprise rollout, credentials,
permissions or live provisioning follow from this merge rehearsal. See
[integration and release gates](docs/operations/enterprise-release-integration.md).

## Synthetic Fleet Calendar presentation (2026-10-22; source candidate)

The isolated browser demo adds three synthetic Calendar examples linked by job
ID to address/time, assigned van/team and required-versus-available material
quantities. It sends no HighLevel Calendar/provider requests, invitations or
stock mutations. `#calendar` opens the presentation directly. Live CRM sync and
vehicle limits remain unchanged. See the Fleet runbook for evidence and access.

## Fleet dispatch usability (2026-10-22; release candidate)

Jobs now starts with imported HighLevel addresses and times, searchable van/crew/
scheduled-stop choices, job-type chips and material quantity rows. Vans is a
separate searchable crew/stock editor. Trip distance checks and recurring service
settings are secondary. The fictional demo uses the same controls. See
`docs/operations/highlevel-fleet-runbook.md` for address lookup, isolation,
Google-derived point lifetime/map restrictions and release verification.

## CRM Fleet onboarding, recorded routes and guided demo (2026-10-22; release candidate)

Trip review uses matching Bouncie geometry, with sparse samples drawn as dots. The fictional demo bundles real-road driving shapes; it never sends customer coordinates to a public router.

See `docs/operations/highlevel-fleet-runbook.md`. The embedded Fleet surface now
shows a saved-state setup checklist, automatic CRM account sign-in and work
source discovery, Bouncie popup recovery, selected-vehicle recorded trip layers,
and optional USD maintenance estimates/actual costs. The separate fictional demo
adds a seven-step tour, overdue/upcoming/completed maintenance and illustrative
truck budgets. No provider activation, policy approval, billing, permissions or
vehicle limit is changed by this source update. Verify the protected release and
`/ready` before reporting it live.

## Enterprise private generated conversation (source candidate, October 22)

The same Ask pane now optionally connects the reviewed disabled voice generation
adapter: bounded encrypted server history, current source revalidation, pinned
scope cancellation, explicit generated/simulated/record-backed labels and exact
human-recipient message previews without a send executor. The existing usage
ledger identifies Voice answer separately. Actual-shell acceptance fakes only
the provider and speech devices, preserving authentication and reservations.
The controlled shared trial still refuses generation; credentials, hosted
presenter access, shared spend approval and hardware acceptance remain pending.
Read [the concrete approval packet](docs/operations/enterprise-runtime-approval-packet.md).

## Enterprise voice finale and admin usage (source candidate, October 22)

The existing Ask pane now integrates explicit Talk, record-backed current-job
lookup, source/detail navigation and preview-only messages. The final tour scene
opens that pane without starting capture or sending. Private usage aggregates the
existing authorized ledger; public department figures are explicitly fictional.
No live generative AI, messages, hosted client or hardware acceptance is implied.
Read [the boundary and checks](docs/operations/enterprise-voice-finale-and-usage.md).
Department-head/COO launch gates remain a reviewed design proposal in
[the activation plan](docs/architecture/enterprise-department-activation-design.md),
with no live permission or billing changes.
## Enterprise executive and visibility previews (source candidate, October 22)

The same public sample now defaults fresh tabs to a clearly labeled read-only
COO demonstration overview, with configured simulated workspace stages,
record-derived drilldowns and separate uncommitted software rollout figures.
No real account, campus metric or billing is established. The private People
screen has a current-owner/admin read-only existing-member projection, intersecting
both actors' fresh department and native private-record ACLs without impersonation.
Map/search filters now agree and Back/Forward retains scoped navigation/drafts.
Shared contrast and sample-only sourced college colors preserve Everbranch branding.
Read [the preview boundaries](docs/operations/enterprise-executive-and-member-preview.md).
Hosted acceptance, access grants and backup/recovery remain separately gated.

## Enterprise priorities and procedural handoffs (source candidate, October 22)

The existing campus renderer now has a source-backed priorities overview and
guided exploration of actual screens, with persistent compact top controls,
Hide/Show, current-step highlights and an unavailable Open proposal control
while the separate proposal workspace is in planning. Public examples are
explicit browser simulations; private screens recheck current permissions.
Reporting and certificate renewal reuse the existing tested panels. A separate
default-off Finance packet register adds encrypted invoice/fund/source references,
assigned review, explicit handoff, review invalidation and manual external-process
evidence for existing owner/admin roles. It executes no payment and validates no
fund balance, donor policy or institutional approval sequence. Read
[priorities and acceptance](docs/operations/enterprise-priorities-demo.md) and
[Finance packets](docs/operations/enterprise-finance-packets.md). No hosted client,
provider connection, access grant, recovery activation or deployment follows
from this source candidate.

The default-off installable web-app foundation supplies canonical per-mount
manifest/start/scope and existing Everbranch icons, accessible install help and
manual update checks. Active saves/uploads block refresh; an explicit review is
required before reload, retaining existing draft/receipt and unsaved-work guards.
No service worker, offline sync, GPS, push or device installation is included.
Read [the web-app boundary](docs/operations/enterprise-web-app.md).

## Enterprise integrations under a trusted application prefix (source candidate, October 22)

Gmail callbacks and controlled-trial pages/links now derive their origin and
prefix from validated server configuration. OAuth and trial authority include
the mount context; moving a pending operation to another mount fails closed.
The source supports `/enterprise-campus` without enabling any provider or
changing the separate trial-only mount. See
[the mount runbook](docs/operations/enterprise-same-origin-trial-mount.md).
The public tour receives a trial destination only from an explicitly approved,
default-empty same-origin configuration; publishing a link never enables a
provider or resolves operational records during public rendering.
Actual hosting, Google consent, service credentials, recipients and live sends
remain separately gated. Tests use fake providers; no operational connection,
paid call or recovery capability is established by this candidate.

## Reusable Enterprise client setup and procedural records (source candidate, October 22)

The isolated runtime now has candidate trusted per-client runtime roots and
validated, exact-hash plan/apply/status provisioning for tenant structure,
departments, branding, approved location catalogs and inert workflow defaults.
Provisioning creates no identity, membership, entitlement, provider or billing
grant. See [client provisioning](docs/operations/enterprise-client-provisioning.md).
Hosting and initial verified owner access still require the explicit actions in
[the persistent-workspace proposal](docs/operations/enterprise-persistent-workspace-approval.md).
No operational backup or restorability is established; recovery remains plan-first.

Default-off manager features add a restricted contractor certificate metadata
register with reviewed replacements and a derived internal reminder queue, plus
quarter/date-window CSV/JSON exports of authorized current facts and recorded
events. No external alerts, insurance coverage policy, fiscal-quarter template
or automatic report submission is inferred. Read
[certificate procedures](docs/operations/enterprise-contractor-certificates.md) and
[period exports](docs/operations/enterprise-period-reports.md).

## Enterprise campus operations candidate (2026-10-22; draft, disabled)

The separate Enterprise app/database runtime now has candidate canonical task
ownership, interruption/resumption, explicit handoffs, manager-verified checklist
completion, resources/custody/reservation conflicts, requester-only public updates,
permission-filtered search and workspace preferences, Roll Call/meeting decisions
and regenerated one-page PDFs. Shared renderer adapters let an isolated public
sample use the same shell/workflow UI without employee resolution or provider IO.
A six-scene public tour previews email in-app and never sends. A separately
gated, signed-in demonstration tour opens the current authorized server-backed
screens without installing the sample adapter or mutating records. Read the
[requirement traceability](docs/architecture/enterprise-requirement-traceability.md)
for attributed Gemini Quick Notes, owner proposals, procedural recommendations
and remaining quarterly-report, insurance-expiry and Finance/AP gaps.
The controlled server-held
synthetic trial is separate, default-off, with a shared $5 lifetime reservation
ledger, exact confirmations, expiring links and quarantined private uploads.
No provider credentials/grants, real recipients, paid calls or deployment are
established by this source. All new rollout flags default off. Read
[the milestone boundaries](docs/architecture/enterprise-reviewer-milestones.md),
[CI acceptance gates](docs/operations/enterprise-ci.md),
[reviewer presentation](docs/operations/enterprise-reviewer-presentation.md),
[Roll Call](docs/operations/enterprise-roll-call.md) and
[controlled trial](docs/operations/enterprise-reviewer-trial.md) before activation.
The protected dependency stack is PR458 → PR459 → PR461 → this candidate;
PR460 is unrelated Fleet work. Release requires reviewed GitHub gates and Forge.

## Fictional browser POS demonstration (2026-10-21; source candidate)

The separate public `/platform/demos/alpha-printing-pos` source candidate uses
only fixed fictional fixtures and namespaced browser-session storage. No tenant
selection, sign-in bypass, server business-data mutation or provider request is
included. It preserves the real POS production denial and payment gates. See
[the browser demo contract](docs/operations/alpha-printing-browser-demo.md).
Source readiness does not establish deployment or native iPhone payment support.

## Local POS simulation foundation (2026-10-21; source only, disabled)

A separate local/testing-only register rehearses native catalog prices, confirmed
simulation tax, shared inventory holds, immutable payment attempts, independent
simulated-reader evidence, reconciliation, card/cash rehearsal, exact-SKU barcode
entry, explicit native customer/guest choice and practice history, private printable
simulation receipts and manager refunds. No Stripe/Terminal adapter, credentials,
provider call, merchant onboarding, production activation or real payment is included. All rollout gates
default off and production is hard-denied. Read
[the POS simulation runbook](docs/operations/pos-simulation.md) for the ownership
contract, verification and remaining hardware/provider acceptance.

## Fictional campus demonstration — October 21 source candidate

The approved `/platform/demos/lees-mcrae` serves a standalone fictional,
browser-session campus prototype on the canonical app host. It creates no tenant,
session record, production task, provider action or payment. Role policies and
all hosted interactions are explicit browser simulations; college map/PDF context
is public. The production release and exact readiness SHA still determine when
the route is live. See `docs/operations/lees-mcrae-campus-demo.md`.

<!-- SES failure diagnostics: bounded AWS HTTP status/error code persist in the existing hold_reason; sending/retry gates are unchanged. See docs/operations/ses-migration.md. -->
<!-- SES platform simulator audit: retain exact signed notifications encrypted only for the three approved platform simulator logical intents, after authentication and matched delivery handling. See docs/operations/ses-migration.md. -->
<!-- SES actual event binding: native tenant auto-tag is ses:tenant; signed source may include a display name. See the simulator checkpoint in docs/operations/ses-migration.md. -->
<!-- SES customer usage billing policy: see docs/operations/ses-migration.md. Explicit email-only tenant exclusions freeze at reservation; provider cost and units remain metered. -->
<!-- SES platform mail: default-off ses_platform encrypted outbox, dedicated queue and signed events; SendGrid stays default. See docs/operations/ses-migration.md before activation. -->
## Markets & Makers · Maker Plus

Each approved shop can start one 30-day trial at `/maker-plus`. Active access covers the owner’s market planner, application tracker, booth tools and the shop’s Plus badge. Free listings, official application decisions and verified roles remain independent. The [billing runbook](docs/markets-and-makers/maker-plus-billing.md) describes the separate, default-off Stripe subscription and signed invoice checks. A trial never starts a charge.

## Markets & Makers management (source candidate, October 20)

The [management console map](docs/architecture/markets-makers-management-console.md)
documents a scoped Teams-style shell shared by the account-only preview and
authorized operator/maker views. Preview examples are static and linked; no
tenant shell or operational records are read. Directory filters state loaded
bounds; reports retain Eastern periods and test/refund distinctions. Maker
identity requires no staff tenant or subscription. Public shopping, existing
commerce commands and all launch gates remain separate. Live selling is planned.

## Guided onboarding and settings (source candidate, October 20)

See [workspace settings and onboarding](docs/operations/workspace-settings-and-onboarding.md).
The tenant-scoped settings hub links existing authorized forms; a three-step
business profile extends the canonical blueprint without changing grants/terms.
Record-derived setup progress is distinct from per-user reminders. First-login
questionnaire drafts remain account-only until the existing creation transaction.
Minimal confirmed business context refreshes existing authorized help; absent
context preserves AI stamps and the approved voice lane. No new schema, provider
activation or production acceptance is claimed by this source note.

## AI Voice Branch — October 20 owner-approved rollout

See `docs/operations/ai-voice-pricing-and-rollout.md`. This source increment adds
automatic browser voice turns over scoped chat, persistent private memory controls,
fixed existing-tenant included access and future $20/month access. Both ordinary
lanes meter model usage at 2x actual cost from the existing shared service-credit
account. Model/rates and a positive customer cap require approval from an owner
or verified workspace admin with existing billing authority;
ordinary accounts start off/$0. The fictional pilot may separately use an audited
$5 total provider allowance. Legacy paid tiers and the tablet Realtime demo remain
separate. Source/build/fixture results do not establish deployment or activation.
The older included-request/buyer-charge-zero descriptions below apply to the
retained legacy lane, not this new shared-credit offer. No new schema.

## Current product map and verified checkpoint

Read [the current product/setup/release map](docs/operations/everbranch-current-state.md)
first. It separates source capabilities, a dated verified deployment and actual
provider/customer readiness. `/ready`, the protected deployment evidence and the
latest versioned audit determine the current live release; a source checkout or
old release note does not.

- Last independently verified checkpoint: **2026-10-20 08:58 UTC**,
  `00acdc1b05b04e81356c53601f6a6f653dd6f843` (Forge 80669972, protected run 39396530459).
  This is a dated observation, not a promise that production will stay on that SHA.
- New public **Everbranch Simple** offers: **$499 one-time setup + $299/month**.
  Additional text, email, and AI usage fees may apply. Choose included core
  branches; Teams, Trajectory and Markets & Makers are separate premium software.
  Existing accepted agreements/subscriptions, including Launch Partner terms,
  retain their recorded prices and conditions.
- The checkpoint includes the consistent public offer, tabbed plan/branches/add/
  setup screen, supported electrician intake and truthful unknown health state.
  Premium ownership/readiness work added after that checkpoint is source behavior,
  not deployment evidence; verify a later protected release before claiming it live.
- Marketplace code is deployed at the checkpoint, with all eight effective launch/
  collection flags off and host unset. Entitlement, configured workspace, rollout,
  provider readiness and payment confirmation are distinct. Never activate one
  from a marketing selection or infer paid/provider readiness from a grant.
- Original 75.3 and accepted 87.3 audit reports remain immutable. New acceptance
  evidence belongs in a new audit after release, using unchanged rubric v1.

### Superseded October 20 planning notes

Earlier headers described the public offer as an undeployed candidate and settings,
electrician intake and health fixes as pending. Those planning states ended at the
verified checkpoint above. Their dated evidence remains historical; it is not a
current instruction to replay an old source branch or reprice a customer.

## Markets and Makers marketplace (2026-10-20; default off)

- A separate account-assigned `/marketplace/preview` console shows read-only
  example data without selecting a tenant or granting merchant/payment access.
  Its source allowlist is empty; a deployed route alone makes no account eligible.
- A dedicated Everbranch merchant workspace owns the independently verified domain,
  catalog, allocated inventory, checkout snapshots, orders, and supplier statements.
  Public/maker screens follow the Android tablet Showcase appearance. Standalone
  makers need no subscription; native catalog sources require current explicit
  workspace authorization. Staff access requires merchant owner/admin membership.
- Owner operations cover maker profiles, products, sales/customers/discounts,
  markets/shows and approved lineups, pickups, statements, and shared storefront
  links. Shopify/Wix publishing and dropshipping remain phase two.
- Default native Stripe direct checkout and separate merchant-specific Shop Pay
  Wallet integration are independently gated. Signed canonical payments commit
  allocated stock once; original-account refunds and accepted immutable rates
  preserve supplier obligations. Default fee is 15%. V1 records reviewed bank
  payments and never sends supplier funds automatically.
- No real M&M merchant, wallet/device acceptance, DNS or production launch has been
  completed. Checkout stays off until merchant, tax, policies and pilot verification.
  Native PayPal buyer approval/capture/refund is independently gated and mock-tested;
  actual platform/seller approval and payment acceptance remain launch blockers. Existing Website Commerce and Modern Forestry lanes remain separate.
  See `docs/operations/markets-and-makers.md` for launch and recovery details.

## Self-service payment accounts, bank linking and native invoices (2026-10-19)

- New Stripe accounts use full Dashboard access and direct charges; owner-session OAuth can connect an existing Standard account. Frozen request/routing/environment/account context prevents cross-merchant retries. Existing Express reservations and Wren routing stay unchanged. Direct payments require their own connected-event signing secret and live proof gate; new direct attempts use stable platform-account/environment fingerprints across key rotation.
- The shared Accept payments screen separates optional bank feeds from payout setup. Plaid business links request Transactions only; encrypted user/space/browser Link sessions support the original-token OAuth return, safe reconnects and mapped ownership. A registered HTTPS return URL and genuine institution checks gate bank sign-in. No new subscription or accounting writeback.
- Native Website quote/draft/invoice authoring supports immutable issued terms, catalog/custom lines, nonstacking discounts, full payment or deposit+balance, private host-scoped links, one-time stock commitment, receipts and original-account refunds. Customer ACH remains independently default-off and processing until provider confirmation. Never infer paid status from a bank feed or redirect. One additive website_discounts table has durable MySQL recovery and data-free baseline evidence.
- Preserve provider/domain authority and existing entitlement/rollout gates. See `docs/operations/self-service-payments.md`; real merchant onboarding/provider acceptance remain required before customer collection.
- Stripe Dashboard-account OAuth and the shared return URL are active in production. The real account selector and owner/session-bound cancellation return were verified on October 20; the earlier blank provider pane no longer reproduced. Financial Connections payout collection uses minimal permissions and manual fallback. PayPal verification preserves its payment_processing purpose. No merchant account or payout bank was connected by these checks; see the same runbook's provider acceptance evidence and remaining launch gates.
- Plaid's registered callback and matching production client now issue a genuine Transactions-only Link token. Exact PLAID_LINK_SPACE_IDS isolate new sign-ins; only existing Evergrove business space 3 is prepared for pilot activation. Existing sync and original issued returns are preserved. Real bank/mobile, consent, reconnect and mapping checks still gate wider availability; no bank item or customer receipt was created by the provider probes.

## Wren payment choices and offline reconciliation (2026-10-19)

- The family portal offers explicit card and canonical WrenFamilySoccer Venmo choices. Link clicks are audit events only. Organizer-confirmed receipts and reasoned fee waivers serialize with checkout, retire/reconcile open Stripe sessions, preserve actual receipts for review and never fabricate revenue. Preview-first `soccer:reconcile-offline` applies a reviewed invoice/family/amount with an active verified organizer.
- Verified PayPal/Venmo create, capture, status, webhook and original-account refunds are implemented behind independent provider/merchant/collection/webhook gates. Order intent is durable and encrypted before HTTP; uncertainty cannot create a replacement order. Current provider status is checked before money movement. Existing Wren Express/destination routing remains unchanged. Real sandbox/live approval and acceptance still gate launch. See `docs/operations/wren-verified-venmo.md` and `docs/operations/wren-soccer.md`.

# Wren organizer registration summaries (2026-10-19)

- Owner-approved `WREN_SOCCER_ADMIN_NOTIFICATION_EMAILS` receive private formatted
  signup and confirmed-payment summaries with current season/team rosters, family
  and child counts, paid/unpaid/waived/waitlisted totals, receipts, refunds and net.
  Delivery rechecks the allowlist and excludes medical/emergency details. Replay
  does not resend. GroupMe automated notifications default off; parent email stays.
  No schema change. See `docs/operations/wren-soccer.md`.

# Wren email registration launch (2026-10-19)

- Soccer can explicitly use `WREN_SOCCER_NOTIFICATION_MODE=email` while its
  Twilio sender is awaiting approval. Verified parent emails carry offers,
  reminders, waived-place notices, waitlist updates and payment confirmations.
  Automatic GroupMe notifications are disabled by default through
  `WREN_SOCCER_GROUPME_NOTIFICATIONS_ENABLED=false`. Existing queued alerts are
  suppressed before delivery; parent emails and manual GroupMe remain available.
- SMS remains the default. Email mode requires its own launch smoke verification;
  payment, bridge, email and GroupMe gates remain enforced. Durable deliveries
  track provider acceptance, suppression and ambiguous outcomes inside Messages.
  There is no automatic switch to SMS or change to legacy provider credentials.
  No migration is required. See `docs/operations/wren-soccer.md`.

# Tenant SMS account isolation (2026-10-19)

- Tenant SMS creation posts to Twilio's account collection, validates a distinct
  child owned by the configured platform, and rejects parent/shared bindings in
  provisioning, delivery, callbacks and registration completion. Creation intent
  is durable before HTTP; an unknown result requires operator reconciliation.
- Wren's older prepared row was found linked to the platform SID while its sender
  stayed unready. Repair must preserve encrypted evidence, scan child accounts,
  and bind a dedicated child without moving platform numbers or registrations.
  Saved legal details and messaging credit remain intact. See the soccer runbook.

# Wren family help (2026-10-19)

- Common parent questions use deterministic answers for minimum age, immediate
  Sarah contact, moving up after the first practice, full location and schedule.
  Registration answers use current saved status and a separately saved future
  opening; season start is never an invented opening date. AI receives the same
  confirmed public facts, without family profile or medical data.
- Profile saving below age 3 and alumni enrollment through 12 are unchanged.
  Unknown answers retain encrypted admin review but make no unsupported save claim.
  No migration, provider send or registration opening is introduced.

# Wren player age eligibility (2026-10-19)

- New players register at ages 3–10; returning players through age 12, measured
  on the season age cutoff. Quote and registration enforce the same tenant- and
  family-scoped evidence. Earlier registered/historical participation or retained
  signed D1 release evidence qualifies; a new portal signature cannot invent history.
- Younger/older children may remain saved family profiles without enrollment or
  charges. The website estimates future seasons separately; no practice date is
  invented in Laravel. Uncertain help answers refer parents to Sarah without promises.
- No migration, enrollment, refund, charge, or provider activation occurs.

# SYSTEM SNAPSHOT

## Premium Teams workspace and per-user Asana (local, 2026-10-19)

Read docs/architecture/everbranch-team-premium-workspace.md and
docs/operations/everbranch-team-premium-verification.md. Independent default-off
premium/Asana flags retain the shared graph and legacy fallback. Vite modules add
Forestry navigation, dense sectioned work, inline canonical edits, task selection,
boards, month calendars and responsive detail tabs; favorites/saved native views
and initial loaded-page timeline/workload/dashboard projections are personal.
Per-user/per-tenant encrypted OAuth connections project selected Asana work read
only, with current source access, identity/cursor fences, background clearing and
rate-limit/reconnect states. Existing automation credentials remain separate.
162 Laravel tests/1779 assertions, 60 Node/47 graph, build and migration lint pass.
Browser evidence uses fictional records/provider fixtures, not live OAuth acceptance.
Dedicated OAuth setup, real-user connection and MySQL/Linux/release gates remain.
Later milestone/portfolio/collaboration/forms/automation/time-tracking work remains;
all 643 clauses are preserved without a native/product completion claim.
No production deployment, real import, source write or billing change occurred.


## Company Teams standalone web application (local, 2026-10-19)

Read `docs/architecture/everbranch-team-application-packaging.md` and
`docs/operations/everbranch-team-standalone-application-verification.md`.
Everbranch links eligible viewers to company-branded `/teams`, an independent
authenticated shell following Trajectory's own-sidebar pattern. `/team` stays
embedded. Both include one shared workspace/script and use the same controller,
APIs, records, current permissions and Fortify login. Task/project/comment and
workspace links retain the selected surface; draft guards remain in force.
No new domain/service/PWA/native binary, duplicate store or schema is added.
240 affected Laravel tests/2871 assertions and 16 new plus94 affected browser
scenarios pass; native/device/offline durability and real import/release gates
remain unaccepted. All643 clauses stay:17 server invariants,185 partial,12
blocked,429 not started; counts never mean product/native completion.
No real data/credential/billing/grant/deployment or user-file deletion occurs.


## Team task/comment navigation safety (local, 2026-10-19; disabled)

Read `docs/operations/everbranch-team-draft-navigation-verification.md`.
Shared web navigation now guards pending task/comment/create/field/recurrence
input; keep-and-close/resume and exact frozen save retries use page memory.
A stale viewer/workspace header refuses before reads/writes. Auth/access loss
seals drafts until original-account and current edit-access verification; no
browser storage, cross-user persistence, automatic replay or purge is added.
Conflict review and confirmed-save/refresh-failure handling retain other input.
Reload/accepted Leave/logout/restart/native/offline durability remains unaccepted.
All requirements and migration/infrastructure/release gates stay in the matrix.
No real imports, user-file/cache deletion, credentials, payments or release action.
Final local evidence: 186 affected Laravel tests /2568 assertions, 60 Node,
47 graph checks, 27 draft plus 67 affected browser scenarios. All 643 clauses
remain: 17 verified server invariants,179 partial,12 blocked,435 not started.
These are evidence/inventory counts, not mobile or product completion scores.


## Team minimum replacement workflow assessment (local, 2026-10-19)

Read `docs/operations/everbranch-team-minimum-replacement-verification.md`.
Authorized project name/description search now opens the existing shared project
and task workflow. Local evidence separately verifies the daily assignment/date,
subtask/comment, My Tasks, search and complete/reopen path. Other entity search,
large-tenant indexing, native renderer/offline and durable input recovery remain
partial. Safe real import is blocked by reviewed export/identity/privacy/file
inputs, durable application import and infrastructure/release gates. Keep all
643 clauses and original notes/history; no native/product completion percentage.
No real source access/import, deletion, credential, payment or release action.
Current matrix: 17 verified server invariants, 173 partial, 12 blocked, 441 not
started. Actual checks: 182 affected Laravel tests /2534 assertions, 60 Node,
47 graph checks and 40 browser scenarios (14 new plus 26 affected regressions).
These are local evidence counts, not product/native completion percentages.


## Team project overview and status (local, 2026-10-19; default disabled)

Read `docs/operations/everbranch-team-project-status-verification.md`.
The existing G: candidate now supports authorized project links, visible-task
progress, current-owner status posting, reviewed task references and paginated
immutable status history through the shared graph and native revisions/events.
No schema, task duplication, source-note rewrite or member notification is added.
Recovery text requires original-account verification; durable/native recovery
remains unaccepted and its corrected gates remain off. 176 affected Laravel tests
/2440 assertions, 60 Node, 47 graph and 53 frozen-source browser scenarios pass.
All 643 clauses remain: 17 verified server invariants, 168 partial, 12 blocked,
446 without clause-specific completion evidence. Native/OS, project resources,
milestones, roster/roles, notifications and remaining A-E scope are unfinished.
The five inherited Windows failures are unchanged and were not rerun this slice.
No original files/caches removed, dependency install, import, push, merge, deploy,
credential change or paid service occurred. This section records the prior project-status checkpoint.

## Team core task links and follow-ups (local, 2026-10-19; default disabled)

Read `docs/operations/everbranch-team-core-workflows-verification.md` and the
remaining-work backlog. Continue in the existing G: candidate. Task/comment web
links reauthorize the exact workspace before HTML; reviewed follow-ups create new
canonical tasks without copying or rewriting original notes/history. Stable retry
identities, source-version review and sealed copyable new draft text are tested.
159 affected Laravel tests/2256 assertions, 59 Node, 47 graph and 39 browser
scenarios pass. Clipboard success is stubbed; native/device acceptance stays open.
All 643 clauses remain: 17 verified server invariants, 152 partial, 12 blocked,
462 without clause-specific completion evidence. This is not product completion.
The history gap was omitted original shallow metadata, now copied exactly on G:;
163 commits traverse. Original partial-clone promises explain absent old blobs;
promise-aware connectivity passes without fetch/rewrite. Full history remains
unavailable locally. Five unchanged Windows assertions reproduce separately;
no security check or production expectation was weakened. Corrected native
offline preservation gates remain off. No import/push/merge/deploy/deletion.

## Team multiple-workspace increment (local, 2026-10-19; default disabled)

Continue from `G:\Everbranch\asana-replacement-20261019-01\backend-integration`.
Read `docs/operations/everbranch-team-workspace-verification.md`. The prior
staged checkpoint and 3,685 source-file hashes were verified before copying;
the C: original is preserved. Current eligible Team workspaces have a paginated,
searchable directory and guarded web navigation through existing tenant access.
Unsaved task/planning text, comments, selected files and pending saves block
switching. Native bearer payloads identify their workspace; no new native UI or
offline recovery is enabled. All 643 clauses remain: 17 verified server invariants,
142 partial, 12 blocked, 472 without clause-specific completion evidence.
The inherited Git object store has a missing historical parent; current commit,
index, source and available objects are preserved, not a complete-history claim.
No real source import, cache deletion, dependency install, push or deployment.

## Team milestone C (local, 2026-10-17; default disabled)

See `docs/operations/everbranch-team-milestone-c-verification.md` and the generated
`everbranch-team-parity-status-summary.json`. Reviewed task/project snapshots,
completion-driven recurrence and cycle-safe dependencies share the existing graph
/repository. No live scheduler or external notifications are registered or run.
The existing wall-time resolver is reused unchanged; no new schema or native app.
All 643 clauses remain: 17 verified server invariants, 140 partial, 12 blocked,
474 without clause-specific completion evidence. This is not a completion percentage
or native/production acceptance. Prior full-suite baseline failures remain visible.
The withdrawn mobile purge candidate remains excluded; offline recovery/write
gates stay off. No push/deploy/install, real data action or cache deletion.

## Team backend reconciliation (local, 2026-10-17; default disabled)

Read `docs/operations/everbranch-team-reconciled-verification.md` and the 643-clause
`docs/architecture/everbranch-team-mobile-parity.json` / remaining-work backlog.
The Team graph, ACLs, native transport, Field references, private files and Home/My
Tasks candidate are reconciled on backend `79d430c`. Preserve all newer voice,
payments, soccer, provider and migration-safety contracts below. No real tenant
activation, source import, provider action or release follows from this checkpoint.

The earlier mobile automatic-purge patch is WITHDRAWN and excluded from release
handoff. Only the separate corrected preservation patch against `d9b0b31` is the
native candidate; offline writes/encrypted recovery remain default off pending
device proof. Current source is local/staged, not installed or production.

Team uses the shared transactional graph/repository, current verified tenant and
object ACLs, canonical entitlement and exact rollout allowlist. It never grants
private task access through Field jobs, copies legacy checklists, dispatches
external notifications, or rewrites source history. Uploads remain quarantined
without an approved scanner. Native Team renderer/MySQL/device gates remain open.

Historical Team source-preservation utilities/docs removed from this newer base
are restored from the preserved Team checkpoint for synthetic local review only.
No real Asana access, credentials, invitations, billing, install or cleanup.

## Fictional voice pilot (2026-10-16; provisioning increment)

- A privileged, audited seven-day grant can prepare `everbranch-voice-pilot` for
  one existing verified owner. It uses a deterministic scripted provider with
  zero tokens/cost and no subscription records or external dispatch. Real tenant
  paid gates stay unchanged; revoked/expired pilots cannot fall through to them.
- Request-local configuration restores after responses/errors. Existing reviewed
  note/task/report services operate only on the synthetic tenant. See
  `docs/operations/everbranch-fictional-voice-pilot.md` for setup and revocation.

## Ask Everbranch assistant (2026-10-16; local fictional acceptance)

- A default-off, tenant-allowlisted web panel/native sheet reuses AI Branch chat,
  private memory, context, actions and usage. Reading the panel does not dispatch
  a provider request. Owner/admin authorization remains unchanged.
- Additional independent flags expose saved QuickBooks report totals and private
  weekly snapshots of registered task events, current notes and customer activity.
  Reports disclose incomplete sources and recheck scope before JSON/print export.
- Internal note previews require exact approval. Unchanged AI notes support one
  audited compensating archive; intervening edits invalidate undo permanently.
- No new schema or activation. See the voice runbook and acceptance matrix for
  evidence and open customer, triage, mail, phone, receptionist and device work.
- A separate default-off shared attention rail now coordinates Customer Loop
  follow-ups with leases, exact versions, assignment/snooze/resolution and
  encrypted UUID receipts. It does not dispatch drafts or replace legacy screens.
- Phone foundations now include provider-neutral call events, a strict Twilio
  signed-form normalizer, pure duplicate-safe call reduction, timezone/holiday
  routing and a local/testing-only fictional practice view. No live phone ingress,
  dispatch, number purchase or billing is implemented. See the phone rails doc.
- Reviewed commitment tasks can use exact team-visible job-note quotes, an explicit
  assignee and a workspace-zone due time. Separate immutable approval creates one
  sourced internal task. DST gaps/repeats and changed sources/assignments fail
  closed; no accounting write, notification or automatic reminder is introduced.

## Ask Everbranch voice navigation (2026-10-16; local implementation)

- Verified Mac restoration now has navigation-only action filtering, exact
  matching, canonical nested destinations and a versioned mobile voice inventory.
  Choices refresh access; stale/cancelled requests and unsaved forms retain
  truthful state. No migration or production activation.
- See `docs/operations/everbranch-voice-runbook.md` for contracts, verification
  and remaining device/coverage gaps. The combined AI/phone release is incomplete.

## Stripe and PayPal connection setup (2026-10-16; deployed, Wren setup pilot)

- A shared default-off, exact-tenant-allowlisted Payments page supports Stripe
  embedded onboarding/hosted fallback and PayPal Partner Referrals account setup.
  Active verified owners/admins with an eligible canonical Branch can manage it.
  PayPal status comes from server-owned tracking and partner grants, not callbacks.
- Wren delegates Stripe setup to the shared immutable-request retry service;
  changing an email cannot invalidate the idempotency payload. Platform Connect
  activation errors are distinguished from email problems. No migration.
- PayPal checkout, webhooks, refunds and subscription billing are still later
  phases. Only Wren payment setup is enabled; collection, PayPal and other
  tenants stay gated.
  See `docs/architecture/stripe-paypal-payments-plan.md` and
  `docs/operations/tenant-payment-setup.md` before continuing.

- PR #410 deployed at `cb133ecf` through protected run `38904619886`. On
  October 19 the owner completed live identity and Connect agreement setup.
  A verified cached HTTP 400 plus a complete zero-account scan allowed an audited
  separate recovery reservation; the original encrypted request is preserved.
  Wren now has a live connected account in onboarding. Business/bank verification,
  callbacks and payment/refund proof still gate collection. See the payment setup
  runbook for evidence. Shop Pay diagnostics remain in
  `docs/operations/shop-pay-wallet-readiness.md`.

- Soccer Stripe Checkout explicitly names the connected soccer business as
  `on_behalf_of` as well as the transfer destination, matching native storefront
  settlement. No prices, platform fees or collection gates change.

## 2026-10-16 — Marketing Desk photos, Instagram history and planning AI

- The desk uses the full workspace canvas, explains the daily workflow and shows
  real draft/imported photos. Existing Instagram posts can be explicitly refreshed
  (latest 50); photo cards compare lifetime metrics with missing values and
  separate post-sync/insights freshness. No scheduled scrape or publication occurs.
- Read-only social access has its own default-off gate. Account ownership and
  credentials are rechecked after provider reads; repeated imports are serialized
  and reuse existing publications. Reach/saves need separate insights permission.
- Marketing Bud has independent provider activation and per-role model rates.
  Owners can plan without approving draft brand claims; customer replies still
  require approved knowledge/policies. The existing shared $50 cap and usage
  reservations remain enforced. Legacy Bud/voice and AI Branch billing stay separate.
- PNG/WebP uploads normalize to workspace-owned JPEGs. No schema changes.
- Composer creates the public storage link in each candidate release so uploaded
  marketing photos keep working after atomic deployment. See the Forge runbook.
  See `docs/operations/marketing-desk.md` for setup and verification.

## Recharge customer/settings rollout preparation (2026-10-16; disabled)

- The owner confirmed Recharge handles Modern Forestry's active subscriptions and
  requested customer/settings parity preparation without activation. A separate
  tenant-scoped, query-only source lane retains encrypted immutable credentials,
  complete accepted captures and proposed local drafts. It creates no operational
  customers, provider changes, card charges, notifications or cutover.
- `/subscriptions/recharge` provides secure private source setup, explicit bounded
  capture, customer/address/subscription review and exact field comparisons. Page
  rendering is offline. Read flags default false/empty independently of all live
  operations. Source credentials and expected Recharge store identity are required;
  no configured production credential or actual source reconciliation was found.
- Versioned manual settings observations and exact isolated drafts retain source
  provenance, missing fields and nulls; tenant managers can compare them privately.
  Recharge reports an incomplete Shopify Checkout conversion with legacy
  Braintree/PayPal subscribers. No source setting was changed.
- Full settings/history/vault parity remains unverified. API store facts do not
  prove notification, dunning, portal, shipping/tax or workflow equivalence; absent
  resource families remain coverage gaps. See
  `docs/operations/everbranch-recharge-rollout-preparation.md`.

## 2026-10-16 — Marketing Desk and Automation Studio (implemented, disabled)

- Shared `/marketing/desk` adds Today, Bud, a social calendar, measured best posts,
  a four-channel inbox, recipes, versioned approved knowledge and owner settings.
- Marketing reuses canonical profiles, campaign delivery/consent, the tenant AI
  ledger and Workflow Studio v2. New execution requires explicit tenant allowlists,
  independent delivery/AI/Meta flags and recorded approvals. No production
  activation, provider send, published post or billing change was performed.
- Studio gains a wider directory, connection summaries, Overview/Build/Activity/
  Settings, an outline, fit to view and clearer draft/live/test states. Existing
  workflow versions and operational Asana/Calendar behavior remain compatible.
- Eleven additive tables retain approvals, enrollment, cost-only usage references,
  social attempts and exclusive account binding. Unknown external outcomes never
  automatically resend. Profile merges cannot transfer marketing permission.
- Read `docs/operations/marketing-desk.md` for setup, exact boundaries, verification
  and rollback. Real Meta review/provider tests and merchant acceptance gate launch.

## Modern Forestry AI purchase preparation (2026-10-16; staged)

- The user approved an AI-only Growth purchase at $99/month and a separate
  fictional provider request capped at $0.10. Its genuine provider request
  succeeded with 39 input / 18 output tokens and a conservative $0.000024
  cost ceiling. Final provider billing remains unreconciled. A dedicated OpenAI
  project/service key is installed securely and expires November 14, 2026.
- A private preview-first operator command prepares one tenant-allowlisted,
  idempotent subscription Checkout. Its rollout is independently off by default;
  public purchasing stays closed. Setup and Launch Partner base charges are
  excluded from this checkout. A new verified paid webhook is still required.
- Add-on fulfillment preserves workspace profile metadata and the base plan.
  Paid Checkout/invoice statuses normalize to active subscription evidence;
  late events preserve known periods and single-item provider periods work.
  See the Modern Forestry rollout and AI operations runbooks before activation.

## Modern Forestry Launch Partner AI selection (2026-10-16; billing/AI pending)

- Modern Forestry tenant 1 is now registered as a Launch Partner client (directory record 314, audit 620), at the current $89/month for six cycles then $149/month, plus $99/month AI Branch Growth. Monthly totals are $188 then $248 before tax. This records commercial intent, not an active paid subscription. Setup applicability and provider spending cap still require review/approval.
- Production checks found no recorded paid agreement/subscription or deployed AI tables/provider configuration. The stored Stripe customer reference is unverified under the current live account. Existing alpha access remains unchanged.
- The alpha bootstrap now excludes the separate paid `ai_branch` grant; legacy Shopify `ai` and rewards stay protected. Follow `docs/operations/modern-forestry-launch-partner-ai-rollout.md`; review multi-item phase billing before checkout, and retain all normal release/acceptance gates.

## Workspace-aware AI attention briefings (2026-10-16; disabled)

- Version-2 context now projects permitted operational evidence from the selected workspace, with server-authorized page identity, explicit coverage and bounded samples. On-demand attention briefings share chat reservations and UTC billing limits. Workspace timezone uses existing profile metadata; no tables are added.
- Context has an independent default-off flag and tenant allowlist. Active owner/admin, canonical access, current paid AI billing and owner cap remain mandatory. History and in-flight answers recheck permissions and record access; incompatible chats retain private deletion and a restart explanation.
- Read `docs/architecture/everbranch-ai-workspace-context.md` and the updated AI runbook. Fictional acceptance uses a guarded local fake-provider harness. No production tenant is enrolled; remote staging, real provider quality/billing and a named approved production tenant remain release gates.

## Optional Everbranch AI Branch development 2026-10-15

- A hidden default-off `ai_branch` add-on now provides owner/admin chat with sampled tenant job evidence, encrypted private conversations, explicit personal memory, durable usage reservations, and exact-preview approvals for internal owner-visible job notes. Bud Core and the Shopify AI Assistant retain their existing behavior.
- Canonical Starter/Growth/Pro add-ons preserve $49/$99/$199 monthly pricing; response/provider caps are proposed pilot defaults. New purchases remain blocked by `purchase_enabled=false`. Runtime requires global and tenant rollout flags, canonical access, exactly one confirmed tier and active billing ledger, and owner opt-in. No automatic overage, live Stripe setup, voice or phone transport is activated.
- Read `docs/architecture/everbranch-ai-implementation.md` and `docs/operations/everbranch-ai-runbook.md` before continuing. Additive schema, daily retention, an audited usage reconciliation command and AI-specific tests are included. Provider and commercial activation still require a named approved pilot.


## Subscriptions Phase 2 provider evidence (2026-10-15; deployed, reads disabled)

- A separate query-only Shopify adapter verifies tenant-owned Shop/App/installation
  identity and immutable encrypted credential revisions. Explicit manager-triggered
  reads require both the global gate and tenant allowlist; no global Shopify token
  fallback, provider mutation, automatic refresh, billing, mail or scheduled read
  is introduced.
- Five additive evidence tables retain operations, signed webhook deliveries and
  owned provider resources. Sync resumes bounded slices, then verifies the complete
  index before publishing totals. Failed/partial reads preserve accepted history;
  unknown totals remain distinct from verified zero. Original observation times
  and exact unsigned revisions survive retries and promotion.
- `/subscriptions` shows scoped saved history, search/status filters, prerequisites
  and freshness without provider calls. A dedicated installation-bound raw-HMAC
  endpoint retains encrypted/quarantined evidence only; signing material and actual
  webhook registration remain separate setup requirements.
- Real MySQL partial-DDL/concurrency recovery, fake-provider race/ownership tests,
  and synthetic desktop/mobile browser checks passed. The disposable baseline,
  protected CI and deployment gate still govern release. See
  `docs/operations/everbranch-subscriptions-provider-reads.md` for operational limits.
- PR #402 deployed at `f62584af` through protected run `38821001498` / Forge
  `80347709`. CI passed 3,248 tests and 41 MySQL recovery tests. Exact-release
  readiness and the reviewed 409-table schema passed; 18 historical subscription
  tables and the native catalog/site/inventory/audits retained matching digests.

## Subscriptions Phase 1 foundation (2026-10-15; deployed disabled)

- Canonical subscription entitlements cover admin, customer/mobile, public polls,
  webhook evidence and CLI apply paths. Active tenant managers require a separate
  Everbranch sign-in; Shopify launch/session context alone is insufficient.
- Store/app identity is locally frozen; new request evidence is encrypted and
  truthful. Requests, cutover review and received webhooks never execute Shopify
  changes, queue payment emails or charge cards. The isolated adapter contract is
  pinned to 2026-10; provider execution and scheduling remain hard disabled.
- App Review subscription demos no longer seed operational contracts/polls or
  live votes/reviews. Existing demo evidence is retained and excluded from metrics.
- Subscriptions has local USD 99/month separate add-on metadata; Modern Forestry
  retains its explicit comped grant. Canonical new purchases stay disabled in
  catalogs, direct/plan checkout and mobile handoff. No external billing setup
  occurs. Gift Cards is a later separate add-on with pricing pending approval.
- Read-only merchant checks found zero contracts owned by Backstage; other-app
  subscriptions require reviewed ownership/vault migration. Six existing selling
  plan groups belong to the separately verified Recharge Subscriptions app; its
  nullable installation lookup does not establish billing or migration state. See
  `docs/operations/everbranch-subscriptions-and-gift-cards.md` for the five
  subscription phases, gift-card phases, limitations and acceptance gates.
- PR #401 deployed at `f8bf74f3` through protected run `38818732814` / Forge
  `80346741`. Exact-release readiness and the approved 404-table schema passed;
  subscription purchasing, execution, scheduling and native commerce remain off.

## Reviewed schema reconciliation (2026-10-15; deployed)

- A separate forward-only repair addresses historical production drift before
  shipping Phase 4. It restores constraints/indexes, preserves historical tables
  and wide text, leaves unresolved development ownership nullable, and changes
  only the future subscription default. Broken delivery-profile links retain
  their original IDs internally before the intended SET NULL behavior.
- Fingerprints permit only definition-checked historical name aliases and
  column-order equivalence on four declared tables; they now verify FK actions.
  Missing, changed and duplicate constraints still fail the release gate.
- PR #400 deployed through protected run `38815157152` / Forge `80345469` at
  `228c84d5`. Exact-release readiness, migrations and the approved `cb51b941`
  fingerprint passed. All four retained delivery references and every other
  field matched the before-release aggregate digests. Checkout/shipping remain
  disabled with zero native payments, active holds or shipments. Modern Forestry
  is the native pilot; its Shopify store and checkout stay independent.
- See `docs/operations/schema-drift-reconciliation-2026-10-15.md`.

## Native Shopify catalog snapshot adapter (2026-10-15; deployed, activation disabled)

- An explicit local-file CLI adapter prepares native drafts from the approved
  read-only Shopify catalog export. Tenant/site/shop/GID mappings retain encrypted
  source provenance and compare imported targets before any overwrite. The adapter
  does not invoke provider APIs, publish, activate, or import customers/orders.
- Missing weights remain NULL. Invalid tracked stock projects to zero/unavailable;
  original values stay encrypted. Galleries display up to twelve safe images while
  retaining the complete source gallery. Stock allocation, dimensions/packing,
  source tax policy and unsupported commerce features require launch review.
- After disposable SQLite/MySQL recovery rehearsals, the approved production pilot
  import prepared 397 draft products, 1,681 variants and 24 draft collections,
  covering 101 of 109 source ACTIVE products (92.7%). Identical apply replay changed
  no catalog, mapping, inventory or audit rows. The two missing weights and every
  missing dimension remain NULL; 369 invalid-stock variants remain unavailable.
- The pilot published no catalog or site changes. Checkout, shipping and sender
  gates stayed closed; no pilot order, payment or shipment was created. Inventory
  is a snapshot and requires merchant allocation. See
  `docs/operations/native-shopify-catalog-snapshot.md`.

## Native retail shipping Phase 4 (2026-10-15; deployed, activation disabled)

- Durable original-account postage attempts distinguish resumable preflight from
  ambiguous submitted buys; recovery never blindly buys another label. Packing,
  printing, handoff, canonical carrier acceptance, refunds, and replacement cost
  approval have separate states. Signed queued events and bounded GET polling
  retain precise tracking order and exception episodes.
- Protected original PNG plus lossless 4x6/Letter/A4 PDFs, Mac/Windows workstation
  profiles, calibration pages, and explicit print-result history use ordinary
  OS drivers. No physical printer has been verified.
- The encrypted `website_order_notifications` outbox uses an explicit approved
  transactional sender, unique transitions, after-commit jobs and a bounded
  scanner. Ambiguous sends require operator evidence; disabled history does not
  automatically send after activation. Guest tracking is host/site/token scoped.
- PR #399 deployed at `34a04d4b` through protected run `38816970879` / Forge
  `80346236`. The disposable 404-table schema `a4555a6b` and mandatory MySQL
  migration gate passed, including interrupted FK/index recovery.
  Checkout, shipping and notifications remain disabled until the controlled
  Phase 5 merchant/hardware/provider launch. No real postage or mail was sent.
- See `docs/operations/retail-shipping-launch-plan.md`, shipping operations,
  and `website-label-printing.md` for scope and physical verification limits.

## Native retail shipping Phase 3 (2026-10-15; released disabled)

- `WebsiteCheckoutService` saves durable attempts/holds before provider calls;
  frozen requests and hosted URLs stay in encrypted order data. Both retail
  carts expose scoped resume/cancel controls and freeze open checkout contents.
- `WebsitePaymentService` verifies canonical Stripe Session/Intent/account/tax
  and financial state before once-only inventory commitment. Uncertain payments
  and stock conflicts block fulfillment; confirmed provider expiry releases
  holds. Refund requests reserve balance, reverse destination transfers and
  application fees, and reconcile final provider status without restocking.
- `WebsiteStripeService` pins the native contract to `2025-06-30.basil`. The
  native webhook secret is required for checkout; v1 signature rotation works.
  `website:reconcile-payments` runs every five minutes with bounded native-only
  recovery, including after new commerce is paused. No provider Session is
  created by the reconciliation command.
- Pre-deploy review fixes expose pickup origin setup independently of carrier
  activation and durable pending-refund controls during paused checkout.
- Phases 1–3 deployed together through PR #397 / Forge `80340808` at
  `88bda81a`, with checkout/shipping disabled and no native payments, active
  holds, or shipments. No migration was needed. Phase 5 still proves real
  merchant tax, settlement, carrier delivery, and hardware printing.
  Phase 4 also includes printer-independent thermal/Letter/A4 documents and
  a verified printer matrix; USB DYMO LabelWriter 4XL is the first named device.
  See `docs/operations/retail-shipping-launch-plan.md` and the rollback runbook.

## Native retail shipping Phase 2 (2026-10-15; released disabled)

- Phase 1 is draft PR #394. Phase 2 adds reviewed package capacity, explicit USPS
  services/mode, box/packing tare, correct EasyPost shipment requests, current
  quote context checks, and an immutable order-owned shipping plan.
- `WebsiteShippingSetupService` stores tenant/site-scoped policy and package
  rules in existing site JSON. `WebsiteShippingPlanService` handles conservative
  packing, account/address/cart fingerprints, and order evidence. Missing item
  dimensions require a merchant-tested capacity; weights are never guessed.
- Both retail themes share rate selection and the published free-shipping
  threshold. Cart edits expire quote eligibility without erasing order evidence.
- No migration, production deployment, or activation is included. Payment and
  inventory reliability, provider lifecycle/recovery, and a real shipping pilot
  remain Phases 3–5. See `docs/operations/retail-shipping-launch-plan.md`.

## 2026-10-15 - Retail shipping weight readiness

- Native Website Products identifies available physical variants missing weights
  with a product count, filter, row warnings, and a paginated bulk weight editor.
  Merchants can enter ounces, pounds, or grams; existing whole-ounce storage
  rounds converted measurements upward.
- Ordinary product edits and older CSV files preserve omitted measurements.
  Catalog CSV export includes every variant and its stable ID, name, weight, and
  dimensions. Import validates ownership and preserves blank measurement cells.
- Missing weights block carrier quoting and shipping checkout, while browsing
  and pickup remain available. No account, entitlement, rollout, payment,
  provider activation, or schema change is included.
- Follow docs/operations/retail-shipping-launch-plan.md for the five phases
  and docs/operations/website-commerce-shipping-operations.md for operation.

## 2026-10-15 — Selected-van map and trip history

The standalone Field Service locator keeps all configured company vans visible,
with user/workspace-scoped display selections, independently ranked latest
positions, and Bouncie trip history. Provider GPS paths are simplified within
12 meters, with trips and large sample gaps kept separate. History reads retain
policy, entitlement, account and retention gates. Credentials stay server-side.
No migrations or fleet setup changes are required. Release through the normal
protected GitHub/Forge pipeline. See
`docs/operations/collins-fleet-selected-routes.md` for validation and limits.

## 2026-10-15 — Everbranch Showcase workspace and landlord presentation

- Shared Everbranch web workspaces adopt the approved Showcase palette, readable
  typography, full-width canvas beside the existing sidebar, modern native fields,
  and contextual phone/tablet headers. Mobile Jobs/Customers use real paginated
  records and full-screen destinations; desktop grid editing remains available.
- The configured flagship console and separate Shopify, checkout/payment, and
  tenant-site surfaces retain their contracts. Public auth copy stays Everbranch
  branded while preserving authentication intent and permissions.
- The landlord console uses five primary groups. Owner-only client presentation
  presets save audited metadata without changing access or billing. Blank owner
  email configuration disables template editing.
- Administrative workspace status defaults to Active when unset and remains
  independent of setup/integration Health warnings in the directory and settings.
- No provider, billing, entitlement, schema, or production activation is included.
  See `docs/ui/everbranch-showcase-polish.md` for scope and verification boundaries.

## 2026-10-13 - Wren family soccer workspace

Wren has an isolated, default-disabled soccer lane and an authenticated bridge
to easleyfamilysoccer.com. Parents use public verified-email family sessions;
coaches receive assigned-team backend access. Historical evidence is immutable,
imports are replayable, and Spring 2027 stays closed behind season/provider
readiness. Wren-only SMS provisioning uses an explicit tenant-ID allowlist;
Settings collects encrypted operator details without activating an unapproved sender.
The family portal checks Alumni emails before sending codes and can show age-based
team guidance. Signed-in help keeps encrypted conversations and routes unknown
questions to admin Messages. Parent-confirmed birthday corrections are audited;
signed releases remain unchanged. Broader AI replies need a server-side key,
which Wren admins may save encrypted in Settings.
Follow `docs/operations/wren-soccer.md` for release, setup, and rollback.

## 2026-10-13 - Evergrove consultation intake

`/book` adds a mobile business brief, a short business-hurdle contact form,
and an embedded live Google appointment schedule with available dates/times.
Both forms use existing Landlord Messages inquiry records. The owner's supplied
schedule was verified as 60-minute appointments with Google Meet. Missing/unsafe
configuration clearly presents a consultation request.
See `docs/operations/evergrove-consultation-booking.md` for validation and rollout.

## 2026-10-12 - Jarvis public branding pages

- `/jarvis`, `/jarvis/privacy`, and `/jarvis/terms` describe the separate local
  Jarvis assistant on configured Evergrove public hosts only. Existing site
  policies, tenant surfaces, and Google integration behavior remain unchanged.
- Existing installed Jarvis J favicon is reused. Disclosure evidence, owner
  review gaps, and the gated release path are in
  `docs/operations/jarvis-oauth-branding.md`. Owner-reviewed PR383 was published
  through the GitHub/Forge gate; the owner also supplied the public support phone.

## 2026-10-12 — Field mobile customer contact restriction (staged)

- Job detail APIs redact homeowner phone and email for ordinary team members.
  `can_view_customer_contact` and the viewer capability describe the same
  server-side manager and Collins identity rule used by customer editing.
- Field workspace customer pages, messages, module screens and search use the
  same restriction; non-Field workspaces retain existing customer behavior.
- This protects both native platforms, including older installed builds. Job
  names, work-site addresses and project-manager contact remain operational data.
- See `docs/operations/field-mobile-team-contact.md` for checks and rollout.

## 2026-10-12 — Automatic marketing opt-out and weekly Everbranch recap

- Recipient-specific HTTPS unsubscribe links and mail-client one-click POSTs
  update every matching email profile inside the sending tenant. Both marketing
  provider paths recheck address suppression; imports preserve opt-outs. SMS
  consent remains independent. The existing consent timeline is the audit source.
- The Modern Forestry weekly rewards report becomes an Everbranch recap to
  `info@theforestrystudio.com`, Monday 08:00 America/New_York, for the previous
  Monday through Sunday. It includes customers added, opt-out identities, birthday
  and Candle Cash issuance/redemption, email delivery and storefront activity.
  A retained delivery record prevents duplicate reports on replay.
- Every recap metric opens a tenant-gated activity list for the exact reporting
  interval. Email details include failure reasons and future-send eligibility.
  Verified SendGrid events suppress permanent recipient failures, complaints
  and opt-outs; temporary and sender failures preserve address eligibility.
- Already sent mailto emails need legacy inbox request reconciliation; the new
  links work without SendGrid inbound domain configuration. See
  `docs/operations/automatic-email-unsubscribe-and-weekly-recap.md` for validation,
  historical request handling and the release contract.


## 2026-10-08 — Carolina Heritage theme (development)

- Carolina Barrel's connected Website editor has a theme selector with Carolina
  Original, Carolina Heritage (Wine & Oak), and tenant-owned saved designs.
  Applying a style saves the complete previous draft; preparation also saves the
  previous published design. Switching and restoring remain draft-only until
  publication, with stale-write, membership, tenant, and publish gates intact.
- Theme identity is versioned with connected content and returned for both public
  snapshots and signed private previews. Existing snapshots default to Original.
  Product/catalog/order data and commerce activation are independent of themes.
- The separate renderer retains wholesale and affiliate applications, adds a
  wine-and-oak presentation with maker photography, an accessible rotating hero,
  mobile navigation, and session referral propagation to quote requests.
- Automated commissions, affiliate payouts, wholesale customer login, and LTL
  checkout remain subject to their existing readiness; a style does not activate them.


## Fleet operations and demo (2026-10-08)

CRM Fleet adds crew/job context, connection health, trips and route-distance
review, maintenance plans/tasks/history, vehicle health alerts and dispatcher
suggestions. HighLevel calendar or pipeline references supply work; Everbranch
owns fleet planning and never requires or creates an Everbranch job. Source
reads are optional and require three additional read scopes. Encrypted operation
records and retained GPS stay tenant-scoped and obey collection/policy gates.
`/crm/fleet/demo` and Explore demo provide fictional browser-only examples of
all features. Google Maps uses the restricted fleet key when configured;
Leaflet/OpenStreetMap supplies a street-map fallback. No pilot collection is
activated. See `docs/operations/highlevel-fleet-runbook.md` for precise baselines,
manual confirmations, retention, dispatch criteria and provider prerequisites.


## Everbranch Field shared jobs and Collins access (2026-10-06)

- Active field-service members can view, create, edit, photograph, comment on, and clock time against every current job in their tenant. Job assignment no longer grants access. Team members selected on a job are followers, and legacy lead assignments remain historical data only. The mobile dispatch assignment route is retired.
- A deleted mobile job enters a tenant-scoped recycle bin. It is hidden from ordinary job reads and reports; owner/admin/manager roles can list and restore it. Team members may recycle jobs but cannot browse or restore the bin.
- The `collins-electric` client list is restricted to the verified active account `collinselectric91@gmail.com`. Other Collins members cannot reach customer, customer messaging, or customer search APIs. Only a manager with that identity can edit a job's customer fields. Team reporting has week/month/year job counts without financial amounts.
- A Job Notes mention creates a tenant-scoped direct team message containing an in-app job reference. The mobile Messages view opens that job from the message. Job photos and note attachments retain the shared tenant and job guards.

## Tenant mailboxes (2026-10-06, implementation staged)

- Tenant mail domains, mailboxes, grants, messages, inbox UI, and guided signup are implemented on the email provider reliability branch. Signup creates a pending record and an auditable Email Branch access request; it does not activate delivery.
- Cloudflare quick setup uses a one-time token scoped to an active matching zone. It adds the ownership TXT and adds MX only after the transport is provisioned and no other MX exists. Other DNS providers use the same displayed records manually.
- SendGrid inbound parse and a disabled-by-default dedicated Stalwart SMTP/JMAP transport are prepared. Wren's `info@easleyfamilysoccer.com` remains unprovisioned in production. See `docs/operations/everbranch-mail-service.md`.

## Field mobile Job Notes PDF attachments (2026-10-06)

- Mobile job comments accept `attachment_asset_ids` for PDFs already uploaded in guarded chunks to the same job by the same user. The API verifies tenant, job, uploader, team visibility, type, and unused note association, then links the PDF to the new note. Job Notes on iOS, Android, and web return the same attached asset.
- Deploy this API contract before Everbranch Field 2.3.22/build 36; its Job Notes composer sends these IDs after secure PDF upload.

## Everbranch Android push delivery (development, 2026-10-05)

- Android push delivery is implemented through Firebase Cloud Messaging HTTP v1. It uses the existing Everbranch platform-separated device registration and a dedicated, default-disabled Firebase service-account configuration. Production remains disabled until the credentials are installed through Forge and the release gate completes.

## Field-service job creation for active members (2026-10-05)

- Active members of an entitled field-service workspace can create a job from the browser or mobile app. Member-created jobs are assigned to their creator so they remain visible under assignment-only job visibility. Members cannot assign another user, add other participants, attach vehicles or invoices during creation; existing job management and financial permissions are unchanged.

## Collins material request evidence (2026-10-05)

- The field mobile API accepts comments and camera/library photos on a specific job material request. Comments reuse tenant-scoped job notes with `metadata.field_service_material_id`; photos reuse team-visible workspace assets with the same material reference. The job detail returns `materials[].comments` and `materials[].photos` alongside existing material fields. No separate commerce, inventory, or QuickBooks record is created.
- Every write resolves the current active workspace, job, and material on the server and requires the existing job progress permission. The material ID must belong to that job and tenant. Each photo request accepts one image so a retry cannot duplicate part of a batch. The iPhone JSON fallback validates the decoded image type, and photo retries use a per-material idempotency key.

## Collins general time and team alerts (2026-10-05)

- Field employees may clock in without a job. A nullable `field_service_time_sessions.field_service_job_id` records general work; job-specific clock-ins retain assignment and shift checks. Time summaries, corrections, history, and audits preserve the null job instead of showing job ID zero.
- New team messages queue an iOS APNs alert after commit for active members who can access the channel. The sender, muted members, and members who turn off team message alerts are excluded. Alerts carry workspace and channel IDs but no message body. The mobile app registers its device token after permission, opens the channel from the alert, and exposes a Team messages switch under Notifications. APNs delivery still requires the production Everbranch APNs key configuration and device permission.

## Collins employee mobile workspace correction (2026-10-05)

- Andrew, Carlos, and Neal had unintended active Modern Forestry memberships from workspace invitations. Production memberships were corrected and audited: all three now belong only to Collins Electric as members. No account, customer, order, or job records were deleted.
- The mobile workspace list now returns active memberships only, matching the server gate on every workspace data route. The web teammate invitation form names its target workspace next to the submit action so operators can verify the destination before inviting.
- Team channel summaries include the latest visible message preview and author for a familiar mobile inbox. Previews are returned only inside a tenant-gated, channel-visible response.

## Free CRM Fleet preview (2026-10-07; collection still gated)

Everbranch Fleet is temporarily free, with 100 selected vehicles per client.
`HIGHLEVEL_FLEET_SUBSCRIPTION_REQUIRED=false` is now the default; Marketplace
pricing must also be Free. Installed accounts can authorize Bouncie, choose
vehicles and save their policy without a payment event or pilot activation.
Collection still requires the existing global tracking gate, collection switch,
location allowlist, tenant entitlement and approved policy. No pilot is enabled
by this release. Uninstall still revokes sessions and stops collection.
The prior paid plan and payment history remain available for a future pricing
change. To restore subscriptions, configure/publish the paid Marketplace plan,
verify billing, and explicitly set the subscription requirement to true.
See `docs/operations/highlevel-fleet-runbook.md` for details.

## Private CRM Fleet integration (2026-10-04; pilot disabled)

Everbranch Fleet adds a private HighLevel installation layer at `/crm/fleet`,
with one new tenant per client location, encrypted provider grants, verified
CRM administrator bindings, cookie-independent short-lived sessions, native
HighLevel subscription authority, durable signed lifecycle webhooks, and
Bouncie device selection limited to 25. Collection remains disabled until
native billing and the two-client pilot are verified; `config/highlevel.php`
contains the separate surface, billing, collection and location allowlist gates.
Standalone Fleet/Bouncie routes remain available. The embedded app exposes
Fleet, Connection and Settings only. See
`docs/operations/highlevel-fleet-runbook.md` for onboarding, acceptance, support
and safe rollback; existing production hosting and CI/Forge deployment are used.

Production release `f53af086` passed GitHub gates and deployed through Forge.
The developer portal shows private version 1.0.0 live, with no installations.
Collection/billing verification remain off and the pilot allowlist is empty.
Nginx limits CRM embedding to `/crm/fleet`; `/shopify/app` retains its Shopify
frame policies. Queue reservations are 180s for the existing 120s scheduled
worker. `/crm/fleet/guide` provides setup and disconnect instructions. The additional Bouncie callback and an inactive trip webhook are registered.
The restricted browser map key, payouts and live pilots remain launch prerequisites. See the runbook for production evidence and config-cache
release ID preservation.

## Modern Forestry fundraising invoice desk (development, 2026-10-02)

- The October 6 repair gives the Shopify embedded fundraiser POST controls the
  same session-token authentication path as other embedded actions without an
  iframe CSRF cookie and the correct Shopify frame response policy. The order list, review queue, and invoice packages show
  purchased Shopify product titles and quantities. Invoice delivery is
  controlled to `info@theforestrystudio.com`. Before a QuickBooks invoice
  write, the connected operator and live company identity must match John
  Collins's Modern Forestry connection; a Collins Upstate Electric connection
  fails closed.
- The Shopify embedded Fundraising tab reads tenant-scoped BSF-tagged imported
  Shopify orders and displays recent order-month candle proceeds and linked
  invoice queue/packages. The Shopify order ID is the match key. An hourly
  detector queues orders from September 1 onward; the already-invoiced August
  orders are intentionally outside automated backfill.
- Purchased-label cost is pulled from ShopifyQL by exact order ID, with
  receipt-backed manual entry when missing. Staff approves each order. It is
  separate from checkout shipping. Live Shopify amount/tag/refund/label checks block stale
  approvals and QuickBooks actions. The first-of-month task prepares packages
  only; staff explicitly creates and sends the QuickBooks invoice behind the
  default-off production gates. A customer payment link is fetched from the
  matching Intuit invoice, not constructed from an admin URL.
- The additive fundraiser encrypted-storage repair must deploy before detector
  writes. No customer invoice was created or sent by this development change.
  See `docs/operations/modern-forestry-fundraiser-order-invoicing-runbook.md`.

## Modern Forestry birthday issuance coverage (development, 2026-10-02)

- Production tenant `modern-forestry` now has an audited tenant-specific $10
  birthday discount-code setting with a birthday-through-day-30 claim window,
  matching the public Birthday Club offer. The older global fallback still
  contains a migrated 50 Candle Cash amount; do not remove the tenant override
  or treat that fallback as the retail offer.
- Release `454fdcb` fixed the daily issuance task to scan all roughly 2,900
  birthday profiles and cap eligible rewards at 500. A full dry run had found
  132 eligible profiles beyond the old first-500 slice.
- The reviewed catchup campaign for birthdays March 13–October 2, 2026 has
  1,475 currently email-consented unrewarded profiles, representing at most
  1,463 distinct deliverable addresses after duplicate and missing-email
  checks. Its pending operator command uses fresh 30-day claim windows, a
  dedicated belated-birthday template,
  and an idempotent email event key. Do not run `--execute` until the owner
  approves the email preview. Birthday codes will combine with eligible free
  shipping discounts but not Candle Cash or other product/order discounts.
  The new Shopify birthday gift page handles the belated cohort; a separate
  birthday celebration page handles future rewards. Both reveal the $10 code
  after sign-in and link to candle bundles.
- Four 50 Candle Cash birthday awards were already posted before this
  correction. Preserve their ledger history and review any customer balance
  adjustment separately. The public Birthday Club page still links to the
  retired `/apps/birthday` path, which returns 404.

## Historical public launch-partner offer (2026-10-13; superseded for new offers)

- Historical public offer (superseded for new public acquisition by the released Simple offer at the verified checkpoint above; retained for context): Evergrove and Everbranch shared the Launch Partner offer in `config/product_surfaces.php`: $499 one-time setup, $89/month for the first six billing months, then $149/month. The first six months total $1,033 and the first year totals $1,927 before taxes or add-ons. At that publication, Starter and Growth public prices had not been changed.
- At publication, this was prospective public pricing for that historical offer. Existing client agreements, subscription authorizations, Stripe subscriptions, and the client-specific Front Yard Foods and Collins Electric agreement templates retain their recorded terms and rates.

## Website Commerce encrypted storage repair (2026-10-02)

Website order, order-event, fulfillment-location, shipping-quote, shipment, and
shipment-event private array fields now use `LONGTEXT` storage to match their
encrypted Eloquent casts. The original MySQL JSON columns rejected ciphertext
and prevented order creation. The additive repair migration is safe to retry
after a partial MySQL DDL and encrypts any legacy plaintext JSON values. It
does not alter Website checkout readiness, payment, or shipping gates.

## Everbranch Field App Store repair (development, 2026-10-01)

The Safari in-app reviewer login exposed a production 419 on form POST even though a plain HTTP PKCE probe passed. An isolated, host-only, unpartitioned SameSite=Lax session cookie preserved Shopify embedded cookie behavior but did not clear the simulator 419. The new field build uses native email/password API login, with existing Fortify-style TOTP or recovery-code verification and the same 30-day mobile token as PKCE exchange. Confirm native login and secure token storage on simulator and a physical iPhone before submission.

App Store Connect rejects iOS 2.3.3 build 16 under guideline 4.8 for native Google sign-in without an equivalent privacy-preserving service and guideline 2.1 for reviewer login failure. Earlier guideline 3.2 distribution concern is resolved by Apple's unlisted approval, case 20000141339318. The unlisted link is `https://apps.apple.com/us/app/everbranch-field/id6798258874`; a tenant account and active membership still gate access.

The paired backend/native release based on current `main` offers email/password native sign-in, removes the requested job status and completion/archive controls, keeps job crew hours manager-only, adds daily-first personal hours with weekly/monthly navigation, and exposes visible read/unread controls. The production reviewer credentials passed an HTTP/PKCE login probe on October 1. Real-device smoke, backend release-gated deployment, updated screenshots, and review submission are still required. QuickBooks hours write-back is a separate default-off Collins-only design; the existing connector remains read-only and payroll stays in QuickBooks.

The field app's first-party password request and setup forms on canonical Everbranch app and tenant hosts must use the same host-only, SameSite=Lax, unpartitioned session profile as its Safari login form. Otherwise iPhone WebKit can drop the session between reset-page GET and POST and show a 419 “Page Expired” despite a valid reset token. Keep the partitioned platform cookie profile for unrelated routes and Shopify embedding.

Email verification notifications use a 60-minute signed `/email/confirm/{id}/{hash}` link on `app.theeverbranch.com`. The link confirms the addressed account without requiring the email browser to share a login session; a valid link never changes the signed-in account. The confirmation page uses the first-party mobile auth cookie profile so sign-in from that page can keep its session on iPhone. Existing Fortify `/email/verify` links remain valid under their original signed-in-account rule until they expire.

After confirmation, a signed-in team member lands on entitled Field Service work (or Account Help if Field Service is unavailable) rather than the admin-only dashboard. The same role-aware destination applies when a signed-in member opens `/login`. Only an existing same-host `/mobile/authorize` handoff survives confirmation; stale intended URLs are cleared.

The workspace team invite flow creates an unverified account and emails a password-setup token. After the password broker accepts that emailed token and the password is saved, the account is marked email-verified and emits `Verified`; a failed token or an unrelated password reset does not verify an account. Existing invitees who completed setup before this repair need a fresh signed confirmation link.

Build 17's employee My Hours screen calls `GET /api/mobile/v1/workspaces/{tenant}/field-service/clock/history` with `period=day|week|month` and a nonnegative `offset`. The route returns the signed-in employee's own completed timer sessions and manual entries, grouped by the workspace timezone and clock-in/work date. Submitted and approved entries count toward totals; rejected entries remain visible but do not count. It requires the tenant's `time_tracking` entitlement and returns the latest correction-request status for each timer session. Installable development builds may be paired with the server before this route reaches production, but My Hours requires the backend release.

## Collins employee mobile release (2026-09-30)

The production field API already supports private resumable PDF uploads, photo payload retries, guarded galleries, and manager time review. The employee release adds assignment-scoped My Day and clock-in while preserving Collins' all-operational job browsing, active-teammate direct and group conversations, and owner/admin-only employee role changes. The companion native build exposes assigned upcoming jobs, group composition, password reset, and a guarded full-image gallery fallback. Deploy the backend through the GitHub test/build gate before installing the paired native build; verify `/ready` and the phone smoke in `docs/collins-electric-access-and-quickbooks.md`.

The People directory in Messages lists active tenant teammates with their membership role. Employees can search by name, open a teammate profile, start a private conversation, or select the person for a named group. Inactive accounts and memberships cannot be selected for new direct or group conversations. Conversation search and unread counts are native client controls.

## Modern Forestry operator sales summary (2026-09-30)

- The landlord-authorized mobile bootstrap includes a read-only
  `modern_forestry_sales` report for the `modern-forestry` workspace. It combines
  imported Shopify retail and wholesale orders for today, the current week, and
  the current month, with per-store order counts, gross amounts, recorded refunds,
  and amounts after recorded refunds.
- This is operational order evidence from Everbranch, not Shopify payout or
  accounting income. The response names its source and basis; mixed currencies,
  a missing workspace, or missing reporting columns fail closed without invented
  zeroes. Processing fees, taxes, payouts, and accounting net income remain
  unreconciled and outside this report.

## Jarvis customer-acquisition read rail (2026-09-30)

- The landlord-authorized mobile bootstrap exposes a read-only
  `customer_acquisition` summary backed by the existing landlord prospect
  pipeline: stage counts, follow-ups due, and a bounded list of prospects that
  need attention. It does not expose message bodies, email addresses, or phone
  numbers in this summary.
- This rail does not authorize discovery or external action. Google Places
  discovery requires the existing explicit cost confirmation; outreach sends,
  meeting bookings, conversion, and tenant onboarding retain their existing
  Everbranch review, authorization, provider, and audit gates.

## Evergrove landlord revenue rail (2026-10-01)

- The landlord-authorized mobile bootstrap reports Evergrove Software revenue
  from Stripe-confirmed Everbranch billing receipts. Verified cash subtracts
  succeeded refunds; recurring and one-time totals come from the recorded
  pre-tax invoice line classifications.
- Tenant commerce remains a separate ledger. Catalog MRR is a run rate rather
  than cash received, and taxes or refunds are not silently allocated across
  recurring and one-time categories. Mixed currencies and unverifiable Stripe
  mode fail closed without invented zeroes.

## Shared website catalog administration (2026-09-21)

Products, Collections, Customers, and Orders have separate workspace destinations
for every tenant with Managed Website access. Products use dedicated editors with
photo uploads/previews, variants, cents-based pricing, inventory and organization.
Collections use tenant-owned `website_collections` and membership records. Active
catalog edits are independent of static-page drafts and publishing. Carolina's
connected renderer consumes these records; publishing pages never reimports or
resurrects catalog products. Customer detail editing requires editor access but
not checkout activation. Payment/fulfillment gates remain in force. See
`docs/operations/website-catalog-admin.md` for release and rollback.


## Carolina Barrel connected website (2026-09-21)

Carolina Barrel's existing Cloudflare site now has an opt-in Everbranch content
editor, versioned draft/preview/publish/restore controls, an independently editable quote-product catalog,
and workspace inquiry capture. Its existing renderer and public domain remain in
place. Other sites retain the generic editor. No accounts, payments, or entitlements
are activated by this integration; quote emails are explicit staff responses. See
`docs/operations/connected-carolina-website.md` for release, gates and rollback.

## Carolina Barrel quote workflow (2026-09-23)

All public Carolina Barrel catalog products are quote-only; the anonymous catalog
response omits retail and variant price values. The request form requires name,
email, phone, and quantity. **Orders → Quotes** is the tenant-owned
queue for those requests; an authorized staff member may send and record a reply.
Quote attribution requires an exact normalized email-and-phone match to a Website
customer and may link a later native Website order. This remains wholly inside the
`website_*` / tenant form-submission lane and never touches legacy, Shopify, or
marketing customer/order data.



## Website client workspace focus (2026-09-21)

- Access-profile metadata `workspace_focus: website_sales` opts a tenant into
  the same website/sales menu for its client and operator. Navigation, dashboard,
  branch discovery, and search follow this focus; personal finance, legacy
  shipping, production, marketing administration, and unrelated branch prompts
  are omitted. Existing module and role authorization still applies.
- This is a presentation setting, not impersonation or a billing/entitlement
  change. Other workspaces and standalone Trajectory access stay unchanged.
  See `docs/operations/website-client-workspace.md`.

## Client project launch checklists (2026-09-21)

- Tenant logins now expose a two-owner launch checklist at
  `/client/projects/checklist` when a client project opts in through metadata.
  It reuses client-project tickets/tasks, enforces active membership and
  ownership, and audits completion/reopen without activating business services.
- Import reviewed tenant content with `client-projects:import-checklist`;
  preview is default and replay preserves existing progress. See
  `docs/operations/client-project-checklists.md`. Imports send no notifications.


## Trajectory financial outlook charts (2026-09-19)

The main dashboard now pairs the daily cash outlook with monthly expected-income,
income-needed, and reviewed-history lines. `outlook.js` consumes existing scoped
forecast and planning payloads; the monthly income plan remains distinct from daily
bill timing. `chart-theme.js` provides shared accessible HTML legends, light tooltips,
and compact currency axes. `chart-series.js` joins projection paths to the last
observed cash point without adding observed records. Currency remains integer cents.
Looking Ahead leads the dashboard. Separate Trend lines, Month by month, and
Actual vs. projected tabs preserve distinct balance and income-rate semantics.
The dashboard opens on the Month by month Income runway comparison: projected income
using the same future dates last year, an explicit last-year reference line, and
expected cash-outflow bars. Users can switch projected income to their current
income plan or recent reviewed income, while Cash balance remains available as a
separate monthly mode. The comparison never silently changes the daily cash
forecast. Monthly cash bars use closing observations/estimates, never sums of
balances; missing observations stay null. The monthly unexpected-expense card
ranks scoped, posted Face Punched charges and links to their evidence.
See `docs/operations/trajectory-runbook.md` for chart validation.

## Fleet map Bouncie recovery (2026-09-16)

- Mobile crew-map reads now refresh the connected tenant's mapped company-vehicle positions from Bouncie at most every 30 seconds, with a tenant lock and safe connection-health metadata. Existing positions survive provider outages, subject to the configured retention window. Snapshots retain the provider timestamp and are identified as last-known positions, never a new GPS fix.
- Bouncie `tripData` webhooks ingest each `data[].gps` sample using its own timestamp; overlapping deliveries deduplicate by device, timestamp, and coordinates. Invalid, future, expired, unmapped, ambiguous, inactive, and unapproved points are ignored. No provider payload, speed, token, or coordinates enter diagnostic logs.
- The iPhone map improvements are shipped from `everbranch-mobile` separately. See `docs/operations/field-operations-location-tracking-runbook.md`.

## Wholesale application reliability (2026-09-15)

Wholesale applications now commit a tenant-owned request, form mirror, and durable
review-notification state before returning a receipt. The minute scheduler retries
failed review/decision emails and the detail page shows delivery status. Review
email defaults to info@theforestrystudio.com; links launch the wholesale Shopify
Admin app. Approval requires a successful Shopify wholesale tag sync and never
activates an internal user or grants tenant membership. Buyer emails use Shopify
account activation/login, not Everbranch password setup. See
`docs/operations/wholesale-application-reliability.md`.
## Trajectory standalone experience and evidence imports (2026-09-14)

Trajectory has its own public `/trajectory/welcome` page and full-width authenticated `/trajectory` navigation. It reuses Everbranch login, finance spaces, financial permissions, and entitlements; the Back to Everbranch link does not change financial access. Personal-only use remains independent of company books. Checkout remains disabled until configured prices and lifecycle readiness pass.

The dashboard includes subscription evidence, upcoming loan payments, account cash history, historical month comparison, dated budget versions, receipts, and interest by account. Imported cash history is not net-worth history. Unknown card terms leave purchases on the card liability and do not invent cash payments or APRs. Monthly and actual/365 biweekly debt calculations retain decimal rates; separate mortgage withdrawals expose the suspense/allocation assumption.

Trajectory now opens with Personal, Business, and, when both authorized spaces exist, Both controls. Both is a reconciliation-aware overview and a cross-space transaction-review queue; it does not combine income or spending until the spaces are linked. The Review transactions destination surfaces up to 250 outstanding imported items across history so users can categorize them without changing the reporting period. Detailed planning remains scoped to Personal or Business.

`trajectory:import-household` imports private Monarch history, optional Chase CSV and Monarch balance history, dated account observations, budgets, receipts, and reviewed financial records. It requires an existing verified household owner and entitlement. The default executes validation inside a rolled-back transaction; `--apply` commits atomically. Import identities, audited evidence corrections, and record replay markers preserve subsequent user corrections. Keep every real input, receipt, screenshot, database, and financial export outside git and public fixtures. See `docs/operations/trajectory-runbook.md`.


## Level Foundations private transcription bridge (2026-09-07)

- Everbranch has a default-disabled, rate-limited server-to-server transcription bridge for the separately hosted Level Foundations editor. It validates an integration bearer token and a 25 MB audio upload, makes one provider request with Everbranch's configured AI credential, and returns text only. It creates no Everbranch tenant/user records and retains or logs neither audio nor transcript content.
- Activation requires the dedicated `LEVEL_FOUNDATIONS_TRANSCRIPTION_ENABLED` and `LEVEL_FOUNDATIONS_TRANSCRIPTION_TOKEN` runtime values plus the existing Bud provider credential. The Level Foundations runtime receives only its own endpoint URL and shared integration token. See `docs/operations/level-foundations-transcription-runbook.md`.

## Self service platform purchase (2026-11-14)

Public branch selection now continues through email/Google verification, one
provisional owner workspace, canonical standard-offer Stripe checkout, signed
provider confirmation and audited paid fulfillment. Paid first-time owners can
publish Managed Website and connect domains without per-tenant manual rollout;
global availability, editor/publish/public freezes and explicit restrictions
remain authoritative. Registration grants no paid access. Scheduled recovery
retries signed payment evidence and verifies pending domains. Live activation
requires real provider readiness and acceptance. See
`docs/operations/self-service-standard-purchase.md` and
`docs/operations/website-domain-self-service.md`.

## Managed Website first-time setup (2026-09-06)

- An entitled, allowlisted tenant may open Website before a site record exists,
  choose an approved starter theme, and create a private draft. The setup screen
  remains fail-closed for publishing, domains, checkout, and billing.

## Full-width landlord workspace (2026-09-06)

- Everbranch Admin pages use the full available canvas beside the navigation
  rail. Wide intake queues, tenant-management tables, filters, and commercial
  controls no longer inherit the tenant reading-column cap; tenant surfaces
  keep their existing width unless the user's wide-layout preference is on.

## Collins QuickBooks generator history (2026-09-03)

- Read-only QuickBooks invoice syncs now promote only clear whole-generator installation evidence into tenant-scoped equipment, retain generator-related connection/transfer work for review, and attach unambiguous annual generator service invoices to the matching equipment history. The equipment board keeps the last service and schedules the next annual due date; the daily scanner creates one-month-out work and guarded alerts. The source audit is `docs/operations/collins-generator-invoice-history-2026-09-03.md`.

## Mobile manager hours and material-request inbox (2026-09-03)

- Field Service owners/admins/managers with the `time_tracking` entitlement have a tenant-scoped mobile Time Clock & Hours contract. It provides bounded week, pay-period, month, or custom reporting; approved/submitted totals; employee, job, and day rollups; and a paginated ledger combining timer sessions with manual entries.
- Managers may correct only completed timer sessions or manual entries. The server validates active workspace employees, tenant jobs, timestamps, breaks, and review status; recomputes duration; rejects idempotency collisions; and records before/after audit evidence. Raw timer break punches remain immutable when a manager corrects the reviewed break aggregate. This remains timecard reporting, not payroll or overtime calculation.
- The manager My Day response includes up to 25 pending material-request cards plus an exact uncapped pending count. Cards identify the job and requester and deep-link to the Materials tab; purchase notes and manager-only deletion remain tenant-scoped and deletion records an audit snapshot.
- Manager team metadata exposes active tenant vehicle choices for the full job editor. Job changes validate tenant employees/vehicles and schedule ordering and are audited without storing lock-box values.

## Mobile field files and material requests (2026-09-03)

- The native job surface uses Overview, Job notes, Materials, and Pics/Drawings; the Tasks tab and My Day task feed are no longer part of the mobile experience.
- Assigned employees can create job-scoped material requests. Owners/admins/managers are notified, can mark a request purchased, and can attach a purchase note that remains visible to the crew.
- Authenticated image thumbnails are generated at upload or on first legacy read, cached privately for seven days, and do not create full-download audit noise. Mobile photo uploads and deletes use bounded concurrency with per-file progress and retry-safe deletion.

## Field Service address search (2026-09-02)

- Admins and managers can search a Service address while editing a job. A selected Google Places result fills the street, city, state, postal code, and country fields through tenant-authorized Everbranch endpoints; the Places key remains server-side. Without a configured key or a provider response, the form quietly remains available for manual entry.

## Operational customer directory and calendar context (2026-08-24)

- Field-service workspaces use a focused customer directory backed by canonical
  `marketing_profiles`. It omits retail-only Growave, loyalty, review, and
  birthday controls, supports recoverable archival, and preserves linked jobs
  and history. Retail marketing presentation remains separate.
- The Field Service calendar can display read-only upcoming events from the
  existing tenant-owned Google Calendar connection. It does not create, change,
  or delete Google events; OAuth and workflow-automation entitlement gates
  remain required.

## Shopify State Sales Tax Reporting (2026-08-20)

- Modern Forestry Backstage now exposes a tenant-scoped, read-only **Sales Tax
  Reports** workspace with two presets: **State Sales Tax Summary** and
  **State Sales Tax Detail**. It reads imported Shopify retail orders only for
  the signed embedded store, displays imported sales/refund/tax data by
  delivery state, and keeps delivery-address detail visible for jurisdiction
  verification.
- This is reconciliation support, never a tax engine: it does not infer a
  county or municipality, decide taxability, calculate a filing liability,
  submit a return, make a payment, or change Shopify/Square/QuickBooks data.
  See `docs/operations/shopify-state-sales-tax-reporting-runbook.md`.

## Modern Forestry fundraiser invoice preparation (2026-08-19)

- Modern Forestry's verified retail Shopify Settings surface now includes a
  tenant-scoped **Fundraiser Order Invoicing** configuration card. It records
  the fundraiser company, payer contact, package notification address
  (`info@theforestrystudio.com` by default), planned invoice cadence, payment
  terms, and shipping/tax handling posture.
- A token-protected Zapier endpoint accepts one fundraiser order at a time into
  the dedicated `modern_forestry_fundraiser_orders` queue. It encrypts the
  recipient and shipping address, requires item/quantity/cents detail, retains
  only source-supplied shipping/tax amounts, and rejects conflicting replays by
  external order ID. It is never a Shopify, Website Commerce, or legacy-order
  record.
- On the first day of each month, the monthly cadence verifies prior-month
  Shopify orders and purchased-label costs, prepares deterministic
  `BSF-MMM-YYYY` packages, creates unsent QuickBooks drafts, and emails draft
  links to the two named internal reviewers. Unverified orders block the draft.
  An admin sends the customer invoice separately after review. Production
  QuickBooks gates and exact customer/item mappings remain mandatory; taxed
  packages fail closed, and persisted provider IDs make retries safe. See
  `docs/operations/modern-forestry-fundraiser-order-invoicing-runbook.md`.

## Modern Forestry embedded app-base compatibility (2026-08-19)

- The live Modern Forestry Backstage App URL is the Everbranch root. Shopify
  therefore loads Admin deep links such as `/settings` and
  `/product-options` directly at that root, not beneath `/shopify/app`.
- Root `settings` now resolves the same Shopify-verified settings controller as
  `/shopify/app/settings`; root `product-options` resolves the same
  retail-surface-protected Product Options controller as
  `/shopify/app/product-options`. Keep their canonical internal routes and
  their root compatibility entries aligned. `shopify.app.toml` reflects the
  root App URL; a Shopify app-version deployment is required to alter the
  Partner-side configuration.

## Everbranch social-preview refresh (2026-08-14)

- Public share metadata now uses `public/og-image-v2.png`: a minimal,
  high-contrast Everbranch card with the mark directly on the artwork and the
  concise message **Work, in one place.** The new filename provides a clean
  social-cache boundary; its brand-asset cache tag remains derived by
  `config/everbranch.php`.

## Modern Forestry Product Options and Bag-Reminder Safety (2026-08-13)

- `ShopifyProductOptionsService` is the Everbranch authority for Modern
  Forestry bundle scent selectors. Each product handle may belong to one active
  ruleset only; collisions fail closed. The mapping includes the reported-good
  16oz `bundle` and excludes the fixed-scent Apple bundle.
- The mobile catalog must never infer a scent selector solely from a product
  title or tag containing “bundle.” Unassigned fixed bundles return no selector,
  and mobile checkout rejects stale `Scent N` attributes for them.
- Legacy Infinite Options remains unchanged as the read-only comparison
  baseline. Do not alter it without explicit owner approval or enable it
  alongside the Everbranch block on the same product template.
- A paid, non-cancelled Shopify order completes matching Modern Forestry mobile
  bag snapshots by customer email. Completed snapshots are excluded from
  reminder sends and stale cart sync cannot reactivate them.

## Wholesale Email Messenger (2026-08-11)

- MF Wholesale Backstage now exposes **Email Messenger** before Suggestions at
  `/shopify/app/wholesale/messaging`. Its Shopify-authenticated, tenant/store
  scoped draft is stored in `wholesale_email_messenger_drafts` and begins as
  **Bring Modern Forestry to your store** with sixteen editable blocks.
- The editor may send only explicitly entered test emails through the existing
  provider path; it has no campaign or prospect send control. The compliance
  footer stays server-locked, and any future campaign delivery must retain the
  existing consent, unsubscribe, bounce, and suppression enforcement. See
  `docs/operations/wholesale-email-messenger-runbook.md`.

## Shopify bundle scent checkout enforcement (2026-07-30)

- Everbranch Product Options remains a Shopify-only, tenant-scoped module.
  Assigned option sets render through the active storefront app embed as well
  as the optional product block, so a missing block placement cannot leave a
  configured bundle without selectors.
- The everbranch-bundle-scent-validation Shopify Function is the
  non-bypassable checkout gate for Shop Pay and other express checkout paths.
  It reads Everbranch rule JSON from each assigned product's bundle scent rule
  metafield, with migration fallbacks for the initially assigned Modern
  Forestry bundle handles.
- Product Option actions synchronize those product metafields through the
  tenant-owned installed Shopify store. The product-option-validation command
  previews the initial/backfill sync and requires explicit apply for writes.

## Everbranch public-site studio redesign (2026-08-07)

- The canonical public Everbranch marketing surface (`/`, Plans, access/demo,
  Contact, and the Module Explorer) now uses a shared warm product-studio
  design system. The redesign is public-only: it does not alter authenticated
  workspaces, tenant websites, Shopify integrations or embedded apps, pricing
  logic, or the `platform.access-request` conversion path.
- The homepage uses approved/public-safe editorial media and fictional product
  data. Its hero crossfades between three lightweight still scenes, including
  field technicians and a business owner planning work in the office. The
  movement is disabled for reduced-motion users; public-only GSAP motion is
  dynamically loaded for the product story. See
  `docs/operations/public-site-media-runbook.md` for media provenance,
  caption/transcript, derivative, and release requirements.
- Six industry cards link to public-only, fictional website-to-workspace pages
  for retail, field service, project work, independent studios, professional
  practices, and community teams. Each page has a contextual return/type/view
  control bar and switches Website / Operations workspace views immediately.
  The website, workspace, messaging, email, and text-marketing examples are
  client-side presentation only and never enable Managed Website, Shopify, or
  delivery lanes.
- Visual checks live in `tests/e2e/public` and run with
  `npm run test:visual`; `npm run test:lighthouse:public` enforces the public
  accessibility, layout-stability, and performance budgets. Focused server
  checks protect primary navigation and launch-partner links. Production
  remains gated by the existing Forge/GitHub release process.
- The homepage’s **See the Everbranch story** control now opens a lazy-loaded,
  silent-first 90-second Remotion explainer. Its controlled, public-safe
  visuals show retail, wholesale, and field-service contexts, then connect
  familiar business systems to Everbranch around one customer. It never reads
  tenant or customer data; source, narration, timing, and photo provenance live
  under `remotion/` and `docs/operations/everbranch-story-photo-sources.md`.
  The centered story dialog keeps the video as the visual focus. An intentionally
  unlinked, `noindex` surprise route may be
  shared directly; it switches after four seconds to the official YouTube embed
  and does not host third-party music-video content.

## Modern Forestry customer and Shopify production guard (audit updated 2026-08-06)

- Production `/ready` reports the active release and both Modern Forestry
  Shopify storefronts respond. The per-store read-only import-health check
  confirmed fresh successful retail and wholesale imports. This is the
  production evidence baseline, not authorization to run an import or mutate
  Shopify outside the normal scheduler and release process. It does **not**
  prove staff embedded access: the audit found retail rejecting Shopify's
  signed `admin_theme` launch parameter and wholesale using a stale production
  client secret. Both were corrected in release `2de2ed7d`; future signed
  scalar Shopify metadata is verified without expanding the navigation
  context, and both store smoke launches passed.
- Candle Cash legacy conversion is reconciled: the production validation found
  all legacy candidates tagged, no rows needing correction, and zero
  balance-table/ledger mismatches. The compatibility observation remains
  intentionally active, so old points columns must not yet be removed.
- Birthday history is preserved in tenant-scoped profiles, imported rewards,
  and redemption history. The feature supports old birthday CSV state, Shopify
  discount issuance/reconciliation, and customer reward status without a data
  re-import or reset.
- Candle Club is **not a live Shopify subscription-mutation lane**. The July 2
  subscriptions foundation deliberately entitles Modern Forestry for its
  mirror/workspace while leaving setup incomplete, no migration batch approved,
  and the billing scheduler disabled. The current active contract is visible,
  but no active poll or monthly scent schedule is configured. Staff/customer
  pause, cancel, swap, address, and billing-change actions remain auditable
  intents until a separately authorized Shopify/Recharge cutover.
- Future development must run `composer test:modern-forestry` when it affects
  Modern Forestry commerce surfaces. The full CI/Forge gate runs all Pest
  tests; `ShopifyEmbeddedSurfaceIsolationTest` prevents retail/wholesale
  cross-surface search or mutation access. Managed Website work remains a hard
  exclusion from Modern Forestry Shopify, checkout, customer, rewards, imports,
  connections, and webhooks.

## Tenant Website product workspace (2026-08-02)

- Every tenant with the existing Managed Website entitlement now receives a
  dedicated **Products** item immediately below **Website** in the application
  sidebar. It is a shared Managed Website capability, not a Carolina Barrel Co.
  special case and not a separate billable module.
- Products remain isolated by both `tenant_id` and `tenant_site_id` in the
  existing `website_*` data lane. Operators can create, read, update, safely
  archive, CSV-export, and transactional CSV-import catalog items, including an
  optional wholesale price and product image URL. Archival preserves order
  history and makes product variants unavailable instead of deleting records.
- CSV imports match by normalized handle, accept no more than 1,000 rows, and
  roll the entire file back when a row is invalid. They never read or write
  legacy orders, Shopify catalogs, provider records, or another tenant's site.

## Evergrove Public Booking Page (2026-07-30)

- `https://evergrovesoftware.com/book` is the branded public consultation page for Evergrove Software. It links to John Collins's externally created Google Calendar appointment schedule only when `GOOGLE_BOOKING_URL` contains a valid HTTPS URL.
- When scheduling is not configured, the page fails safely to a direct email option at `john@evergrovesoftware.com`; it never renders an empty or unsafe booking link.
- Google Calendar appointment schedules remain operator-created in the Google Calendar interface. The application only presents the configured public booking URL.

## Managed Website domain isolation and platform-home correction (2026-07-27)

- `theeverbranch.com` is a platform-only public host. A prior Managed Website
  public fallback could treat it as the flagship Modern Forestry tenant and
  render a tenant theme there. The renderer now explicitly excludes the
  canonical public host at `/` and fallback paths; a regression test protects
  that boundary. Tenant sites remain limited to their approved subdomain or
  an explicit active custom-domain record.
- `tenant_site_domains` is additive and tenant-owned. The Website workspace
  exposes a guided domain flow: normalize the customer-owned domain, create a
  unique encrypted TXT proof, verify authoritative DNS, then activate only
  when the published-site, global custom-domain, tenant allowlist, and
  independent activation gate all pass. No registrar credentials are stored;
  verification does not modify DNS or enable a hostname by itself.
- Custom domain rollback is host-local: disabling the domain stops that public
  host without deleting Website snapshots, forms, customer records, orders,
  provider connections, workflows, or unrelated Everbranch services.
- Active external Website hosts are public-render/form-only and use a
  host-local session cookie. App/login, landlord, API, Shopify, webhook, and
  workspace namespaces return 404 there rather than becoming alternate app
  origins.
- Published child pages on an active custom domain use Laravel's final
  fallback only after all explicit routes have precedence. It renders GET/HEAD
  only, requires `managed_website_custom_domain` host context, and resolves an
  exact immutable tenant page; unknown paths and JSON requests return 404,
  while a real route with the wrong method retains 405. This avoids the former
  global GET catch-all, which could shadow later application routes and turn
  unrelated POSTs into 405s.

## Managed Website authenticated origin relay (source candidate, default disabled) (2026-11-14)

- A dedicated ordinary Cloudflare Worker can forward external Website hosts to
  the fixed canonical app HTTPS origin while retaining Full (strict) and the
  existing Forge certificate. A dedicated HMAC key authenticates original host,
  method, exact path/query, body digest and bounded timestamp before routing.
  Generic forwarded-host headers and registration metadata grant no access.
- Only an exact active custom-domain mapping with published/public site and
  current public-access gates may resolve. Relayed routes are explicitly public:
  published pages, own media and read-only shop/product/cart, plus existing
  host-scoped contact POST with normal CSRF. Private authentication/app/API,
  shopper account, provider webhooks and commerce writes fail closed.
- Platform traffic remains unchanged without relay claims. Custom Home ignores
  embedded Shopify query/session dispatch. Customer cookies stay host-local;
  relay fetches and responses cannot share a public app-host cache entry.
- `MANAGED_WEBSITE_RELAY_ENABLED` defaults false and its dedicated secret is
  server-only. Readiness prints booleans, never keys; it cannot establish live
  Worker route/DCV/strict-TLS or owned-domain acceptance. Normal protected
  GitHub/Forge release, matching Worker deployment and real HTTPS smoke remain
  required. See `docs/operations/website-domain-self-service.md` and
  `cloudflare/everbranch-domain-relay/README.md`.

## Managed Website Safety Contract (approved, not enabled) (2026-07-27)

- **Everbranch Managed Website** is the planned default-disabled,
  tenant-scoped Website add-on ($99/month plus $499 setup). It is not a live
  entitlement until verified/audited commercial fulfilment, rollout allowlist,
  host-isolation, publishing, and rollback-drill gates pass.
- V1 uses additive tenant site/page/draft/immutable-version/section/navigation/
  media/redirect/publish-event records. Public sites read only immutable
  snapshots on `<workspace>.theeverbranch.com`; unknown or unverified hosts
  fail closed and existing routes take precedence.
- Modern Forestry's separate Shopify app and Shopify Checkout are explicitly
  excluded. Managed Website must not change or call their routes, UI,
  credentials, checkout, customer account, webhooks, orders, customers,
  rewards, imports, connections, or workflow cursors; Modern Forestry is not a
  pilot.
- Four audited, independent fail-closed controls are required: global
  availability, tenant rollout allowlist, editor/publishing freeze, and public
  rendering disablement for Managed Website hosts. Normal rollback keeps the
  last good public snapshot; security/isolation rollback disables only website
  hosts. See `docs/operations/managed-website-rollback-runbook.md`.
- Website forms remain normal tenant-scoped submissions. They do not create
  customers, send messages, modify marketing audiences, trigger workflows, or
  process commerce. Shopify/Square/Stripe/booking CTAs link to external systems
  of record.

## Rich Website themes and draft preview (2026-07-27)

- Site-wide Website draft/published state is immutable and separate from page
  versions: `tenant_site_versions` owns theme settings, navigation, footer,
  announcement, SEO defaults, source manifests, and optional thumbnail paths.
  A publish moves only the site-local published pointer after copying the
  current draft snapshot. Public rendering therefore cannot pick up unpublished
  menu or styling edits.
- `tenant_site_media` is an additive tenant-owned, public-site-only image
  library. It accepts approved image types only and is resolved server-side;
  private field-service, customer, and workspace files are out of scope.
- The Website editor's desktop/mobile iframe is an authenticated, `no-store`
  edit canvas rendered by the public-site renderer. Canvas clicks select and
  focus the matching individual text, CTA, image, card/FAQ item, or navigation
  control rather than following customer links. A separate
  authenticated, no-store full-site draft preview resolves internal links only
  to owned preview pages and includes a private toolbar back to the exact
  editor page; neither preview can fall through to the Everbranch workspace.
- HVAC Service, Collins Upstate Electric, and Outdoor Elements are complete
  six-page starter packs with structured menus, announcements, banners, FAQs,
  forms, service cards, and original generated starter imagery. Collins content
  remains a draft prepared only by explicit operator action; it is not published.

## Sawyer Naturals Website demo and Pirate Ship spreadsheet bridge (2026-10-01)

- The isolated `feature/sawyer-naturals-demo-2026-10-01` branch prepares a Sawyer Naturals tenant, the requested John admin membership, a sourced retail catalog and bundled imagery, branded public pages/storefront, a site-scoped shopper email-link account and order history, and a default-off tenant-allowlisted Pirate Ship CSV bridge. Sawyer's own user waits for his email.
- Pirate Ship has no public API. The bridge exports paid shipping orders for Pirate Ship spreadsheet upload and imports verified tracking into tenant-owned `website_*` fulfillment/shipment records. Native EasyPost shipping remains a separate option. Shop Pay appears only as a disabled feasibility preview pending merchant Shopify configuration; no live payment, gift card redemption, or unverified apparel variant can be implied.
- `MANAGED_WEBSITE_COMMERCE_PREVIEW_TENANT_IDS` admits an exact tenant to catalog/cart interaction while the global commerce checkout gate remains off. Checkout readiness explicitly fails while `MANAGED_WEBSITE_COMMERCE_ENABLED=false`; do not open global commerce just to demonstrate a bag.
- Live activation follows the existing Managed Website gates, GitHub/Forge release path, merchant content/rights review, verified host, Stripe/tax/webhook/shipping readiness. See `docs/operations/sawyer-naturals-demo-and-pirate-ship.md`.

## Website Commerce and live editor (default-disabled) (2026-07-27)

- Website now has a dedicated full-screen editor route with a Shopify-inspired
  section outline, live desktop/mobile canvas, inspector, drag reorder,
  autosave, page switcher, safe imagery, section visibility, and publish
  controls. HVAC, Collins, and Outdoor Elements start with distinct structured
  page content. It retains Everbranch names/assets and the
  immutable Managed Website version and rollback contract.
- `website_*` records own native Website products, variants, inventory
  movements/reservations, carts, shoppers, orders, payments, fulfillments, and
  signed Stripe event receipts. They are deliberately separate from legacy
  orders, Shopify records, Modern Forestry customer data, rewards, and
  provider connections.
- Merchant checkout is fail-closed: the Website commercial gate, entitlement,
  tenant allowlist, Stripe Connect account, verified webhook policy, and tax
  decision must pass. Physical orders support pickup/manual local delivery.
  Native US-domestic shipping is a separate default-disabled,
  tenant-allowlisted EasyPost pilot: the tenant must own its connection,
  location, and package setup. It is isolated from Modern Forestry shipping
  and legacy orders.
- The separate default-disabled, tenant-allowlisted connected-commerce lane
  supports Shopify, WooCommerce, Squarespace, and Wix mapping reports.
  Provider-specific adapters normalize IDs into encrypted source snapshots;
  they never write native Website, Shopify/Modern Forestry, legacy-order, or
  marketing-eligibility data.
- Sales-channel reporting exposes a tenant-scoped, read-only summary of
  confirmed sources, including native Website payments alongside existing
  provider sales. It never copies Website records into legacy `orders`, merges
  shoppers, or changes Modern Forestry's Shopify checkout/source-of-truth.

## Modern Forestry App Store Customer Login Recovery (2026-07-25)

- Modern Forestry's Headless Customer Account integration is a public
  authorization-code/PKCE client. Production requires its existing
  `SHOPIFY_CUSTOMER_ACCOUNT_CLIENT_ID`; `SHOPIFY_CUSTOMER_ACCOUNT_CLIENT_SECRET`
  remains optional and is used only when an intentionally confidential client
  is configured.
- Shopify discovery may advertise `client_secret_basic` support globally. That
  capability does not make the public Headless client confidential and must not
  make `/auth/config` report `configured=false`.
- Production `/ready` and `config:doctor --env=production` now fail closed when
  the public Customer Account client ID is missing, preventing another
  successful-looking release with App Store customer login disabled.
- Login configuration reads and readiness probes do not mutate customer
  identity, Candle Cash balances or transactions, birthdays, rewards, Shopify
  customers, or customer profile links.

## Operator Alerts and Landlord Branches Preview (2026-07-25)

- `/landlord/branches` is the landlord-only Branch catalog preview. It lets an
  operator select a workspace and inspect the same customer-facing Branch
  catalog payload without mutating billing, module access, or entitlements.
  The route is host-locked to the landlord app, protected by
  `landlord.operator`, and appears as **Branches** in the Everbranch Admin
  sidebar.
- Landlord navigation keeps **Home** pinned first, then sorts the remaining
  Everbranch Admin links alphabetically for scannable operator use. Tenant
  navigation ordering is unchanged.
- `OperatorAlertService` is the single SMS alert gate for agreement acceptance,
  support-ticket, Bud-request, and weekly-snapshot operator texts. It reserves
  an `operator_alert_logs` row before any send, records sent/failed/suppressed
  status, and returns without texting if the reservation/dedupe layer is
  unavailable.
- Operator SMS delivery has no hardcoded destination. Production must set
  `EVERBRANCH_OPERATOR_ALERT_PHONE`; `EVERBRANCH_OPERATOR_ALERT_SMS_ENABLED`
  defaults to enabled only when a phone is explicitly configured and can be set
  false to keep logging without texting.
- The legacy Modern Forestry mobile support-alert phone also has no code
  fallback. It must come from `MODERN_FORESTRY_SUPPORT_ALERT_PHONE` or a
  tenant-saved support-alert setting.
- Alerts must represent real site activity. Sandbox-validation agreements,
  “TEST MODE ONLY” agreements, known fixture tenants, demo/sandbox/test account
  modes, `.test` or localhost request hosts, and test signer email domains are
  suppressed and logged with reasons instead of texting. Repeated identical
  same-tenant/event/message alerts are coalesced for
  `EVERBRANCH_OPERATOR_ALERT_SMS_REPEAT_WINDOW_MINUTES` minutes, default 360.
- Operating details and incident checks live in
  `docs/operations/operator-alert-sms-runbook.md`.

## Canonical Customer Alias Identity Rule (2026-07-24)

- Customer merges retain archived `marketing_profiles` aliases for auditability,
  but tenant-scoped email and phone matching must resolve every match through
  `CanonicalMarketingProfileResolver` before deciding whether an identity is
  unique or ambiguous. Multiple aliases that end at one survivor are one
  customer and must never hide that survivor's storefront rewards balance.
- Multi-level merge chains resolve to their final survivor. Distinct survivors
  remain ambiguous, and broken, cyclic, cross-tenant, or email/phone-conflicting
  chains fail closed to identity review.
- Merge aliases do not own a separate customer balance after consolidation.
  Existing ledgers and balances remain authoritative; this identity rule does
  not authorize a Growave re-import, balance recalculation, or data migration.

## Customer Loop and Bud foundation (2026-08-07)

- Customer Loop is the tenant-scoped, review-first queue for a useful next
  follow-up, review request, email, text, or social draft. Its activities and
  actions are additive Everbranch records; they do not write back to Shopify,
  Modern Forestry, Website Commerce, or marketing-delivery lanes.
- The simple path is template-based. The advanced path is the existing
  drag-and-drop Workflow Studio, which can create an idempotent,
  review-only Customer Loop draft from a supported trigger. No Customer Loop
  action sends or publishes anything.
- Bud Core remains deterministic, included without tenant/operator approval,
  and can read only safe, tenant-scoped workspace summaries and registered
  capabilities. Only the global incident switch can make Core unavailable.
  `BudCapabilityRegistry` is the required handoff point for every new
  user-facing capability.
- Bud AI and speech-to-speech are planned paid tiers, not live external-model
  features: both flags default off, and neither has a provider call, voice
  stream, or bill until its tenant/budget/confirmation contract is released.
- Full architecture and future-tool constraints:
  `docs/architecture/customer-loop-and-bud.md`.

## Workflow Studio v2 (2026-07-24)

- `/workflows` is now an operational workspace with Workflows, Runs,
  Connections, and optional Templates navigation. `/workflows/new` opens an
  unsaved blank canvas and does not create an `automation_workflows` row until
  the first trigger is selected.
- The React/TypeScript Workflow Studio owns the immersive editor experience:
  compact product header, dotted canvas, executable step picker, reorder and
  insertion controls, selected-step inspector, responsive path outline,
  autosave revision feedback, step tests, test runs, publish, pause/resume, and
  truthful run-history links.
- Schema v2 definitions use one trigger plus ordered Action, Filter, Delay, or
  Paths steps. Step and branch identities are stable ULIDs; mappings may read
  only `trigger.output.*` or output from a reachable earlier step. Arbitrary
  code and expression evaluation are not part of the contract. Limits are 100
  total steps, ten branches per Paths step, three nested Paths levels, and
  delays from one minute through 30 days.
- The canonical component registry exposes labels, provider assets,
  configuration and input/output schemas, connection requirements, scopes, and
  test policy without exposing handler classes. The executable launch catalog
  contains native Everbranch customer/job/task triggers and job/email actions,
  Asana/Shopify/Square polling triggers, Google Calendar event upsert, Filter,
  Delay For, Delay Until, and Paths. Unsupported providers and unfinished
  controls cannot create steps.
- Builder JSON endpoints are tenant-scoped for catalog, draft creation/load/save,
  stable-step testing, test runs, publish, pause, resume, held-item discard, and
  run retry. Saves require `draft_revision`; a stale save returns HTTP 409.
  Invalid definitions return field-addressable HTTP 422 errors.
- Published definitions remain immutable. V2 trigger events become durable,
  version-pinned run items before a polling cursor advances. Each item keeps its
  encrypted payload/checkpoint, available time, retry state, current step, and
  branch stack. Per-step action receipts and destination links provide
  idempotency so a retry resumes from the failed step instead of repeating a
  confirmed write.
- `automation:dispatch` runs every minute, while each workflow's `next_run_at`
  preserves its configured polling interval (ten minutes by default). A second
  every-minute queue job releases due delays and retry checkpoints. Retryable
  failures use bounded backoff; uncertain external-send outcomes and paused
  items are held for an explicit operator decision. Runtime-disabled v2
  workflows remain due without advancing their cadence, and already queued
  pending/delayed items are held rather than executed.
- Workflow routes retain the existing `workflow_automations` entitlement,
  tenant membership, and role protections. The additional v2 feature gate is
  enabled for an explicit tenant allowlist, defaulting to Modern Forestry
  tenant `1`. Entitled tenants outside that allowlist retain the compatible v1
  builder; an existing v2 draft becomes read-only rather than entering an
  unavailable service. Connections are resolved inside the active tenant and validated
  for provider, connected state, and declared scopes. Stored execution
  payloads are encrypted; run summaries and errors redact secrets and common
  PII.
- Stable-step tests reconstruct a real trigger sample when browser-held data is
  absent and dry-run only the earlier step IDs referenced by typed mappings.
  Operational pause/resume and held-item responses update status without
  replacing an unsaved local draft.
- Provider connections retain encrypted snapshots of the OAuth client identity
  used at connection time so refreshes use the same credential source even if
  deployment configuration later changes. Native event retention runs daily:
  events are acknowledged only after every relevant published workflow cursor
  has passed them, then removed after a separate grace period.
- Schema-v1 published workflows continue through the legacy runner. Opening one
  in Studio converts only its editable draft; the v1 published version remains
  active until the guarded `automation:promote-legacy-v2` path records three
  matching shadows plus a matching confirmation. Promotion atomically creates
  an immutable v2 version while preserving the source cursor, remapping legacy
  destination links to the v2 action ULID, and retaining the immutable v1
  version and rollback metadata.
- Canonical operations, rollout, rollback, and production smoke procedure:
  `docs/operations/workflow-studio-v2-runbook.md`.

## Accounting Command Center Branch (2026-07-23)

- `accounting_command_center` is a reusable, disabled-by-default,
  `integration_required` Branch for owner/admin accounting review. QuickBooks
  Online remains the ledger source of truth; Shopify and Square supply only
  operational coverage and are never added to QuickBooks revenue.
- The Branch adds tenant-scoped accounting profiles, review-required compliance
  tasks, monthly-close periods/items, revenue rules, debt snapshots, event-source
  import provenance, and audit events. It does not post entries, process payroll,
  file returns, make payments, or write back to QuickBooks.
- `/workspaces/{tenant}/accounting` is financial-access guarded and module gated.
  Members and employees receive neither the page nor accounting payloads.
- `everbranch:prepare-accounting-command-center` applies a reusable preset and
  optionally enables the Branch through ordinary entitlement/module-state
  records. The Modern Forestry preset identifies Google Drive file
  `1V9FAzTg6FA7tzEnGyDQDQ-OYgHqbxiBot9PWlj7txDw` as the preferred event
  profitability source, but keeps its sheet mapping and all tax conclusions
  unverified until reviewed.

## Reusable Field Operations v7 / Everbranch 2.3 (2026-07-22)

- Field-service tasks now keep a backward-compatible primary assignee plus tenant-scoped multi-assignee and task-event records. A shared task has one completion state; handoff replaces responsibility, marks the task `waiting`, records an idempotent event/note, and notifies the new responsible people.
- Mobile Field Service contract v7 and My Day v5 expose canonical `assignees[]`, an assigned-to-me cursor feed, role-filtered mutations, and idempotent Send to Office handoffs to active owner/admin/manager recipients.
- QuickBooks financial documents remain immutable owner-only evidence. Owner/admin Job Drafts provide edit, archive/restore, publish, and link-to-existing workflows with structured customer/address/schedule/crew/external-PM data, while omitting source numbers, private notes, amounts, and balances from the mobile contract.
- Reusable `member_job_visibility=all_operational` is enabled for Collins. Every active Collins employee can browse current and past operational jobs, PM contacts, updates, tasks, and team files; edits, progress, and task completion retain assignment-based authorization.
- PDF drawings upload from Files or Documents with a configurable 50 MiB resumable limit into authenticated tenant/job-scoped storage. The production local-disk path uses two-hour sessions, UUID-keyed idempotent initialization, and ordered 512 KiB JSON chunks that remain below the reverse-proxy body limit. Per-chunk and final SHA-256, exact size, common header/object/xref/startxref/EOF validation on every PDF ingress, bounded safe Ghostscript parsing where configured, a non-cancelable completion lease, job-mutation authorization, bounded active-session/staging quotas, deterministic crash recovery, verified storage cleanup, and scheduled expiry protect durability. Legacy mobile multipart/base64 requests accept one PDF up to 25 MiB. Completed drawings default to team visibility and remain audited; authorized viewers receive a five-minute tenant/asset-bound signed URL so iOS can use byte ranges without buffering the full local PDF. QuickBooks attachments remain owner-only unless deliberately reclassified.
- Job payloads include structured addresses and external PM contacts. Mobile and responsive web offer PM Call/Text, Apple Maps, Google Maps, and Files sections separating Drawings & PDFs from Photos.
- Owner Home and the web Work surface expose Today, Monday-to-now This Week, and calendar-month cash-basis QuickBooks Money In/Money Spent plus Finished Jobs. Snapshots refresh on the queue and disconnected/stale states remain quiet. Financial values never enter employee payloads.
- Onboarding uses explicit `baseline_auto`, `template_recommended`, `integration_required`, `operator_only`, and `internal_only` activation policies. Electrician templates recommend Field Service, Time Tracking, Team Communication, Field Inventory, Fleet, Documents, and QuickBooks; only included baseline modules activate automatically.
- Mobile module bootstrap can enforce role declarations and `min_app_version` when the client reports `X-Everbranch-App-Version`. Everbranch 2.3.0 build 11 is the first client for Field Service contract v7 and consumes canonical `TenantBrandProfile` light/dark branding.
- `php artisan everbranch:prepare-app-review-workspace --password=...` idempotently prepares the fictional, tenant-isolated Apple review workspace. Production execution additionally requires `--force-production`; the password is never printed or committed.

## Independent invoices and job intake (2026-08-04)

- Field Service now treats imported financial documents as a separate,
  owner/admin-only invoice desk. Invoices remain tenant-owned QuickBooks
  records whether linked to a job or not; a manager may create a fully manual
  job, attach selected invoices during intake, or create a job from an invoice
  with customer context prefilled. The import never creates a job solely from
  an invoice link.
- Field job rows lead with homeowner and visible service address. Field Service
  customer lists show customers with a paid invoice in the prior twelve months
  while retaining older records for authorized history; no financial or
  customer history is deleted. Native address suggestions use Google Places
  only when a server-side Places key is configured and otherwise fail quietly
  to normal address entry.

## Operator Structure and Atomic Release Snapshot (2026-07-21)

### System map

- **Platform host:** `app.theeverbranch.com` is the landlord/operator console.
  It is distinct from tenant workspaces even when the same authenticated user
  can switch contexts without logging in again.
- **Tenant boundary:** every tenant-facing read or mutation resolves the active
  tenant from explicit membership and host/session context. Builder/operator
  access for `johncollinsemail@gmail.com` is an explicit membership requirement,
  never an email-based ownership shortcut.
- **Landlord navigation:** Home is the command center; **Workspaces** contains
  the workspace directory and **Transactions**. Transactions is also linked
  directly from Home for fast access. The ledger shows incoming Stripe-confirmed
  payments and outgoing confirmed refunds, itemized by workspace and source.
- **Billing safety:** agreements, versions, acceptances, and payment evidence
  are append-only. Refund requests are explicit, idempotent provider actions;
  they do not alter entitlements merely because a local record changes.
- **Transaction truth:** the landlord ledger reads Payment Intents from the
  configured Stripe account as its primary activity source, including incomplete
  attempts, and caches that read for 30 seconds. If Stripe is unavailable it
  falls back to same-mode, processed signed-webhook receipts while excluding
  sandbox-validation artifacts. “Payments received” includes only succeeded
  intents with a positive provider `amount_received`; displayed local line items
  reconcile to the Stripe-confirmed subtotal.
- **Health contract:** `/up` is liveness. `/ready` boots Laravel, verifies
  required configuration, performs a MySQL query and cache round trip, then
  returns only status and active release ID. It fails closed with HTTP 503.

### Release posture

- Production Forge site: `backstage.theforestrystudio.com` site record on
  server `129.212.138.111`, serving the Everbranch production application.
- Forge zero-downtime releases are enabled. Each release builds in a new
  release directory, uses shared `.env` and `storage`, caches config/views,
  runs compatible migrations, activates atomically, then restarts queues.
  Forge retains prior releases for rollback and checks the public
  `https://app.theeverbranch.com/ready` endpoint after deployment.
- The first verified atomic release activated Forge release `73786709` for
  application commit `933bb5ff60b5b76dcf1118a28e5194d4c79274b3`; `/ready` and
  `/up` both returned HTTP 200 afterward.
- **Automated release state:** direct Forge push deployment is disabled. GitHub
  Actions runs the mandatory test/build gate, then posts to the protected
  `FORGE_DEPLOY_HOOK_URL`; Forge creates and atomically activates the release.
  The first complete automatic run activated Forge release `73789933` for
  commit `c272464230f4c83366f8d57a635ac4c38876c5c8`; `/ready` returned HTTP
  200 with that commit as the active release ID. Routine SSH deployment is
  retired to an explicitly approved emergency-only recovery path.
- **Migration-resume guard:** the dedicated MySQL 8.4 Migration Safety Gate is
  mandatory for pull requests, direct/unverifiable production releases, every
  schema-related release, and the emergency path. A verified non-schema merge
  may reuse the passed PR gate only when its final tree exactly matches the
  reviewed PR tree and the named PR checks passed.
  It rejects edits to released migrations except exact checksum-pinned
  clean-install compatibility repairs, unguarded table creation, generated or
  explicit identifiers over MySQL's 64-character limit, and multi-step
  migrations without a registered durable-partial-state recovery test. It then
  rebuilds the prior commit's schema and rehearses the current upgrade twice.
  The historical marketing import, message-group, Candle Cash override, and
  billing-refund identifiers plus the external-profile composite key are
  pinned to explicit safe definitions with MySQL restart tests; any other edit
  to those migration files fails the checksum. Composite `utf8mb4` keys are
  also linted against MySQL's 3072-byte InnoDB limit.
  No operator may delete production tables to force a retry. The full contract
  lives in `docs/operations/migration-safety-gate.md`.
- **Forge observability:** an optional failure-only diagnostic uses Forge's
  current API to retrieve `latestDeployment` after exact-SHA `/ready`
  verification fails. Its code performs one GET and emits only allowlisted
  commit/status/timestamp fields. It cannot deploy, retry, reset, or edit Forge,
  and `/ready` remains the activation proof. Token creation and minimum read
  scope selection are still an explicit operator configuration step.
- **Default delivery:** completed scoped features merge to `main` and deploy
  through the protected GitHub/Forge path unless John requests review-only
  handling, a release gate fails, or a customer-data/isolation concern requires
  an explicit hold. This never permits a direct or gate-bypassing release.
- **Optimized CI posture:** pull requests run changed-file Pint plus one cached,
  parallel PHP 8.4 build/test gate, and superseded runs cancel automatically.
  PHP 8.5 compatibility runs nightly and whenever dependency/runtime inputs
  change. A `main` deploy proves merge provenance and exact tree identity before
  reusing those named checks; otherwise it rebuilds and reruns the full suite.
  This removes duplicate work without allowing an unreviewed or different tree
  to reach Forge.
- Normal release rules: additive/backward-compatible migrations only; build
  before activation; never use in-place `git reset`, `git clean`, cache clears,
  or public asset replacement as a standard deploy; use an audited emergency
  path only. Major changes later require a low-traffic window and confirmed
  backup.

### Source-of-truth reading order

1. `SYSTEM_SNAPSHOT.md` — current structure and production posture.
2. `README_FOR_AGENTS.md` and `AGENTS.md` — guardrails and implementation
   rules.
3. `docs/operations/forge-atomic-release-runbook.md` — exact Forge release,
   rollback, and verification procedure.
4. Relevant domain runbook under `docs/operations/` or `docs/architecture/`.
5. `docs/ui/UI_SYSTEM.md` and `docs/ui/UI_CHANGELOG.md` before UI changes.

## Agreements and Provider-Neutral Billing Authorization (2026-07-16)

- Everbranch now has tenant-scoped agreements, immutable versions/content hashes, expiring private Evergrove proposal links (no separate password), electronic acceptance evidence, permanent HTML snapshots, subscription authorizations, append-only events, termination/export tracking, and provider-confirmed receipt mirrors.
- `/landlord/agreements` is the canonical landlord management surface. Tenant owners/admins receive read-only `/agreements` “User Agreements” without operator notes, raw IP addresses, user agents, password material, or internal references. Public proposals only resolve on configured Evergrove hosts and fail closed when expired or revoked.
- Front Yard Foods is a client implementation project with no selected Everbranch collection provider. Its agreement separates Shopify store expenses, third-party apps/services, Everbranch one-time setup and monthly service, and Evergrove implementation work. Shopify Basic is $39 month-to-month or $29/month effective annually; Everbranch setup is $299; Launch Partner service is $59 for six cycles; ongoing service is $149 beginning cycle seven; implementation is configurable; out-of-scope work is $50/hour after written approval.
- The Front Yard Foods implementation is phased through discovery/access, Shopify migration, Square/inventory workflow, classes/consultations/bookings, validation/training/launch, and post-launch handoff. Existing Shopify and Stripe rails remain disabled options until an explicit later billing-lane decision; this agreement does not choose one.
- Acceptance records authorization only. Checkout and entitlement activation remain disabled by default. Activation requires the accepted exact version, an approved provider lane, a provider-verified active subscription, and audited fulfillment. Taxes and receipt totals are mirrored from Shopify or Stripe; Everbranch does not calculate or invent provider taxes.
- Landlord direct Stripe invoices now exist for approved Everbranch/Evergrove one-time, milestone, and supplemental charges. They are tenant-scoped, draft-first, separately feature-flagged from proposal Checkout, exclude Shopify and third-party provider expenses, and support explicit email, text-only, or combined delivery choices. Text-only delivery finalizes a non-auto-advancing Stripe invoice to obtain its hosted payment link before using the consent-confirmed SMS path. Provider-confirmed receipt/tax/status evidence remains authoritative, and invoice activity never mutates module access or plan entitlements. Eligible open invoices can receive an idempotent, audited SMS reminder only after an operator confirms billing-text consent; the server re-retrieves Stripe's current open status, positive amount remaining, and HTTPS hosted invoice URL, blocks known opt-outs, and keeps the billing phone encrypted at rest.
- Tenant Team Access is membership-scoped, never a global user directory. It lists only the active tenant's members and tenant-addressed `platform_access` requests, updates pivot roles inline, and removes only the current membership. Wholesale applications are available only inside the configured wholesale tenant's dedicated inbox; generic platform approvals cannot invoke Shopify wholesale synchronization.
- Front Yard Foods termination preserves its Shopify store, Square account, domain, branding, content, and client data. Everbranch access/integrations stop at the effective date, the shared Everbranch App Store application remains listed, and the operational export window is tracked for 30 days.

## Front Yard Foods Scheduling (2026-07-15)

- `class_scheduling` is the reusable Class Scheduling Branch. It owns tenant settings, scheduled classes, capacity, enrollments, reminders, internal calendar/detail views, public fail-closed signup, and mobile contract v2 destinations.
- `everbranch:prepare-front-yard-foods` reuses the canonical slug, prefers open tenant ID 4 with a smallest-open-ID fallback, preserves memberships, grants the demonstration admin, and idempotently seeds fictional customers/classes/jobs/photos. Commercial and module mutations use the audited landlord service.
- Home no longer renders the oversized Field Service Workspace/Open Palette hero. Compact search and operational cards resolve tenant/permission-aware destinations on web and mobile.
- SMS and email delivery are not automatic. Reminders remain scheduled/preview-only until consent, provider readiness, and an explicit send action are verified.

## Project Overview
- Historical ownership wording retained from earlier documentation: Fire Forge Tech is the platform owner. This is not a newly verified legal-entity statement. Use the current map for product branding; do not change legal/payment entities or recorded agreements from marketing copy.
- The Forestry Studio is the flagship tenant, not the architectural center of the platform.
- Flagship customization is allowed, but platform architecture must remain reusable for future tenants.
- This is a Laravel + Shopify integration project
- Laravel backend is the canonical system of truth
- Shopify storefront communicates with Laravel primarily through signed app-proxy endpoints
- Theme repo is separate from backend repo
- Architecture is in single-tenant-to-multi-tenant transition; tenant scaffolding exists in-code and conversion is in progress
- Dual-track product direction is documented in:
  - `docs/architecture/dual-track-product-direction.md`
  - `docs/architecture/operational-multi-tenant-direction.md`
  - `docs/architecture/tenant-entitlements-foundation.md`

## Everbranch Readiness Snapshot (2026-05-21)
- Dual-console switcher pass (2026-06-01): shared operator accounts can now expose explicit cross-host console switches between Everbranch Admin and attached tenant consoles from the canonical app shell. The current rollout includes a deployment migration that grants the requested flagship operator account platform-admin plus Modern Forestry tenant access, while preserving the distinct landlord and tenant host lanes.
- Forms v1 wholesale intake scaffold (2026-06-29): Everbranch now has first-class `form_templates`, `tenant_forms`, and `form_submissions` tables plus provisioning services. The first built-in template is `wholesale_application`, seeded/provisioned to tenant slug `modern-forestry-wholesale`. Wholesale storefront application submits now continue to create the native Shopify customer and `customer_access_requests` record, while also writing a tenant-scoped `form_submissions` row for backend review workflows.
- Base Workspace + Field Service module foundation (2026-07-02): Everbranch now has a direct `base` plan for non-Shopify tenants and a real `field_service` module with tenant-scoped jobs, tasks, materials, photo/file links, and vehicles. Direct blueprint provisioning uses the base plan, and field-service tenants see a clean Work surface instead of Modern Forestry candle-production navigation.
- Collins Electric guided launch and QuickBooks reporting pass (2026-07-13): Collins Electric remains a hand-held launch-partner workspace, not a trial or billing activation. QuickBooks is a shared opt-in beta Branch, not Collins-specific code: onboarding records interest only; an owner/admin entitlement plus tenant-scoped OAuth is required before audit/import commands run. Imports preserve invoices/estimates/payments/purchases/bills/lines/attachments as separate financial documents and use `QuickBooksJobEvidenceClassifier`; a line description alone enters owner review instead of creating a field job. Owner reporting adds unpaid/overdue invoices, mapped supplies, wages with and without Nathan's compensation, contract and combined labor percentages based on P&L Total Income, work billed, completed jobs, customer concentration, quote aging, sync health, and prior-year comparisons. Team members receive operational Reporting and upcoming jobs but no financial cards. The shared Documents Branch stores private tenant assets, multi-job links, searchable tags/text, owner/team visibility, and audited access; the mobile app uses the iOS photo picker to copy selected iCloud photos into Everbranch. The shared Estimator Branch is default-disabled, owner-only, uses reviewed repeated-description candidates, and creates Everbranch drafts with no QuickBooks writes. Payments, write-back, webhooks, CDC, payroll, and SMS remain off. Hourly read-only sync is per-connection opt-in and must pass the Collins dry-run/backup/idempotency/permission rollout gate before activation.
- Collins Field Service usability pass (2026-07-13): Field Service is now the one canonical Work surface for field-service tenants; duplicate `work_core` discovery is hidden and legacy links remain aliases. QuickBooks evidence derives Quote, Active, Needs details, Complete, or History without changing source records or overwriting manual status. Activity older than one year is excluded from current counts/default lists but remains searchable in History. Calendar opens first and includes unscheduled work. Members receive only assigned, participating, task-linked, followed, or mentioned jobs; owner/admin users receive all Collins operations plus separately guarded financial detail. Jobs support participants, tasks, comments, mentions, notification eligibility, authenticated photo/document copies, and compact mobile detail. `collinselectric91@gmail.com` is provisioned as Collins owner; John remains admin with his other workspaces intact. Collins has Estimator enabled in owner-only draft mode with no QuickBooks write-back.
- Everbranch Work 2.0 Collins pilot (2026-07-14): Field Service contract v4 adds computed field readiness, priorities, schedule end/start/cancel/block state, richer task ownership/completion fields, guarded lifecycle transitions, role-aware My Day, in-app unread updates, and dedicated Everbranch APNs delivery. Collins receives the complete `trades` renderer through `field_service` entitlement metadata `experience_version=2`; other tenants stay on their existing Work renderer until separately enabled. Mobile 2.0.0 keeps Home/Work/Search/Account/Branches, opens Collins Work to Calendar, and uses compact Overview/Tasks/Updates/Files job tabs. Web Calendar and job detail consume the same lifecycle/readiness/access services. No parallel WorkOrder, Appointment, universal task, QuickBooks write-back, GPS tracking, unattended iCloud crawl, or live SMS capability was introduced in that release.
- Collins Field Operations v3 reusable upgrade (2026-07-21): additive tenant-scoped records now cover QuickBooks work candidates, job vehicles, timer sessions/breaks, employee invitations, company/job/direct channels and messages, material catalog/load state, and signed asset-upload intents. Mobile bootstrap v3 is server-navigated by role and entitled capability; Field Service contract v5 exposes Current/Potential/Past work, cursor pagination, arbitrary supported sorts, hours, vehicles, materials, clock actions, communication, and candidate review. The web Work grid and native clients share authorization, serializers, and mutation services. Private `WORKSPACE_ASSET_DISK` storage produces durable optimized copies/thumbnails with local-disk fallback during migration. Collins naming is limited to provisioning; runtime messages, assets, exports, and module behavior are tenant branded and reusable.
- Field Operations workforce and tracking foundation (updated 2026-09-05): `time_tracking` supports tenant-scoped assigned shifts, optional enforced clock windows, employee timer-correction requests, manager resolution, audit evidence, and the existing approved-hours CSV handoff only (never payroll/tax calculation or payment). `fleet_tracking` is a separate default-disabled internal add-on with tenant-specific Bouncie OAuth connections, an authorized company-vehicle picker, separate Bouncie van and active-timer phone map pins, 30-day maximum raw retention, owner/admin-only access, policy/counsel/acknowledgement gates, idempotent signed webhook ingestion, and a global kill switch. See `docs/operations/field-operations-location-tracking-runbook.md`; no personal/off-duty tracking, speed scoring, geofence alerts, or automated employment decisions are in V1.
- Green Shield Pest Control demo (2026-08-13): `everbranch:prepare-pest-control-demo` creates an idempotent, tenant-isolated fictional field-operations workspace with an explicitly public demo account, four fictional team members, two fictional vans, 20 varied service jobs, tasks, notes, shifts, fictional job-level income/cost records, a Bouncie-mapped fictional van, and separate fictional location points. Work opens with a seven-day calendar and each job can show an attributed OpenStreetMap-backed fictional route overlay. `/platform/demos/green-shield-pest-control` hosts the matching 30-second self-hosted Remotion tour; its CSRF-protected demo-only POST handoff signs into the isolated fictional account and opens that workspace directly. The fixture is not production evidence and the actual Fleet Tracking page remains behind the global rollout switch and all normal policy gates.
- Work setup and archive refinement (2026-07-23): native Field Service job rows support manager-only swipe-to-reveal Archive, backed by the existing `history` lifecycle state and reversible Reopen action. Computed readiness is presented as neutral, field-specific setup actions instead of a warning. QuickBooks job addresses prefer a usable Ship To address, preserve an existing confirmed job site, and otherwise fall back to transaction billing or imported customer address without changing evidence classification. Uploaded tenant brand marks are served by the application rather than relying on a public-storage symlink, and the workspace-brand hero uses an opaque mark surface.
- Shared dashboard range pass (2026-07-13): tenant dashboard and mobile bootstrap statistics use one range contract (`1d`, `1w`, `1m`, `30d`, `ytd`) with the current calendar month (`1m`) as default. Range filtering applies server-side to the tenant's operational metrics. QuickBooks P&L audit periods remain explicit YTD values and are not silently reinterpreted through the dashboard selector.
- Tenant importer and Workspace Guide isolation pass (2026-07-13): Shopify import runs, mapping exceptions, bundle exceptions, and normalizations now carry direct tenant ownership with legacy backfill from orders/stores. Import banners, history, exception actions, dashboard import metrics, and search use the active tenant rather than the acting user's email or a global count. `/wiki` now requires tenant resolution: Modern Forestry keeps its operating wiki, while Collins and other non-flagship workspaces receive an Everbranch field-work guide and tenant-specific override storage. Multi-workspace switching is covered by cross-tenant regression tests.
- Everbranch is the product/platform brand. Modern Forestry is the flagship tenant and must remain stable.
- Current posture: internal alpha SaaS with strong host, Shopify, module, and guarded billing foundations, but not ready for broad public/client onboarding.
- PR 1 readiness evidence lives in `docs/operations/everbranch-master-readiness-plan.md` and the companion audit docs under `docs/operations/everbranch-*.md`.
- PR 2 brand/navigation ownership evidence lives in `docs/operations/everbranch-route-page-ownership-inventory.md`; shared display labels live in `config/everbranch.php`.
- PR 3 added the first tenant setup status skeleton on `/start` plus landlord onboarding diagnostics visibility. It captures Shopify/Square/CSV/manual import intent, safe module interests, and Android/iOS mobile interest without activating checkout, connector automation, or generic mobile APIs.
- PR 4 added the provisioning bridge from public access requests into `tenant_setup_statuses`; access request approval or matching landlord tenant creation now carries import path, mobile interest, safe module interests, and source notes forward without overwriting existing setup edits.
- PR 5 added the landlord-only intake queue at `/landlord/onboarding/intake` with filters for review status, Shopify connection follow-up, Square/CSV/manual/undecided import paths, mobile interest, and reviewed statuses.
- PR 6 polished tenant-facing `/start` setup guidance so Shopify, Square, CSV/manual, module interests, mobile interest, Everbranch review, next action, and inactive billing/automation/mobile boundaries are clear without adding new workflows.
- PR 7 originally productized display metadata only. The 2026-07-10 mobile foundation now consumes canonical mobile declarations and pricing metadata, but discovery still never activates modules and checkout/lifecycle flags remain guarded off.
- PR 8 added tenant custom module request intake and landlord triage. Requests are discovery/status records only; they do not create modules, install modules, change entitlements, generate quotes/invoices, activate billing, or implement mobile/job/photo/messaging capabilities.
- PR 9 added Shopify App Store readiness evidence in `docs/operations/everbranch-shopify-readiness-audit.md` plus `ShopifyAppStoreReadinessTest`. Canonical Shopify URLs are verified locally; Partner Dashboard values, privacy webhooks, live install/reinstall evidence, and broad scope review remain blockers before App Store review.
- PR 10 added billing/Stripe discovery evidence in `docs/operations/everbranch-billing-readiness-audit.md` plus `BillingStripeDiscoverySafetyTest`. Stripe HTTP integration, hosted checkout/portal routes, webhook ingestion, and fulfillment code exist, but checkout/lifecycle defaults remain disabled. Shopify App Store merchant billing should use Shopify App Pricing/Billing later; Stripe remains a separate direct/custom/non-Shopify lane.
- PR 11 added conservative Shopify privacy webhook readiness for `customers/data_request`, `customers/redact`, and `shop/redact`. Valid HMAC requests create `shopify_privacy_webhook_events` records with payload hashes and minimal summaries, defaulting to manual review required. No destructive customer/shop/tenant deletion or anonymization is automated yet; Partner Dashboard/CLI deployment evidence remains required.
- PR 12 added `docs/operations/shopify-partner-dashboard-evidence-runbook.md` plus `ShopifyPartnerEvidenceRunbookTest`. The runbook documents exact Shopify CLI deploy, Partner Dashboard checklist, dev-store install/reinstall, privacy webhook delivery, app proxy, scope review, privacy manual review, and evidence storage steps. Live external Shopify evidence remains pending until a human operator executes the runbook.
- PR 13 added plan selection without billing. Tenant `/start` captures plan interest, billing lane interest, implementation help interest, and commercial notes as intent only; landlord intake shows and triages that commercial intent. No checkout, billing, subscriptions, quotes, invoices, module installs, or entitlement changes are activated.
- PR 14 added landlord `/landlord/commercial-intent` as an operator-only commercial intent summary and billing lane decision gate. It shows plan/lane grouping, implementation help, custom request counts, Shopify evidence blockers, disabled billing blockers, and review-only commercial updates. No checkout, billing, subscriptions, quotes, invoices, module installs, or entitlement changes are activated.
- PR 15 added Shopify external evidence packet `docs/operations/evidence/shopify/2026-05-21/README.md` and scope/branding decision record `docs/operations/shopify-scope-branding-decision-record.md`. Shopify CLI is present locally, but no app deploy/release, Partner Dashboard verification, dev-store install/reinstall, app proxy, or live privacy webhook delivery evidence was completed. Scope and app name/handle decisions remain pending.
- PR 16 added landlord `/landlord/readiness` as an operator-only self-service readiness dashboard. It summarizes onboarding, intake, modules, custom requests, commercial intent, billing, Shopify app, privacy webhooks, external evidence, mobile, and launch readiness; it does not approve launch or activate billing/modules/mobile.
- PR 17 confirmed the current Shopify Partner/dev dashboard target app is `Modern Forestry Backstage`, handle `modernforestrybackstage`, and dev store `modernforestry.myshopify.com`. Use that app/store for current evidence capture. Everbranch public Shopify app branding remains a later decision.
- PR 18 captured partial external Shopify evidence under `docs/operations/evidence/shopify/2026-05-21/`: read-only `shopify app info` confirms the target app/dev store, app-proxy health works through the Modern Forestry primary storefront, and scope-review evidence is documented. Partner Dashboard screenshots, deploy/release output, dev-store install/reinstall, and live privacy webhook delivery rows remain pending.
- PR 19 prepared the final Shopify operator screenshot pack: `screenshot-manifest.md` and `operator-checklist.md` under `docs/operations/evidence/shopify/2026-05-21/`. It does not complete external evidence, deploy/release Shopify config, trigger webhooks, change scopes, or activate billing.
- PR 20 adds the Everbranch logo asset set and wires Laravel-rendered platform branding to config-backed Everbranch assets. Shopify TOML/Partner app identity remains `Modern Forestry Backstage`; Modern Forestry tenant-specific copy remains preserved.
- Electrician onboarding modal pass: incomplete first-sign-in tenants now land on `/start`, auto-open a branded modal onboarding shell, and complete a shorter electrician-first wizard that only exposes safe visible module choices. The same `/onboarding` contract/store remain canonical, completion now unlocks the workspace when the final blueprint exists, and optional client brand preferences promote display name/logo URL into `tenant_discovery_profiles` on finalize.
- Customer electrician tutorial visibility pass (2026-07-01): the customer/public electrician tutorial exposure is now hidden by default behind `FEATURE_CUSTOMER_ELECTRICIAN_TUTORIAL=false`. Public promo/access-request electrician choices, tenant `/start` electrician onboarding teaser/modal, tenant `/onboarding`, and the tenant `Setup plan` quick action are all suppressed while the flag is off, but the underlying `electrician` template and landlord/internal onboarding tooling remain intact for later restoration.
- Access-surface separation pass: post-login routing now recognizes true `platform_admin` users as landlord operators, completed tenant users land in the tenant app, incomplete tenant users land on `/start`, and demo/sandbox account modes show explicit tenant-app banners. The authenticated blueprint wizard also has a landlord-only `/landlord/onboarding/wizard` entry and no longer presents ambiguous "Set up your tenant" copy.
- Test access/seed pass: `php artisan everbranch:seed-access-surfaces` now creates or updates safe local/staging access records for a platform admin, Modern Forestry tenant admin, Everbranch demo tenant/user, and sandbox tenant/user. Landlord tenant detail pages show a read-only Test Access panel with lane warnings and available test-user emails. Direct impersonation remains deferred; no login bypass or password reset action is active.
- Tenant blueprint foundation pass: landlord `/landlord/tenants/create` can create a tenant with a config-backed business template, operating mode, data source preference, presentation labels, starter module recommendations, setup notes, and next action. Blueprint state is stored in `TenantAccessProfile.metadata.tenant_blueprint` and reflected through existing `tenant_setup_statuses`; `/start` now shows the blueprint so non-Shopify tenants do not read as Shopify-only. Blueprints are planning/setup metadata only and do not install modules, change entitlements, start billing, trigger Shopify OAuth, or automate Square/CSV imports.
- Work management blueprint intent pass: tenant blueprints now capture requested/planned project/work tracking, task management, user assignments, team/client communication, photo/file uploads, mobile field capture, and project/task/assignee/communication/upload labels. These fields are config/service-backed intent only; no Projects, Tasks, Assignments, Comments, Messaging, Photo/File Upload, Mobile Capture, Notification, billing, entitlement, storage, or mobile API workflows are active.
- Blueprint edit/review pass: landlord operators can edit existing tenant blueprints at `/landlord/tenants/{tenant}/blueprint/edit`, update safe profile/work-management fields, and mark blueprints `unreviewed`, `needs_follow_up`, `reviewed`, or `archived`. Review metadata stays in `TenantAccessProfile.metadata.tenant_blueprint`; `blueprint_internal_notes` and `blueprint_next_action` are landlord-only, while tenant `/start` only reflects tenant-facing blueprint/setup guidance.
- Blueprint-driven module catalog alignment pass: `TenantBlueprintModuleRecommendationService` now derives display-only module recommendations from tenant blueprint templates, operating mode, starter modules, setup module interests, and work-management intent. Tenant Module Store, landlord tenant detail, and tenant `/start` show recommended/requested/planned/future/not-active-yet states without creating modules, installing modules, changing entitlements, activating billing, running imports, enabling uploads/messaging, or creating mobile APIs.
- Workflow automation activation pass (2026-06-01): Everbranch now includes a first-party scheduler-driven workflow engine with an Asana -> Google Calendar driver to replace the existing Zapier flow for Modern Forestry. Access is tenant-scoped through the `workflow_automations` module and the default entitlement path is explicitly tied to Modern Forestry tenant `1`, not plan-wide rollout.
- Everbranch brand system and language sweep pass: `config/everbranch.php` now carries Evergrove/Everbranch identity, brand assets, brand tokens, and display-language labels. Public, tenant, landlord, auth/shared, and safe Shopify embedded copy has started moving from generic Backstage and technical terms toward Everbranch, workspace, setup, feature, access, status, and plan-interest language. Shopify Partner/TOML identity remains `Modern Forestry Backstage` / `modernforestrybackstage`; no billing, checkout, deploy, OAuth, scope, module, entitlement, import, mobile, or privacy-deletion behavior was activated.
- Backstage visual-brand retirement pass (2026-07-11): obsolete `public/brand/forestry-backstage-*` assets were removed, Everbranch fallback copy now uses Everbranch instead of Forestry Backstage, and visible account/review/Shopify embedded copy was updated away from Backstage language. This does **not** rename or remove Shopify. The active Modern Forestry Shopify app TOML/Partner identity remains `Modern Forestry Backstage` / `modernforestrybackstage` until the Shopify scope/branding decision record is approved and matching Partner Dashboard evidence is captured.
- Modern Forestry app completion pass (2026-06-19, updated 2026-06-23): tenant `1` now has a Shopify embedded `Edit App` page with draft/publish App Content snapshots, top tabs for Customer Dashboard and Mobile Home editing, a live phone-shaped Mobile Home preview, plus a signed app-proxy customer dashboard at `/shopify/marketing/v1/account` for linked Shopify customer identities. The dashboard shows published copy only, rewards, status, recent orders, Shopify cart reorder handoff, support, privacy, terms, and data request actions. Email/phone lookup remains limited to rewards lookup and does not expose orders/activity.
- Modern Forestry mobile checkout/performance pass (2026-06-29): signed-in checkout now omits non-E.164 buyer phone values before Shopify Storefront Cart buyer identity, product detail is short-cached per handle, and the mobile Home endpoint now serves a local shell or stale cached payload while deferring full Shopify-backed refresh. Home cold-load UX is still a priority until iOS bootstrap fully tolerates stale-while-revalidate behavior and keeps bag/product/shop navigation unblocked.
- Agents must update the relevant README, this snapshot, readiness doc, runbook, or changelog after meaningful work so future agents can trust the current state.
- Shopify remains the flagship integration path, but customer setup must also account for Square, CSV import, manual import, and future connector paths.
- Android and iOS mobile app readiness are product requirements. Modern Forestry customer catalog APIs remain product-specific; generic Everbranch tenant infrastructure now exists under `/api/mobile/v1` and remains in pilot/release-gated status.
- Everbranch mobile contract v2 / app 1.1.0 adds operational Messaging, Customers, tenant-resolved Work, typed Search, Account preferences/device sessions, and authorized landlord triage. Bootstrap uses `branches` while retaining the v1 `modules` alias for one release; billing activation flags are unchanged.
- Everbranch mobile tenant headers resolve audited admin-managed discovery branding, with a tenant-name fallback and Modern Forestry tenant-1 wordmark fallback. Authorized operators switch between isolated tenant and landlord contexts without reauthentication; Landlord Home reports catalog-derived MRR, tenant mix/growth/activity, users, Branch readiness, and triage queues, while tenant Home receives only its own workspace pulse.
- Mobile support tickets are a base tenant capability with threaded tenant replies and a separate audited landlord queue. Landlord navigation is Home, Tenants, Tickets, Reports, and Account, so tenant Work/Branches controls never appear in landlord context.
- Trades mobile Home now reports in-progress jobs, their gross/contract value, distinct working crews, and potential/estimate/quoted jobs from tenant-scoped field data. Branches mobile discovery counts all non-active paths and returns a specific icon plus expandable product language for active and available Branches.
- Checkout and broad billing lifecycle automation remain disabled until readiness gates pass and activation is explicitly requested.
- Grovebud Cloudflare/TLS failures are an external edge/DNS launch blocker and should not be treated as a Laravel runtime behavior fix in readiness PR 1.

## Canonical UI System (2026-03-29)
- A canonical UI/theming source of truth now exists.
- Read before any UI edits:
  - `docs/ui/UI_SYSTEM.md`
  - `docs/ui/UI_CHANGELOG.md`
- Canonical shell ownership remains:
  - `resources/views/layouts/app/sidebar.blade.php` (backstage)
  - `resources/views/components/shopify-embedded-shell.blade.php` + app shell primitives (embedded)

## Current Release State (2026-03-27)

Quick-scan summary for future agents:
- Product shell/commercialization surfaces are implemented:
  - embedded: `/shopify/app`, `/shopify/app/start`, `/shopify/app/plans`, `/shopify/app/integrations`
  - public: `/platform/promo`, `/platform/contact`
  - landlord commercial: `/landlord/commercial` (pricing-first admin layout)
- Diagnostics/operator surfaces are implemented and actively used:
  - customer email timeline provider-context filters + CSV export parity
  - birthday analytics/reporting/export/comparison
  - campaign delivery diagnostics/provider-context summaries
- Integrations surface is intentionally placeholder-first:
  - per-connector setup drawer
  - read-only deterministic status registry metadata
  - entitlement-aware card states (`connected`, `setup_needed`, `locked`, `coming_soon`)
  - no real connector sync/OAuth/jobs/webhooks/API writes from this surface
- Commercialization direction is active with three guarded landlord-only Stripe actions:
  - customer-reference sync
  - subscription-prep metadata sync
  - live subscription reference create/sync (explicit landlord trigger; disabled-by-default config flag)
  - guarded Stripe preflight requires HTTPS for remote `services.stripe.api_base` endpoints (HTTP is loopback-only for local testing on `localhost`/`127.0.0.1`/`::1`)
- Staging validation support for those guarded actions is explicit:
  - required run order + pass/fail matrix: `docs/operations/staging-commercial-uat-runbook.md`
  - required evidence template: `docs/operations/staging-commercial-uat-evidence-template.md`
- Latest repo-side validation status (2026-03-29):
  - real staging landlord operator evidence is attached for a guarded run on tenant `modern-forestry`
  - blocked-run record: `docs/operations/staging-commercial-uat-blocked-run-2026-03-28.md`
  - staging Stripe sandbox + operator follow-up: runtime Stripe auth succeeds and all required recurring lookup-key prices are present/verified (`tier_starter_monthly`, `tier_growth_monthly`, `tier_pro_monthly`, `addon_referrals_monthly`, `addon_sms_monthly`, `addon_additional_channels_monthly`, `addon_bulk_email_marketing_monthly`, `addon_future_niche_modules_monthly`), and the landlord operator account `modernforestryteam@gmail.com` is route-ready
  - tenant-row unblock follow-up (2026-03-29): existing `TenantSeeder` was executed on staging; `/landlord/commercial` now renders one selectable tenant row (`Modern Forestry`, slug `modern-forestry`)
  - guarded run evidence artifacts (2026-03-29): `docs/operations/evidence/2026-03-29/guarded-stripe-run-2026-03-29T16-23-07.524Z/`
  - guarded step outcomes from the real run:
    - step 1 customer sync: `PASS` (`cus_UEpZQoP8cJadrs`)
    - step 2 subscription-prep sync: `PASS` (`eaaddd980cf88b07e7f52f3ce7db5856a7394ff9eb08c602ee87afeb4b6ad563`)
    - step 3 live subscription create/sync: `FAIL` (`Missing email. In order to create invoices that are sent to the customer, the customer must have a valid email.`)
  - full guarded 3-step PASS evidence is still not attached because step 3 failed in real staging execution
  - follow-up commit `9c2502c` (CI assertion alignment after dotenv bootstrap fix) is pushed to `main`
  - local CI-equivalent rerun for this pass:
    - `php -d memory_limit=512M ./vendor/bin/pest` => `845 passed`, `0 failed`
  - GitHub Actions results for commit `9c2502c`:
    - `linter`: `success`
    - `tests`: `success` (`ci (8.4)` and `ci (8.5)` passed)
    - `Deploy Production`: initial `failure` on push, then `success` on rerun `23687500356` after deploy-ops unblock
  - Deploy-ops unblock completed in GitHub `production` environment:
    - configured `DEPLOY_HOST`, `DEPLOY_USER`, `DEPLOY_PORT`, `DEPLOY_PATH`, `DEPLOY_SSH_KEY`
    - corrected server checkout branch at `DEPLOY_PATH` to `main` so workflow `git checkout main` succeeds
  - latest known production rollout for commit `dbf0762` was manual before deploy automation was restored:
    - `ssh forge@129.212.138.111 'bash /home/forge/deploy_backstage.sh'`
    - `curl -sS https://backstage.theforestrystudio.com/up` => `Application up.`
  - manual SSH deploy remains available as fallback, but is no longer the primary required path while deploy secrets stay configured
- Checkout and broad subscription lifecycle mutation flows remain intentionally disabled.
- Public commercial model has been normalized:
  - tiers: `Starter`, `Growth`, `Pro`
  - add-ons: `referrals`, `sms`, `additional_channels`, `bulk_email_marketing`, `future_niche_modules`
  - template library: `Candle`, `Law`, `Landscaping`, `Apparel`, `Generic`
- Tenant-aware direction is established in shell + diagnostics, while full domain tenant isolation remains in progress.
- Landlord/admin Phase 1 host foundation is implemented:
  - global pre-auth host context middleware resolves landlord/tenant/none host mode
  - canonical landlord host target in production is `app.theeverbranch.com` (configurable)
  - canonical tenant host target in production is `<slug>.theeverbranch.com`
  - legacy domains are edge-redirect sources only; runtime host acceptance is canonical-only
  - unknown/unexpected hosts are rejected safely (`404`) with no first-tenant fallback
  - landlord routes are host-locked: `/landlord`, `/landlord/commercial`, `/landlord/tenants`, `/landlord/tenants/{tenant}`
  - landlord directory remains read-only while commercial writes are constrained to safe configuration scope
  - landlord route auth uses dedicated `landlord.operator` middleware (default `admin` role; optional email allowlist) instead of tenant-facing role groups
- Production DNS/TLS verification completed on 2026-03-27:
  - canonical Everbranch cert should cover `theeverbranch.com`, `app.theeverbranch.com`, and `*.theeverbranch.com`
  - legacy domains are redirected at Cloudflare with path/query preservation
  - ACME `_acme-challenge` delegation is CNAME-based and must stay Cloudflare `DNS only`
  - wildcard tenant DNS (`*`) resolves and tenant HTTPS reaches Laravel (`/login` redirects observed)
- Immediate next step is deploy + verify this release, not broad new feature expansion.
- Staging operator UAT runbook for commercialization assignment hardening:
  - `docs/operations/staging-commercial-uat-runbook.md`
- Multi-tenant completion estimate: `45%`.

## Strict Near-Term Execution Order (As of 2026-03-27)
1. Candle Cash verified live and trustworthy for Modern Forestry.
2. Email reliability fixed for launch-critical reward/customer workflows.
3. Only then broader platform expansion.

Do not start yet:
- broad multi-tenant refactors
- Shopify App Store packaging
- speculative AI automation work

## Product Architecture References (2026-03-27 Pass)
- `docs/architecture/business-concept-and-product-architecture.md`
- `docs/architecture/multi-tenant-inventory-2026-03-27.md`
- `docs/architecture/tenant-entitlements-foundation.md`

## Current Shopify Proof-of-Concept Reality
- Working now (proof-of-concept surfaces that must not be weakened):
  - Storefront signed proxy contracts (`/apps/forestry/*`, `/shopify/marketing/v1/*`) via `routes/web.php` + `MarketingShopifyIntegrationController`
  - Embedded Shopify app flows for dashboard/customers/settings/rewards via:
    - `ShopifyEmbeddedAppController`
    - `ShopifyEmbeddedCustomersController`
    - `ShopifyEmbeddedRewardsController`
    - `ShopifyEmbeddedSettingsController`
  - First-party feature systems in active use:
    - Candle Cash
    - birthdays
    - native reviews/comments
    - wishlist
    - canonical marketing identity linking

- Partial/incomplete reality (do not overclaim):
  - Tenant safety remains incomplete across core domains and reporting.
  - Embedded dashboard/customers still require hard tenant-scope auditing in query/service paths.
  - Candle Cash and birthday data models still rely heavily on `marketing_profile_id` joins rather than direct tenant isolation on all domain tables.
  - Multiple embedded tabs are currently placeholder/thin surfaces (`referrals`, `vip`, `notifications`, `activity`, `questions`) and should not be documented as complete modules.

- Documentation truthfulness rule:
  - If documentation claims conflict with implemented routes/controllers/services, trust implementation reality and mark docs as stale.
  - Historical references to packaged Shopify extension-directory architecture should be treated as stale when contradicted by code.
  - Current storefront runtime behavior is heavily delivered through the separate Shopify theme repo sidecar (`modernforestry-live-theme`) plus backend proxy contracts.

## Local Repo Locations
### Backend repo
- Local path: `/Users/johncollins/Code/myapp`
- GitHub remote: `git@github.com:johncollinsgit/TimberLine.git`

### Theme repo
- Local path: `/Users/johncollins/projects/modernforestry-live-theme`

## Deployment Reality
- Production deploy path is GitHub Actions on push to `main`
- Deploy workflow also supports manual `workflow_dispatch`
- Deploy job fail-fast checks `DEPLOY_HOST`, `DEPLOY_USER`, `DEPLOY_PORT`, `DEPLOY_PATH`, and `DEPLOY_SSH_KEY`; missing values will block deploy.
- Current state: those secrets are configured and deploy automation is passing (verified on rerun `23687500356`).
- Manual SSH deploy remains available fallback if Actions deploy is unavailable.
- Server-side deploy pulls from GitHub, not from local branches
- If code is not committed and pushed to `main`, it is not live
- Practical rule: local changes on feature/agent branches are not deployed until merged/pushed to `main`

## Git / Branching Reality
- Codex may be working in dirty trees with unrelated modified/untracked files
- Before making changes:
  1. audit git status
  2. avoid touching unrelated files
  3. make tightly scoped edits
- Always distinguish:
  - local working tree state
  - current branch
  - origin/main deployed state

## Environment Model
- Document env variable names and purpose only
- Never store secret values in this file

### Important backend env concepts
- `APP_ENV` -> environment name
- `APP_URL` -> canonical backend URL
- Shopify app/proxy-related envs may control signed storefront behavior
- Marketing/Growave envs may still exist historically, but Growave API should not be assumed active
- Deployment/runtime verification should always inspect actual server env before assuming behavior

## Authentication / Access Model
### Browser session / login-based access
Use browser-authenticated flows when the user is interacting with:
- Shopify storefront customer session behavior
- Backstage/admin UI
- any flow that depends on cookies, customer login, or admin session state

### Signed app-proxy access
Use signed app-proxy flows for storefront-native integrations such as:
- `/apps/forestry/...`
- `/shopify/marketing/v1/...`
These must pass the existing storefront verification middleware and should reuse the established request-signing pattern.

### OAuth / token-based integrations
OAuth/token-based integrations are only for systems that explicitly require them.
Do not assume OAuth is the right solution for internal/native features.
Historically, third-party systems like Growave used API/OAuth-style access, but current first-party replacements should prefer canonical local data when available.

## Identity Model
- All customer identity flows through `marketing_profiles`
- External/customer identity linkage uses:
  - `customer_external_profiles`
  - `marketing_profile_links`
- No parallel identity systems are allowed
- New features must reuse this identity model, not invent a second one

## Canonical First-Party Systems
### Reviews
- Native review system is canonical
- Core service: `ProductReviewService`
- Storefront/controller integration flows through `MarketingShopifyIntegrationController`

### Rewards
- Native rewards system is Candle Cash
- Do not build parallel loyalty ledgers

### Wishlist
- Canonical table: `marketing_profile_wishlist_items`
- Core service: `MarketingWishlistService`
- CSV importer command: `marketing:import-wishlist-csv`
- Wishlist data is now first-party and canonical

### Rewards + wishlist operational summary
- Tenant-scoped builder: `TenantRewardsWishlistWeeklySummaryService`
- Command: `marketing:send-weekly-rewards-wishlist-summary`
- Modern Forestry schedule: Monday at 08:30 `America/New_York`, delivered to `info@theforestrystudio.com`
- The report reads canonical Candle Cash transactions/redemptions, wishlist items, and storefront telemetry. It contains aggregate operational metrics only and does not mutate customer or Shopify state.
- `Working`, `Needs attention`, and neutral `No activity observed` labels prevent a quiet week from being misreported as an outage.
- Storefront `reward_status_fallback_rendered` telemetry is accepted by the existing rewards-event endpoint so widget fallback usage appears in the report.
- Operator runbook: `docs/operations/rewards-wishlist-weekly-summary.md`

### Analytics / segmentation
- Analytics: `MarketingProfileAnalyticsService`
- Segments: `MarketingSegmentEvaluator`

### Email delivery reporting context
- Canonical delivery table: `marketing_email_deliveries`.
- Provider resolution/readiness context is stamped into delivery metadata and now surfaced directly in:
  - birthday analytics + exports
  - campaign delivery diagnostics
  - customer email timeline diagnostics (`marketing.customers.show`)
- Canonical derivation service:
  - `app/Services/Marketing/MarketingEmailDeliveryProviderContext.php`
- Customer timeline rows include operator-facing provider context labels (tenant-configured/fallback/unsupported/incomplete/legacy) and provider-context summary counts.
- Customer timeline supports optional provider-context filters:
  - `provider_resolution_source` (`tenant`, `fallback`, `none`, `unknown`)
  - `provider_readiness_status` (`ready`, `unsupported`, `incomplete`, `error`, `not_configured`, `unknown`)
- Customer timeline CSV export route:
  - `marketing.customers.email-deliveries.export`
  - `/marketing/customers/{marketingProfile}/email-deliveries/export`
  - export uses the same active provider-context filters as the timeline view
- Legacy rows without provider-context metadata remain visible as `unknown`/legacy context (no fabricated mapping).
- Reference: `docs/architecture/birthday-provider-context-reporting.md`.

### Operational Domain Boundary Guidance
- Cross-domain boundary guidance for future implementation runs lives in:
  - `docs/architecture/operational-multi-tenant-direction.md`
- Use it to decide whether a requested change belongs to:
  - tenant/platform infrastructure
  - reusable operational workflow infrastructure
  - candle-specific domain logic
- Current documented stance:
  - email + birthday/lifecycle messaging are established tenant-aware directions
  - customer domain is tenant-scoped and should remain reusable beyond campaign-specific flows
  - inventory/order ops currently include reusable primitives but remain partially candle-shaped
  - avoid premature generalization of candle manufacturing assumptions

## Storefront Architecture
- Storefront uses signed endpoints, not random ad hoc AJAX contracts
- Primary controller: `MarketingShopifyIntegrationController`
- Verification middleware must remain in the request path
- Reuse the existing signed storefront pattern for new customer-facing features

## Theme Architecture
- Theme repo is separate from backend repo
- Native review and wishlist UX were built in the theme repo with flag-based cutover
- Theme runtime should suppress duplicate Growave UI when native mode is enabled
- Any storefront widget replacement work must check both:
  - backend contract availability
  - theme runtime/rendering path

### Rewards Sidecar Snapshot
- `/pages/rewards` storefront UX currently runs through theme-side runtime files:
  - `/Users/johncollins/projects/modernforestry-live-theme/assets/forestry-rewards.js`
  - `/Users/johncollins/projects/modernforestry-live-theme/assets/forestry-rewards.css`
- Current sidecar status:
  - theme selector moved behind compact top-right toggle/panel
  - top summary/status clutter removed
  - birthday reward + birthday intake combined into one expandable card
  - reward opportunity cards collapsed by default with accessible toggles
  - task/reward history sections removed from the page UI
  - responsive hierarchy/spacing polish for mobile + desktop

## Data Principles
- Canonical tables only
- No shadow systems
- No parallel identity stacks
- Preserve provenance where relevant:
  - provider
  - integration
  - source
  - source_surface
  - source_ref
  - raw_payload
- Prefer idempotent writes and upsert-style behavior
- Prefer using local canonical data over third-party API calls when data already exists in the system

## Wishlist Import Reality
- CSV import path exists for wishlist continuity
- Import command: `marketing:import-wishlist-csv`
- A verified import run produced:
  - total_rows=233
  - imported=110
  - skipped_guest_rows=123
  - missing_profile=0
  - missing_product=0
  - errors=0
- Verified outputs included:
  - customer admin visibility
  - storefront wishlist status correctness
  - analytics/segment availability

## Growave Replacement Status
### Replaced
- Reviews
- Rewards
- Wishlist
- Birthday-related native marketing replacement

### Verify before touching
Potential remaining Growave-adjacent areas may include:
- referral behavior
- VIP tier behavior
- social login
- any lingering theme embed/app block behavior

Do not assume Growave is fully gone just because core review/wishlist/reward flows were replaced.
Always audit actual runtime/theme/backend usage before removal.

## Operational Guidance for Future Agents
Before building anything:
1. audit existing services, models, routes, migrations, commands, and views
2. reuse existing architecture
3. check whether the behavior belongs in backend repo, theme repo, or both
4. confirm deploy path to determine what is actually live
5. avoid creating parallel systems

## Feature Packaging Doctrine

- Prefer domain-neutral platform nouns, config keys, service names, and data models unless the requirement is truly tenant-specific.
- Shared business logic should remain in canonical backend services/contracts.
- Tenant-specific structure, labels, ordering, visibility, and workflow composition should be configurable where practical.
- Purchasable add-ons must be tenant-scoped, billing-aware, and configurable without per-tenant forks.

## Required Before Implementation (Hard Gate)

Do not implement a feature until all of the following are explicitly written:
- Classification: core platform capability / tenant configuration option / purchasable add-on / temporary tenant-specific override
- Tenant scope: what varies per tenant
- Entitlement/billing model: if applicable
- Canonical services/contracts reused
- Whether it works for a non-Forestry tenant without code changes

If this is not defined, stop and define it before coding.

## Forestry Bias Warning

- The Forestry Studio is the flagship tenant, but it is not the architectural center of the platform.
- Do not assume Forestry structure, naming, or UX is globally correct.
- Do not encode Forestry-specific language into platform models, services, config keys, or data models.
- Do not skip tenant abstraction "just for now."
- If a feature works for Forestry but not for a generic tenant, redesign the abstraction before implementing.

## Override -> Platform Graduation Rule

- Evaluate every tenant-specific override for promotion into:
  1. a tenant configuration option, or
  2. a shared add-on module.
- Do not let overrides accumulate as permanent parallel logic.
- Document the expected graduation path when creating an override.

## Storefront Sidecar Boundary (Strict)

- Theme-side JS/CSS may render UI, trigger actions, and consume backend responses.
- Theme-side JS/CSS must not implement business logic.
- Theme-side JS/CSS must not perform validation that diverges from backend rules.
- Theme-side JS/CSS must not create parallel state systems.
- Backend remains the single source of truth.

## Add-On Module Requirements

Every add-on must explicitly define:
- Canonical data ownership
- Tenant scope boundary
- Entitlement/billing check
- Admin configuration surface
- Storefront interaction surface
- Integration points (`API`, app proxy, theme, etc.)
- Canonical services/contracts reused

Add-ons are attachable capabilities, not isolated systems or feature flags.

Add-on implementation rules:
- Reuse canonical identity (`marketing_profiles`, `customer_external_profiles`, `marketing_profile_links`) and existing sync pipelines.
- Reuse existing signed storefront/app-proxy contracts before adding new surfaces.
- Gate availability by tenant-scoped feature/billing state, not by hardcoded tenant assumptions.
- Prefer one shared module architecture with tenant-level configuration over per-tenant forks.

## Productization Principle

- Evaluate every feature built for The Forestry Studio as a future product for other tenants.
- Build for Forestry, but name, structure, and scope features so they can be reused or sold without architectural rework.

## Customization Ladder (Implementation Order)

Use this order for feature work:
1. Tenant content/config only
2. Tenant UI/theme composition
3. Shared module option
4. Shared module extension
5. Tenant-specific override
6. New bespoke code path (last resort only)

Do not skip upward on this ladder without documenting why the simpler level was insufficient.

## Current Priority TODOs
### Do Now — Candle Cash Launch-Critical Verification
- [ ] Verify Candle Cash is visibly working on the live storefront and in the Laravel admin/backstage system (no date assumptions)
- [ ] Confirm the full customer-facing reward loop is functioning end to end:
  - earn behavior occurs
  - reward state updates correctly
  - customer-visible storefront state is accurate
  - admin/backstage visibility reflects the same truth
- [ ] Keep Growave-replacement parity in place for the launch-critical features already being replaced, so the program can be observed working in a real customer flow

### Current execution priority
- [ ] Finish/verify the launch-critical Candle Cash flow before expanding scope
- [ ] Prioritize operational visibility over new feature invention
- [ ] Prefer concrete verification of live behavior over additional architecture changes

### Do Next — Email Reliability Immediately After Candle Cash Launch
- [ ] Get email working correctly
- [ ] Audit the current email flow end to end:
  - what sends
  - what triggers sends
  - what provider/config is in use
  - where failures or gaps exist
- [ ] Make email operational enough to support the customer/reward workflow after launch

### Do Later — Platform Expansion (Important, Not Current Focus)
- [ ] Expand beyond Shopify into a general small-business operating system
- [ ] Support in-person onboarding for non-Shopify clients
- [ ] Allow flexible data models per business type (example: lawn care company storing customer, property photos, service history, plants installed/materials used)
- [ ] Ensure the system can adapt to different verticals without creating separate systems per industry
- [ ] Keep Laravel backend as the canonical system of truth across all verticals

## Scope Discipline
### Do Not Start Yet
- [ ] Do not start broad multi-tenant refactors yet
- [ ] Do not start Shopify App Store packaging yet
- [ ] Do not expand into speculative AI automation work yet

### Working rules
- [ ] Stay inside the current priority scope unless explicitly told otherwise
- [ ] Reuse existing Candle Cash / marketing / identity architecture before creating anything new

### Operating principle
- [ ] The immediate business goal is not abstract architecture progress
- [ ] The immediate goal is a working, visible, revenue-adjacent customer system across:
  - storefront
  - admin/backstage
  - email follow-through

## Multi-Tenant Transition Map
### 1. Tenant-aware foundations already present
- Tenant schema and membership scaffolding:
  - `database/migrations/2026_02_04_031802_create_tenants_table.php`
  - `database/migrations/2026_03_27_090000_create_tenant_user_table.php`
- Tenant scope added to Shopify + identity surfaces:
  - `database/migrations/2026_03_26_090000_add_tenant_scope_to_shopify_and_marketing_identity_tables.php`
  - Adds `tenant_id`/FK/indexes to `shopify_stores`, `marketing_profiles`, `marketing_profile_links`, `customer_external_profiles`, `marketing_consent_requests`, `marketing_consent_events`, `marketing_storefront_events`
- Tenant-scoped model helper:
  - `app/Models/Concerns/HasTenantScope.php` (`forTenantId` / `forTenant`)
- Core tenant-aware models already using `HasTenantScope` include:
  - `MarketingProfile`, `MarketingProfileLink`, `CustomerExternalProfile`, `MarketingProfileWishlistItem`, `ShopifyStore`, `MarketingConsentRequest`, `MarketingConsentEvent`, `MarketingStorefrontEvent`
- Tenant context services:
  - `app/Services/Tenancy/TenantResolver.php`
  - `app/Services/Tenancy/AuthenticatedTenantContextResolver.php`
  - Tenant-scoped Team Access screens treat a resolved tenant hostname as
    authoritative over a stale shared-session workspace selection; they must
    never render one workspace's data inside another workspace's branded shell.
- Tenant middleware + registration:
  - `app/Http/Middleware/EnsureTenantAccess.php`
  - `bootstrap/app.php` middleware aliases for `tenant.access` and `marketing.storefront.verify`
- Route-level tenant gates are present in key marketing areas:
  - `routes/web.php` (`tenant.access` groups and signed storefront route middleware)

### 2. Canonical systems that must become tenant-safe
- `marketing_profiles` + linked identity tables:
  - Tenant columns/scopes exist, but any raw `DB::table(...)` paths must still be explicitly tenant-filtered
- Wishlist:
  - Table includes `tenant_id` (`marketing_profile_wishlist_items` migration)
  - `MarketingWishlistService`, `MarketingImportWishlistCsv`, and `GrowaveWishlistBackfillService` pass/use tenant context
- Reviews:
  - `marketing_review_histories` / `marketing_review_summaries` do not have a direct `tenant_id` column
  - Isolation currently relies on `marketing_profile_id` and/or `store_key` paths in review flows
- Rewards / Candle Cash:
  - Core Candle Cash tables are keyed by `marketing_profile_id`; no direct tenant column on reward/task/ledger tables
  - Reward/task config is stored in shared `marketing_settings` keys
- Imports/exports:
  - Some importers are tenant-aware (`marketing:import-wishlist-csv`, Growave wishlist backfill path)
  - Other sync/import paths should be audited per command for explicit tenant boundary controls (`marketing:sync-profiles`, replacement review import)
- Segmentation / analytics:
  - `MarketingSegmentEvaluator` has no explicit tenant logic
  - `MarketingProfileAnalyticsService` is mostly profile-scoped; tenant filtering is explicit for wishlist metrics only
- Storefront signed endpoints:
  - Signed routes are guarded by `marketing.storefront.verify`
  - Tenant/store context resolution runs in `MarketingShopifyIntegrationController` via `TenantResolver`
- Admin/backstage views and queries:
  - Only some marketing routes are behind `tenant.access`; many marketing/birthday/admin pages require explicit query-level tenant audit
- Shopify store context mapping:
  - Tenant mapping is driven by `shopify_stores.store_key -> tenant_id` through `TenantResolver`
  - Webhook and embedded controllers depend on this mapping

### 3. Known risk categories
- Queries missing tenant filters (especially raw query-builder and report-style aggregations)
- Jobs/queues missing tenant context propagation (constructor payload + downstream query scope)
- Webhook handling without tenant resolution before dispatch
- Cache keys lacking tenant namespace (global keys can mix tenant-visible results)
- Imports/backfills that can cross tenant boundaries when source filters are broad
- Admin reports/pages that read global data accidentally
- Theme/storefront requests resolving to the wrong store/tenant context

### 4. Files and classes to inspect first for tenant work
- `app/Services/Tenancy/TenantResolver.php`
- `app/Services/Tenancy/AuthenticatedTenantContextResolver.php`
- `app/Http/Middleware/EnsureTenantAccess.php`
- `app/Models/Concerns/HasTenantScope.php`
- `database/migrations/2026_03_26_090000_add_tenant_scope_to_shopify_and_marketing_identity_tables.php`
- `routes/web.php`
- `app/Http/Controllers/Marketing/MarketingShopifyIntegrationController.php`
- `app/Http/Controllers/ShopifyWebhookController.php`
- `app/Services/Marketing/MarketingProfileSyncService.php`
- `app/Services/Marketing/MarketingWishlistService.php`
- `app/Services/Marketing/ProductReviewService.php`
- `app/Services/Marketing/CandleCashService.php`
- `app/Services/Shopify/ShopifyEmbeddedCustomersGridService.php`

### 5. Practical rules for future agents
- Do not add new global tables when the domain is tenant-scoped in current architecture
- Do not assume `store_key` alone is sufficient isolation; resolve/verify tenant context explicitly
- Do not add jobs, events, or importers without explicit tenant context in payload + query paths
- Prefer model scopes (`forTenantId`) or equivalent tenant predicates for every data path touching shared tables
- Verify both backend and theme/storefront implications for customer-facing endpoints and tenant/store resolution
- Treat cache keys, reporting queries, and backfills as tenant-boundary-sensitive by default

## Development Philosophy
1. Audit before building
2. Reuse before inventing
3. Keep canonical tables canonical
4. Minimize blast radius
5. Prefer structural guarantees over conventions
6. Distinguish local state from deployed state
7. Never assume OAuth/browser/app-proxy are interchangeable

## Repo-Backed Precision Notes
- Deploy path includes both `push` to `main` and manual `workflow_dispatch` in `.github/workflows/deploy.yml`
- Multi-tenant conversion is already in-progress in code (`tenants` tables/services, tenant middleware/routes, tenant-scoped identity fields)

Keep this file updated as the architecture evolves.

## Customer Operating System (Revenue Engine Model)

This system is not just a Shopify integration. It is a customer operating system designed to:
- track behavior
- influence decisions
- convert intent into purchases over time

Think of this system as a "robot with arms":
- the backend = brain (data + decisions)
- each capability = an arm (input, influence, conversion, communication)

### System Brain (Canonical Core)
- `marketing_profiles` (identity)
- `MarketingProfileAnalyticsService` (behavior analysis)
- `MarketingSegmentEvaluator` (targeting logic)
- Candle Cash system (reward ledger + incentives)
- marketing events tables (behavior tracking)

This layer stores memory and enables decision-making.

---

### Arms: System Capabilities

#### 1. Capture Arms (Data Intake)
- Orders (Shopify integration)
- Reviews (native review system)
- Wishlist (native system via `marketing_profile_wishlist_items`)
- Customer identity (marketing_profiles)

Partial / missing:
- Email engagement tracking
- SMS engagement tracking
- Browsing/session behavior tracking

These determine how intelligent the system can become.

---

#### 2. Influence Arms (Behavior Shaping)
- Candle Cash rewards
- Review incentives
- Wishlist tracking (foundation for intent-based offers)
- Birthday rewards

Missing / not yet automated:
- Wishlist-triggered offers
- Abandoned intent nudges
- Re-engagement campaigns

This layer turns behavior into motivation.

---

#### 3. Communication Arms (Outbound Reach)
Current state:
- Manual and approval-driven email/SMS sending exists (campaigns/direct messaging paths)
- No fully integrated behavioral email automation system
- No fully integrated behavioral SMS automation system
- No trigger-based outreach tied directly to backend events as a complete production loop

This is a critical missing layer.

Without communication, the system observes but does not act.

---

#### 4. Operator Control Arms (Admin Power)
- Backstage customer detail view
- Ability to assign Candle Cash
- Visibility into wishlist and activity

Missing:
- One-click campaign triggers from customer data
- Segment-based outreach tools
- Full customer timeline view

This layer determines how effectively operators can use the system.

---

#### 5. Conversion Arms (Revenue Generation)
Currently working:
- Rewards -> purchase loop (Candle Cash)

Not yet built:
- Wishlist -> discount -> purchase loop
- Segment -> targeted offer -> conversion
- Automated behavior-driven campaigns

This is the primary monetization layer.

---

## Executive Completion Checklist

### Core System
- [x] Canonical identity (`marketing_profiles`)
- [x] Native reviews (Growave replaced)
- [x] Candle Cash rewards system
- [x] Wishlist system (CSV import + canonical table)
- [x] Shopify app-proxy integration
- [x] Customer admin visibility

### Growave Replacement
- [x] Reviews replaced
- [x] Rewards replaced
- [x] Wishlist replaced
- [x] Birthday functionality replaced

Needs verification:
- [ ] Referral system
- [ ] VIP tier system
- [ ] Social login
- [ ] Remaining theme/app embed remnants

### Backend Control
- [x] View customers
- [x] Assign rewards
- [x] View wishlist data

Missing:
- [ ] Trigger actions from data
- [ ] Segment-based tools

### Communication Layer
- [ ] Email automation (behavior-based)
- [ ] SMS automation
- [ ] Triggered outreach system

### AI Layer
- [ ] Decision engine (who to target)
- [ ] Message generation
- [ ] Campaign execution
- [ ] Feedback loop (sale -> behavior update)

---

## Monetization Model (How This Makes Money)

The system should operate as a loop:

1. Detect intent
   - wishlist add
   - repeat product views
   - inactivity

2. Decide action
   - offer discount
   - send reminder
   - wait

3. Execute communication
   - email
   - SMS
   - on-site messaging

4. Observe outcome
   - purchase
   - ignore
   - partial engagement

5. Adapt future behavior

Currently, steps 1 and 4 are partially implemented.
Steps 2 and 3 are largely missing.

---

## AI Decision Layer (Future Direction)

AI sits on top of existing systems and does NOT replace them.

Responsibilities:
- Identify high-intent users
- Choose appropriate actions
- Generate messaging
- Stop or redirect when a sale occurs

Example flow:
- User adds product to wishlist
- AI selects segment
- AI triggers offer
- User purchases
- System stops promotion and shifts to upsell/retention

---

## Strategic Direction

The system is:
- strong in data collection and canonical architecture
- partially complete in incentives (rewards, wishlist)
- weak in communication and automation

Primary next step:
Build the first full conversion loop:
wishlist -> outreach -> purchase -> stop condition

All future work should reinforce:
- automation
- decision-making
- revenue generation

Not just feature expansion.

## Historical Productization Notes (Not Active Scope)

The following App Store/productization notes are historical strategy context only.
They are not the active execution sequence for this release.
Current order remains: Candle Cash verification -> email reliability -> then broader expansion.

This system is evolving from a single-store internal tool into a multi-tenant SaaS application distributed via the Shopify App Store.

---

### Tenant Intake / Onboarding (Future Requirement)

The system must support a fully self-serve onboarding flow for new Shopify stores:

- OAuth-based install via Shopify App Store
- Automatic tenant creation on install
- Store-to-tenant mapping via `shopify_stores.store_key -> tenant_id`
- Initial setup wizard (GUI) to:
  - explain core concepts (rewards, wishlist, reviews)
  - enable/disable features
  - configure incentives (e.g., Candle Cash rules)
- Default configurations for fast activation

Goal:
A random Shopify merchant should be able to:
- install the app
- understand its value quickly
- activate core features without developer involvement

---

### Feature Packaging / Monetization

The system will support tiered pricing based on enabled capabilities.

Example feature tiers:

Core (entry tier):
- Basic rewards (Candle Cash)
- Basic customer tracking
- Limited analytics

Growth:
- Wishlist tracking
- Review incentives
- Segmentation

Pro:
- Advanced segmentation
- Automated campaigns (email/SMS)
- AI-driven targeting and messaging

Enterprise:
- Custom workflows
- advanced analytics
- priority processing / support

Requirements:
- Feature flags must be tenant-scoped
- Billing state must control feature access
- No hardcoded assumptions of feature availability

---

### App Distribution Model

Current:
- Custom/private app tied to a single store

Target:
- Public Shopify App Store app

Implications:
- Must support OAuth install flow
- Must handle multiple independent stores securely
- Must isolate tenant data strictly
- Must support uninstall/reinstall lifecycle
- Must handle webhook registration per store

---

### Security and IP Protection

The system must be treated as proprietary infrastructure.

Requirements:

- Strict tenant data isolation (no cross-tenant leakage)
- All sensitive routes behind authentication or signed verification
- Avoid exposing internal logic in storefront JS beyond what is required
- Validate all inbound requests (Shopify webhooks, app proxy, admin calls)
- Rate-limit sensitive endpoints where applicable
- Audit for:
  - injection vulnerabilities
  - improper authorization checks
  - unsafe raw queries

Code/IP considerations:
- Do not expose proprietary business logic in public endpoints unnecessarily
- Avoid leaking internal scoring/decision logic via API responses
- Treat AI decision logic as protected intellectual property

---

### Strategic Goal

Build a system where:

- multiple Shopify stores can onboard themselves
- each store becomes a tenant
- each tenant can activate features based on pricing tier
- the system drives revenue through:
  - behavior tracking
  - automated incentives
  - AI-driven outreach

This transforms the system into:
A multi-tenant customer operating system distributed as a Shopify app.

---

## Platform Operating Model
### 1. Product vs Custom Work
- Operate in two layers:
  - shared product/platform baseline used across tenants
  - paid, scoped customization layered on top
- Do not treat every client request as a new bespoke system.
- New custom requests should be evaluated for:
  - configuration in existing architecture first
  - reusable module potential second
  - one-off build only when justified and explicitly scoped/priced

### 2. Core Platform Shell
Every tenant should eventually share a common baseline shell with:
- contacts/customers
- identity/profile history
- notes/activity timeline
- messaging/email/text hooks
- rewards/incentives/offers
- uploads/files/images
- tags/segments
- dashboards/admin visibility
- tenant settings/access

This shell is the canonical reusable substrate; vertical modules should attach to it.

### 3. Optional Module Arms
Optional modules should attach to the shared shell per tenant instead of forking architecture.

Examples:
- Shopify customer marketing / rewards / reviews / wishlist
- appointment or service history
- property/job/photo tracking for local service businesses
- intake workflows
- follow-up automation
- reporting/analytics

Rule:
- Different verticals should reuse core identity, timeline, messaging hooks, and admin visibility wherever possible.

Add-on packaging rule (future purchasable apps):
- Treat add-ons as tenant-scoped capabilities/modules, not separate sidecar data systems.
- Add-ons must reuse canonical identity (`marketing_profiles` + existing link tables/services).
- Add-ons should integrate through existing signed storefront/app-proxy patterns when possible.
- Access to add-ons should be controlled by tenant-scoped feature/billing state.
- Avoid per-tenant forks; one module implementation, tenant-level configuration.

### 4. Tenant Onboarding Flow
Intended sales/delivery operating flow:
1. Demo
2. Requirements/discovery
3. Create tenant from baseline shell
4. Configure baseline features before custom coding
5. Add only scoped custom work where needed
6. Review/revise with tenant
7. Set feature/support tier
8. Ongoing monitoring/support via tenant admin analytics

### 5. Customization Rules
- Configuration first, code second
- Reuse canonical architecture (identity/marketing/rewards/storefront patterns)
- Avoid one-off systems unless they can evolve into reusable modules
- Scope and price custom work separately from recurring platform access
- Do not let each client become a fresh software project from scratch

### 6. Support and Pricing Model
Commercial structure (no final price table defined here):
- recurring platform fee
- optional setup/onboarding fee
- optional scoped custom build fee
- optional support tier

Pricing alignment rule:
- Prefer pricing parity between Shopify App Store customers and direct local clients unless a deliberate exception is chosen later.

### 7. Near-Term vs Long-Term Execution Order
Near term (do now):
- Candle Cash launch visibility
- email reliability immediately after launch
- visible storefront/admin truth alignment

Medium term (after launch-critical stabilization):
- define reusable tenant shell boundaries clearly
- prepare demo presence / SaaS positioning
- create at least one non-candle demo use case

Long term:
- multi-tenant hardening
- App Store packaging
- broader vertical support
- AI/operator automation

Scope guard:
- This section does not override existing `Current Priority TODOs` or `Scope Discipline`; it contextualizes them.

### 8. Strategic Expansion Beyond Shopify
- Platform direction should include non-Shopify businesses over time.
- Example target use case: lawn/property service business storing:
  - customer
  - property photos
  - service history
  - installed plants/materials
- Laravel backend remains the canonical system of truth across verticals.
- Shopify remains an important arm, not the only future arm.
## Everbranch Mobile Platform Foundation (2026-07-10)

- A separate bundled Capacitor app now exists at `../everbranch-mobile` for iOS and Android under `com.everbranch.app`, with canonical private source at `johncollinsgit/everbranch-mobile`; the Modern Forestry consumer SwiftUI app remains unchanged.
- `/api/mobile/v1` provides membership-scoped workspace bootstrap, module screens/actions, global search, Branches, device sessions, and guarded hosted-billing handoff. Browser Fortify login exchanges a replay-protected, five-minute S256 PKCE code for an expiring/revocable Sanctum device token.
- `TenantMobileModuleRegistry` exposes only finite contract-v1 primitives and only catalog entries marked mobile ready/beta that are enabled by the canonical resolver. Customers, Field Service, Messaging, and Reporting form the pilot; Field Service camera photos are live, tenant-scoped uploads.
- Branches uses canonical module-store services. Canonical plans/add-ons now carry stable purchase keys, pricing, and Stripe lookup metadata; the Stripe webhook also normalizes verified subscription lifecycle events into tenant-scoped purchase rows while retaining existing fulfillment/audit behavior.
- Hosted checkout and lifecycle activation remain guarded off pending payment-reversal evidence, current store-rule review, storefront-region detection, biometric re-entry, push registration, accessibility/device runs, privacy declarations, and pilot approval. This is a testable platform foundation, not an App Store production approval claim.

## Shared QuickBooks Branch + Collins First Use (2026-07-13)

- QuickBooks Online is the first real shared accounting Branch through `QuickBooksConnector`; it is enabled per tenant through the canonical entitlement resolver. Collins is the first use, not a fork.
- Full discovery starts with `php artisan field-service:audit-quickbooks --tenant=collins-electric --full --dry-run`. A non-dry audit stores encrypted source snapshots and aggregate findings without logging raw records.
- Live sync reads Customers, Estimates, Invoices, Items, and attachment metadata into tenant-scoped customers, financial documents/lines, operationally evidenced jobs, source-attributed notes, attachment metadata, and price-book items. Job evidence is limited to QuickBooks job/subcustomers, project references, distinct service addresses, explicit private/customer memos, or service-dated lines. Description-only documents remain owner-searchable review records; service items do not become physical materials.
- The concierge export path remains `php artisan field-service:import-quickbooks FILE --tenant=collins-electric`. API identities use provider/type/external ID, and repeated live syncs must prove stable row counts with no duplicates.
- This is read/import only. It does not write back to QuickBooks, enable payments/billing, schedule recurring sync, activate Estimator/payroll, or activate SMS/reminder sending.
- Owner evidence may justify cards for quote backlog, quoted versus invoiced, receivables, completed-work value, supplies/vendor spend, contract labor, wages/payroll percentage, common job templates, and sync health. Do not activate those cards solely from assumptions; use the production audit.

## Collins mobile field workflow refinement (2026-08-04)

- Mobile Current Work hides archived jobs but preserves the underlying job record and its associated operational/accounting evidence. The mobile DELETE route is an archive action, restricted to job managers.
- Work navigation opens to All Current Jobs for admins/managers and My Jobs for field employees, with an explicit switch between the two. QuickBooks invoices never auto-create jobs; they appear as draft-job opportunities in the admin Work screen and at the top of the Invoice Desk, including invoices attached only to a legacy auto-generated invoice job. Existing invoice-created import jobs are excluded immediately from current job, calendar, and My Day responses, then archived by the next sync, preserving history while cleaning Current Jobs. Every job has a dedicated lock-box-code field and plan-document upload area.
- Job clock-in is employee/member-only. Photo capture uses the native camera path. Team channels are newest-first and include server-derived unread counts for the current viewer.
## Managed Website launch-partner agreement (2026-09-06)

- Landlord agreement preparation now includes a tenant-named Managed Website
  template instead of reusing another client's contract. The default schedule
  is $299 onboarding, $89/month for six cycles, and $149/month from cycle seven.
- The immutable agreement spells out the monthly limits: one hosted website and
  address, up to six launch pages, up to three named users, ten client-supplied
  photo/catalog additions or replacements, two consolidated update requests,
  and one reasonable revision round per request. Unused allowances do not roll
  over and excluded work requires separate written approval.
- The pricing explanation positions the offer as a managed, bespoke service:
  the setup fee funds the launch foundation, while monthly service covers the
  licensed platform, hosting/upkeep, hands-on bounded content work, and eligible
  standard platform and AI-assisted improvements. It makes no promise of a
  particular future feature, unlimited AI use, or unbounded custom programming.
- Acceptance authorizes the existing tenant-linked Stripe Checkout subscription
  and six-cycle promotional schedule. It does not charge or activate service
  before the client accepts the exact version and completes provider Checkout.
- `everbranch:prepare-managed-website-agreement` idempotently prepares the
  unsigned tenant draft at those fixed defaults and emits a production-safe
  billing-readiness summary. Its production maintenance workflow requires an
  explicit confirmation input and never sends, accepts, or charges the draft.
- The production Checkout allowlist has a separate confirmation-gated
  maintenance workflow. It preserves and backs up the complete production
  environment, refuses wildcard rollout, adds only one validated tenant slug,
  refreshes cached configuration with rollback on failure, and re-runs the safe
  agreement-readiness report.

## Trajectory private financial planning Branch (2026-09-14)

- Household evidence cards use encrypted `financial_observation` records for
  dated income, draws, employee pay, gross metals proceeds, card balances and
  paid/charged interest. These are non-additive summaries. Personal payoff
  progress requires a complete current total and a dated baseline for the same
  debts. Manual balances remain scoped/audited; Plaid sync readiness is separate
  from new sign-in readiness. See the Trajectory runbook and HouseholdCardsTest.

- `/trajectory` adds isolated household/business spaces, explicit partner sharing
  and links, exact transaction allocations, reviewed imports and reconciliation,
  bill schedules, goals, scenarios, debt estimates, reliance targets, and asset/
  metals tracking. Trajectory is independent of Accounting Command Center.
- Default-disabled pilot access uses the canonical module catalog/entitlements;
  household membership never grants business financial access. Public checkout
  remains closed and pilot preparation creates no charges or provider links.
- Plaid bank synchronization, GoldAPI quotes and existing Twilio delivery are
  adapters requiring provisioned provider access. QuickBooks snapshots remain
  accounting truth; native sales/material evidence is read-only and non-additive.
- The additive twelve-table schema and its MySQL recovery fixture preserve
  records on rollback. Runbook: `docs/operations/trajectory-runbook.md`.
- Real household/Modern Forestry statement reconciliation, production provider
  acceptance and Stripe subscription lifecycle activation remain release gates;
  local fictional data does not establish production readiness.
- Accounts is the single account-management surface: it presents connected bank
  feeds, connection state, manual/imported evidence, and direct Plaid linking.
  Review transactions starts with bounded, user-confirmed bulk suggestions drawn
  from consistent past reviews or unambiguous merchant-title context; ambiguous
  merchants and money movements remain individual review work.

### Trajectory medical sharing (2026-09-14)

- The private household Medical sharing tab tracks ministry needs, provider
  invoices, upfront/installment payments, expected/received shares, and monthly
  contribution matches. Samaritan Ministries and Prisma Health are editable
  form defaults; there is no direct ministry API or automatic submission.
- `MedicalSharingService` uses encrypted records, exact statement matching,
  allocation of consolidated provider payments, reversible classifications, and
  dependency/household guards. Medical costs remain separate from owner income.
- Interest-free provider plans contribute liabilities and stop at payoff;
  received-share reserves reduce available cash and release with payments.
  Expected shares never fund baseline forecasts or increase net worth.

Wholesale application reviewers may use the tenant membership role `wholesale_reviewer`. It authorizes only wholesale application decisions for that tenant and requires active membership; it does not grant a global admin role or platform-access approval. See the wholesale application reliability runbook.

Wholesale reviewer decisions resolve missing Shopify staff emails through verified online token exchange. Match the returned staff ID and verified email before looking up existing tenant reviewer membership; do not trust the store contact email as the acting staff identity.

### Trajectory review reminders (2026-09-17)

Opt-in daily/weekly private email digests now reuse Laravel transactional mail and queues. Accounts exposes recipient-specific controls; digest links select the authorized finance space and review queue. Encrypted audit events hold preferences and serialized delivery claims without a schema migration. See `docs/operations/trajectory-review-email.md` for pilot activation, diagnostics, and rollback.

### Trajectory source coverage (2026-09-18)

Trajectory keeps imported Monarch history only before matching live Plaid coverage. Overlap is excluded from forecasts, totals, and review queues without deleting evidence; reversible encrypted audit events record each account-level operation. The service runs after future Monarch imports and is available through the owner-scoped preview/apply/restore console command.

## Trajectory finance controls — 2026-09-19

- Space-scoped income plans, company selection/account ownership, debt strategy
  comparison, anomaly review, tax evidence readiness, and P&L are implemented by
  `WorkspaceService`, `PlanningService`, `DebtStrategyService`, `AnomalyService`,
  and `TaxReviewService`; UI lives in `resources/js/trajectory/planning.js`.
- Purchase context, reviewed merchant patterns, and business practice are separate
  anomaly signals. Peer statistics are unavailable and never invented.
- Shared Plaid account ownership survives sync; moves require source/destination
  access and connection ownership, and block linked or split records.
- Bud's finance endpoint is scoped deterministic Bud Core. Generative Bud AI and
  empirical category benchmarking are not activated by this release.
- See `docs/operations/trajectory-runbook.md` for setup, limits, and rollback.

## Team message files (2026-10-05)

Mobile conversations support up to five private photos/PDFs per message, 50 MB per file, through bounded 512 KiB chunk uploads. `team_message_attachments` owns these files on the private local disk. Channel access, current workspace membership, uploader ownership, exact checksums and detected MIME are checked server-side. Files become readable only after attachment to a visible message; workspace assets and Modern Forestry commerce are not involved.
## Teams connected operations candidate (2026-10-20)

Default-off Events and reusable Wholesale work areas share `/teams` and `/team`, with area permissions, encrypted per-user provider connections, source projections, review evidence and durable attempts. Workflow navigation groups planning, execution and review. Reusable operational email templates use the existing composer; preview/preparation are separate from sending. The automatic executor currently produces permission-checked Teams Inbox reminders with quiet hours and deduplication. External campaign sequences and live pilot acceptance remain incomplete. See `docs/architecture/everbranch-team-connected-operations.md` and `docs/operations/everbranch-team-connected-operations-runbook.md` before enabling any operations/write/AI/weather flag. Runtime OAuth and source access, real MySQL/Linux checks and protected release gates remain prerequisites. Fictional screenshots are not source-data verification.

## SES migration preparation (2026-10-20)

Read `docs/operations/ses-migration.md`. Existing SES tenant sending is hardened
behind `SES_TENANT_SENDING_ENABLED` and `SES_TENANT_IDS`, independently of SMS.
Claims survive stale delivery saves; unknown outcomes require reconciliation and
cannot blind retry. Signed SNS events require the exact account/region/topic and
tenant/delivery binding. Attempt/cost gates default closed. `email:ses-readiness`
is read-only. SES claims bind the original tenant usage reservation; authenticated
acceptance settles it once without repricing. Zero-rate contracts retain usage
and provider-cost tracking without a customer charge. Review actual billing
exemptions before customer cutover. `email:ses-reconcile-usage` previews internal
settlement recovery; `email:ses-confirm-subscription` previews an encrypted,
authenticated pending SNS confirmation and requires explicit `--confirm`.
AWS account 894665396752/us-east-1 is sandbox on Essentials; theeverbranch.com
and DKIM are verified. Approved simulator resources are being configured.
Platform SMTP remains SendGrid; actual AWS delivery/application event acceptance,
runtime credentials, production access and a separate platform retry/event
contract remain required before completion.

## Enterprise isolated application (source candidate, 2026-10-21)

`apps/enterprise` composes a separate runtime, database/install path, configuration
and private storage over canonical tenant/membership and Teams components.
Default-disabled workspace/request triage/assignment/progress/completion reuses
native work and audit tables with shared graph-level department fences. No retail
deployment, production grants, billing or providers are activated. See
`docs/operations/everbranch-enterprise.md` for boundaries, checks and launch gaps.

October 22 source increment adds separately default-off larger project details,
private resumable attachments/notes, contractor/date/cost planning, record-backed
Ask Everbranch chat and a fake-tested own-mailbox preview/confirmation contract.
No production model/mailbox binding, provider credentials, sends or grants exist.
See `docs/architecture/enterprise-next-slice.md`; tablet checks are browser viewport
simulation, not physical iPad acceptance.
## Enterprise operating workflow source candidate (October 22)

`/projects/workspace` in the separate Enterprise runtime provides a full-screen
React Flow workspace, bounded screen/form design, digest-reviewed activation and
persisted human runs with current authorization. Home/PDF use authorized as-of
facts with explicit coverage. Enterprise's own Vite artifact, encrypted AI usage
reservations and empty native-shaped mailbox DDL preserve the independent
application/database boundary. No credentials, grants, provider calls, sends or
deployment are created. See `docs/architecture/enterprise-workflow-workspace.md`;
real provider/scanner and physical iPad acceptance remain separate gates.

The October 22 Gmail increment adds per-user send-only OAuth code with a dedicated
callback, encrypted token refresh/revocation, exact sender-specific confirmation
and durable no-retry dispatch. It creates no grants or Google credentials and
defaults off. John is the intended first mailbox; the approved $1 total synthetic
AI test budget does not approve credential installation, OAuth consent or real
messages. The later reviewer trial specifies a service sender without reviewer
mailbox access and supersedes that allowance with a $5 shared lifetime cap across
all trial providers; no recipients or credential grants are approved. See
`docs/operations/enterprise-gmail.md` and `docs/operations/enterprise-integrations.md`.
## Ask Everbranch job voice prototype (2026-10-22; default-off source)

See `docs/operations/enterprise-voice-jobs.md`. A scoped read-only operational
job lookup reuses canonical Enterprise task/request access and the existing
browser capture/playback loop. Optional Talk controls expose bounded sessions,
explicit interrupt and typed fallback. No tour/header/fixture integration, paid
provider call, communication send or production activation is included. Shell
integration and physical iPad/iPhone speech acceptance remain pending; fake
browser speech is not live AI or acoustic evidence.
## Reusable service proposals (October 22; draft source, disabled)

`App\Proposals` adds tenant-scoped catalogs/clients/draft templates, owner drafts
and previews, immutable private password publications, scoped review comments
and non-binding exact-selection agreement requests. The regular and Enterprise
owner-lane binding registry and recipient hosts ship empty. No real workspace
is provisioned or bound; no signature/payment/provider activation is included.
See [the architecture and acceptance gates](docs/architecture/reusable-proposals.md).

## Grounded follow-up, reviewer voice and private photos (source only)

Native record-backed answers use current saved building/project/task/member and
Planning permissions. Conversation sends only selected evidence and deterministic
integer currency/basis cost comparisons; full evidence changes invalidate history.
The private reviewer remains a separate closed fictional projection, without a
native User or real-campus grant. Its shared server-workspace seam is a separate
required acceptance step; browser snapshots are not authoritative hosted records.

Private reviewer follow-ups include at most two accepted same-session/evidence
receipts, displayed before each Send. They inherit the earliest ten-minute content
expiry; the final pre-provider read rechecks it. Speech uses that exact text client,
explicit per-turn sharing, Stop/Interrupt and typed fallback. Legitimately unlocked
computers/phones can independently use it; session receipt fences are not a device
allowlist. Persistent memory and server transcription remain out.

Private photos expose only clean-ready, currently authorized discussion-bound
JPEG/PNG bytes, preserving quarantine and unchanged attachment downloads. Nested
viewers retain ticket drafts, placement, focus and scroll; hidden tabs retire bytes
without false access denial, while real permission loss clears controls. Fictional
sample uploads remain quarantined metadata, not fabricated ready thumbnails.

All new behavior stays default-off/source-only until normal CI, explicit immutable
edition/access/comment transition and approved hosted acceptance. Simulated speech,
intercepted endpoints and phone viewports do not prove physical microphone/mobile,
real provider calls or live private-image/scanner readiness. See the reviewer AI
and attachment-gallery runbooks. Keep SES transactional source in its separate
packet; no provider/key/scanner/mail/global routing activation follows from this.


### 2026-10-24 scheduled cleanup source checkpoint

The default-off `proposals:prune-scheduled-workspace` source provides at most one
finite graph page and one comments page under a stable context MySQL advisory
lock. Exact fixed-file/config pins, current real-owner/context/Version checks,
per-kind predecessor lineage, two bounded durable cursors and conservative partial
outcomes retain the existing manual HTTP erasure behavior. See
`docs/operations/proposal-reviewer-workspace-scheduled-cleanup.md`.

The assembled local PHP8.5/SQLite/pure/refusal checks pass31 cases/865 assertions,
with one explicitly skipped actual-MySQL scheduled mutation case. CI-plan3 and
workflow lint pass. These focused checks include current capture configuration
and source-closure integration; prior broad/browser suites were not repeated.
Actual MySQL8.4/PHP8.4 exact-head CI, query/locking behavior and hosted cleanup
remain unverified. No runtime policy/delegation/ENV/cache/job was installed.
Recurring operation needs its own concrete finite-scope human approval and
observed installation; this source checkpoint never supplies that authority.


### 2026-10-24 CI fixture repair checkpoint

The first normal 97dce88e CI run exposed extracted JavaScript fixtures missing
current production declarations/teardown helpers, three PHP test-formatting
failures, a child configuration test missing Composer autoload, and parallel
source-fingerprint interference. The repair changes tests and documentation only.
Original cases and assertions remain. Five added JavaScript cases check actual
native/shared delegation, lifecycle fences and production privacy cleanup helpers;
the exact existing 31-file prepare command passes 230/230 locally, with no skips.

The unchanged locked Pint passes its three corrected tests. Required unused-import
removal and braces accompany whitespace; independent name-resolved whole-AST
proof preserves all 10 test methods, 81 assertion sites, control flow and comments.
The configuration child now loads the same Composer autoloader as its neighboring
fixtures; both original tests pass. No application/configuration behavior changes.

Two source-mutating suites now use a bounded private nonsecret source snapshot.
Real source/module drift still produces the original denials; separate readers
retain unchanged original bytes. Runtime ENV, storage, credentials and sessions
are never copied. Four synchronized two-process checks demonstrate the old race
and its isolation. Root's combined full-class cohort passes 106 tests and 1,623
assertions in four parallel processes on local PHP 8.5/SQLite. This targeted result
does not establish that every original CI failure had the same cause.

Application source, dependencies, formatter rules, workflows, all 23 browser lanes,
parallelism and strict source/access guards remain unchanged. The original general
MySQL recovery job passed; Enterprise-specific MySQL gates were skipped after
prepare failed and remain unverified. Final new-head normal PHP 8.4/MySQL/browser
CI is required. No runtime, publication, provider or deployment action occurred.


### 2026-10-24 fresh formatter and asynchronous test follow-up

Normal 5816 CI passed the 230-case JavaScript transport step, then exposed two
comment-UI waits exhausting 200 `setImmediate` turns in roughly 8–10 ms. The
test-only wait now uses a five-second monotonic deadline and an awaited 1 ms
timer. Every original test body/assertion is unchanged. A controlled 50 ms delay
around genuine WebCrypto reproduces the two CI failures with the old helper;
both pass after correction. All 307 cases of the affected command pass locally
on Node 26.3.1; missing transitions and predicate errors still fail. This does
not substitute for final exact-head Node 22/PHP 8.4/MySQL/browser CI.

The locked formatter's first pass left five comma spaces unfixed; its own cache
masked them. Fresh-cache checking reproduces the failure on local PHP 8.5 too.
The earlier local PASS did not establish fresh final-byte idempotence; that cache
assurance is superseded. Exactly five spaces correct the two tests, preserving
all non-whitespace tokens/comments and the full resolved AST. A new explicit
cache passes both files and another new cache passes the exact 321-file workflow
selection. No formatter rule, test case, application source, dependency, workflow,
parallelism, runtime or provider gate changed. New-head CI remains required.


### 2026-10-24 native MySQL and standalone tour fixture correction

Normal 4a0 CI passed quality, both general jobs (5,321 PHP tests / 48,248
assertions, eight skips) and 20 of 23 browser lanes. Enterprise MySQL exposed a
new unreleased collaboration receipt kind of 26 ASCII characters against the
unchanged released VARCHAR(24). Its sole product correction uses the unique
23-character ent_proposal_ws_cmt_cmd namespace. All store methods, encryption,
source/context/request/digest checks and once-only behavior are unchanged. No
schema/data migration, truncation, old-name fallback or live rename is authorized.
The collaboration class and both names are absent deployed main9a4 source; this
is source provenance, not a live database inventory.

Native test fixtures now order team_work_locks by its actual tenant_id primary
key, compare receipt objects with exact closed keys/types/values independently
of MySQL JSON key placement, and balance only their own Laravel handler layers.
All 200 original assertion sites, workers and refusal guards remain. Handler
observations use PHP8.4-compatible balanced set/restore operations. Native get_*
handler functions arrived in8.5, but the locked autoloader supplied their Symfony
polyfill on8.4; no actual8.4 failure from those names was observed. Real native
MySQL acceptance still requires the final normal CI gate, never local skips.

The standalone public tour fixture resolves exactly three known nested AI-false
expressions, each required once. Its unresolved-Blade/embedded-asset guards and
all existing browser cases remain unchanged; full standalone Chromium and WebKit
checks pass. Product templates and tour JavaScript are unchanged. Five focused
renderer cases and two native units are added to existing CI commands; every
original command, matrix lane and guard remains required.

The old native-WebKit wizard gate failed on hidden Next after a click. Two exact
local unchanged runs passed; an assumed catalog race was not reproduced. No
speculative product/test workaround is added. The repaired-head WebKit gate must
pass. No runtime, provider, publication, merge or deployment action occurred.
## Unified customer commerce direction (October 30; expanded November 13, 2026)

Every tenant should have one canonical customer entry connecting its confirmed
online/in-person purchases and the existing rewards history. This is included
shared capability, with Modern Forestry as the first pilot. Explicit source
associations preserve Website/Shopify/provider identity and order authority;
they do not merge records or grant marketing consent. The implementation plan,
surface inventory, acceptance matrix and truthful launch boundary are in
`docs/architecture/unified-customer-commerce.md`. The phone catalog build and
the separate draft live POS candidate have not established real cross-channel
customer/rewards acceptance.

All existing and future customer-touching apps must reuse that canonical profile
and shared product/preference, event, subscription, Candle Cash/rewards, birthday and marketing-group
evidence. This included capability applies to future retail businesses with their
own tenant-isolated identities and sources. Modern Forestry's current authorities
are Shopify online retail, Square in-person sales, Asana event operations and
Recharge subscriptions. Future Everbranch retail, Pay, Teams and Subscriptions
replace those roles only after reviewed cutovers while retaining the original
canonical customer and historical evidence. Customer discovery/reconciliation
stays in Customers with source provenance; README/app review requirements link
the shared integration/acceptance contract.

Candle Cash uses the existing shared rewards ledger; balances, earning,
redemption, expiry/refund history and tenant program terms follow the canonical
customer. Birthdays use the existing birthday profile, source/capture evidence,
club enrollment and annual reward issuance/redemption cycle. Source refreshes,
alias resolution and app cutovers must not fabricate dates or duplicate awards.
Channel permissions remain independent of rewards and birthday membership.

## Explicit household cash balance sources

Accounts can explicitly link an unconnected manual/Monarch cash snapshot to its
connected cash feed in the same household and currency. Only the household owner
can confirm or unlink a pair. No identity is inferred from names or masks. The
existing account PATCH endpoint accepts replacement_account_id (nullable for
unlink) and the current cash_source_version; stale versions return409. Balance
updates cannot be mixed with a source change.

The encrypted space settings retain the exact pair map and version; encrypted
audit events retain before/after maps and actor. No migration is needed. Existing
settings are merged under the space lock. Historical balances, observations,
transaction allocations and snapshots are untouched. Current cash, net worth and
forecast starting cash exclude only explicitly linked historical balances. The
Accounts list labels each excluded snapshot and retains Activity/Update balance;
unlink restores its current-total inclusion. A disconnected feed retains the
reviewed authority link and its visible last observation; never silently revive
both balances. Unlink before moving either account to another owner.

SourceCoverageReconciliationService is unchanged: transaction supersession and
this balance-only authority control are separate. Unicode mask matching remains
a documented follow-up requiring verified transaction coverage, not a prerequisite
for explicit source selection.

Run CashBalanceSourceTest and the existing Trajectory feature/JS suites before
protected publication; confirm the picker, excluded labels and current totals in
a fictional household. No production evidence belongs in source or fixtures.

## Trajectory household planning candidate (2026-11-04)

The trajectory branch adds monthly decision support, source-labeled metals cash
bridges, recorded-debt payoff comparisons, scoped account actuals, a mobile drawer
and setup/import guide. Business funding requires fresh reviewed inputs and an
unchanged server snapshot. Ask Everbranch reuses existing provider/approval/caps
and explicit versioned budget review. No provider activation, financial action,
public billing or production readiness follows from these source changes. See
`docs/operations/trajectory-runbook.md` for scope, privacy and validation.

## Teams Ask Everbranch entry candidate (2026-11-08 UTC)

The standalone premium Teams sidebar can mount the existing approved workspace
assistant in place through its own lazy loader. Existing AI access, spending and
prepaid-credit authorities remain; setup-only users retain the guarded real link.
Teams event/Asana note context is explicitly excluded pending a separately
authorized source adapter. Fake-provider source/browser tests do not establish
production AI access, funding or physical-device acceptance.


## Retail shipping completion candidate (2026-11-08)

Native shipping setup now saves while rollout is paused, guides tenant readiness,
maintains scoped reusable presets, supports approved USPS/UPS/FedEx services,
and optionally compares up to three measured packages by postage. Paid orders
retain the original account even before the first label. Shared checkout controls
show transit estimates and recover expired rates. Native physical orders have
a private, versioned manual freight quote/booking/invoice evidence workspace;
it does not book trucks or imply authenticated tracking. The read-only
`website:audit-shipping` command exports redacted readiness and cohort costs.
No production gates, credentials or schema are changed. See
`docs/operations/retail-shipping-finish.md` for source tests, commercial gaps,
Carolina Barrel observations, deployment requirements and physical acceptance.
