## Tina Collins Dance & Sign

The public studio for tenant 23 runs on `danceandsigncamp.theeverbranch.com`. Parents sign in using a single-use, 20-minute email link. Opening the email link shows a confirmation screen. Confirming it opens a studio-only family session. Families can also use an existing active, verified Everbranch account with the same email. Only active studio workspace owners, admins and managers can access the roster at `/studio`.

Family requests in `dance_registrations` belong to a tenant-local `dance_families` identity. A request can link to an existing, unambiguous canonical customer in the same tenant using the verified family email. Family contact and dancer details are encrypted. CHEE manages Monday sign-ups and payment directly.

Listed camps accept requests for Tina to review until a studio manager sets a registration cutoff. The cutoff can fall before, on, or after the start date. Submissions stay open through the cutoff day in America/New_York. Undated camps collect expressions of interest.

## Recharge replacement ledger and purchase gateways (October 30; source candidate)

The examined [replacement plan](docs/operations/subscriptions-recharge-replacement.md)
prioritizes supported existing Braintree/Shopify payment methods. A separate
encrypted billing ledger and preview-first operator commands prepare exact
members and retain original billing anchors. Customer purchase history shows
recorded gateway icons with a bounded, metadata-only history refresh. No new
processor collection or replacement activation is implemented by this checkpoint.

## Candle Club member authorization and scent notes (source candidate)

The private Modern Forestry authorization page previews upcoming app features
while retaining exact recurring terms and setup-only card consent. The paired
native update adds private, moderated scent notes through the existing API.
Braintree reuse requires verified merchant/vault access; neither this UI nor a
saved card switches billing. See the [subscription operations](docs/operations/subscriptions-pilot.md).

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

# Everbranch

## Access for agents and maintainers

Read [AGENTS.md](AGENTS.md), [README_FOR_AGENTS.md](README_FOR_AGENTS.md), and the
[Everbranch / GitHub / Shopify access runbook](docs/operations/agent-access.md)
before requesting credentials or browser sign-in. The runbook identifies the
production server, Windows SSH alias, Shopify connector, host verification,
and Forge fallback. Older dated deployment notes below are historical;
the current protected release workflow remains authoritative.

## Development and brand history

Everbranch’s development under the Everbranch name dates back to at least April 2026.
Read the [source-backed history](https://theeverbranch.com/everbranch-history.html)
and [publication standard](docs/operations/everbranch-history.md). This establishes
development under the name, not an exact founding, public launch or first
commercial-use date. March 2026 customer use remains unverified. Older March
headings received naming updates in April and must not be used as founding evidence.

Every retail business using Everbranch has one tenant-owned customer profile
across its branches. Customer references in every existing and future app must
reuse that identity and the shared purchase, product/preference, event,
subscription, Candle Cash/rewards, birthday and marketing-group history. Shared
rewards balances, transactions and annual birthday benefits retain their original
ledger/profile records across apps and source cutovers. Modern Forestry is the first
implementation of this included capability; other businesses keep their own
isolated profiles and source connections. Read the
[universal customer profile standard](docs/architecture/unified-customer-commerce.md)
before building or changing a customer-touching app.

Modern Forestry currently uses **Shopify** for online retail, **Square** for
in-person sales, **Asana** for event operations and **Recharge** for subscriptions.
Future Everbranch retail, Pay, Teams and Subscriptions replace those respective
roles only after reviewed cutovers, while retaining the same canonical customer
and original historical evidence. Customer discovery and reconciliation live in
Customers and feed these apps through shared services.

Ask Everbranch has a separate default-off, source-only voice prototype with
permission-scoped job grounding, replaceable generation, bounded history/cost
reservations, cancellation and exact manual email/SMS draft previews. Fake tests
do not establish live AI, physical speech or message delivery. See the
[voice implementation and owner handoff](docs/operations/enterprise-voice-jobs.md)
and [remaining activation decision](docs/operations/enterprise-voice-live-decision.md).

Read the [current product, setup and release map](docs/operations/everbranch-current-state.md)
for the supported offer, request-to-workspace steps, access/readiness distinctions
and versioned evidence. The last independently verified checkpoint is
`00acdc1b05b04e81356c53601f6a6f653dd6f843` at 2026-10-20 08:58 UTC;
[production readiness](https://app.theeverbranch.com/ready) and protected deployment
evidence identify the actual live release after that observation.

Everbranch Simple is **$499 one-time setup + $299/month** for new offers.
Additional text, email, and AI usage fees may apply. Customers choose included
core branches; Teams, Trajectory and Markets & Makers have separate pricing.
Requests are reviewed before access/billing setup. Existing accepted customer
agreements and subscriptions keep their recorded terms.

The dated implementation and client-specific notes below retain their original
scope. Historical release/offer claims are superseded by the current map; active
customer isolation, provider guardrails and recorded agreements remain in force.
A deployed module or a passing synthetic test does not establish provider,
collection, physical-device or production-backup recovery readiness.

## Workspace setup and settings

The [guided setup and settings map](docs/operations/workspace-settings-and-onboarding.md)
describes saved business profiles, account-private questionnaire drafts, authorized
settings search and record-based progress. Source changes require the normal
protected release before being considered live.

## Markets & Makers management

[Find a market](https://marketsandmakers.com/markets) offers compact rows and a
[map](https://marketsandmakers.com/markets#map) with shared filters. The
[directory guide](docs/markets-and-makers/README.md#market-directory-and-invitations)
covers market-wide review at Travelers Rest, maker notifications and private
one-time invitations.

The [maker workspace guide](docs/markets-and-makers/README.md#managing-products-customers-and-orders)
covers the Shopify-style **Orders**, **Pickups**, **Products**, **Customers** and
**Booth fees** lists, filters, sorting, private order conversations and collector
permissions. Open **Maker desk** to manage your dates, booth assignments, forms
and payments. Organizers use **Vendor desk** for a single event. Shoppers can
open an order to contact each maker separately and authorize a pickup name.
Markets & Makers manages local inventory. Connected variants show Shopify’s
latest online quantities in the maker workspace.
**Shop this market** connects multiple makers to the same dated
pickup and keeps the buyer’s receipt in **Your orders**. The [management console map](docs/architecture/markets-makers-management-console.md)
explains the separate operator reports, maker permissions and fictional preview.
Modern Forestry’s selected retail catalog can be shared for browsing with checkout
off. Makers without Shopify can set up USPS Ground Advantage and Priority Mail
in **Pickup & shipping** and rehearse rates in **Shop setup**. [Shipping labels
and tracking](docs/markets-and-makers/README.md#carrier-and-exception-handling)
use EasyPost. Live postage, checkout, Shopify billing and text delivery have
separate activation checks.

## Company vehicle locator

The Field Service Location Tracker shows selected company vans and their
recorded Bouncie trip paths, with local-date history and per-vehicle health.
See [selected van map operations](docs/operations/collins-fleet-selected-routes.md)
for access boundaries, isolated validation and release checks.

## Tenant mailboxes (staged)

Everbranch Mail now has tenant-scoped shared inboxes and guided domain setup. A Cloudflare quick path can add the ownership record with a zone-scoped token; the direct SMTP/JMAP transport remains gated until a dedicated host passes delivery checks. See [Everbranch mail service rollout](docs/operations/everbranch-mail-service.md).

## Everbranch public marketing site

The platform marketing site is a separate public-only surface with a warm
product-studio visual system. Its Simple access request is the primary
conversion path; plans, demo/start access, contact, and the public module
explorer share its navigation language. This work must never change Modern
Forestry Shopify, embedded apps, tenant sites, customers, orders, rewards, or
workspace behavior. See `docs/operations/public-site-media-runbook.md` before
adding public media or releasing visual changes.

The six industry cards on the home page link to dedicated, fictional examples
for retail, field service, project work, independent studios, professional
practices, and community teams. Every example has a persistent contextual
control bar for returning to Everbranch, changing the business type, and
switching between a simulated customer website and operations workspace. The
four-second Website-to-workspace handoff, customer, work, messaging, email,
and consent-safe text-marketing states are client-side presentation only: they
do not create a tenant,
publish a website, send a campaign or text, access customer records, or call
Managed Website, Shopify, messaging, or marketing APIs.

For public-site changes, run the focused visual and interaction suite with
`npm run test:visual`, the public click audit with
`CLICK_PATH_CONFIG=tests/e2e/click-path-public-routes.json npm run qa:click-path`,
and local Lighthouse collection/assertions following the offer runbook.
`test:lighthouse:public` currently invokes LHCI autorun with temporary public
storage upload; do not use that upload path for private audit evidence.

## Modern Forestry production guard (audit updated 2026-08-06)

The live Everbranch service, storefront search, and retail/wholesale Shopify
imports are healthy. Candle Cash conversion has no detected balance drift, and
the preserved birthday history remains available through the current rewards
flows. A staff-only embedded Shopify launch outage was found and remediated
during the audit: retail now verifies Shopify's signed `admin_theme` and future
scalar launch metadata, and wholesale has its current production app secret.
The source fix and release evidence are documented in
`docs/operations/modern-forestry-production-guard.md`.

The Candle Club subscription workspace is intentionally **pre-cutover**, not
broken: it mirrors the existing active subscription data, but its module state
is setup-needed, billing scheduling is off, and pause/cancel/swap actions are
recorded as staff intents until a separately approved Shopify/Recharge cutover.
Do not mark it configured or enable its scheduler merely to make the interface
look live.

Before a change that can touch Modern Forestry customer data, rewards,
Shopify, storefronts, or embedded navigation, run:

```bash
composer test:modern-forestry
```

The mandatory GitHub production gate runs the full Pest suite, which includes
this focused coverage. The retail and wholesale embedded surfaces remain
fail-closed and cannot cross into one another. Do not mark either staff
embedded surface working until its Shopify Admin launch has been checked after
release.

## Everbranch Managed Website (planned, disabled by default)

**Everbranch Managed Website** is the planned $99/month + $499 setup-fee
tenant add-on for structured small-business websites. It will provide a
tenant-scoped Website editor, immutable publishing/rollback, lead forms, and
an isolated native Website catalog, cart, and Stripe Connect checkout lane.
The editor uses structured theme settings, menus, sections, reusable public-site
images, and a real draft preview rendered by the same code as the public site.
The editing canvas selects and focuses individual content controls rather than
following customer links; the
separate private **Preview site** flow safely tests the saved draft and returns
to the exact editor page.
It never uses an existing Shopify checkout or legacy order system.

The capability is not live until verified/audited commercial fulfilment,
tenant allowlisting, publishing and host-isolation checks, and the documented
rollback drill pass. Modern Forestry's separate Shopify app and Shopify
Checkout are deliberately excluded: no routes, credentials, checkout,
customers, orders, webhooks, rewards, or existing connections may change.
`theeverbranch.com` is always the Everbranch platform site, not a tenant
Website address. Customer custom domains use a separate verification and
activation flow and remain disabled until their tenant and public-host gates
are explicitly enabled.
Read `docs/architecture/managed-website-architecture.md` and the paired
operations/rollback runbooks before implementing or operating the feature.

## Accounting Command Center

Everbranch includes a reusable, disabled-by-default Accounting Command Center
Branch for owner/admin users. It organizes read-only QuickBooks reporting,
operational source coverage, reviewed payroll and debt mappings, accountant
tasks, monthly close, and event-profitability source setup without replacing the
general ledger or writing back to it.

Prepare a tenant setup draft with:

```bash
php artisan everbranch:prepare-accounting-command-center \
  --tenant=modern-forestry \
  --preset=modern-forestry
```

Add `--enable` only after the QuickBooks prerequisite and rollout review are
ready. See `docs/operations/accounting-command-center-rollout.md`.

## Historical structure/release note (2026-07-25; see current checkpoint above)

Everbranch is a Laravel multi-workspace platform. The canonical production
operator surface is `https://app.theeverbranch.com/landlord`; tenant workspaces
remain isolated by explicit membership and selected workspace context.

- **Landlord:** Home, Workspaces (including the itemized Transactions ledger),
  support Tickets, agreements, commercial controls, the read-only Branches
  preview, and operational readiness. Home remains first in the landlord
  sidebar; the remaining landlord links are sorted alphabetically.
- **Tenant workspace:** tenant-scoped navigation, customers, work, agreements,
  messages, branded workspace settings, and enabled Branches. Customers can
  open **Branches** from the primary navigation to compare included, add-on,
  upgrade, and request-only products with canonical pricing.
- **Product discovery:** anonymous visitors can browse the read-only Everbranch
  Module Explorer at `/explore/modules`. It contains only modules marked safe
  for the public surface in `config/module_catalog.php`; its calls to action
  open `/platform/contact?intent=walkthrough` and do not create a demo user,
  demo workspace, or change workspace access.
- **Search:** the tenant and landlord shells share one accessible command-palette
  interaction (`Command/Ctrl + K`) but use separate server coordinators.
  Landlord search covers control-plane workspaces, setup, tickets, Branch
  requests, catalog definitions, and permitted admin actions; it never invokes
  tenant operational search providers.
- **Billing:** Stripe-confirmed agreement and invoice activity is recorded in a
  landlord-only transaction ledger. Refunds are explicit, provider-confirmed,
  idempotent actions; a refund is never inferred from a local status change.
- **Operator alerts:** SMS alerts are sent for real production walkthrough,
  custom Branch, known Branch-access, agreement, and support requests only. The
  alert service reserves an `operator_alert_logs` row before sending, suppresses
  sandbox/test/demo/fake activity, coalesces repeated identical texts, and has
  no hardcoded personal-phone fallback. Configure live delivery explicitly with
  `EVERBRANCH_OPERATOR_ALERT_PHONE`. Legacy Modern Forestry support-alert
  routing also requires explicit env or tenant settings; see
  `docs/operations/operator-alert-sms-runbook.md`.
- **Health:** `/up` is a lightweight liveness endpoint and `/ready` verifies a
  Laravel boot, database query, cache round trip, required configuration, and
  reports the active release identifier.

Read [SYSTEM_SNAPSHOT.md](SYSTEM_SNAPSHOT.md) before broad changes. It is the
short operational map. `README_FOR_AGENTS.md` and `AGENTS.md` contain the
non-negotiable guardrails; `docs/operations/forge-atomic-release-runbook.md`
is the release procedure.

### Production release path

The Forge production site now uses zero-downtime release directories, shared
storage, retained prior releases, and `/ready` health checks. The GitHub
Actions test/build gate is the required gate for `main`; after it passes,
GitHub posts to the protected Forge deploy hook and Forge performs the atomic
release. Direct Forge push-to-deploy remains off so no source push can bypass
the gate. The gate does not treat a hook acknowledgment as release evidence:
it must see `/ready` report the exact requested commit before it succeeds. The
first end-to-end automatic Forge release completed successfully
on 2026-07-21: Forge release `73789933`, commit `c272464…`, `/ready` HTTP 200.
The Collins operations pass was production-verified on 2026-07-21 through
`Deploy Production` run `29856463126`: merged commit
`a99fa84f910cef0545918e23f807e8452e999033`, `/up` HTTP 200, and `/ready`
HTTP 200 reporting that exact release identifier.

Every additive production migration must be restart-safe: Forge can complete
one database DDL statement before a candidate fails, while Laravel has not yet
recorded the migration. Migration-recovery tests reproduce that partial state
so the next protected release resumes rather than retrying an existing table.
Forge API observability is a planned read-only production integration for
linking failed deployment status to GitHub. The failure-only observer is now
implemented and remains inert until its read-scoped token and site identifiers
are configured; it never replaces exact-release `/ready` verification or
authorizes deployment changes.

## Teams workspace rollout (dated implementation notes, 2026-10-20)

The candidate/deployment context here is historical. Use the current map and
protected release evidence to determine the shipped version; existing Teams
rollout, membership and external-write gates remain independent.

Teams shares native authorization and commands across `/teams` and embedded `/team`.
Events and Wholesale add profile-specific workflows, reviewed email templates and
permission-filtered internal reminders. Connections and provider writes remain
independent. See `docs/operations/everbranch-team-connected-operations-runbook.md`.
Use the protected PR/MySQL/Forge path above. After exact-release verification,
the production `Launch approved Teams workspace` maintenance workflow can preview
and apply `team:launch` for an existing approved tenant with an active, verified
owner or administrator; it never changes user memberships or roles. It records entitlement
and area setup without changing subscriptions, preserves existing commercial
fields, and enables only Teams UI/read configuration. It does not create provider
credentials, grant source access or enable external sends, AI or spreadsheet writes.
## Everbranch Direct Stripe Invoices (2026-07-17)

- Status: direct invoices are production-ready pending live gates after an internal paid Stripe sandbox invoice smoke test. Live customer invoicing remains blocked until production secrets, webhook signing, Relay payout verification, tax/accounting approval, production mail, and first-tenant allowlisting pass. Evidence: `docs/operations/evidence/2026-07-17/direct-stripe-invoice-sandbox-smoke.md`.
- Landlord operators can draft tenant-scoped direct invoices from `/landlord/invoices` or `/landlord/tenants/{tenant}/invoices/create` for approved Everbranch service, Evergrove implementation, supplemental work, or milestone charges.
- Direct invoices are separate from accepted-proposal Checkout and from future Shopify App Store billing. Shopify plan costs, Shopify processing charges, taxes collected by Shopify, and third-party app subscriptions must stay informational and must not be entered as Everbranch invoice lines.
- Invoice sending is disabled unless `EVERBRANCH_STRIPE_INVOICING_ENABLED=true`, the tenant slug is allowlisted in `EVERBRANCH_STRIPE_INVOICING_TENANT_SLUGS`, Stripe keys/webhook signing pass `config:doctor`, and the production tax/Relay gates are satisfied for live mode.
- Stripe owns invoice delivery, payment collection, tax calculation when enabled, receipts, refunds, disputes, and payment status. Everbranch mirrors Stripe-confirmed invoice links, receipt links, totals, tax, status, and billing evidence into tenant-scoped records.
- Proposal Checkout reuses tenant-scoped Stripe Customers when the same billing signer is known and asks Stripe to let customers save/remove payment methods. Saved methods make future Checkout or hosted invoice payment easier, but new work still requires a new approved payment action.
- ACH-style invoice payments remain open/processing until Stripe confirms `invoice.paid` or `invoice.payment_succeeded`. Direct invoice payments never grant module access or mutate plan entitlements.
- Focused verification: `php -d memory_limit=512M ./vendor/bin/pest tests/Feature/Billing/DirectStripeInvoiceTest.php tests/Feature/Agreements/AgreementStripePaymentsTest.php tests/Feature/ConfigDoctorTest.php`.

## Front Yard Foods Class Scheduling Demo (2026-07-15)

- Class Scheduling is a reusable tenant-scoped Branch for published classes, capacity, enrollments, reminders, calendar views, attendee navigation, and the fail-closed public signup surface at `/signup/classes/{tenant}`.
- Prepare the Front Yard Foods demonstration idempotently with `php artisan everbranch:prepare-front-yard-foods`. The command reuses slug `front-yard-foods`; otherwise it prefers tenant ID 4 and then the smallest open ID above 4. It preserves memberships while granting `johncollinsemail@gmail.com` tenant-admin access.
- Demo preparation creates fictional customers using reserved test phone
  `5550100101`, sourdough/gardening/preserving/edible-design classes,
  consultation and edible-landscape jobs, and durable job photos with
  source/license metadata. Re-running it does not duplicate records.
- Home uses a compact top search field and clickable operational cards. The old Field Service Workspace hero and Open Palette block are retired across tenants.
- Live SMS/email delivery remains provider-, consent-, and action-gated. Preparation schedules preview reminders only; it never sends automatically. See `docs/front-yard-foods-demo.md` for sources, verification, and release notes.

## Reusable Wholesale Operations + Strict Shopify Surface Isolation (2026-07-15)

- `wholesale_operations` is an included, Module Store-visible Shopify module for eligible plans. It is reusable across tenants, disabled until setup, and has no Modern Forestry tenant allowlist.
- Activation requires a tenant owner/admin to confirm a connected store owned by that tenant as wholesale-only. `shopify_stores.store_role` records `retail`, `wholesale`, or `mixed`; `tenant_wholesale_settings` owns the selected wholesale connection and discovery defaults. Activation writes the configured `tenant_module_states` row and a before/after landlord audit record.
- Embedded wholesale access fails closed unless the signed Shopify store, persisted store owner, `wholesale` role, selected tenant setting, and configured module state all agree. A retail store on the same tenant never reveals the wholesale workspace.
- The verified Shopify store also selects the embedded surface before any `/shopify/app` controller or API runs. Confirmed wholesale stores may use only `/shopify/app/wholesale*`; retail HTML routes redirect to Wholesale Overview and retail APIs or mutations return `403`. Retail and `mixed` stores retain the retail surface and cannot open Wholesale Operations.
- Embedded page contexts are retained per verified store so retail and wholesale Shopify Admin tabs cannot overwrite each other. A `store_key` query value may select only a context already verified in the current server session and never establishes tenant, role, module, or store ownership.
- The Modern Forestry backfill is intentionally narrow: only `s2vscq-rf.myshopify.com` is assigned to tenant slug `modern-forestry` and designated wholesale. The migration does not reassign another tenant's orders, imports, prospects, or other wholesale records.
- `modernforestrywholesale.com`, recognized historical wholesale applications, review workflow, customers, classifications, Places results, and prospect data remain Modern Forestry tenant data. Wholesale applications carry explicit `wholesale_application` provenance; general platform access requests for the same tenant are excluded from the wholesale inbox and decisions. Other tenants see only their own records.
- Prospect scoring and website enrichment use the active tenant discovery profile's brand keywords, product categories, descriptors, and wholesale label. Missing merchandising signals produce neutral retail-fit language. Modern Forestry retains its candle, forest-inspired, Appalachian, gift, and home-fragrance signals.
- Manual suggestion refreshes require an explicit tenant: `php artisan wholesale:suggestions:refresh --tenant=<id-or-slug>`. The scheduler iterates confirmed `tenant_wholesale_settings` instead of assuming Modern Forestry.
- The dedicated wholesale home remains `/shopify/app/wholesale`. Its `<s-app-nav>` emits one `rel="home"` Overview link followed by exactly seven visible sidebar links: Suggestions, Customers, Orders, Follow-Ups, Prospects, Discover, and Applications. Wholesale Customers and Orders use qualified wholesale activity only, including for identities that also buy retail. Subscriptions/Candle Club, Product Options, retail Customers, AI Assistant, Marketing Results, Messages, Rewards, Edit App, Settings, and Module Store remain retail-only.
- Rollout order is strict: deploy Laravel and migrations, restart queue workers, and smoke-test both Shopify installations. Create/release a wholesale Shopify app version with `shopify app deploy --config wholesale --allow-updates` only when TOML or extension configuration changes; do not release a Shopify version against an older backend.

## Tenant-Scoped Imports + Workspace Guides (2026-07-13)

- Import ownership follows the active tenant, never a user's email address. Shopify import runs, mapping exceptions, bundle import exceptions, and normalization records carry `tenant_id`; tenant-facing banners, run history, exception tools, dashboard metrics, and global search must query that tenant explicitly.
- Existing Modern Forestry importer history is backfilled from the related order first and the installed Shopify store second. New importer code must pass `tenant_id` from the resolved OAuth/store context when it creates records.
- `/wiki` is the active tenant's Workspace Guide. Modern Forestry retains its production/wholesale operating wiki. Other tenants receive the reusable Everbranch guide baseline plus tenant-specific content stored under that tenant's own guide namespace.
- A multi-workspace user may switch tenants without signing in again, but every import and guide query must switch with the selected workspace. Never use `johncollinsemail@gmail.com`, another email, or shared authentication as a data-ownership shortcut.
- `johncollinsemail@gmail.com` is the primary builder/operator account. Preserve its explicit admin memberships for Modern Forestry, Collins Electric, and Front Yard Foods plus its separately authorized Everbranch Admin access. Any future workspace John is expected to build or operate must attach this account explicitly during provisioning; never infer tenant access from the email address alone.
- Canonical production web sessions use the exact `theeverbranch.com` cookie domain so an already authenticated, authorized user can move between `app.theeverbranch.com` and tenant subdomains without another login. Every destination still resolves the selected tenant from that user's explicit membership and keeps landlord authorization separate.

## Collins Electric Guided Launch + QuickBooks Discovery (2026-07-13)

- Collins Electric is a guided launch-partner workspace, not a 3-day trial or self-serve billing flow. Prepare or refresh it with `php artisan everbranch:prepare-collins-electric --seed-demo-job`.
- The command creates/updates tenant `collins-electric`, applies the `electrician` blueprint on the direct `base` plan, records setup interests for customers, field service, billing, messaging, reporting, uploads, and QuickBooks, and only finalizes safe modules: customers, field service, messaging, and reporting.
- `johncollinsemail@gmail.com` is attached as an active, verified tenant admin without removing any existing tenant memberships, so the Everbranch mobile app can discover Collins Electric through `/mobile/authorize` and `/api/mobile/v1/workspaces`.
- `collinselectric91@gmail.com` is the active, verified Collins owner pending a replacement verified Nathan Collins identity. Owner and admin receive equivalent Collins operational and financial access; members remain operational-only.
- Field Service is the canonical Work experience for field-service tenants. It supports customer phone, service address, lock box/access code, lead and participant assignments, comments and mentions, job-linked photos/files, employee-to-office material requests, calendar/list views, tenant-scoped search, and compact native job detail. Mobile job navigation is Overview, Job notes, Materials, and Pics/Drawings; `work_core` stays hidden when Field Service is enabled and old Work URLs are compatibility aliases.
- QuickBooks evidence derives `quote`, `active`, `needs_details`, `complete`, or `history` without changing source records. Manual status overrides survive synchronization. Financial activity older than one year is hidden from current counts and default lists, not deleted.
- QuickBooks is now a reusable, opt-in beta Branch (`module_key=quickbooks`) for direct or Shopify-connected tenants. Interest captured during onboarding never enables it; an owner/admin must add the Branch, authorize the tenant's QuickBooks Online company, and approve a dry run.
- QuickBooks invoices and estimates always remain distinct tenant-owned financial documents. A field job is created only from stronger operational evidence (job/subcustomer, project, service address, memo/private note, or dated service line); a line description alone stays searchable in the owner-only review queue and never manufactures a job.
- Legacy QuickBooks invoice-generated records are excluded immediately from current job, calendar, and My Day responses while their invoice records remain available as draft opportunities, even if the legacy job still holds the old invoice link; the next sync also archives those legacy job records for clean history.
- The read-only discovery path inventories accounting entities, estimates, invoices, notes, line items, attachments, receivables, and supported reports without printing raw business records. Encrypted source snapshots and audit summaries are tenant-scoped. The import preserves financial documents/lines separately, links jobs only when operational evidence exists, builds a service-item price book, and is idempotent.
- QuickBooks private invoice notes are owner/admin-only. Operational customer memos and work-line descriptions may support team job context; team members remain blocked from financial reports, amounts, receivables, P&L wages, contract labor, price-book costs, billing, and integration controls.
- Collins-specific ownership and execution rules live in `docs/collins-electric-access-and-quickbooks.md`. The iOS system picker copies user-selected iCloud/Shared Album photos into authenticated Everbranch assets; it does not crawl albums. SMS reminders remain disabled/not verified until provider readiness, tenant staff consent, quiet hours, opt-out, and delivery logs pass a smoke test.

### Collins Field Operations 2.3 (2026-07-22)

- Field Service contract v7 replaces employee-facing invoice/Potential language with owner/admin-only Job Drafts. QuickBooks remains immutable accounting evidence; the flow is QuickBooks → Job Draft → published job, with archive/restore and link-to-existing actions that never delete or rewrite the source document.
- Job Draft payloads omit source type, document number, amount, balance, private note, and all other financial fields. Negative contracts cover member and manager bootstrap, generic Work, Search, Reporting, field-service lists/detail, and Documents.
- Collins enables reusable entitlement metadata `member_job_visibility=all_operational`, so every active employee may browse current and past operational jobs. Job editing, lifecycle changes, and task completion remain assignment/role gated.
- Jobs and drafts carry structured service addresses plus external project-manager contact fields. Employee job detail offers PM Call/Text, explicit Apple Maps and Google Maps destinations, and an idempotent Send to Office task action.
- PDF drawings use authenticated tenant/job-scoped storage, a configurable 50 MiB resumable limit, audit events, team visibility by default, and inline mobile preview. A stable UUID initialization key makes lost-response retries return the original session without consuming quota. Mobile PDFs travel in retry-safe 512 KiB chunks, are verified by per-chunk and whole-file SHA-256, exact size, portable structural checks, and a bounded safe Ghostscript parse where configured. Legacy multipart/base64 mobile requests accept one PDF up to 25 MiB. After normal viewer authorization, the app receives a five-minute tenant/asset-bound signed URL so iOS can page a local PDF with HTTP byte ranges without buffering the entire drawing; issuance is audited once. Team-visible means all authorized company employees can view the file; it does not mean the underlying file is public.
- Everbranch mobile 2.3.0 build 11 consumes the canonical tenant brand profile, including the Collins navy/white lockup, tagline, palette, and light/dark presentation. App Store metadata is prepared without uploading a build.
- Deploy through protected `main`, verify `/up` and `/ready`, then run `php artisan field-service:normalize-job-drafts collins-electric` before the same command with `--apply`. Re-sync QuickBooks only while the existing connection remains explicitly authorized for read-only sync.

### Independent invoices and streamlined job intake (2026-08-04)

- Owner/admin users receive a dedicated mobile Invoice desk. Invoices remain
  separate from jobs; a job can be made manually, made from an invoice with
  homeowner context prefilled, or linked to selected invoice records after
  creation. This changes no QuickBooks source data and does not enable
  QuickBooks write-back.
- Field job rows always show homeowner and service address. The Field Service
  customer list defaults to customers with a paid invoice in the last twelve
  months while retaining older customer and invoice history for authorized
  search. Address suggestions use Google Places only when a server-side key is
  configured, otherwise the ordinary address field remains available.

### Native customer administration and operational shell (2026-08-08)

- The Everbranch tenant app uses the same compact operational hierarchy as the web workspace: charcoal command bar, clear workspace context, row-first navigation, and focused forms. Collins Upstate Electric is visible through John's explicit membership and the standard workspace switcher, not a tenant-specific client rule.
- Entitled members may search and view customer details. Only the current tenant's owner/admin may add or edit a customer. Safe delete is limited to app-created records without connected jobs, messages, provider identities, consent, rewards, birthdays, or delivery history; retained business history is never silently removed.
- Customer writes require a live `mobile:write` token, repeat tenant/Branch/role checks in Laravel, normalize contact identities, reject tenant-local duplicates, and create audit records. They are not placed in the offline queue and do not write to Shopify or the separate Modern Forestry consumer app.

## Shared Dashboard Time Windows (2026-07-13)

- Everbranch dashboard statistics use one server-owned range contract: `1d`, `1w`, `1m`, `30d`, and `ytd`.
- The default is `1m`, meaning the current calendar month through now. The top-right dashboard selector updates tenant-scoped customer, order, revenue, field-service, materials, vehicle, import, and trade metrics without changing authorization.
- Mobile bootstrap receives the same resolved range and options. QuickBooks P&L discovery remains explicitly year-to-date and must not be relabeled as a shorter dashboard window.

## Shopify-only Product Options (2026-07-10)

- Everbranch Product Options replaces Infinite Options for Modern Forestry bundle scent selection and is intentionally labeled `Shopify only` in the embedded Shopify Admin navigation.
- The embedded admin at `/shopify/app/product-options` supports full ruleset CRUD. Product assignment CRUD is managed in each ruleset: add a product handle or URL, view current assignments, edit the list, or remove a line to unassign the product.
- Deleting a ruleset also deletes its product assignments. Assignment lookup supports Shopify product handles and product IDs, while storefront selectors persist choices as `Scent 1`, `Scent 2`, and so on in Shopify line-item properties.
- The theme app block is `Everbranch scent options`; it calls the signed app proxy at `/apps/forestry/product-options` and renders the exact number of required scent selectors.
- The same rules feed the Modern Forestry mobile product-detail API, including option count, allowed scents, and whether selections must be distinct.
- Initial Infinite Options shapes and captured scents are seeded for Modern Forestry. Current public bundle handles are matched idempotently by `2026_07_10_230000_match_shopify_product_option_storefront_handles.php`.
- Architecture and operating details live in `docs/architecture/shopify-product-options-branch.md`.

## Everbranch Mobile Platform (2026-07-10)

### Work 2.0 Collins pilot (2026-07-14)

#### Field Operations v7 reusable upgrade (2026-07-22)

- Mobile bootstrap contract v3 supplies role-aware primary navigation. Managers receive Home, Work, Customers, Team, and More; field employees receive Home, Work, Clock In/Out, Messages, and Account. Entitlements, not tenant-name checks, control the reusable `time_tracking`, `team_communication`, `field_inventory`, `fleet`, `documents`, and `quickbooks` capabilities inside one Field Agent experience.
- Field Service contract v7 divides Work into Current, owner/admin-only Job Drafts, and Past. QuickBooks documents seed operational drafts without exposing invoice terminology or financial fields; archive/restore is separate from immutable accounting evidence. The web Work surface uses Glide Data Grid with a frozen explicit `Open` control, single-click inline editing, search, sorting, saved personal views, visibility controls, and pagination.
- The shared Field Service resource workspace manages warehouse stock, reorder levels, unit costs, work-van stock, job/van/employee deployments, job material consumption, and a tenant-scoped movement history. Managers perform resource mutations; members see only deployments for jobs they are allowed to access.
- The tenant Customers destination searches canonical `MarketingProfile` records, including profiles imported from QuickBooks. Customer detail offers consent-aware Everbranch texting and a direct `mailto:` action; device email is not recorded as an Everbranch delivery. Wholesale applications remain isolated in the configured wholesale workspace.
- The server-authoritative clock permits one active session per tenant employee and supports idempotent start, break, resume, and stop actions. Manual entries remain valid and approved time is the payroll source. Job summaries include permission-filtered hours, active time, vehicles, material readiness, source context, and owner-only financial context.
- Team communication provides tenant-scoped company, job, and direct channels with idempotent messages and read state. Employee invitations are tenant-bound, single-use, expire after seven days, and preserve an existing user's explicit role when accepted.
- Job assets use the private disk selected by `WORKSPACE_ASSET_DISK`, with optimized images and thumbnails. Existing local assets remain readable during migration. Mobile clients may initialize length-bound signed direct uploads on a compatible private object-storage disk; local PDF storage uses proxy-independent authenticated resumable chunks.
- Native job rows expose a manager-only swipe Archive action that moves work into Past/History without deleting it. Missing readiness details are shown as tappable setup steps, and each step writes through the existing guarded job update API.
- QuickBooks job-site addresses prefer Ship To, preserve a confirmed existing site, and fall back to transaction billing or the imported customer address. This fallback does not make billing-address-only documents qualify as jobs.
- Deploy additively: merge through the protected `main` workflow, let migrations run before enabling `experience_version=3`, then stage web, TestFlight, and Android internal builds. Do not run destructive resets or bypass the GitHub test/build gate. Verify `/up` and `/ready` after the Forge atomic release.

- Field Service contract v4 upgrades the existing jobs, participants, tasks, notes, assets, and QuickBooks lifecycle rather than introducing a parallel WorkOrder or universal-task system.
- Work profiles are tenant-derived: `trades`, `professional`, `retail_production`, and `generic`. Only entitled trades tenants with `field_service.metadata.experience_version=2` receive the complete Work 2.0 renderer; Collins is the first pilot and all other tenants retain their current surfaces.
- Collins Home is role-aware My Day. Workers receive participating jobs, due tasks, upcoming work, and unread updates. Managers receive team schedule plus blocked/unassigned/missing-detail queues. Owners/admins receive those operational views plus guarded reporting and Estimator destinations.
- A job is ready for field only when it has a schedule, service address, work description, customer phone/email, and an assigned lead or participant. Status transitions are server-authorized; blocking requires a reason, and completion/start/cancel timestamps record actual operational state. Manual status remains authoritative over QuickBooks synchronization.
- Job detail is organized as Overview, Tasks, Updates, and Files. Job photos are distinct from documents. The iOS picker resizes and sequentially uploads up to 100 user-selected iCloud/Shared Album photos as private Everbranch copies.
- Everbranch push uses `EverbranchMobilePushDevice` and APNs bundle `com.everbranch.app` with dedicated `EVERBRANCH_APNS_*` credentials. Never use Modern Forestry APNs keys, device records, copy, or branding. Staff SMS remains disabled until sender verification, employee phone verification, explicit tenant-scoped operational consent, and a Collins smoke test all pass.
- Hourly QuickBooks sync and weekly reconciliation remain read-only and per-connection opt-in. A successful sync must rerun lifecycle reconciliation and invalidate Work caches before clients refresh.
- Full tests should run through `php -d memory_limit=512M ./vendor/bin/pest`; `phpunit.xml` also fixes the suite memory allowance at 512 MB because repeated in-memory schema rebuilds exceed PHP's 128 MB default.

- Contract v2 / app 1.1.0 replaces generic module summaries with operational Branches: Messaging, Customers, tenant-aware Work, Reporting, typed Search, interactive Account, and authorized landlord triage.
- `work_core` is included in every plan and displayed as Work Branch. Laravel resolves orders, jobs, or client projects; the phone cannot choose a vertical or spoof a work kind.
- Contract v2 returns `branches`; `modules` and `/modules/...` remain deprecated aliases for one app release. User-facing copy says Branch while internal `module_key` values remain stable.
- The separate tenant app lives at `../everbranch-mobile`. It is a React/TypeScript + Capacitor project for iOS and Android with bundle/package ID `com.everbranch.app`; the Modern Forestry SwiftUI customer app remains separate and unchanged.
- The mobile source of truth is the private `johncollinsgit/everbranch-mobile` repository. Native signing material, provider configuration, and local environment files must never be committed.
- Laravel exposes `/api/mobile/v1` for PKCE/Sanctum device sessions, membership discovery, tenant bootstrap, module screens/actions, search, Branches, account devices, and guarded Stripe browser handoff.
- Continue with Google and Sign in with email share a public authorization broker that preserves one PKCE attempt through Socialite or Fortify password, verification, and 2FA before returning to the app.
- Mobile tenant slugs are resolved only through the authenticated user's memberships. Module payloads use the canonical catalog and entitlement resolver and fail closed for unsafe or non-ready modules.
- Everbranch 1.3.0 uses bottom navigation `Home`, `Work`, `Search`, `Account`, `Branches`. Field-service Work opens Calendar by default, keeps unscheduled imported work visible, and scopes member lists to jobs they lead, participate in, follow, receive as a task, or are mentioned on.
- Tenant bootstrap includes audited workspace branding and a tenant-only workspace pulse. Tenant 1 falls back to the published Modern Forestry wordmark; other tenants show the discovery-profile logo or bold company name. Only tenant admins may change the mobile header.
- Trade Home resolves from the tenant blueprint and tenant-owned field jobs: jobs in progress, their gross revenue, distinct working crews, and potential/estimate/quoted pipeline work. The client cannot select its own vertical or totals.
- Authorized landlord operators switch from a tenant workspace without reauthentication because both contexts use the same revocable device token. Landlord authorization remains separate from tenant membership and exposes its own Home, Tenants, Tickets, Reports, and Account navigation; tenant Work and Branches must never appear there.
- Landlord Home and Reports expose catalog-derived recurring revenue, tenant/user/activity totals, tenant mix, cumulative tenant growth, recent activity, and per-tenant users and Branch readiness. These are landlord-authorized payloads, never additions to tenant bootstrap.
- Tenant support tickets are a base capability rather than a paid Branch. Tenant members may create and reply only inside their workspace; landlord operators may assign, reply, wait, and resolve through the audited landlord queue.
- Every visible Branch has a canonical purpose icon. Active/purchased Branches remain explorable with outcome, fit, setup, and first-workflow language; generic Share controls and inert summaries remain prohibited.
- `config/module_catalog.php` is the source for web and mobile plan/module/add-on access, mobile manifests, Branches visibility, purchase keys, prices, and Stripe lookup metadata. Checkout and entitlement lifecycle flags remain disabled until their evidence gates pass.
- See `docs/architecture/everbranch-mobile-platform.md` and `app/Services/Mobile/README.md` before extending the contract.

## Modern Forestry App Request Board Deployment Notes (2026-07-09)

- The Modern Forestry app feedback tracker is now localized inside the existing client project request system, not a standalone Shopify/Remix app.
- Customer-facing board URL: `https://theforestrystudio.com/apps/forestry/feedback`.
- Customers can submit add-only feature requests/bugs/questions from the storefront board and see public columns for being worked on, under consideration, and done.
- The storefront board uses an Apple-style product launch layout with the real Modern Forestry app home screenshot at `public/brand/modern-forestry-app-home.png`.
- Every public ticket is clickable at `/apps/forestry/feedback/{ticket}` and supports customer comments/questions.
- Anonymous upvotes are stored in `client_project_ticket_votes` and surfaced as visible request rankings.
- Public comments/questions are stored in `client_project_ticket_comments`; they are visible immediately and attached to the same internal ticket.
- Internal management remains in Everbranch through the existing client project request/admin triage surfaces.
- Production deploy creates the board through migration `2026_07_09_103000_seed_modern_forestry_app_request_board.php`, which runs the idempotent `ModernForestryAppFeedbackSeeder` outside the `testing` environment.
- The source payload is `database/seeders/data/modern_forestry_app_feedback_seed.json`; it currently imports 15 app-feedback/request items into the Modern Forestry tenant.
- The generated project is `Modern Forestry App Request Board`; tickets are stored as normal `client_project_tickets`, client-visible, and manageable from the existing client request/admin triage screens.
- Public app-proxy implementation: `GET/POST /shopify/marketing/v1/feedback` plus ticket detail/comment/vote routes, served on the Shopify storefront at `/apps/forestry/feedback`.
- Status mapping: `fixed` -> `done`, `in-progress` -> `in_progress`, `needs-qa` -> `in_review`, `planned` -> `scoped`, `under-consideration` -> `needs_discovery`.
- Type mapping: `feature-request` -> `feature`, `bug`/`task` -> `app_request`, `improvement` -> `change_request`, `risk` -> `question`.
- The public standalone tracker plan in `modernforestry-feedback-tracker/` is superseded by this localized board unless a separate public add-only board is requested later.
- Focused verification: `php artisan test tests/Feature/Marketing/ModernForestryAppFeedbackBoardTest.php tests/Feature/ClientProjects/ClientProjectTicketWorkflowTest.php`.

## Modern Forestry Mobile Checkout + Home Performance Notes (2026-06-29)

- Mobile checkout uses Shopify Storefront Cart API when a storefront token is configured. The flow validates bag lines against Laravel product detail, creates a Shopify cart, applies buyer identity, attaches a delivery address when available, and returns Shopify `checkoutUrl`. Anonymous checkout is supported as the fallback path.
- Candle Cash rule: if the customer already has a live issued storefront reward code, the mobile rewards flow should return that reusable code to the iOS app instead of stopping at a blocked warning. The iOS bag must only show a lowered total when Shopify's own cart estimate reflects the discount; do not fake a local subtraction.
- Shopify checkout phone handling: mobile checkout only forwards customer phone to Shopify buyer identity when the value can be normalized to E.164. This avoids Shopify rejecting otherwise valid signed-in carts with `Phone is invalid`.
- Mobile sessions can look locally signed in while backend/customer tokens are stale. The app should refresh or validate the mobile session before relying on signed-in checkout, Candle Cash, or account-linked bag behavior.
- Performance note: the mobile Home endpoint is currently the heaviest Modern Forestry payload on cold cache. `/api/mobile/v1/modern-forestry/home` now returns a local shell immediately on a true cold cache and refreshes the full Shopify-backed payload after the response. Product detail responses at `/api/mobile/v1/modern-forestry/products/{handle}` are cached server-side for repeat access.
- Home boot rule: do not put Candle Cash cleanup, checkout recovery, or other bag-repair network work on the root iOS startup path. Keep those repairs tied to explicit Bag / checkout actions so Home stays snappy even when reward state is messy.
- Known remaining issue: Home cold-load performance is still not acceptable for production UX until the iOS bootstrap fully treats Home as stale-while-revalidate and keeps bag/product/shop navigation from feeling blocked by Home payload timing.
- Historical deploy incident: `vite build` previously failed with exit code 137.
  The former backend-only SSH recovery recipe is retired. Follow the protected
  [atomic release workflow](docs/operations/forge-atomic-release-runbook.md) and
  its separately authorized emergency path; do not bypass a failed CI build,
  hotpatch the active release, or broadly clear production caches.

## Modern Forestry Variant Media + Mobile Detail Notes (2026-06-23)

- Shopify install/reinstall scopes for the retail store now include `write_products`, and the canonical reinstall route is `https://app.theeverbranch.com/shopify/reinstall/retail`.
- The repeatable media sync entrypoint is `php artisan shopify:sync-modern-forestry-variant-media`.
- Default mode is a dry-run; add `--apply` to stage Shopify media uploads and attach canonical variant images.
- Use `--handle=<shopify-handle>` one or more times when you need to repair a specific stubborn product without sweeping the whole catalog again.
- Canonical media files live in `/Users/johncollins/Downloads`:
  - `4oz.png`
  - `8oz.png`
  - `16oz.png`
  - `Wax Melt.png`
  - `Wood Wick.png`
- Wood-wick variants normalize to `wood_wick_8oz` and `wood_wick_16oz` so 8 oz / 16 oz cedar, wood, or wooden wick labels pick up the wood-wick asset instead of the cotton-wick asset.
- The production mobile product-detail payload now needs to surface variant `imageUrl`, `compareAtPrice`, `available`, and `selectedOptions` so the iOS app can switch image and price when the customer changes variants.
- The live sync run proved the attach path on Shopify was real and not just an iOS rendering issue; future agents should start by checking the live mobile JSON and the sync command output before assuming a UI bug.
- If Shopify returns `Non-ready media cannot be attached to variants`, rerun the command after the upload settles; the command now polls media readiness and skips variants that are already linked.

## Modern Forestry Mobile Home + Session Pass (2026-06-21)

This pass touched the Laravel-side mobile contract that feeds the native Modern Forestry iOS app in `modernforestry-build/`.

Implemented:
- mobile Home payload now carries:
  - `brand`
  - hero slideshow data resolved from the live theme snapshot
  - featured collections
  - featured products
- mobile collection detail payload now includes collection image data so iOS can keep collection headers aligned with the browser cards
- lightweight mobile session-status route added:
  - `GET /api/mobile/v1/modern-forestry/session-status`
- focused contract coverage updated:
  - `tests/Feature/Mobile/ModernForestryMobileProductCatalogTest.php`

Important boundary:
- This repo provides the mobile catalog and helper session contract, but it still does not own the native app UI itself.
- The iOS app continues to use Shopify/storefront web session behavior for actual sign-in persistence on device.

## Modern Forestry Mobile Catalog Recovery Follow-up (2026-06-22)

- Home featured products now prefer imported order-line purchase history, with a supported Shopify active-catalog fallback so the six-card shelf still fills after filtering hidden or inactive products.
- Product-detail lookups now fall back to a paginated active-catalog search when the first handle lookup misses, which keeps stale product links from dead-ending the mobile detail screen.

## Modern Forestry Mobile App Content Editor (2026-06-23)

- Shopify embedded navigation now exposes a top-level `Edit App` page between Rewards and Settings.
- The dedicated editor separates Customer Dashboard and Mobile Home fields with tabs, while Settings only links to the editor.
- The editor includes a phone-shaped live Mobile Home preview that updates from draft hero fields and hydrates product/collection shelves from the mobile Home API.
- Operators can update the native Home hero copy and three hero slides using draft/publish controls without rebuilding iOS.
- Published App Content feeds `/api/mobile/v1/modern-forestry/home`; draft content stays private in Shopify Admin.
- Product and collection photos still come from Shopify product/collection media through the Laravel mobile catalog service.
- Shopify Headless is used for Customer Account OAuth and Storefront checkout/cart creation. The mobile catalog still uses Laravel + Shopify Admin GraphQL so the app receives a curated, filtered, purchaseable payload.

## Candle Cash Combination Rules Update (2026-04-22)

This update enables Shopify discount combinations for Candle Cash using Shopify `combinesWith` on the single Candle Cash discount code.

- Policy-driven behavior is now applied from tenant `redemption_rules`:
  - `no_stacking` => all `combinesWith` flags false
  - `shipping_only` => shipping-only combinations enabled
  - `selected_promo_types` => selected promo types map to Shopify `order/product/shipping` booleans
- Existing issued Candle Cash codes are corrected when stored Shopify `combinesWith` state is stale.
- Guardrails are unchanged:
  - one Candle Cash reward code per order remains in place
  - multi-code Candle Cash stacking is still intentionally blocked
  - `platform_supports_multi_code` remains false unless explicitly and safely enabled elsewhere

Primary implementation files:
- `app/Services/Marketing/CandleCashShopifyDiscountService.php`
- `tests/Feature/Marketing/CandleCashShopifyDiscountServiceTest.php`
- `tests/Feature/Marketing/MarketingStage9StorefrontContractsAndOperationsTest.php`
- `docs/architecture/tenant-rewards-management-layer.md`

## Phase 5 AI Budget Readiness (2026-04-20)

This pass ships the minimum viable AI budget readiness layer in **advisory mode only** (no autonomous budget control).

Implemented:
- readiness scorecard + tiering:
  - new service: `app/Services/Marketing/AiBudgetReadinessService.php`
  - computes metric-by-metric pass/warn/fail with formulas, thresholds, and source-of-truth mappings for:
    - UTM coverage
    - self-referrals
    - unattributed purchases
    - purchase linkage match + confidence distribution
    - Meta continuity (`fbclid`/`fbc`/`fbp`)
    - tagged traffic coverage
    - spend ingestion completeness
    - campaign naming compliance
    - data freshness lag
    - workflow attribution confidence (when sample size is sufficient)
- recommendation-only AI guidance:
  - new service: `app/Services/Marketing/AiBudgetRecommendationService.php`
  - generates human-review recommendations with confidence, inputs used, caveats, and watch metric
  - does not mutate spend/campaigns
- explicit guardrails/policy layer:
  - advisory recommendations are blocked when readiness is below `advisory-ready`
  - autonomous budget mutation, auto-pausing, and auto channel reallocation are hard blocked
  - future automation guardrail thresholds are now config-defined only
- Meta paid spend ingestion (minimum viable, rerunnable):
  - new model/table:
    - `app/Models/MarketingPaidMediaDailyStat.php`
    - `database/migrations/2026_04_20_200000_create_marketing_paid_media_daily_stats_table.php`
  - new service/command:
    - `app/Services/Marketing/MetaAdsSpendSyncService.php`
    - `app/Console/Commands/MarketingSyncMetaAdsSpend.php`
  - command:
    - `php artisan marketing:sync-meta-ads-spend --tenant-id=<id> --store-key=retail --account-id=<meta_account_id>`
- operator-facing surface:
  - Message Analytics Home now includes `AI Budget Readiness (Advisory only)` panel:
    - readiness tier + score
    - metric scorecard
    - spend ingestion health
    - policy/guardrail matrix
    - recommendation queue
    - next-fix list
  - file: `resources/views/shopify/messaging-analytics.blade.php`
- decision panel payload integration:
  - `app/Services/Marketing/MessageAnalyticsService.php`

Config/env additions:
- `config/marketing.php`:
  - `meta_ads` section (API/token/account/sync window controls)
  - `ai_budget_readiness` thresholds + guardrail config
- `.env.example` now includes Meta spend sync + AI budget guardrail keys

QA + handoff artifact:
- `docs/qa/phase-5-ai-budget-readiness.md`

Tests added/updated:
- `tests/Feature/Marketing/MetaAdsSpendSyncServiceTest.php`
- `tests/Feature/Marketing/AiBudgetReadinessServiceTest.php`
- `tests/Feature/Marketing/MessageAnalyticsDecisionPanelsTest.php`

### Phase 5c Production Truth Hardening (2026-04-20)

Follow-up hardening for live readiness blockers (still advisory-only):
- attribution meta enrichment now derives missing UTM, Meta (`fbclid`/`fbc`/`fbp`), and linkage tokens from persisted landing/source URLs during merge and backfill flows
  - `app/Services/Marketing/MarketingAttributionSourceMetaBuilder.php`
- storefront order linkage matching now normalizes checkout/cart/session/client signals before deterministic comparison
  - `app/Services/Marketing/StorefrontOrderLinkageService.php`
- outbound SMS links now enforce baseline UTM + MF tracking params before short-linking for stronger attribution discipline
  - `app/Services/Marketing/MessageClickTrackingService.php`
- production enablement runbook updated for Meta spend sync and readiness re-validation
  - `docs/qa/phase-5-ai-budget-readiness.md`

## Phase 4 Revenue Workflow Rollout (2026-04-20)

This pass focuses only on lifecycle workflow shipping and rollout gating (no analytics redesign, no AI budget control).

Implemented:
- lifecycle workflow primitive service and rollout contract:
  - new service: `app/Services/Marketing/LifecycleWorkflowRolloutService.php`
  - audits six workflows in priority order:
    - welcome
    - winback
    - post-purchase cross-sell
    - wishlist-triggered offer
    - cart abandonment
    - checkout abandonment
  - classifies each workflow as `can_ship_now` or `needs_small_build` with explicit blockers, dependencies, trigger/suppression logic, and QA steps
- first launchable workflows now stage directly into campaign approval queues:
  - welcome, winback, and post-purchase cross-sell can be staged from the Flows page
  - staging creates/updates tenant-scoped lifecycle campaigns + default active variants
  - recipients are queued non-destructively as `queued_for_approval` (manual-first) and ineligible/suppressed rows are explicitly tracked
- workflow event logging:
  - staging writes auditable lifecycle events into `marketing_automation_events` with dedupe rails and suppression reasons
  - cooldown and suppression checks now gate re-queuing
- flows UI now exposes operational workflow status/action surface:
  - file: `resources/views/marketing/show.blade.php` (`automations` section)
  - includes live eligibility counts, blockers, and one-click “Prepare approval queue” for top 3 workflows
- route/controller wiring:
  - new route: `POST /marketing/automations/{workflow}/prepare`
  - controller action: `MarketingPagesController::prepareAutomationWorkflow`
  - automation dashboard payload now resolves through `automationDashboard()` + rollout service audit
- campaign/template objective rails expanded to support lifecycle objective keys used by staged workflows:
  - `welcome`, `post_purchase_cross_sell`, `wishlist_triggered_offer`, `cart_abandonment`, `checkout_abandonment`

Tests added:
- `tests/Feature/Marketing/LifecycleWorkflowRolloutServiceTest.php`

QA + handoff artifact:
- `docs/qa/phase-4-workflow-rollout.md`

## Phase 2 Event Integrity Hardening (2026-04-20)

This pass focuses only on instrumentation trust and purchase linkage (no dashboard redesign).

Implemented:
- messaging analytics runtime crash fix:
  - fixed React max-update-depth loop caused by unstable external-store snapshots in global command search provider
  - file: `resources/js/shopify/search/ActionSearchProvider.js`
- authenticated click-path QA expansion:
  - added authenticated operator route coverage config:
    - `tests/e2e/click-path-routes-auth.json`
  - added script alias:
    - `npm run qa:click-path:auth`
- unbiased baseline funnel ingestion:
  - storefront trackers no longer idle when campaign params are missing
  - baseline `session_started`, `landing_page_viewed`, `product_viewed`, `add_to_cart` can now post without UTM campaign context
  - explicit payload attribution fields are now accepted and preserved on backend
  - files:
    - `extensions/forestry-marketing-embed/assets/marketing-storefront-tracker.js`
    - `extensions/forestry-marketing-pixel/src/index.js`
    - `app/Http/Controllers/Marketing/MarketingShopifyIntegrationController.php`
    - `app/Services/Marketing/MarketingStorefrontFunnelService.php`
- purchase lineage + deterministic order linkage:
  - introduced distinct `purchase` event (no longer aliased to `checkout_completed`)
  - added order linkage service to connect Shopify orders to storefront sessions/events using deterministic keys (`checkout_token`, `cart_token`, `session_key`, `client_id`, `mf_delivery_id`) and confidence scoring
  - created durable purchase events during order ingest (`source_type=shopify_storefront_purchase`)
  - files:
    - `app/Services/Marketing/StorefrontOrderLinkageService.php`
    - `app/Services/Shopify/ShopifyOrderIngestor.php`
    - `database/migrations/2026_04_20_150000_add_storefront_linkage_columns_to_orders_table.php`
- Meta continuity:
  - added end-to-end capture/persistence of `fbclid`, `fbc`, `fbp` in tracker payloads and funnel meta
  - enriched order attribution source meta and linkage merge paths with Meta fields

Tests added/updated:
- `tests/Feature/Marketing/StorefrontFunnelTrackingTest.php`
- `tests/Feature/Marketing/MarketingAttributionSourceMetaEnrichmentTest.php`
- `resources/js/shopify/search/__tests__/action-search-provider.test.js`

## Phase 3 Decision-Useful Analytics (2026-04-20)

This pass keeps scope to analytics usefulness only (no lifecycle automation rollout).

Implemented:
- messaging analytics home now ships decision panels:
  - Attribution Quality
  - Acquisition Funnel
  - Retention
  - Action Queue
- panel logic implemented in canonical messaging analytics service:
  - `app/Services/Marketing/MessageAnalyticsService.php`
- home-tab payload loading is explicit:
  - `include_decision_panels=true` only on home tab
  - file: `app/Http/Controllers/ShopifyEmbeddedMessagingController.php`
- analytics UI updated to prioritize operator decisions and demote message-only operational cards:
  - file: `resources/views/shopify/messaging-analytics.blade.php`

Coverage includes:
- UTM coverage, self-referrals, unattributed purchase %, linkage match %, linkage confidence distribution
- Meta signal continuity (`fbclid`, `fbc`, `fbp`) for Meta-relevant purchases
- funnel step counts + conversion rates + source/medium/campaign breakdown
- first-time vs returning revenue, repeat share, time-to-second summary, simple cohorts
- actionable operator queue with owner + next step recommendations

QA + handoff artifact:
- `docs/qa/phase-3-analytics-decision-useful.md`

Tests added/updated:
- `tests/Feature/Marketing/MessageAnalyticsDecisionPanelsTest.php`
- `tests/Feature/ShopifyEmbeddedMessagingTest.php`

## Authenticated Onboarding Wizard + Workflow UI System (2026-04-12)

This release adds the first real authenticated onboarding wizard surface and standardizes “workflow” UI polish so onboarding/setup/builder-style screens feel like one coherent product.

Implemented:
- authenticated onboarding wizard UI:
  - `/onboarding` (tenant-aware, shared across Shopify/direct rails)
  - consumes the existing onboarding seams (no second onboarding backend):
    - `GET /api/onboarding/wizard-contract`
    - `POST /api/onboarding/blueprint-draft`
    - `POST /api/onboarding/blueprint-finalize`
    - `GET /api/onboarding/blueprint-post-provisioning-summary` (read-only; gated by provisioning flag/role)
  - renders backend-driven stepper + real step panels (`template_and_outcome`, `modules_and_data`, `mobile_intent`, `review_and_start`)
  - keeps unknown-step fallback safe (contract can evolve without UI crashes)
- provisioning/orchestration UI integration:
  - post-finalize “What happens next” card consumes the post-provisioning summary seam as the single read source
  - provisioning actions remain explicitly internal/gated; the wizard does not introduce redirects or session mutation endpoints
- workflow UI systemization (minimal, reusable):
  - shared workflow primitives live in `resources/css/forestry-ui.css` (panels, stepper, state banners, module cards, fast reduced-motion-safe transitions)
  - the same visual DNA is applied to the Module Store (`/marketing/modules`) so onboarding → in-app feels like one product

Feature flags:
- `features.internal_onboarding_provisioning` gates provisioning read seams and internal provisioning actions.
- `features.internal_onboarding_harness` (and `app.debug`) gates the internal harness page at `/internal/onboarding/harness`.

## Customer Access Requests + Activation (2026-04-12)

This release connects the public promo surfaces, landlord/admin approval, and tenant-aware post-login journey into one cohesive (still minimal) customer onboarding path.

Implemented:
- public entry points:
  - `/platform/plans` (compare plans + add-ons; informational, config-driven)
  - `/platform/contact?intent=walkthrough` (request a meeting; no demo access)
  - `/platform/demo` (legacy demo-access intake retained for compatibility, not
    linked from current discovery surfaces)
  - `/platform/start` (request production client access)
- access request persistence:
  - `customer_access_requests` table + `App\\Models\\CustomerAccessRequest`
  - `POST /platform/access-request` creates a pending request and an inactive user when needed
- approval + activation:
  - admin approvals stay canonical in `/admin/users`
  - approval sends `ApprovalPasswordSetupNotification` with a password-setup URL targeting the intended tenant host (`<slug>.<base-domain>`)
- first-run landing:
  - `/start` is a non-embedded, authenticated Start Here surface (tenant-aware, entitlement-driven) built via `TenantCommercialExperienceService`

Billing note:
- canonical product truth remains `config/module_catalog.php` (plans, add-ons, modules, capabilities).
- hosted Stripe checkout + billing-portal handoff is available only through guarded server-side session creation (no client-controlled price IDs).
- Stripe webhook ingest verifies signatures, stores idempotent receipts (`stripe_webhook_events`), and records Stripe references in `tenant_commercial_overrides.billing_mapping.stripe.*`.
- when `commercial.billing_readiness.lifecycle_mutations_enabled=true`, Stripe confirmation can trigger canonical local fulfillment:
  - `StripeCommercialFulfillmentService` reconciles confirmed tier/add-ons into `tenant_access_profiles` + `tenant_access_addons`
  - fulfillment is idempotent (`tenant_billing_fulfillments`), auditable, and safe to replay (landlord-only reconcile action)
- lifecycle edge states are now reflected honestly in Start Here via `merchantJourneyPayload.commercial_summary` (e.g. `action_required` for payment failures / inactive subscriptions, `billing_confirmed_pending_fulfillment` while processing).
- out of scope (still deferred): full subscription lifecycle orchestration (upgrade/downgrade flows, cancellations, dunning), webhook-driven entitlement expansion beyond plan/add-on reconciliation, and billing UI beyond Start Here next-step CTAs.

## Shopify Embedded AI Assistant Foundation (2026-04-10)

This release adds a tenant-aware AI Assistant foundation in Shopify embedded surfaces with centralized access gating and alpha override safety.

Implemented and shipped:
- new embedded AI Assistant routes:
  - `/shopify/app/assistant` (`Start Here`)
  - `/shopify/app/assistant/opportunities` (`Top Opportunities`)
  - `/shopify/app/assistant/drafts` (`Draft Campaigns`)
  - `/shopify/app/assistant/setup` (`Setup`)
  - `/shopify/app/assistant/activity` (`Activity`)
- embedded shell registration:
  - top-level nav label: `AI Assistant`
  - assistant subnav labels: `Start Here`, `Top Opportunities`, `Draft Campaigns`, `Setup`, `Activity`
- stage foundation behavior:
  - `Start Here` is now a tenant-facing landing page with:
    - a short welcome block
    - a 4-state status strip (`Ready`, `Needs Setup`, `Locked`, `Coming Soon`)
    - up to 3 recommended next-click actions
    - a small `What This Helps With` section
  - `Top Opportunities` is now a recommendation-backed work surface with:
    - one plain-English opportunities list (top 5 per page)
    - explainable `why this matters` lines from existing recommendation records
    - plain-English priority labels (`High priority`, `Medium priority`, `Lower priority`, `Needs review`)
    - one clear next action per card (no send actions)
    - clean empty and locked states with clear CTA routing
  - `Setup` is now tenant-facing with a fast checklist (up to 6 plain-English readiness items, per-item state, and one obvious next action)
  - `Draft Campaigns` is now tenant-facing as a focused human-review surface with:
    - a small list of recent/pending drafts
    - one simple `Review Draft` editor area (`Campaign Name`, `Audience`, `Message`, `Next Step`)
    - recommendation-to-draft creation actions from existing opportunity records
    - explicit no-autonomous-send behavior (draft/update only)
  - `Activity` is now tenant-facing as a lightweight history surface with:
    - recent opportunities surfaced
    - drafts created
    - approvals/rejections
    - key draft status changes
    - recent-item focus with pagination for older activity
  - no autonomous send workflow, no background send automation, and no LLM execution path are implemented
- tenant-facing module state labels standardized to:
  - `Ready`
  - `Needs Setup`
  - `Locked`
  - `Coming Soon`
- centralized alpha unlock behavior:
  - `ModernForestryAlphaBootstrapService` now explicitly configures the `ai` module state in addition to entitlement defaults
  - Modern Forestry retains full AI surface access regardless of plan/add-on restrictions
- human-review guardrail remains explicit:
  - no autonomous send behavior is added.
- stage 6 hardening (multi-tenant production readiness):
  - tier matrix is now enforced at capability level:
    - `Starter`: locked preview positioning
    - `Growth`: `Start Here`, `Top Opportunities`, `Setup`
    - `Pro`: `Start Here`, `Top Opportunities`, `Setup`, `Draft Campaigns`, `Activity`
  - Modern Forestry protected alpha override remains centralized and config-driven (`module_catalog.alpha_overrides.ai_assistant`) and unlocks all AI surfaces
  - landlord/commercial entitlement overrides still work and flow through the canonical resolver (no view-level bypasses)
  - AI routes now fail closed with tenant-aware 403 behavior when a surface is locked
  - embedded navigation/search visibility now respects required AI capabilities so locked/coming-soon child pages do not leak
  - embedded capability payloads are cached as safe tenant-scoped summaries to reduce repeated resolver work

## Agentic Discovery + Brand Graph Backend (2026-04-10)

This release is shipped and live on production (`main` commit `cdfce8d`).

Implemented and deployed:
- tenant-scoped discovery source-of-truth persistence:
  - `tenant_discovery_profiles`
  - `tenant_discovery_pages`
- backend discovery services for:
  - tenant discovery profile resolution/default seeding
  - canonical domain/page intent resolution
  - structured data contracts (Organization, WebSite, ContactPoint, policy/shipping/FAQ-safe entities)
  - normalized brand graph read model
  - discovery sitemap export
  - domain/crawler drift audit
- public machine-readable endpoints:
  - `/.well-known/brand-discovery.json`
  - `/api/public/discovery/brand/{tenant}`
  - `/api/public/discovery/structured/{tenant?}`
  - `/sitemaps/discovery.xml`
- audit command:
  - `php artisan modern-forestry:audit:domains`
- Modern Forestry bootstrap integration:
  - discovery defaults now seed through existing alpha bootstrap flow (idempotent/non-destructive)

Safety/accuracy guardrails:
- no fabricated merchant facts
- no `LocalBusiness` emission without complete real address data
- no `FAQPage` emission without real FAQ content
- no false international/geo guarantees when policy/config is unset

Operational note:
- the stale custom-domain mismatch on `theforestrystudio.com` is still operationally external; this release adds diagnostics for drift detection but does not assume backend-only remediation.

Production deploy evidence:
- GitHub Actions `Deploy Production` run `24220680927` succeeded for `cdfce8d` on 2026-04-10.

## Embedded Admin Dashboard Lite + Rewards Stall Notes (2026-04-08)

Observed in production after the initial embedded perf deploy:
- `/shopify/app` (inside Shopify Admin) could show the shell quickly but default to `7d` and never populate `Today` until a tab switch.
- `/shopify/app/rewards` could stall/hang on first load.

Root causes:
- Dashboard Lite shipped with `7d` selected and then stamped that default into `localStorage` on first paint (making `7d` “sticky” even when the merchant never chose it).
- Dashboard Lite fired its first API request before App Bridge session token (`window.shopify.idToken`) was reliably available; errors were swallowed and there was no retry.
- Rewards computed a server-side “overview” payload on first paint that the `rewards-overview` Blade view does not consume, and it duplicated label/module access resolution instead of reusing the cached embedded shell payload.

Fixes shipped:
- Dashboard Lite now defaults to `Today` on a clean load and only persists the range after an explicit click (`fb.dashboard_lite.range.explicit` prevents accidental persistence).
- Dashboard Lite retries auth + fetch when the embedded session token is not ready yet and shows a visible error/toast instead of silently failing.
- Rewards no longer computes the unused “overview” payload on initial render and reuses the cached embedded shell display labels + module states.
- Dashboard Lite “Today/7d/30d” windows now use the store reporting timezone (prevents “Today” rolling over at 8pm ET due to UTC day boundaries).

Timezone config (embedded reporting windows):
- `SHOPIFY_REPORTING_TIMEZONE` (global fallback, default `America/New_York`)
- `SHOPIFY_RETAIL_TIMEZONE` / `SHOPIFY_WHOLESALE_TIMEZONE` (store-specific overrides)

Debugging:
- Add `?perf=1` to embedded routes for `Server-Timing` + `shopify.embedded.perf` log entries.
- Add `?dashboard_debug=1` to `/shopify/app` to enable Dashboard Lite console logs (`[dashboard-lite] …`).
- Do not add debug query params to the original Shopify-signed entry URL (adding params breaks the HMAC); open the app first, then append debug params on subsequent in-app navigations.
- See `PERF_NOTES.md` for file-level details.

## Embedded Admin Redis Runtime Cutover (2026-04-08)

Use this sequence when moving embedded-admin session/cache/queue storage from database to Redis in production.
Do not cut over until preflight checks pass.

1) Preflight checks:

```bash
redis-cli -h "$REDIS_HOST" -p "$REDIS_PORT" ping
php artisan optimize:clear
php artisan tinker --execute="cache()->store('redis')->put('redis-preflight', 'ok', 60); dump(cache()->store('redis')->get('redis-preflight'));"
php artisan queue:failed
```

2) Production env values:

```dotenv
SESSION_DRIVER=redis
SESSION_CONNECTION=default
CACHE_STORE=redis
QUEUE_CONNECTION=redis
REDIS_QUEUE_CONNECTION=default
REDIS_DB=0
REDIS_CACHE_DB=1
REDIS_QUEUE_DB=2
```

3) Cutover and warm caches:

```bash
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan queue:restart
```

4) Verify after deploy:
- Embedded Shopify admin login persists across refreshes.
- Cache reads/writes succeed (`cache()->store('redis')->get('redis-preflight')`).
- Queue backlog does not grow unexpectedly (`php artisan queue:failed`, worker metrics/process manager).

5) Rollback steps:

```dotenv
SESSION_DRIVER=database
SESSION_CONNECTION=null
CACHE_STORE=database
QUEUE_CONNECTION=database
REDIS_QUEUE_CONNECTION=default
```

```bash
php artisan optimize:clear
php artisan config:cache
php artisan queue:restart
```

## Backstage Customer Merge Wizard (2026-07-13)

Modern Forestry operators can open the embedded Shopify app, go to `Customers`, and choose `Merge duplicate customers`. Search by name, email, phone, or Shopify customer ID before launching the duplicate review. Misspelled names are suggestions only and never merge automatically.

The surface is restricted by `CUSTOMER_MERGE_TENANT_SLUGS` (initially `modern-forestry`). Shopify preview and execution require the installed retail store token to contain `read_customer_merge` and `write_customer_merge` plus a verified `customers/merge` webhook. Execution requires an active Everbranch tenant owner/admin whose email matches the verified Shopify admin session; unmatched staff fail closed with an actionable sign-in message.

Release order matters:

1. Deploy the Laravel application and migrations.
2. Run `npm run shopify:app:deploy` to release the scopes and `customers/merge` webhook from `shopify.app.toml`.
3. Reauthorize Modern Forestry through `/shopify/reinstall/retail`.
4. Verify the required webhook subscription and stored scopes before enabling a real merge.

Operational acceptance and recovery details, including the Megan Lawther fixture, are in `docs/operations/customer-merge-rollout.md`.

## Candle Cash Reconciliation Runbook (2026-04-07)

Use this live-safe sequence whenever Candle Cash totals look inconsistent between dashboards, customer views, and ledger reports:

1) Audit current scoped composition + reconciliation status:

```bash
php artisan marketing:audit-candle-cash-composition --tenant-id=1
```

2) Preview balance-table drift from ledger net (no writes):

```bash
php artisan marketing:reconcile-candle-cash-balances --tenant-id=1
```

3) Apply deterministic repair (upsert `candle_cash_balances` from ledger net):

```bash
php artisan marketing:reconcile-candle-cash-balances --tenant-id=1 --apply
```

4) Re-audit to confirm reconciliation:

```bash
php artisan marketing:audit-candle-cash-composition --tenant-id=1
```

5) Validate legacy Growave conversion signals remain clean:

```bash
php artisan marketing:validate-candle-cash-legacy-conversion --json --limit=10
```

Notes:
- `marketing:reconcile-candle-cash-balances` is preview-first by default and returns a non-zero exit code when drift exists.
- Use `--profile-id={id}` for targeted repairs and `--chunk={n}` to tune scan chunking for large tenants.

## Legacy Growave Candle Cash Rehome Runbook (2026-04-07)

Use this when migrated legacy Candle Cash appears missing (for example, known legacy customers show `0` balance) and duplicate null-tenant profiles are suspected.

1) Preview deterministic retail rehome candidates:

```bash
php artisan marketing:rehome-legacy-growave-candle-cash --tenant-id=1 --store=retail
```

2) Require safe preview shape before apply:
- `eligible_pairs > 0`
- `ambiguous_old_profiles = 0`
- `ambiguous_target_profiles = 0`
- `excluded_wholesale_profiles` is non-zero only for quarantine candidates (default behavior)

3) Apply retail-only move:

```bash
php artisan marketing:rehome-legacy-growave-candle-cash --tenant-id=1 --store=retail --apply
```

4) Post-run verification sequence:

```bash
php artisan marketing:audit-candle-cash-composition --tenant-id=1
php artisan marketing:reconcile-candle-cash-balances --tenant-id=1
php artisan marketing:reconcile-candle-cash-balances --tenant-id=1 --apply
php artisan marketing:audit-candle-cash-composition --tenant-id=1
php artisan marketing:validate-candle-cash-legacy-conversion --json --limit=10
```

Operational safety:
- `marketing:rehome-legacy-growave-candle-cash` is preview-first by default and writes only with `--apply`.
- Mapping is fail-closed: ambiguous old↔target relationships are excluded and reported.
- Wholesale-touched profiles are excluded by default; include them only with explicit `--include-wholesale` after manual review.

## If Points Import Disappears Again (SOP)

1) Diagnose duplicate-profile drift:
- Run rehome preview and confirm candidate/ambiguous/wholesale counters.

2) Execute deterministic rehome:
- Run rehome apply for retail-only scope.

3) Reconcile and audit balances:
- Run the reconciliation sequence above until `reconciled=yes`.

4) Verify top non-wholesale customers still look correct (orders and rewards):

```bash
php artisan tinker --execute="
\$rows = DB::table('customer_external_profiles as cep')
  ->join('marketing_profiles as mp', 'mp.id', '=', 'cep.marketing_profile_id')
  ->where('cep.provider', 'shopify')
  ->where('cep.integration', 'shopify_customer')
  ->where('cep.store_key', 'retail')
  ->whereNotNull('cep.marketing_profile_id')
  ->whereNotExists(function (\$q) {
    \$q->select(DB::raw(1))
      ->from('marketing_profile_links as mpl')
      ->whereColumn('mpl.marketing_profile_id', 'cep.marketing_profile_id')
      ->where('mpl.source_type', 'shopify_customer')
      ->where('mpl.source_id', 'like', 'wholesale:%');
  })
  ->whereNotExists(function (\$q) {
    \$q->select(DB::raw(1))
      ->from('customer_external_profiles as ws')
      ->whereColumn('ws.marketing_profile_id', 'cep.marketing_profile_id')
      ->where('ws.provider', 'shopify')
      ->where('ws.store_key', 'wholesale');
  })
  ->groupBy('cep.marketing_profile_id', 'mp.email', 'mp.first_name', 'mp.last_name')
  ->orderByDesc(DB::raw('max(coalesce(cep.order_count, 0))'))
  ->orderBy('cep.marketing_profile_id')
  ->limit(10)
  ->get([
    'cep.marketing_profile_id',
    'mp.first_name',
    'mp.last_name',
    'mp.email',
    DB::raw('max(coalesce(cep.order_count, 0)) as orders_count'),
  ]);
foreach (\$rows as \$row) { echo json_encode(\$row).PHP_EOL; }
"
```

```bash
php artisan tinker --execute="
\$rows = DB::table('candle_cash_balances as b')
  ->join('marketing_profiles as mp', 'mp.id', '=', 'b.marketing_profile_id')
  ->where('mp.tenant_id', 1)
  ->whereNotExists(function (\$q) {
    \$q->select(DB::raw(1))
      ->from('marketing_profile_links as mpl')
      ->whereColumn('mpl.marketing_profile_id', 'mp.id')
      ->where('mpl.source_type', 'shopify_customer')
      ->where('mpl.source_id', 'like', 'wholesale:%');
  })
  ->whereNotExists(function (\$q) {
    \$q->select(DB::raw(1))
      ->from('customer_external_profiles as ws')
      ->whereColumn('ws.marketing_profile_id', 'mp.id')
      ->where('ws.provider', 'shopify')
      ->where('ws.store_key', 'wholesale');
  })
  ->orderByDesc('b.balance')
  ->orderBy('b.marketing_profile_id')
  ->limit(10)
  ->get([
    'b.marketing_profile_id',
    'mp.first_name',
    'mp.last_name',
    'mp.email',
    'b.balance as candle_cash_balance',
  ]);
foreach (\$rows as \$row) { echo json_encode(\$row).PHP_EOL; }
"
```

5) Keep wholesale quarantine separate:
- Do not run `--include-wholesale` in the broad pass.
- Export and manually classify wholesale-touched candidates before any dedicated wholesale migration pass.

## Responses Inbox (2026-04-06)

Backstage now includes a unified `Responses` inbox in the embedded Shopify Messaging area:
- route: `/shopify/app/messaging/responses`
- channels: `Text` and `Email`
- purpose: operator workflow for inbound replies, opt-out handling, and thread-based replies back out from Backstage

Key implementation notes:
- SMS inbound replies persist through `POST /webhooks/twilio/inbound`
- SendGrid event tracking remains on `POST /webhooks/sendgrid/events`
- provider-agnostic inbound email seam is now exposed via `POST /webhooks/sendgrid/inbound?token=...`
- STOP/unsubscribe state is stored in Backstage and blocks inbox SMS replies
- email reply threading now uses generated reply aliases when an inbound reply domain is configured

Setup and testing details live in:
- `docs/architecture/messaging-responses-inbox.md`

## Shopify Storefront Tracking Bootstrap (2026-04-06)

This repo now contains the Shopify CLI app container files needed for storefront tracking:
- `shopify.app.toml`
- `extensions/forestry-marketing-embed/` theme app extension
- `extensions/forestry-marketing-pixel/` web pixel extension

Operational flow:
- deploy the Shopify extensions from this repo
- enable `Forestry storefront tracking` in Shopify Theme Editor under `App embeds`
- verify `/apps/forestry/health` on the storefront
- open Message Analytics detail and confirm tagged visits create funnel events

Useful commands:
- `npm run shopify:app:info`
- `npm run shopify:app:dev -- --store modernforestry.myshopify.com`
- `npm run shopify:app:deploy`

Storefront tracking hardening pass (2026-04-09):
- Messaging Setup now exposes a single-source tracking health snapshot with:
  - theme embed inferred enabled state
  - web pixel connected/disconnected state
  - granted-vs-requested Shopify scope verification state
  - recent storefront event count
  - last event type/timestamp
  - recent checkout completion seen/not-seen state
- Messaging Setup now includes an explicit tracking inventory list so each tracking source is visible with status + known gaps.
- Message Analytics now includes a `Storefront tracking health` card plus raw diagnostics output for debugging.
- Message-level storefront funnel summary now visibly includes `checkout_completed` (in addition to directional checkout abandonment candidates).
- Message Analytics now supports `scope=all|direct|campaign` (default `all`) so campaign sends and direct sends can be viewed together or isolated.
- New deterministic repair command `marketing:backfill-message-context` backfills missing tenant/store context on campaign message deliveries + engagement events and can trigger post-repair attribution sync.
- Scope diagnostics now parse requested scopes from `shopify.app.toml` and compare against granted scopes returned by Shopify app installation access scopes (with stored fallback when live lookup is unavailable).
- Tracker-level event diagnostics now separate recent signal flow by:
  - `theme_app_embed`
  - `web_pixel`
  - `unknown`
- Shopify-native analytics/reporting status is now surfaced explicitly as scope availability only.
  - Backstage still does **not** query Shopify native analytics/report APIs for storefront funnel reporting.

Live storefront activation verification pass (2026-04-20):
- Production verification now requires proving **published theme activation**, not just connected app state.
- Exact Shopify Admin checks:
  1. `Online Store -> Themes -> Customize (published theme) -> Theme settings -> App embeds`
  2. Enable **Forestry tracking** (theme app embed), then **Save**.
  3. `Settings -> Customer events` and confirm Forestry app pixel remains connected.
- Live PDP verification checklist:
  - confirm DOM contains `#forestry-storefront-tracking-config`
  - confirm storefront loads `marketing-storefront-tracker.js`
  - confirm network POSTs to `/apps/forestry/funnel/event` on page/add-to-cart/checkout actions
  - confirm Backstage records `session_started`, `product_viewed`, `add_to_cart`, `checkout_started`
- New production diagnostics command:
  - `php artisan marketing:diagnose-storefront-tracking --tenant-id=1 --store=retail --days=30 --json`
  - reports event volume, tracker mix, identifier presence, linkage confidence, and verification failure diagnostics.
- phase-7 live verification artifact:
  - `docs/qa/phase-7-live-storefront-activation.md`
- Theme embed checkout continuity hardening:
  - checkout_started now also emits on checkout **form submit** events (not only click hooks)
  - checkout token extraction now supports action/href URL parsing before navigation.

Storefront instrumentation continuity patch (2026-04-20):
- fixed Shopify web pixel connection settings to use the extension-defined key `app_proxy_base` (Shopify rejected the previous camelCase key).
- web pixel runtime now accepts both `settings.app_proxy_base` and `settings.appProxyBase` for backward compatibility with already-connected pixels.
- added focused storefront diagnostics command for production validation:
  - `php artisan marketing:diagnose-storefront-tracking --tenant-id=1 --store=retail --days=30 --json`
  - returns machine-readable funnel counts, identifier presence rates, verification failure reasons, and order linkage confidence snapshot.

Phase 8 linkage continuity patch (2026-04-21):
- add-to-cart forms now inject hidden line-item linkage properties (`_mf_session_key`, `_mf_client_id`, `_mf_cart_token`, `_mf_checkout_token`, `_mf_fbclid`, `_mf_fbc`, `_mf_fbp`, plus `_mf_utm_*`) before submit.
- order linkage service now reads fallback identifiers from `line_items[].properties[]` in Shopify order payloads when note attributes are absent.
- attribution source-meta builder now records line-item property signals for diagnostics (`line_item_property_signals`) and enrichment continuity.
- phase-8 verification artifact:
  - `docs/qa/phase-8-linkage-continuity.md`

## MT-4C Hardening Status (2026-03-30)

MT-4C is now complete.

Completed in MT-4C Pass 1 + Pass 2 + Pass 3 + Pass 4:
- Growave wishlist and opening-balance backfill flows now require deterministic tenant ownership proof and fail closed on missing/ambiguous/conflicting ownership.
- Legacy campaign/report/helper surfaces now enforce tenant ownership rails across campaign, segment, template, recommendation, and direct-messaging chains.
- Campaign send/retry execution now validates tenant-owned recipient scope before mutation; foreign/unproven recipients are blocked.
- Campaign performance analytics/report computation now supports tenant-scoped query predicates so foreign-tenant rows are excluded at the data layer.
- First-class schema-backed tenant ownership rails now exist for legacy authoring/storage entities:
  - `marketing_campaigns.tenant_id`
  - `marketing_segments.tenant_id`
  - `marketing_message_templates.tenant_id`
  - `marketing_event_source_mappings.tenant_id`
  - `marketing_order_event_attributions.tenant_id`
- Strict-mode authoring flows previously blocked for safety are now re-enabled where storage rails are deterministic:
  - segment create/store/duplicate
  - template create/store
  - tenant-owned event mapping create/edit/update/list
- Event source mappings and attribution projection rows are now tenant-partitioned at storage + query boundaries; foreign/unresolved mapping rows remain fail-closed.
- Legacy ownership backfill now assigns tenant ownership only for provable rows using deterministic rails (campaign/profile/group/conversion, variant/template, and tenant-owned Square evidence for mapping/attribution).
- Pass 4 added explicit unresolved-tail remediation + quarantine visibility with `marketing:remediate-authoring-ownership`:
  - dry-run inventory classification across campaigns/segments/templates/mappings/attributions,
  - deterministic `--apply` ownership assignment for provable rows only,
  - ambiguous/unprovable/unsupported rows left intentionally fail-closed.
- Pass 4 also hardened customer analytics/detail attribution reads to enforce tenant-scoped Square order/attribution matching when duplicate `square_order_id` values exist across tenants.
- Tenant-sensitive admin helper commands now require tenant scope in strict mode and block foreign ownership targets:
  - `marketing:send-approved-sms`
  - `marketing:send-approved-email`
  - `marketing:generate-recommendations`
- Targeted MT-4C regression coverage now includes campaign/report isolation, schema-backed authoring ownership rails, unresolved-row remediation and quarantine behavior, tenant-owned mapping behavior, strict command ownership guards, and shared-square-order attribution isolation.

MT-4C closure criteria used in Pass 4:
- campaigns, segments, templates, mappings, and attributions are tenant-owned when proof is deterministic;
- unresolved historical rows without safe proof remain explicitly quarantined (`tenant_id` null) and fail closed on tenant-sensitive surfaces;
- unresolved inventory is now observable/remediable through an explicit operator command rather than hidden compatibility behavior.

## Post-MT-4C Operator Phase (2026-03-30)

New landlord/operator capabilities are now available behind landlord host + landlord operator auth guards:
- Explicit tenant selector flow for landlord tenant operations entry.
- Guarded tenant snapshot export workflow (tenant-scoped only) for customer/marketing recovery inspection.
- Guarded tenant snapshot restore/import workflow (bounded MVP) with strict target-tenant confirmation.
- Guarded customer modify workflow (bounded editable fields only) scoped to one selected tenant.
- Guarded customer delete workflow implemented as safe archive/redaction (not hard delete), with explicit operator confirmation.
- Immutable landlord operator action trace for export/restore/customer modify/customer archive actions, including actor, tenant, action type, status, and result context.
- Tenant-scoped snapshot download flow with blocked/success audit records.

Additional operator hardening in the follow-up pass:
- Restore now supports explicit dry-run mode (`dry_run`) that returns projected table impact without mutating rows.
- Restore now enforces stronger artifact gates before apply:
  - supported schema version
  - source tenant id + source tenant slug match
  - scope manifest table list must match data payload tables exactly
  - max snapshot artifact size guard
- Restore apply and overwrite now require typed confirmation phrases:
  - apply phrase: `apply <tenant-slug>` when dry-run is off
  - overwrite phrase: `overwrite <tenant-slug>` when overwrite mode is enabled
- Export/restore actions now require explicit operator reason strings and persist them in audit confirmation metadata.
- Snapshot export now records artifact metadata (`artifact_bytes`, `generated_at`, `expires_at`, retention days); download is blocked once artifact retention expires.
- Download now enforces tenant path prefix checks (`landlord/tenant-ops/tenant-<id>/...`) in addition to tenant/action ownership checks.
- Customer modify/archive now require typed target confirmation (`confirm_profile_id` must match selected `profile_id`).
- Tenant action trace UI now includes status summaries and richer per-action details (mode, reason, expiry, blocked error context).

Operator safety constraints in this phase:
- Every operation requires explicit tenant id + tenant slug + confirmation phrase (`confirm <tenant-slug>`).
- Cross-tenant restore/import is blocked fail-closed.
- Cross-tenant customer modify/delete is blocked fail-closed.
- Snapshot download artifacts are tenant-locked by route + audit action ownership checks.
- Landlord operator action records are append-only; update/delete mutation is blocked at the model layer.

Consistency conventions standardized in this phase:
- Landlord tenant context now uses one canonical confirmation contract across UI + controller + service boundaries.
- Destructive/overwrite operator workflows now require explicit confirmation toggles plus confirmation phrase.
- Operator action statuses now follow one pattern (`success`, `blocked`, `failed`) with shared context/result payload structure for traceability.
- Recovery workflows now share one explicit mode contract (`dry-run` vs `apply`) with consistent confirmation and audit semantics.

Bounded scope (truthful MVP):
- Snapshot restore/import supports the landlord-generated tenant snapshot artifact format from this phase.
- Restore/import remains intentionally bounded to tenant-owned marketing/customer datasets included in the snapshot scope.
- Snapshot artifact retention is bounded by operator config and enforced on download paths; this is not yet a full artifact lifecycle management suite.
- Broad cross-environment migration tooling and unrestricted operator “god mode” edits are intentionally deferred.

## Merchant Experience Consolidation Phase (2026-03-30)

This phase shifts primary execution from backend hardening to merchant-facing product clarity and onboarding momentum across the embedded Shopify shell.

What now ships for merchant experience:
- Post-login and post-install landing (`/shopify/app`) now uses one clear hierarchy:
  - what the product does
  - next best setup/import action
  - current customer/setup snapshot
  - what unlocks after import
  - what is active now vs setup next vs purchasable unlocks
- Start Here, Plans, and Integrations pages now reuse one journey model so setup guidance and CTA logic stay consistent.
- Customer workflows now include shared setup/import status framing so merchants understand readiness before acting in manage/activity/questions views.
- Import-first orientation is now explicit:
  - import state is visible (`Not started`, `In progress`, `Needs attention`, `Imported`)
  - import CTA is preserved as the first meaningful action when setup is incomplete
  - post-import path is explained in plain merchant language.
- Feature discovery and monetization visibility is now structured and non-spammy:
  - `Available Now` (active)
  - `Setup Next` (included but not configured)
  - `Unlock Next` (upgrade/add-on eligible)

Feature metadata for this major UI phase:
1. Classification: Shared core
2. Tenant scope: Mixed (tenant-scoped merchant surfaces using existing host/context rails)
3. Entitlement/access level: Plan/add-on state and module access remain canonical via existing tenant entitlement resolvers
4. Canonical dependencies reused:
   - `App\Services\Tenancy\TenantCommercialExperienceService`
   - `ShopifyEmbeddedAppController`
   - `ShopifyEmbeddedCustomersController`
   - embedded shell/navigation components and existing module checklist state
5. Shopify-specific hooks preserved: embedded query context, App Bridge bootstrap, existing embedded routes/tabs, host/context fail-closed behavior
6. Setup/onboarding implications: no new identity/import architecture; customer onboarding remains tied to canonical import runs and module setup states
7. Shopify behavior preservation requirement: MT-4C tenant protections and fail-closed access logic remain unchanged
8. Non-Shopify applicability target: Later (pattern is reusable, this pass is implemented on merchant embedded surfaces now)

Intentionally deferred after this phase:
- Broad backend/operator refactors not required for merchant UX clarity
- App Store packaging work
- Additional module implementation depth beyond current entitlement/discovery visibility
- Advanced visual regression tooling (behavioral/rendering tests remain the primary guardrail today)

## Historical release state (2026-03-27; superseded)

This branch now includes the first commercialization/operator shell on top of tenant entitlements.

Implemented and navigable now:
- Embedded product shell:
  - `/shopify/app` (overview/dashboard)
  - `/shopify/app/start` (Start Here)
  - `/shopify/app/plans` (Plans & Add-ons informational)
  - `/shopify/app/integrations` (integrations placeholder surface)
- Public product surfaces:
  - `/platform/promo`
  - `/platform/contact`
- Landlord commercial control surface:
  - `/landlord/commercial` (host-locked, pricing-first admin controls for plans/add-ons/templates/tenant overrides)
- Operator diagnostics surfaces:
  - customer email timeline provider-context filters + CSV export parity
  - birthday analytics/reporting/export/comparison flows
  - campaign delivery diagnostics/provider-context sections

Integrations surface behavior (intentional in this release):
- placeholder-first, entitlement-aware cards
- setup detail drawer per integration
- deterministic read-only status registry context per card
- fallback-first guidance (manual/CSV/continue without connector)
- no live connector sync/OAuth/jobs/webhooks/API writes from this page

Commercialization/access state:
- product shell and entitlement-aware UI are in place
- public tier model is now normalized to `Starter`, `Growth`, `Pro` (legacy keys are mapped for compatibility)
- add-on model is now normalized to `referrals`, `sms`, `additional_channels`, `bulk_email_marketing`, `future_niche_modules`
- template library foundation is now normalized to `Candle`, `Law`, `Landscaping`, `Apparel`, `Generic`
- three guarded landlord-only Stripe actions are implemented:
  - customer reference create/sync
  - subscription-prep metadata sync
  - guarded live subscription reference create/sync (explicit trigger only; disabled-by-default config flag)
- guarded Stripe preflight now requires HTTPS for remote `services.stripe.api_base` endpoints (HTTP is loopback-only for local testing on `localhost`/`127.0.0.1`/`::1`)
- staging validation support is now explicit for these guarded Stripe actions:
  - run + evidence sequence is documented in `docs/operations/staging-commercial-uat-runbook.md`
  - operator evidence template is documented in `docs/operations/staging-commercial-uat-evidence-template.md`
- latest repo-side validation status (2026-03-29):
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
    - command: `php -d memory_limit=512M ./vendor/bin/pest`
    - result: `845 passed`, `0 failed`
  - GitHub Actions results for commit `9c2502c`:
    - `linter`: `success`
    - `tests`: `success` (`ci (8.4)` and `ci (8.5)` passed)
    - `Deploy Production`: initial `failure` on push, then `success` on rerun `23687500356` after deploy-ops unblock
  - deploy-ops unblock completed in GitHub `production` environment:
    - configured `DEPLOY_HOST`, `DEPLOY_USER`, `DEPLOY_PORT`, `DEPLOY_PATH`, `DEPLOY_SSH_KEY`
    - corrected server checkout branch at `DEPLOY_PATH` to `main` so workflow `git checkout main` succeeds
  - latest production rollout for commit `dbf0762` had been completed manually before deploy automation was restored:
    - deploy command: `ssh forge@129.212.138.111 'bash /home/forge/deploy_backstage.sh'`
    - health check: `curl -sS https://backstage.theforestrystudio.com/up` returned `Application up.`
  - historical manual SSH deployment was later retired; current releases use
    the protected [atomic release workflow](docs/operations/forge-atomic-release-runbook.md)
- checkout and broad subscription lifecycle mutation writes are still intentionally disabled
- upgrade prompts are informational routing only
- multi-tenant completion estimate (historical snapshot at 2026-03-27): `45%`

Multi-tenant state:
- tenant-aware semantics are now established in email/birthday/provider diagnostics and shell module-state presentation
- full domain tenant isolation is still in progress and should not be overclaimed
- internal ops/inventory/pouring boundaries remain intentionally cautious and partially candle-shaped

Recommended next step after this push:
- deploy and run manual production verification of shell navigation, diagnostics filters/export parity, and integrations placeholder/drawer behavior before adding new scope
- use the staging operator runbook for landlord commercial assignment propagation checks:
  - `docs/operations/staging-commercial-uat-runbook.md`

## Strict Near-Term Execution Order (As of 2026-03-27)

1. Verify Candle Cash is trustworthy end to end for Modern Forestry (storefront truth, admin/backstage truth, reconciliation parity).
2. Fix email reliability for launch-critical reward/customer workflows.
3. Only then start broader platform expansion.

Do not start yet:
- broad multi-tenant refactors
- Shopify App Store packaging
- speculative AI automation work

Historical backend release-order note (superseded by the current release map):
- treat `docs/architecture/backend-release-order-2026-04-01.md` as the active split plan for the waiting backend branch
- do not promote mixed commercialization/unified-shell work to `main` until Release A stabilization is green and the later releases are separated
- prepared split branches now exist:
  - `release-a-stabilization`
  - `release-b-commercial-core`
  - `release-c-module-discovery`
  - `release-d-unified-shell`
  - `release-e-polish-docs-assets`
- Releases A through E are now merged on `main` as of `2026-04-01`.
- The active standalone follow-up track is email/provider reliability for launch-critical reward and customer workflows.

## Product Architecture References (2026-03-27 Pass)

- Business concept and commercial model:
  - `docs/architecture/business-concept-and-product-architecture.md`
- Multi-tenant implementation inventory:
  - `docs/architecture/multi-tenant-inventory-2026-03-27.md`
- Entitlements/commercial shell foundation:
  - `docs/architecture/tenant-entitlements-foundation.md`

## Production Host Rules (Current Direction)

- Canonical public marketing site: `theeverbranch.com`
- Canonical landlord/operator host: `app.theeverbranch.com`
- Canonical tenant host pattern: `<slug>.theeverbranch.com`
- Legacy host migration is edge redirect-only (Cloudflare), not app runtime host acceptance.
- Landlord routes are host-locked; tenant directory remains read-only while commercial config writes are limited to safe scope (`/landlord`, `/landlord/commercial`, `/landlord/tenants`, `/landlord/tenants/{tenant}`).
- Unknown hosts must not silently fall back to the first tenant.

## Production DNS + Wildcard TLS Verification (2026-03-27)

Migration requirements for production cutover:
- Canonical Everbranch cert/DNS must exist for `theeverbranch.com`, `app.theeverbranch.com`, and `*.theeverbranch.com`.
- Legacy domains should be terminated/redirected at edge only (Cloudflare rules), not served by Laravel runtime.

Operator runbooks:
- cutover: `docs/operations/domain-cutover-everbranch-runbook.md`
- rollback: `docs/operations/domain-cutover-everbranch-rollback.md`
- smoke checklist: `docs/operations/domain-cutover-everbranch-smoke-checklist.md`

Shopify cutover requirements:
- deploy Partner Dashboard URL changes from source-controlled `shopify.app.toml` values
- avoid stale deploy bundles/manifests that still point to pre-cutover hosts
- reauthorize required stores after cutover from canonical auth endpoints
- verify/repair webhook registrations after cutover

Working production host model:
- canonical public site: `theeverbranch.com`
- canonical landlord app: `app.theeverbranch.com`
- canonical tenant apps: `<slug>.theeverbranch.com`
- legacy aliases are edge-redirect sources only (`grovebud.com`, `app.grovebud.com`, `*.grovebud.com`, `forestrybackstage.com`, `app.forestrybackstage.com`, `*.forestrybackstage.com`)

Operator notes (important):
- Forge DNS-01 challenge must use:
  - type: `CNAME`
  - name: `_acme-challenge`
  - target: Forge-provided `verify-<token>.ssl.on-forge.com`
  - proxy status: `DNS only` (gray cloud)
- Tenant wildcard record may stay proxied:
  - `A * -> 129.212.138.111` (Cloudflare proxied is acceptable)
- If Forge verification target returns `NXDOMAIN`, regenerate a fresh challenge in Forge and update only the CNAME target.

## Historical Auth Findings (2026-03-25, Legacy Host Check)

Observed during a historical live verification on legacy host `https://backstage.theforestrystudio.com/login` (kept for audit context; canonical production direction is `*.theeverbranch.com` with Forestry Backstage aliases kept for transition-only compatibility):
- Password resets run locally do not affect production.
- Production user `johncollinsemail@gmail.com` exists, is active/approved, and password reset was successfully applied on production (`PASSWORD_MATCH=1`).
- Google login failure is currently external-credential based, not route/UI based:
  - production log shows `POST https://www.googleapis.com/oauth2/v4/token` returning `401 invalid_client`
  - message: `The provided client secret is invalid.`

What was verified on production:
- `services.google.client_secret` loaded by Laravel matches the `.env` value fingerprint (same length/hash), so this is not a runtime config drift in the app process at verification time.
- Login Google credentials are distinct from `GOOGLE_GBP_*` credentials (no accidental key collision in current config).

Google login runbook:
1. Run local/production diagnostics (masked output only):
   - `php artisan auth:doctor-google`
   - `php artisan auth:doctor-google --token-smoke`
2. In Google Cloud Console, confirm the OAuth client ID + client secret pair are from the same OAuth credential entry.
3. Update production `.env` keys:
   - `GOOGLE_CLIENT_ID`
   - `GOOGLE_CLIENT_SECRET`
   - `GOOGLE_REDIRECT_URI`
4. Rebuild Laravel runtime config on production:
   - `php artisan config:clear`
   - `php artisan config:cache`
   - `php artisan queue:restart`
5. Retry in an incognito window and check `storage/logs/laravel.log`:
   - `invalid_client` => wrong/revoked/mismatched OAuth pair
   - `invalid_grant` => credentials accepted; test/code is intentionally invalid or expired
   - `redirect_uri_mismatch` => callback URL mismatch in Google Console

Interpretation of smoke test results:
- `invalid_client` = broken client ID/secret pair
- `invalid_grant` = credentials accepted by Google

Important:
- Do not mix login keys (`GOOGLE_CLIENT_*`) with Google Business Profile keys (`GOOGLE_GBP_*`); they are separate integrations.

## Workflow Automations (2026-07-25)

**Workflow Automations** is the customer-facing Branch. **Workflow Studio** is
the visual builder inside it. The internal module and add-on identifiers remain
`workflow_automations` and `order_calendar` for backward compatibility, so
existing Modern Forestry entitlements, links, and published workflows are not
renamed or recreated.

Everbranch includes a first-party workflow runner to replace task-billed Zapier
flows for supported patterns.

Primary command:
- `php artisan automation:run`
- Optional: `php artisan automation:run --workflow=asana_to_google_calendar`
- Optional dry-run: `php artisan automation:run --workflow=asana_to_google_calendar --dry-run`

Required env keys for the Asana -> Google Calendar workflow:
- `AUTOMATION_WORKFLOWS_ENABLED=true`
- `AUTOMATION_ASANA_TO_GCAL_ENABLED=true`
- `AUTOMATION_ASANA_TENANT_ID=1`
- `AUTOMATION_ASANA_PROJECT_GID=...`
- `ASANA_PERSONAL_ACCESS_TOKEN=...` or an Asana OAuth connection
- `AUTOMATION_GCAL_CALENDAR_ID=...` (falls back to `ASANA_SKYLIGHT_CALENDAR_ID`)
- `GOOGLE_CALENDAR_CLIENT_ID=...`
- `GOOGLE_CALENDAR_CLIENT_SECRET=...`
- `GOOGLE_CALENDAR_REFRESH_TOKEN=...`

Notes:
- Modern Forestry keeps its existing runtime behavior and has a click-based
  setup path in **Workflow Automations → Connections**.
- Asana can now be connected through OAuth from that page; once connected, Everbranch can load visible projects into a picker instead of requiring a raw project GID.
- Google Calendar can be connected through OAuth from that page; once connected, Everbranch can load writable calendars into a picker instead of requiring a raw calendar ID.
- Personal access tokens still work as a fallback, but OAuth is now the smoother setup path for both sides.
- The default activation path is a tenant-scoped entitlement for Modern Forestry tenant `1`, not a plan-wide module grant.
- The scheduler runs `automation:run` every ten minutes via `routes/console.php`.
- Asana polling uses `modified_since` with a small overlap window to avoid missed updates.
- Event upserts are idempotent via the `automation_workflow_links` table (`asana_task` -> `google_calendar_event` mapping).

## Customer Loop and Bud (2026-08-07)

Customer Loop is a person-first action queue for the relationship after the
work: follow-ups, review requests, emails, texts, and social drafts. It starts
with templates and grows into a custom if/then path in the existing visual
Workflow Studio. The first release is deliberately draft-only: no Customer
Loop action sends a message or publishes a post.

Bud Core is the included deterministic workspace guide. It can explain what
the workspace can do and safely summarize registered, tenant-scoped signals;
it cannot send, publish, edit files, run code, access credentials, or work
outside the current tenant. Bud AI and speech-to-speech are separate paid
capabilities and remain disabled by default until their provider, workspace
budget, audit, and final-human-confirmation gates are complete.

Bud AI now has a separate workspace request and operator approval record with a
hard monthly cap. That approval does not itself call a model or create a bill:
the global provider switch, secret, audit ledger, typed tools, and final human
confirmation still have to be in place before usage can begin.

See `docs/architecture/customer-loop-and-bud.md` for the data, workflow,
Modern Forestry, and future-provider contract.

## Auth Redirect Diagnostics (2026-03-26)

Ship-readiness manual validation and release checklist:
- `docs/operations/auth-tenant-ship-readiness.md`

Tenant-aware login landing decisions now emit:
- event: `auth.post_login.redirect_decision`
- category: `auth.redirect`

Redirect strategy meanings:
- `intended_url`: session `url.intended` was present and passed host/query safety checks.
- `tenant_intent`: no accepted intended URL; tenant intent existed and user membership check passed.
- `role_fallback`: no safe intended URL and no usable tenant intent; role default route used.
- `safe_fallback`: role fallback returned empty; hard fallback route used.

If tenant landing looks wrong, check in order:
1. `tenant_intent_exists`, `tenant_intent_tenant_id`, `tenant_membership_passed` in the redirect decision log.
2. `intended_present` and `intended_accepted` to confirm whether intended URL safety rejected a redirect.
3. `auth.tenant_context.resolved` log around entry/callback routes (`login`, `login.store`, `auth.google.callback`, `password.reset`, `password.update`) and compare `host`, `classification`, and `strategy`.
4. User tenant membership in `tenant_user` for the intended tenant.
5. Session reset lifecycle:
   - logout should clear tenant session context
   - failed login should not set `tenant_id`
   - successful login should consume `auth.tenant_intent`

Google OAuth callback failure severity:
- known OAuth classes (`invalid_client`, `invalid_grant`, `redirect_uri_mismatch`, `state_error`) are logged as structured warnings.
- only `unknown_oauth_failure` is additionally reported as an exception.

## Landlord Host Foundation (Phase 1, 2026-03-26)

What was added:
- New pre-auth host context resolution path for all web requests:
  - `app/Services/Tenancy/PreAuthTenantContextResolver.php`
  - `app/Support/Tenancy/HostTenantContext.php`
  - `app/Http/Middleware/ResolveHostTenantContext.php`
- Middleware is prepended to the `web` stack in `bootstrap/app.php` so host context is available before auth/login handling.
- Host behavior now supports:
  - canonical landlord host (`app.theeverbranch.com` in production, configurable) => landlord context (`isLandlordMode=true`), no tenant required
  - canonical tenant host (`<slug>.theeverbranch.com` in production) => resolves tenant by slug/subdomain
  - unknown or unexpected hosts => rejected safely (`404`), no fallback to first tenant
- Existing auth tenant resolver (`GuestAuthTenantContextResolver`) now reuses this host resolver rather than duplicating host parsing logic.

Configuration added:
- `TENANCY_CANONICAL_BASE_DOMAIN` env var (default `theeverbranch.com`)
- `TENANCY_TENANT_BASE_DOMAINS` env var (default `theeverbranch.com`; restricts subdomain tenant resolution to approved base domains)
- `TENANCY_LEGACY_BASE_DOMAINS` env var (default empty)
- `TENANCY_LANDLORD_PRIMARY_HOST` env var (default `app.theeverbranch.com`)
- `TENANCY_LANDLORD_HOSTS` env var (comma-separated, default canonical-only)
- `TENANCY_LANDLORD_OPERATOR_ROLES` env var (comma-separated, default `admin`)
- `TENANCY_LANDLORD_OPERATOR_EMAILS` env var (comma-separated, optional allowlist)
- `config/tenancy.php` now exposes:
  - `tenancy.domains.canonical.*`
  - `tenancy.domains.legacy.*`
  - `tenancy.domains.public_redirect.*`
  - `tenancy.landlord.hosts`
  - `tenancy.landlord.primary_host`
  - `tenancy.landlord.alias_hosts`
  - `tenancy.landlord.operator_roles`
  - `tenancy.landlord.operator_emails`

Local setup note:
- In this implementation, `TENANCY_LANDLORD_PRIMARY_HOST` is the canonical landlord route domain (`tenancy.landlord.primary_host`) used for named route generation.
- Host examples:
  - production canonical: `TENANCY_LANDLORD_HOSTS=app.theeverbranch.com`
  - local example: `TENANCY_LANDLORD_HOSTS=app.theeverbranch.test`
- Recommended local baseline:
  - `TENANCY_LANDLORD_PRIMARY_HOST=app.theeverbranch.test`
  - `TENANCY_LANDLORD_HOSTS=app.theeverbranch.test`
  - `TENANCY_LANDLORD_OPERATOR_ROLES=admin`
  - `TENANCY_LANDLORD_OPERATOR_EMAILS=`
- Fast local login bootstrap (if your expected admin login fails):
  - `php artisan users:ensure-approved your-email@example.com 'your-password' --name='Your Name' --role=admin`
  - then sign in at `/login` and open `/landlord`
- Leave `TENANCY_LANDLORD_OPERATOR_EMAILS` blank unless you explicitly want an additional email allowlist on top of role checks.

Landlord/operator routes added (landlord-host only):
- `GET /landlord` => landlord dashboard (`landlord.dashboard`)
- `GET /landlord/commercial` => landlord commercial configuration console (`landlord.commercial.index`)
- `GET /landlord/tenants` => read-only tenant directory (`landlord.tenants.index`)
- `GET /landlord/tenants/{tenant}` => read-only tenant detail (`landlord.tenants.show`)
- Guarded by `auth`, `verified`, and `landlord.operator`
- `landlord.operator` is an interim dedicated landlord check that defaults to `admin` role only (and can optionally enforce an email allowlist) until a first-class landlord role/flag exists.
- Implemented via:
  - `app/Http/Controllers/Landlord/LandlordTenantDirectoryController.php`
  - `resources/views/landlord/dashboard.blade.php`
  - `resources/views/landlord/tenants/index.blade.php`
  - `resources/views/landlord/tenants/show.blade.php`

Read-only directory fields now surfaced from existing schema/relations:
- tenant name
- slug/subdomain
- derived status label (from existing access/users/shopify/health signals)
- `created_at`
- user count
- connected Shopify stores count
- primary Shopify store/domain
- basic readiness/health indicators derived from current data

View data path prepared for host-aware UI:
- shared on every web request:
  - `hostTenantContext`
  - `hostTenant`
  - `isLandlordMode`
- wired into auth/app layouts as `data-landlord-mode` and `data-host-tenant` attributes for future branding/runtime branching.

Tests added:
- `tests/Feature/Tenancy/LandlordHostFoundationTest.php`
  - landlord host access for authorized landlord operators
  - tenant host resolution
  - unknown host no-fallback behavior
  - `/landlord`, `/landlord/tenants`, and `/landlord/tenants/{tenant}` blocked on tenant hosts
  - non-landlord-authorized users forbidden on landlord host routes

Explicit non-goals in this phase:
- no changes to post-auth `tenant.access` enforcement semantics
- no billing checkout/subscription lifecycle actions, impersonation, or unsafe landlord writes outside commercial configuration scope
- no Candle Cash/campaign/birthdays core-table changes
- no Shopify embedded/proxy/webhook behavior changes

## Shopify (Phase 1)
Required environment keys:
- `SHOPIFY_RETAIL_SHOP`
- `SHOPIFY_RETAIL_CLIENT_ID`
- `SHOPIFY_RETAIL_CLIENT_SECRET`
- `SHOPIFY_RETAIL_STOREFRONT_ACCESS_TOKEN` (required for Modern Forestry mobile cart estimates, shipping/tax previews, and signed-in Storefront checkout handoff)
- `SHOPIFY_WHOLESALE_SHOP`
- `SHOPIFY_WHOLESALE_CLIENT_ID`
- `SHOPIFY_WHOLESALE_CLIENT_SECRET`
- `SHOPIFY_API_VERSION` (default `2026-01`)
- `SHOPIFY_SCOPES` (default `read_products,read_orders,read_all_orders,read_reports,read_analytics,read_customers,write_customers,read_discounts,write_discounts,read_webhooks,write_webhooks,read_pixels,write_pixels,read_customer_events,unauthenticated_read_checkouts,unauthenticated_read_collection_listings,unauthenticated_read_product_listings,unauthenticated_read_selling_plans,unauthenticated_write_checkouts`)
- `SHOPIFY_ALLOW_ENV_TOKEN_FALLBACK` (default `false`, legacy only)
- `SHOPIFY_ACTIVE_STORE_KEYS` (default `retail`)
- `SHOPIFY_REQUIRED_STORE_KEYS` (default `retail`)

OAuth (Admin) routes:
- `/shopify/auth/{store}`
- `/shopify/callback/{store}`
- `/shopify/reinstall/{store}`

CLI helper:
- `php artisan shopify:auth retail`
- `php artisan shopify:auth wholesale`

Notes:
- OAuth access tokens are stored in `shopify_stores` and encrypted at rest.
- CLI imports/sync use DB-installed OAuth tokens as primary source of truth.
- Static env access tokens are legacy fallback only when `SHOPIFY_ALLOW_ENV_TOKEN_FALLBACK=true`.
- Launch gating should rely on `SHOPIFY_REQUIRED_STORE_KEYS` (current launch model: `retail` required, `wholesale` optional).
- `shopify:webhooks:verify` still audits optional stores, but only required-store failures are fatal. Use `shopify:webhooks:verify --required-only` for launch-critical checks.
- `shopify:sync-customer-metafields` requires Admin API `read_customers` or `write_customers` scope; Customer Account `customer_*` scopes are not sufficient for Admin `customers` queries.
- Webhooks are verified with HMAC and dispatched to a sync queue (Phase 1).

### Forms v1 (Wholesale)

- Tenant-scoped forms scaffolding now exists for wholesale intake:
  - `form_templates`
  - `tenant_forms`
  - `form_submissions`
- Canonical template config lives in `config/forms.php`.
- The first built-in template is `wholesale_application`.
- The wholesale storefront application provisions/uses tenant slug `modern-forestry-wholesale` by default and stores submissions in `form_submissions` while still creating the native Shopify customer and `customer_access_requests` record.
- Landlord operators can provision a tenant form from a template via:
  - `POST /landlord/tenants/{tenant}/forms/templates/{templateKey}`
- Current built-in env knobs:
  - `WHOLESALE_APPLICATION_REVIEW_EMAIL`
  - `WHOLESALE_APPLICATION_STOREFRONT_TENANT_SLUG`

Mobile catalog local/testing mode:
- `MOBILE_CATALOG_FAKE_ENABLED=true` enables fake Modern Forestry catalog responses only in `local` or `testing`.
- Fake catalog mode is for iOS development only; it does not call Shopify and does not require Shopify tokens.
- Staging and production must use the real Shopify-backed catalog path with an installed `modern-forestry` tenant/store token.
- Do not add real Shopify tokens to docs, fixtures, seeders, or commits.
- Collection hero imagery is resolved server-side from the collection image first, then the best-selling product image when Shopify does not provide collection artwork.
- Keep the iOS app dumb about art selection so future catalog tweaks stay in the Laravel source of truth.
- The mobile catalog now exists to support collection-first browsing, gentler shop cards, and safer phone-facing imagery without reintroducing a second catalog source.
- Home featured products now use actual Modern Forestry order-line purchase history first, not a stale updated-at slice or Shopify-only sort; Shopify best-selling only fills gaps after inactive/unavailable products are filtered.
- Mobile product summary payloads include `variantId` when an available Shopify variant exists, so native cards can become purchaseable without a second product lookup.
- Mobile checkout supports guest checkout and attaches `customerAccessToken` only when the native app has a validated Customer Account session.
- Customer Account OAuth code exchange is handled by Laravel at `/api/mobile/v1/modern-forestry/auth/token`; iOS first reads non-secret public OAuth settings from `/api/mobile/v1/modern-forestry/auth/config` so the app does not ship stale Shopify client IDs.
- Production customer login must configure the public Headless storefront's `SHOPIFY_CUSTOMER_ACCOUNT_CLIENT_ID`. `SHOPIFY_CUSTOMER_ACCOUNT_CLIENT_SECRET` is optional and is sent only for a confidential client. Authorization, token, and GraphQL endpoints are discovery-first with env fallbacks; the HTTPS redirect URI, native callback scheme, and scopes retain safe defaults.
- The Customer Account OAuth app config is source-controlled in `shopify.app.toml` under `[customer_authentication]`. The mobile callback must stay registered there as `https://app.theeverbranch.com/api/mobile/v1/modern-forestry/auth/callback`, and the config must be released with `shopify app deploy` before Shopify accepts the callback for app login.
- On 2026-07-25, production login failed closed because the public Headless Customer Account client ID was absent and the backend incorrectly treated Shopify discovery support for `client_secret_basic` as proof that every client required a secret. The live Headless storefront is a public PKCE client: keep its existing client ID configured and do not generate or require a secret for it.
- A second 2026-06-24 `invalid_client` source was the token request shape: Shopify's live token endpoint requires `client_id` in the form body even when the client authenticates with `client_secret_basic`. Laravel intentionally sends both Basic Auth and body `client_id`.
- Shopify Customer Account auth is now discovery-first in production: Laravel prefers `https://theforestrystudio.com/.well-known/openid-configuration` and `/.well-known/customer-account-api` for the live authorization, token, and Customer Account GraphQL endpoints, then falls back to the configured env values only when discovery is unavailable.
- This matters because Shopify’s live Customer Account endpoints can drift by API version or customer-account domain; a stale hardcoded `SHOPIFY_CUSTOMER_ACCOUNT_GRAPHQL_ENDPOINT` is a direct cause of “Shopify sign-in finished, but the customer session could not be verified.”
- The live Modern Forestry discovery document currently advertises `token_endpoint_auth_methods_supported=["client_secret_basic"]`, but the public Headless client accepts the authorization-code/PKCE exchange without Basic Auth. Discovery capability must not be interpreted as a per-client secret requirement.

2026-07-08 Claude handoff: Modern Forestry native login/social sign-in state:
- iOS login hardening is code-complete on the native `next-version` branch. Relevant commits are `028d06a` (remove the 20s interactive sign-in timeout), `315039d` (use an ephemeral web auth session to prevent stale/wrong-email SSO prefill), `12bd4fb` (proactive mid-session token refresh so Rewards does not force a re-login), and `6c38aaf` (suppress false wishlist/quiz-save errors after successful saves). `a535e85` adds the Sale collection shelf.
- Production Forge must keep the Modern Forestry Headless storefront's public `SHOPIFY_CUSTOMER_ACCOUNT_CLIENT_ID`. A Customer Account client secret is not required for this public PKCE client and must not be generated merely to satisfy the backend readiness gate.
- The live Customer Account redirect is now `https://app.theeverbranch.com/api/mobile/v1/modern-forestry/auth/callback`, and the native callback scheme remains `shop.20812479.modernforestry`. This fixes Shopify's `Invalid redirect_uri scheme` error that appeared when the app sent `shop.20812479.modernforestry://shopify-customer-auth` directly to Shopify. Shopify accepts the HTTPS callback registered in `shopify.app.toml`, then Laravel bridges back to the native scheme.
- Backend safety commit `6614ad3` (`Fix mobile customer auth redirect fallback`) changes the Laravel fallback redirect from the native scheme to the registered HTTPS callback and adds a regression assertion. Targeted auth tests passed: `php artisan test tests/Feature/Mobile/ModernForestryMobileProductCatalogTest.php --filter='mobile customer auth'` returned 3 passing tests / 17 assertions.
- Live `/api/mobile/v1/modern-forestry/auth/config` was verified after the fix: `configured=true`, `redirectUri=https://app.theeverbranch.com/api/mobile/v1/modern-forestry/auth/callback`, and `callbackScheme=shop.20812479.modernforestry`.
- Google and Facebook social login credentials were created in Shopify Customer Accounts. Google OAuth client ID suffix is the Google-provided `.apps.googleusercontent.com` client used in Shopify; do not document the secret. Facebook App ID is `1548847009979092`; do not document the app secret. Facebook was verified as `On` in Shopify and appears on the hosted sign-in screen. Google was later confirmed enabled as `On` in Shopify after the credentials were saved; verify the next live hosted sign-in sheet shows Google beside Facebook before closing social sign-in QA.
- New Customer Accounts sign-in is Shopify-hosted. The logo/branding can be customized in Shopify admin, but iOS `ASWebAuthenticationSession` will still show the auth domain/title such as `shopify.com` and Apple's system "wants to sign in" context. That cannot be fully hidden without replacing Shopify Customer Account OAuth with a different auth system.
- Next TODO: improve the hosted sign-in brand/domain by creating a Shopify customer accounts subdomain such as `account.theforestrystudio.com`, setting it as the customer accounts primary domain, then updating Google and Facebook social sign-in provider settings with the new Shopify-generated JavaScript origins, redirect URLs, and deauthorize/revoke URLs. This is the only likely path to make Google say `Continue to account.theforestrystudio.com` instead of `Continue to shopify.com`; it is a Shopify/DNS/OAuth-provider configuration task, not an iOS code fix.
- Verification already performed: one simulator build of the native app succeeded, one physical-device build for John's iPhone succeeded, the app installed on John's iPhone, and `xcrun devicectl` launched `com.theforestrystudio.modernforestry`. Use Terminal/Xcode for follow-up builds rather than VS Code if code-5 crashes recur; a prior watcher mitigation added `.vscode/settings.json` to exclude build output.

Recent mobile catalog pass notes:
- Collection payloads now request collection media plus best-selling product imagery so the phone app can show stronger shelf art.
- Collection image URLs now fall back to the best-selling product image when Shopify omits collection artwork, which keeps the Shop screen from showing empty hero cards.
- The collection service now prefers a collection image first, then a hero product image, so the mobile app can present a full-screen collections experience without inventing its own art rules.
- The current mobile work is intended to support the iOS Shop tab, not a separate backend catalog UI.
- Folder-specific notes for the mobile catalog live in `app/Services/Mobile/README.md`.

### Modern Forestry Native Reviews + Wishlist

Modern Forestry now uses Backstage-owned canonical review and wishlist flows on the Shopify storefront. Growave remains import-only source data and must not be used as a runtime storefront dependency.

Storefront app-proxy endpoints:
- `GET /apps/forestry/product-reviews/status`
- `POST /apps/forestry/product-reviews/submit`
- `GET /apps/forestry/wishlist/status`
- `POST /apps/forestry/wishlist/add`
- `POST /apps/forestry/wishlist/remove`
- `POST /apps/forestry/wishlist/lists/create`

Contract/runtime expectations:
- Product review status always returns the native widget contract and `task.button_text = "Write a review"`.
- Product review rewards are tenant-scoped and, for Modern Forestry, default to `$1` (`100` cents).
- Reward credit is issued only after a fulfilled/completed order-line match for the same product passes dedupe checks.
- Guest reviews are allowed, but guest reviews do not receive Candle Cash unless they resolve to a qualifying customer/order match.
- Wishlist supports guests through `guest_token`, named lists, and merge-on-auth when a known customer resolves later.
- Reviews and wishlists must resolve through tenant-scoped Backstage data. `shopify_stores.tenant_id` must be present for the storefront store context.
- Storefront UX expectations:
  - All non-hero images use a shared premium border radius; hero/banner imagery remains square.
  - A left-fixed floating drawer stack stays visible sitewide, with `Reviews` first and `Wishlist` directly beneath it.
  - On product pages, the floating reviews drawer defaults to that product's reviews and offers a `See all reviews` path into the sitewide feed.
  - Wishlist entry points keep using the existing persistent wishlist contract and can render inside the floating wishlist drawer without redirecting to the account page.
  - On PDP meta stacks, reviews render on the left and wishlist actions on the right on desktop; they stack gracefully on smaller breakpoints.
- Backstage review moderation now captures admin responses (with responder + timestamps), exposes customer review counts/filters, and sends a single customer notification email the first time a response is posted. Responses surface in the Backstage list/detail views and in the approved storefront review payload.

Cutover/removal notes:
- Theme/runtime Growave widgets must stay disabled or removed.
- Any remaining Growave Shopify app embed or ScriptTag output must be removed operationally after deploy.
- Growave historical reviews/wishlists may still be imported into canonical Backstage rows, but live storefront reads/writes must use only Backstage-owned tables.

Observed live state on 2026-03-31:
- The production app proxy is returning the native review contract (`Write a review`, `$1.00` reward) and guest wishlist flows are succeeding end to end.
- The Shopify live theme path at `modernforestry.myshopify.com` is serving the cutover theme (`159310446851`) and no longer requests Growave assets at runtime.
- The remaining sign-off blocker is the custom storefront domain `theforestrystudio.com`, which still serves stale HTML from the older `Prestige` theme (`136487764227`) with Growave loader output still present.
- That stale body persists under cache-busting query params and `Cache-Control: no-cache`, and it also persists when the custom host is forced directly to Shopify's edge IP (`23.227.38.65`) via `curl --resolve`.
- Shopify response headers on the custom-domain path still report live theme `159310446851`, so the remaining mismatch is now best described as a custom-host Shopify render/cache/routing problem outside the app/backend repo, not a remaining proxy-contract defect.
- Treat the final cutover issue as an external operational blocker. The Backstage proxy contract is live and aligned.
- Exact next action: purge or bypass the custom-domain cache layer and re-test `theforestrystudio.com`; if the body still reports theme `136487764227`, escalate to Shopify support with the host-specific mismatch evidence.

## Deployment (GitHub Actions -> Production)
This repository deploys with `.github/workflows/deploy.yml`.

Triggers:
- Push to `main` (automatic deploy)
- Manual run via `workflow_dispatch` in GitHub Actions (with an emergency
  `run_tests` toggle; migration safety is never skipped)

Owner workflow:
```bash
git add .
git commit -m "Describe change"
git push origin main
```

Required GitHub secret (configure in the `production` environment):
- `FORGE_DEPLOY_HOOK_URL`

Required test prerequisites (configure in the `Testing` environment when the
private package is present):
- `FLUX_USERNAME`
- `FLUX_LICENSE_KEY`

Optional read-only Forge diagnostics use production secret `FORGE_API_TOKEN`
plus production variables `FORGE_ORGANIZATION_SLUG`, `FORGE_SERVER_ID`, and
`FORGE_SITE_ID`. Use the narrowest read scopes Forge offers. The diagnostic
only runs after deployment verification fails and never changes Forge state.

Release failure alerts, nightly data-free MySQL schema-drift checks, approved
schema-baseline refreshes, and safe staging restore drills are documented in
`docs/operations/release-observability-and-recovery.md`.

What Flux is doing in this project:
- The app depends on the private `livewire/flux` UI package from Composer.
- Flux provides the Blade UI components used throughout the Laravel/Livewire shell, including login/auth screens, settings pages, headers, sidebars, nav, modals, badges, buttons, inputs, and other shared interface pieces.
- In this repo you can see that dependency in `composer.json`, the CSS import in `resources/css/app.css`, and many `<flux:...>` components under `resources/views/`.
- Practically, buying Flux is paying for the UI component library and private package access that this app already uses, plus the ability for GitHub Actions and fresh environments to run `composer install` without failing on that private dependency.
- If you do not want to buy Flux, the alternative is to remove/replace those Flux components and styles across the app with another UI system.

Release sequence:
- Pull requests run the full PHP/asset test gate and a separate MySQL 8.4
  gate that lints changed migrations, simulates interrupted migration
  recovery, and rehearses the prior-release schema upgrade.
- On merge, GitHub reuses that result only when the release tree is identical
  to the merged PR tree and the named PR checks succeeded. Direct pushes,
  unverifiable merges, and ordinary manual releases run the complete gates
  again. Any schema, migration, database-config, or migration-tooling change
  always repeats the MySQL gate on the merged release.
- Only then does GitHub POST to the protected Forge deployment hook.
- Forge builds in a new release directory, runs compatible migrations, and
  atomically activates the candidate.
- GitHub polls `https://app.theeverbranch.com/ready` until it reports the exact
  GitHub commit. A hook acknowledgment or Forge status is not activation proof.

For migration development, run `composer lint:migrations` and follow
`docs/operations/migration-safety-gate.md`. The full release and rollback
procedure is in `docs/operations/forge-atomic-release-runbook.md`.
- Released migrations remain immutable by default. The five historical
  clean-install identifier/key repairs discovered by the MySQL rehearsal are
  constrained by exact before/after SHA-256 values in
  `scripts/ci/legacy-migration-compatibility-manifest.php`; any further byte
  change fails CI. This mechanism is only for a migration that cannot execute
  on supported MySQL, never for ordinary schema evolution.
- Production deploys are concurrency-guarded so only one candidate runs at a
  time. Direct Forge push-to-deploy remains off.

Known release failure paths:
- If the workflow stops at secret validation, configure
  `FORGE_DEPLOY_HOOK_URL` in GitHub's `production` environment.
- If Migration Safety fails, leave production on its current release and fix
  the named lint, partial-state, or schema-rehearsal error. Do not bypass it.
- If Forge accepts the hook but `/ready` remains stale, inspect the optional
  Forge deployment summary in the failed GitHub job. The old release remains
  authoritative until `/ready` reports the exact candidate SHA.
- If a newly activated release is unhealthy, use Forge's retained prior release
  for rollback, then investigate without deleting or rewriting customer data.

Manual deploy:
1. Go to GitHub -> Actions -> `Deploy Production`.
2. Click `Run workflow`.
3. Choose `main`. The standard path runs the full test/build and MySQL gates.
   Only an explicitly approved emergency may set `run_tests` to false; the
   MySQL Migration Safety Gate still runs.

Temporarily disable deploy:
- In GitHub -> Actions -> `Deploy Production` -> `...` menu -> `Disable workflow`.

## Shopify Embedded Session Cookies
- Embedded Shopify Admin requests run inside an `admin.shopify.com` iframe, so production session cookies must allow secure cross-site usage.
- Production env should include:
  - `SESSION_SECURE_COOKIE=true`
  - `SESSION_SAME_SITE=none`
  - `SESSION_PARTITIONED_COOKIE=true`
- After changing those values, run:
  - `php artisan optimize:clear`
  - `php artisan config:clear`

## Everbranch Environment, Stripe, and Sender Ownership

- Local development values live only in the ignored `.env` file. `.env.example` is the committed key-name/default template and must never contain real credentials.
- Production values live in the Laravel Forge/server environment for `app.theeverbranch.com`; live Stripe, SendGrid, Twilio, Shopify, or webhook secrets do not belong in local files, GitHub, issue comments, or chat.
- Stripe direct billing uses `STRIPE_ACCOUNT_ID`, `STRIPE_KEY`, `STRIPE_SECRET`, and `STRIPE_WEBHOOK_SECRET`. Paste the complete Stripe-issued value with its prefix intact (`acct_`, `pk_test_`/`pk_live_`, `sk_test_`/`sk_live_`, `whsec_`). Never manufacture a key by adding a prefix to another identifier.
- A production-host sandbox may temporarily use test-mode Stripe keys only when `EVERBRANCH_STRIPE_TEST_MODE_ON_PRODUCTION_ALLOWED=true` and the enabled flow has a concrete tenant allowlist such as `front-yard-foods`; never use `*` for sandbox rollout.
- Agreement checkout stays disabled until `config:doctor` accepts the credential mode and the webhook, tax-decision, Relay-payout, and tenant-allowlist gates are satisfied.
- Everbranch owns the platform provider relationships. Customer-facing marketing remains tenant-branded: email requires a verified tenant sender/domain and SMS requires the tenant's approved subaccount, Messaging Service, and number.
- Modern Forestry is the only legacy global-sender fallback. Its Forestry Studio identity remains valid for tenant 1, but another tenant must fail closed rather than inherit that email, reply-to address, SendGrid credential, Twilio account, or number.
- Everbranch-branded platform email/SMS remains disabled until separate verified Everbranch sender identities are configured.

## Twilio SMS Configuration
- Set `TWILIO_ACCOUNT_SID` and `TWILIO_AUTH_TOKEN`.
- Preferred: configure `MARKETING_TWILIO_SENDERS` as a JSON array of sender objects. All senders share the same `TWILIO_ACCOUNT_SID` and `TWILIO_AUTH_TOKEN`.
  - MG sender:
    - `[{"key":"toll_free","label":"Toll-free","type":"toll_free","status":"active","enabled":true,"default":true,"phone_number_sid":"PN...","messaging_service_sid":"MG..."}]`
  - Direct sender:
    - `[{"key":"local","label":"Local","type":"local","status":"active","enabled":true,"phone_number_sid":"PN...","from_number":"+15555550123"}]`
  - Mixed sender config:
    - `[{"key":"toll_free","label":"Toll-free","type":"toll_free","status":"active","enabled":true,"default":true,"phone_number_sid":"PN...","messaging_service_sid":"MG..."},{"key":"local","label":"Local","type":"local","status":"pending","enabled":false,"default":false,"phone_number_sid":"PN...","from_number":"+15555550123"}]`
  - `phone_number_sid` is metadata only.
- Optional: set `MARKETING_TWILIO_DEFAULT_SENDER` to force the default sender key.
- Backward-compatible migration fallback:
  - `TWILIO_MESSAGING_SERVICE_SID` (recommended, must start with `MG`), or
  - `TWILIO_FROM_NUMBER` (E.164 format like `+18339625949`).
- Enable provider flags:
  - `MARKETING_SMS_ENABLED=true`
  - `MARKETING_TWILIO_ENABLED=true`
- Operational verification:
  - `php artisan marketing:send-test-sms +15551234567 "Test message" --sender=toll_free`

## Candle Cash Gift Reporting
- Gift transactions now persist `gift_intent`, `gift_origin`, `notified_via`, `notification_status`, and `campaign_key` in `candle_cash_transactions`.
- Backstage surfaces a `Gift insights` tab under Candle Cash (`/marketing/candle-cash/gifts-report`) that summarizes total gifts, intent/origin/notification breakdowns, actor attribution, recent gift rows, and a simple post-gift conversion proxy.
- Use the date filters on that page to focus on a specific window and understand whether gifted customers later placed orders.

## Tenant Rewards Policy Layer
- Tenant rewards management extends the existing Candle Cash execution engine (wallet, issuance, redemption, reconciliation) instead of creating a parallel rewards system.
- Embedded Shopify API now includes tenant policy endpoints:
  - `GET /shopify/app/api/rewards/policy`
  - `PATCH /shopify/app/api/rewards/policy`
  - `POST /shopify/app/api/rewards/policy/review`
  - `POST /shopify/app/api/rewards/policy/defaults/alpha`
- Writes are entitlement-aware and fail closed:
  - eligible tenants can edit policy
  - non-eligible tenants are read-only/upsell
- Policy domains are stored in existing tenant settings keyspace (`tenant_marketing_settings`) with runtime-compatible keys such as:
  - `candle_cash_program_config`
  - `candle_cash_notification_config`
  - `candle_cash_finance_config`
  - `candle_cash_access_state`
- Phase 2 policy safety and operator UX additions:
  - field control metadata (`editable`, `editable_with_warning`, `restricted`) returned from service layer
  - plain-English summary generation via `TenantRewardsPolicySummaryService`
  - business warning model with `errors` / `warnings` / `info`
  - customer message previews for SMS + email rendered from live policy
  - lightweight policy versioning in tenant settings (`candle_cash_policy_version_meta`, `candle_cash_policy_versions`)
  - append-only audit history for policy changes via existing operator action audit model
  - review-and-publish flow in embedded rewards notifications UI
  - alpha starter defaults path (`Candle Cash`, second-order `$10`, minimum spend `$50`, 90-day expiry)
- Phase 3 launch-readiness additions:
  - tenant reminder scheduling via `TenantRewardsReminderScheduleService`
  - reminder event history reusing `marketing_automation_events` through `TenantRewardsReminderLogService`
  - launch readiness evaluation via `TenantRewardsPolicyReadinessService`
  - separate email vs text reminder timing (`email_reminder_offsets_days`, `sms_reminder_offsets_days`) with legacy `reminder_offsets_days` backward compatibility
  - policy-version traceability included in reminder previews/history (`runtime_traceability`, reminder event `policy_version`)
  - live readiness panel, publish change preview, and customer reminder history in the embedded rewards notifications workspace
  - Alpha starter confirmation summary showing the active recommended setup in plain business language
- Phase 4 operational additions:
  - live reminder dispatch orchestration via `TenantRewardsReminderDispatchService` using the existing SendGrid and Twilio delivery paths
  - hourly reminder processor command: `php artisan marketing:process-tenant-rewards-reminders`
  - reminder activity + analytics reporting in the embedded rewards workspace via `TenantRewardsReminderAnalyticsService`
  - rewards reminder outcomes logged as sent / failed / skipped with version-aware reminder keys in `marketing_automation_events`
  - stronger merchant-managed exclusions for limited releases, collections, product tags, and specific products
  - clearer channel strategy controls (`online_only`, `show_issued_online_redeemed`, `exclude_shows`) with unsupported combinations shown as unavailable instead of enabled
  - Alpha launch checklist, launch summary, and recommended next steps in plain business language
  - operator-safe support actions through the reminder processor command (`--dry-run`, `--reward`, `--profile`, `--channel`, `--mark-skipped`, `--force`)
- Phase 5 control, observability, and finance additions:
  - reminder explainability/debug support built on the existing schedule + dispatch services, exposed through embedded rewards support actions
  - finance visibility via `TenantRewardsFinanceSummaryService`:
    - estimated outstanding rewards liability
    - issued vs redeemed vs unredeemed value
    - breakage estimate
    - realized discount value
    - expiring-soon reward value
  - CSV exports for:
    - reminder history
    - reward issuance
    - reward redemption
    - expiring rewards
    - finance summary
  - filterable reminder reporting in the embedded rewards workspace:
    - date range
    - channel
    - status
    - reward type
  - launch/readiness health signals such as:
    - SMS not configured
    - no reminders sent recently
    - high skip rate
    - large expiring reward volume
  - lightweight impact view showing projected reminder volume, expiring rewards, and redemption exposure from recent data
  - optional queued reminder dispatch hardening:
    - `php artisan marketing:process-tenant-rewards-reminders --queue`
    - queued job `DispatchTenantRewardsReminderJob`
    - idempotent unique reminder jobs by tenant/reward/channel/timing/version
    - safe retry/backoff without duplicating reminder sends
  - narrow support tooling in the existing embedded rewards workflow:
    - explain a specific reminder outcome
    - load reminder history for one customer
    - requeue one eligible reminder
    - mark one reminder as skipped with a reason
  - support/operator actions remain append-only and traceable through the existing landlord operator audit model
- Phase 6 automation, trust, and monetization readiness additions:
  - tenant operations/runtime state via `TenantRewardsOperationsService` using the existing tenant settings layer:
    - `candle_cash_operations_config`
    - `candle_cash_team_access_config`
    - `candle_cash_automation_state`
  - automatic reminder processing status for eligible live tenants:
    - automation mode (`automatic` / `manual`)
    - default mode is `manual` until a tenant explicitly switches automation on
    - last run time
    - last success time
    - last failure time
    - failure count
    - scheduler respects tenant automation mode so manual tenants are skipped by cron
    - "Automation is running" / "Automation is off" / "Automation needs attention" messaging in the rewards workspace
  - scheduled finance-report delivery reusing the existing export + email stack:
    - `php artisan marketing:send-tenant-rewards-finance-reports`
    - daily / weekly finance snapshots
    - signed CSV download links included in scheduled finance emails
  - finance exports now include a signed-download path for scheduled delivery:
    - `GET /rewards/policy/exports/signed/{tenant}/{type}`
  - alert surfacing built on existing reminder reporting + finance summary state:
    - no reminders sent in the configured window while automation mode is automatic
    - high skip rate
    - failure spike
    - large expiring reward volume
    - liability above threshold
    - optional alert email delivery through the existing SendGrid path
  - lightweight team access rules now cover:
    - who can edit program settings
    - who can publish live changes
    - who can switch automation mode
    - who can use reminder support tools
  - lightweight team access controls in the existing rewards workspace:
    - who can edit program settings
    - who can publish live changes
    - who can use reminder support tools
  - module-usage visibility for commercial readiness:
    - rewards module enabled state
    - rewards issued
    - rewards reminders sent
    - included-limit watch/high states where limit data is available
  - lightweight "What happens if..." simulation from recent tenant data:
    - reward value change impact
    - expiration change impact
    - projected reminder volume
    - near-term expiring reward value
- Architecture and rollout details: `docs/architecture/tenant-rewards-management-layer.md`.

## Email Provider-Context Reporting
- Birthday analytics and exports expose provider context directly from canonical delivery metadata in `marketing_email_deliveries`.
- Supported reporting dimensions include:
  - `provider_resolution_source` (`tenant`, `fallback`, `none`, `unknown`)
  - `provider_readiness_status` (`ready`, `unsupported`, `incomplete`, `error`, `not_configured`, `unknown`)
- Embedded birthday analytics filters now include provider resolution/readiness context, and exports include matching breakdown rows.
- Campaign delivery diagnostics now show provider resolution/readiness/runtime-path summaries per campaign.
- Customer email timeline now shows row-level provider-context labels plus summary chips (tenant vs fallback paths, unsupported/incomplete attempts, and legacy/unknown rows) on `marketing.customers.show`.
- Customer email timeline now supports operator filters for `provider_resolution_source` and `provider_readiness_status`.
- Customer email timeline CSV export now has filter parity via `marketing.customers.email-deliveries.export` (`/marketing/customers/{marketingProfile}/email-deliveries/export`) and includes provider-context labels for legacy/unknown rows.
- Architecture details: `docs/architecture/birthday-provider-context-reporting.md`.

## Operational Architecture Guidance
- For cross-domain boundary decisions (tenant/platform vs reusable ops primitives vs candle-specific logic), use:
  - `docs/architecture/operational-multi-tenant-direction.md`
- This guidance is intended for future implementation runs touching customers, inventory/internal ops, order workflows, and lifecycle communications.

## Storefront Rewards Sidecar (Theme Repo)
- The current `/pages/rewards` UI sidecar lives in the separate Shopify theme repository:
  - `/Users/johncollins/projects/modernforestry-live-theme`
  - implemented in `assets/forestry-rewards.js` + `assets/forestry-rewards.css`
- Recent sidecar update delivered:
  - compact theme toggle/dropdown
  - removed top rewards-summary clutter
  - unified birthday reward + intake into one expandable card
  - collapsible opportunity cards for compact default scan
  - removed task/reward history blocks from page layout
  - mobile/desktop spacing and hierarchy polish
- Backend remains canonical for identity/rewards state; sidecar only presents and invokes existing contracts.

## Rewards Status Stall + Cart CTA Remediation (2026-04-07)
This section records what behavior was observed, what was changed, and what should be monitored for side effects.

### What the site was doing before this fix
- Storefront rewards status calls were intermittently timing out from the custom domain:
  - `GET /apps/forestry/candle-cash/status`
  - `GET /apps/forestry/rewards/available`
- At the same time, lighter app-proxy routes were healthy:
  - `GET /apps/forestry/health`
  - `GET /apps/forestry/customer/status`
- On cart/rewards surfaces, fallback state often rendered:
  - `cta_label = "Check reward status"`
  - message about checking redemption access
  - CTA looked non-actionable (disabled-looking pending state for some served JS/HTML combinations).

### Root cause pattern identified
- Storefront runtime was still hitting a heavy tenant policy resolve path intended for richer Backstage/admin payloads.
- That heavier path made storefront reward/status responses more vulnerable to latency spikes/timeouts.
- A separate custom-domain HTML/asset cache drift could intermittently re-serve stale fallback snapshots and stale script revisions, creating mixed behavior even after code changes were pushed.

### Backend changes shipped
- `TenantRewardsPolicyService`:
  - added lightweight `storefrontSnapshot(?int $tenantId)` accessor for storefront-safe payload needs only.
- `MarketingShopifyIntegrationController`:
  - `storefrontProgramPayload()` now uses the lightweight snapshot instead of full `resolve()` path.
  - added slow-request instrumentation for storefront scopes:
    - `available_rewards`
    - `candle_cash_status`
  - warns when request duration exceeds `marketing.shopify.storefront_slow_request_ms` (default `1500ms`, floor `250ms`).
- Added operational command for canonical page refresh:
  - `php artisan marketing:touch-shopify-page-cache retail --handle=rewards`
  - supports `--dry-run`.
  - note: Shopify GraphQL mutation uses `pageUpdate(id: ..., page: ...)` signature.

### Theme/runtime changes shipped
- `assets/forestry-rewards.js`:
  - pending/neutral coming-soon state now renders actionable retry button:
    - `data-action="refresh-status"`
  - retry action forces re-hydration:
    - `loadAndRender(root, { force: true })`
  - fail-closed behavior remains intact (no accidental redemption enablement when API is unavailable).
- Additional cache-hardening edits were shipped in theme layout/cart templates to reduce stale script pinning risk from cached page shells.

### What changed in user-facing behavior
- Before:
  - pending state could appear dead/non-clickable.
  - users could remain stuck on stale fallback copy while status API recovered.
- After:
  - pending state has explicit retry behavior.
  - storefront status endpoints are on lighter code path and return promptly under normal load.
  - fallback remains neutral and safe while API is unavailable.

### Operational notes from this rollout
- The active live theme during this incident was `#159737250051` (`rewards-cache-reset-20260407`), not the older previously-tracked ID.
- Custom-domain cache drift still needs operational handling when stale HTML/script revisions reappear.
- The page-touch command successfully forces canonical `/pages/rewards` regeneration, but does not by itself guarantee custom-domain CDN/edge purges for every cached shell.

### Areas to re-check for possible side effects
- Storefront contract payload integrity:
  - `program`, `copy`, `redemption_access`, and reward/task rendering paths across page/cart/drawer surfaces.
- Any logic that depends on rich policy metadata:
  - storefront now intentionally receives only lightweight policy subset.
  - Backstage/admin flows should continue using full policy resolve path.
- Latency instrumentation volume:
  - monitor warning rates for `shopify storefront request slow`.
- Theme shell consistency across hosts:
  - `/pages/rewards`
  - `/cart`
  - ensure custom domain and myshopify domain serve the same current asset versions.

### Cross-feature sanity checklist (because this touched shared rewards plumbing)
- Google review reward behavior:
  - auto mode still uses `POST /apps/forestry/google-business/review/start`.
  - manual fallback (when approval/sync not ready) still routes through task submission with pending manual review.
- Internal product review rewards:
  - verified review submit path still creates/awards Candle Cash once per qualifying rule.
- Consent/signup bonuses:
  - login/register and rewards CTA opt-in flows still call `POST /apps/forestry/consent/opt-in` and award configured bonuses.
- Redemption access authority:
  - access state remains API-authoritative (`/apps/forestry/candle-cash/status`) and fail-closed during API failure.
- Admin surfaces:
  - Backstage policy/analytics pages must keep full `resolve()` behavior (no storefront fast-path substitution).

### Verification commands used in this remediation
- Endpoint health/latency checks:
  - `curl -sS -m 8 https://theforestrystudio.com/apps/forestry/candle-cash/status`
  - `curl -sS -m 8 https://theforestrystudio.com/apps/forestry/rewards/available`
  - `curl -sS -m 8 https://theforestrystudio.com/apps/forestry/health`
- Canonical rewards page touch:
  - `php artisan marketing:touch-shopify-page-cache retail --handle=rewards`

## Candle Cash GA Rollout (2026-04-08)
This update removes the temporary beta redemption rollout gate and keeps Candle Cash redeemable for normal eligible users.

### What behavior existed before
- Storefront/public redemption access depended on `marketing.candle_cash.temporary_storefront_live_email_allowlist`.
- Non-allowlisted users could be hard-blocked with `coming_soon` states and `COMING SOON!` CTA copy.
- Public rewards lookup UI included selected-account fallback copy.

### What changed
- `CandleCashAccessGate` now treats storefront redemption access as GA (`redeem_enabled=true` by default runtime path).
- Shopify and public redemption controllers no longer emit beta-only `coming_soon` copy/codes for rollout gating.
- Public rewards lookup view no longer defaults to selected-account/`COMING SOON!` copy.
- Legacy env/config key `MARKETING_CANDLE_CASH_TEMP_LIVE_EMAIL_ALLOWLIST` is retained only for compatibility and is now effectively ignored by access gating.

### What remained intentionally unchanged
- All redemption integrity/safety controls in `CandleCashService`:
  - active reward checks
  - insufficient-balance enforcement
  - single-open-code controls (`max_open_codes`)
  - duplicate/idempotent task protections
  - Shopify discount-sync fail-safe with automatic balance restoration

## Shared Field Operations Branches (2026-07-13)

- QuickBooks is a reusable, default-disabled, read-only Branch. Tenant OAuth, audit/import, owner reporting, encrypted snapshots, manual refresh, and per-connection scheduled sync must remain tenant-scoped. Financial cards are owner/admin-only; operational Reporting remains available to team members.
- Documents is a reusable, default-disabled Branch for private files and selected iCloud photos. Files use authenticated downloads, team/owner visibility, searchable text/tags, multi-job links, and an audit history.
- Estimator is a reusable, default-disabled Branch dependent on Field Service. It uses owner-reviewed historical pricing to create Everbranch-only drafts and performs no QuickBooks write-back.
- Global dashboard/report ranges are `1d`, `1w`, `1m`, `30d`, and `ytd`, with current calendar month as the default. Accounting invoices are `work billed`; only jobs with `completed_at` are `jobs completed`.
- See `docs/collins-electric-access-and-quickbooks.md` for the first-tenant rollout and access guardrails.

## Collins mobile field workflow refinement (2026-08-04)

- Current work is now a simplified job list with evenly spaced Calendar, Invoices, New Job, and Refresh actions. Admins/managers open to All Current Jobs; field employees open to My Jobs. Jobs can be safely removed from that list by archiving them; no imported accounting, photo, time, task, or operational history is hard-deleted.
- QuickBooks invoices never create a field job automatically, including invoices with a service address or an open balance. They are surfaced as draft-job opportunities in the admin Work screen and Invoice Desk; the admin reviews the prefilled draft, then deliberately saves and links the job. Existing invoice-created import jobs are archived on the next QuickBooks sync, preserving their audit history. Paid and full-history invoice views remain available.
- Every job has a dedicated lock-box-code field and a Plans section for job-specific PDFs or plan images.
- Job actions focus on communication, customer contact, and camera capture. Only employee/member accounts see the job clock-in action; administrative controls do not expose field clock-in.
- Team messages are newest-first with unread counts, search, and a New Message picker for a person or job. QuickBooks remains an explicit connection action when its workspace is disconnected.

## Future Purchasable Add-Ons (Tenant-Scoped)
- Build future apps/modules as tenant-scoped add-ons attached to the shared platform shell.
- Reuse canonical identity and marketing architecture:
  - `marketing_profiles`
  - `customer_external_profiles`
  - `marketing_profile_links`
  - existing sync/service pipelines
- Prefer extending existing signed storefront/API contracts before adding new surfaces.
- Feature access must be tenant-scoped and billing-aware (no global hardcoded availability).
- Do not fork per-tenant architecture; use one reusable module with tenant-level configuration.

## Shopify Embedded Messaging Workspace (Tenant-Gated Add-On)
- New embedded workspace route/tab:
  - page route: `/shopify/app/messaging`
  - nav registration: `app/Services/Shopify/ShopifyEmbeddedPageRegistry.php` (`key=messaging`, label `Messages`, `requires_enabled_access=true`)
- Gating model:
  - module key: `messaging`
  - add-on mapping: `module_catalog.addons.messaging.modules=['messaging']`
  - commercial/Stripe readiness mapping: `commercial.addons.messaging` + `commercial.stripe_mapping.addons.messaging`
  - non-enabled tenants do not see the tab and cannot use messaging APIs.
- Modern Forestry default:
  - migration `2026_04_03_091000_seed_modern_forestry_messaging_entitlement.php` seeds an enabled entitlement for tenant slug `modern-forestry`.
- Customer search reuse:
  - reuses existing Customers-grid query conventions via `ShopifyEmbeddedCustomersGridService::searchProfilesForMessaging`.
- Group model/persistence:
  - tenant-scoped saved groups in `marketing_message_groups`
  - members in `marketing_message_group_members`
  - tenant rail fields added by `2026_04_03_090000_extend_marketing_message_groups_for_tenant_workspace.php`.
- Automatic audience:
  - `All Subscribed` is optional (never auto-selected) and channel-aware.
  - audience derivation uses effective consent truth:
    - canonical channel consent flags, plus
    - legacy-import subscribed signals (`yotpo_contacts_import`, `square_marketing_import`, `square_customer_sync`) when no newer opt-out/revoked event supersedes them.
  - channel sendability still requires valid contact identity:
    - SMS eligible: consent + valid phone normalization/E.164
    - Email eligible: consent + normalized valid email
  - audience diagnostics endpoint:
    - `GET /shopify/app/api/messaging/audience-summary`
    - returns displayed count + query candidate + resolved sendable count by channel
- Preview/confirmation flow:
  - `POST /shopify/app/api/messaging/preview/group` returns recipient estimate before final send
  - group sends dispatch only after explicit preview confirmation in the Messaging UI
- Send pipeline reuse:
  - SMS: existing `TwilioSmsService`
  - Email: existing `SendGridEmailService`/tenant email dispatch path
  - history/logging uses `marketing_message_deliveries` and `marketing_email_deliveries`.
- Implementation/testing details:
  - `docs/architecture/shopify-embedded-messaging-workspace.md`

## Legacy Subscription Reconciliation (Yotpo + Square)
- Tenant-scoped maintenance command:
  - `php artisan marketing:reconcile-legacy-subscriptions --tenant-id={id} [--dry-run] [--limit=500]`
- Purpose:
  - reconcile legacy imported subscribed customers back into canonical profile consent flags when historical import truth exists but current flags are off.
- Legacy source truth used:
  - `marketing_consent_events.event_type=imported` from:
    - `yotpo_contacts_import`
    - `square_marketing_import`
    - `square_customer_sync`
- Safety rails:
  - command fails closed without `--tenant-id`
  - channels with newer explicit opt-out/revoked events are not re-enabled
  - reconciliation updates are tagged with `source_type=legacy_import_reconciliation`
  - context includes reward/task suppression intent (`suppress_subscription_rewards`, `do_not_issue_candle_cash`, `do_not_enqueue_new_subscriber_tasks`)
- Canonical behavior:
  - reconciliation mode re-enables imported subscribed channels and clears stale `*_opted_out_at` values only for channels being reconciled
  - standard opt-in flows still keep their normal reward behavior (`email-signup`, SMS consent bonus)
# Everbranch Website Commerce

Everbranch Website is a separately entitled, default-disabled managed website and native commerce product. It provides a theme overview, full-screen live editor, tenant-owned pages, Website products/services, shopper records, carts, native Website orders, and Stripe Connect payment handoff. It does **not** use, migrate, or alter Shopify checkout, Shopify catalog data, legacy `orders`, customer records, rewards, provider connections, or Modern Forestry flows.

For multi-channel operations, **Sales channels** provides a tenant-scoped,
read-only summary of confirmed revenue and order counts by source. Native
Website payments appear beside existing sources only after payment confirmation;
the summary never copies Website orders into legacy `orders`, merges shoppers,
or changes Shopify checkout and fulfillment workflows.

Website Commerce is an optional retail branch, not the default workflow for
service businesses. Jobs, estimates, and invoices remain the primary path for
field-service tenants. Native orders retain separate order, payment,
fulfillment, shipment, refund, and timeline state with immutable customer,
address, price, and line-item snapshots.

For an explicitly allowlisted retail tenant, native checkout supports shipping,
pickup, and local delivery. US-domestic shipping uses that tenant's EasyPost
connection, ship-from locations, and package presets for live rates, label
purchase/void, tracking links, and signed idempotent carrier events.
International shipping, customs, subscriptions, and automated return labels
remain out of scope. The shipping gate is independent of Website Commerce and
defaults to disabled.

Connected commerce is a separate, read-only lane for Shopify, WooCommerce,
Squarespace, and Wix. The import wizard starts with a capability-aware mapping
report; imported source snapshots remain in commerce tables and never write to
native Website Commerce, legacy Shopify/Modern Forestry, or marketing
eligibility. Consent is evidence only. A native cutover is a future,
owner-approved operation after reconciliation and payment, tax, shipping,
fulfillment-location, and production-preview readiness checks; v1 has no
two-way catalog, inventory, order, or fulfillment sync.

## SES migration preparation (2026-10-20)

Read `docs/operations/ses-migration.md`. Existing SES tenant sending is hardened
behind `SES_TENANT_SENDING_ENABLED` and `SES_TENANT_IDS`, independently of SMS.
Claims survive stale delivery saves; unknown outcomes require reconciliation and
cannot blind retry. Signed SNS events require the exact account/region/topic and
tenant/delivery binding. Attempt/cost gates default closed. `email:ses-readiness`
is read-only. Platform SMTP remains SendGrid; actual AWS simulator delivery,
application event acceptance, account/pricing/DNS/IAM review and a separate
platform retry/event contract remain required before completion.
