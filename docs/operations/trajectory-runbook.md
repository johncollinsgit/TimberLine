# Trajectory pilot and release runbook

## Personal review and automation

The household owner can opt into reviewed automation through an authorized
service operation. In one database transaction, use
`HouseholdReviewService::activate` with the owner, space and any audited
version-specific review notes. Use `run` with the inspected open ID/version
map. Never populate its optional evidence parameter from a web request.
Compare preflight results against source records, roll back the rehearsal,
recheck versions and totals before applying, then read back independently.
Replaying the same map must change nothing. The setting is scoped to the
enrolling owner. Other households and businesses keep the standard flow.

New posted entries use the same checks in `LedgerService`. A group answer
counts once per payee, account and direction. One-time choices and imports
do not teach the app. A correction pauses the learned category until the
two latest independent answers agree. Editing a bank source or removing
its issuer receipt can reopen a decision. For an issuer receipt, use the
bank payee, exact debit ID and amount, processing date and issuer reference.
Check the issuer box only for an actual confirmation of processing. An
autopay reminder is insufficient. A verified debit remains unpaired.

Open Transactions → Needs Your Decision. The existing reminder links here
and still shows the total and four newest unresolved entries. Check the open
count against the all-date list, including older pages. Use History & undo
to inspect a decision or open a transfer pair. Each undo checks the current
version. The optional list contains prior reviewed rows with suggestions.
Do not include those rows in reminder counts. Test reminders with fake mail.

Trajectory is an independent, default-disabled Everbranch Branch at `/trajectory`.
It has private household spaces, business spaces governed by existing owner/admin
financial access, and explicitly linked views. Public checkout is hard-disabled;
no price, subscription, bank link, or message is created by deployment.

## Standalone Trajectory sign-in

Trajectory can use its own HTTPS hostname while running in the same application.
Set `TRAJECTORY_APP_HOST` to the exact dedicated hostname after DNS and TLS
are ready. Keep it distinct from the platform, marketplace and tenant
storefronts. The app uses its own host-only session. Existing customers use
their verified account and existing finance permissions. Password reset is
available for an account that previously used another sign-in method.

`TRAJECTORY_SIGNUP_ENABLED` allows customers to verify an email and open a
private unbilled household. Keep it off until mail delivery and the signup
smoke test pass. Signup creates neither a business membership nor a bank
connection. Turning signup off leaves existing Trajectory accounts available
with `TRAJECTORY_ENABLED` still on. Each new household is created once.

For the standalone bank pilot, register the dedicated HTTPS return URL
`https://TRAJECTORY_APP_HOST/trajectory` with the provider and set
`TRAJECTORY_APP_PLAID_REDIRECT_URI` to that URL. Keep the existing platform
callback configured separately. The bank space allowlist still applies.
Confirm sign-in and verification email delivery, create an isolated sample
household, then test provider return with an authorized disposable account
in the original browser. Check the same paths on a phone.

## Business cash forecast

In the annual planner, changing future income scales remaining deposits. Turning on allocation splits those deposits across accounts and replaces historical transfers in this projection. Each suggested fixed share is the smallest percentage that covers the account through every projected month after using its opening balance. The worksheet reports the binding month, first shortfall and change from the base forecast. If the minimum shares exceed 100%, the plan cannot fund every account at the entered income and costs. Use the category shortfalls view to review spending before publishing.

Personal and business spaces also offer **Budget → Open annual planner**. This rolling worksheet uses the latest synced cash balances and reviewed cash transactions. It reads the space's calendar month on each visit and refreshes an idle open worksheet. Saving replaces only the edited assumptions. Publishing freezes the recommended cash targets for the displayed months in the Budget view. Existing expense envelopes and bank instructions are separate from these cash targets.

Open **Budget → Account funding → Open cash forecast** in a business space. The business setup guide links to the same wizard. Choose a start month, enter net customer receipts, map cash accounts, review opening balances and allocate 100% of eligible cash. Prior-year import previews reviewed, posted cash transactions by month and distinguishes incomplete coverage. The owner can edit seasonal amounts, historical cost assumptions, lender terms and one-time spending. Look up missing payment dates and revolving terms before treating an allowance as a bill.

Runway charts show the source of each month's funding, savings transfers, unpaid amounts and closing cash. Cash already in the opening balance offsets only the first month's deposits. Account floors and protected accounts limit spendable cash. An optional annual distribution allocates available Savings before the selected month's deposits. Minimum-only, highest-interest-first and smallest-balance-first debt templates use the selected extra-payment budget after minimums.

Operating costs accept monthly material purchase estimates or a percentage of net receipts. A separate booked COGS estimate supports comparing accounting cost with cash timing. Suggested percentages keep elected shares and show the forecast's remaining gaps. The example percentages are editable planning assumptions informed by [Profit First](https://mikemichalowicz.com/profit-first/).

**Save forecast** keeps the scenario in its business space. **Apply to budget** publishes the saved allocation targets to the forecast's dated Budget months. Expense lines and bank transactions are maintained separately. If another editor changes a scenario or the budget, reload and review before applying. JSON import creates a draft and JSON export contains private financial inputs. Use private files for customer-specific setups.

## Prepare the unbilled pilot

Deploy the additive migration and assets through the normal GitHub test/build,
MySQL migration safety, and Forge atomic-release process. Do not use a direct
production push, copy local assets to the live release, or modify existing
Modern Forestry Shopify connections.

Resolve the existing, verified owner email and the actual Modern Forestry tenant
slug in the target environment. Then run the operator command with those values:

```sh
php artisan everbranch:prepare-trajectory --owner=OWNER_EMAIL --business=TENANT_SLUG --plan=both --enable
```

`--plan=personal` needs no company or QuickBooks workspace. `--plan=business`
creates no household. Omitting `--enable` prepares disabled spaces. Repeated
preparation reuses spaces and links; the audit records the zero billing impact.
Set `TRAJECTORY_ENABLED=true` and refresh configuration through the release
process only for the pilot. The flag does not enable any other tenant: a space
must also be enabled and its canonical Trajectory entitlement must allow access.

Partners receive a copyable, expiring invitation URL. They must sign in using the
invited verified email. Invitations never grant company membership. A business
link and cross-space allocation require access to both spaces. No personal
finance records are registered with global search or generic tenant exports.

## Provider onboarding

### SimpleFIN private pilot

SimpleFIN is an additional read-only bank-feed provider, using the same scoped
Trajectory accounts, ledger, account ownership, and shared business bank-feed
entry point. It is not a separate module, accounting ledger, payout bank, payment
method, or customer subscription. Existing Plaid connections retain their provider.

Set `SIMPLEFIN_ENABLED=true` and list the explicitly authorized finance **space
IDs** in `SIMPLEFIN_LINK_SPACE_IDS` through the normal configuration/release
process. Both settings default off/empty. Existing connected feeds may continue
syncing when new connections are paused by clearing the space list; disabling
the provider stops all SimpleFIN retrieval. Normal finance entitlement and current
owner access still apply. Deployment alone does not enable customer rollout.

From Accounts, choose Connect a bank → SimpleFIN. The private pilot uses an
owner's SimpleFIN Bridge subscription and setup token. The owner signs in and
authorizes banks on SimpleFIN, then enters the one-time token in Everbranch's
password field, never in chat or repository fixtures. The server claims it over
verified HTTPS, rejects off-provider hosts/ports/redirects, binds recovery to the
owner/space/browser, and encrypts the resulting access URL. An uncertain claim
requires a new token; it must not be blindly repeated. Owner disconnect removes
Everbranch's credential and preserves imported history; the owner may also revoke
the app in SimpleFIN. It does not cancel the owner's SimpleFIN subscription.

Review each USD account's type, owner and balance convention before first import.
Card issuers can report debt balances with different signs; the review says
“You owe” or “You have a credit” rather than asking the owner to interpret signs.
A zero-balance debt account requests review when its first nonzero balance arrives.
The owner can explicitly reuse a matching manual balance account with no
transactions, preserving its ID and debt-plan links without counting the snapshot
again. Historical imports remain separate and use existing explicit source
reconciliation/balance authority controls. Newly discovered accounts stay unmapped.

`trajectory:sync-simplefin` queues authorized feeds at most once per six-hour slot
with stable jitter; Laravel schedules the command every fifteen minutes. Every
provider accounts request, including failed attempts and account discovery, counts
against a shared rolling budget of 20 per access URL per 24 hours, below SimpleFIN's
published 24-request expectation. Sync backfills up to 730 requested days in
windows of up to 45 days with five days of overlap. Each run checks recent data
and requests up to three older windows. Every request starts at UTC midnight.
Only postings within the requested interval through the check time are imported.
Each response commits with its cursor. A previously seen identifier disappearing
alongside a new one with the same account, posting date, amount and description
pauses the window for review. Distinct identifiers reported together remain
distinct purchases. The Bridge guide documents a 90-day maximum, while the public demo
also warns that requests longer than 45 days may be capped. A partial older-format
cursor or a gap longer than the recent window resumes backfill across the gap.
The observed transaction start is actual returned history, not the requested start.
Partial errors cannot advance historical completion or delete absent rows. Pending
transactions are omitted. Stable IDs prevent replay duplicates and preserve review.

Balances retain the provider's `balance-date`, not the polling time. Optional
available balances are stored separately in encrypted connection coverage and
exposed only for the authorized account. UI labels approximately daily bank
updates and incomplete history. APRs, minimum payments and loan terms remain
manual; this adapter does not add bank evidence to AI provider context.

The public SimpleFIN contract currently uses a customer-managed account and token.
Everbranch-paid subscriptions, provisioning, embedded signup and commercial pricing
remain unconfirmed. Do not enable general customer signup, charge customers, accept
partner terms or promise the retail $15/year price for sponsored service on the
basis of this implementation. A partnership information request was authorized by
the owner; an inquiry is not a commercial agreement.

Validation: `SimpleFinTest`, existing Trajectory scope/Plaid/source-reconciliation
tests, `npm run test:trajectory`, and desktop/mobile connection chooser and mapping
checks with fictional records. Real bank/card coverage requires an owner-authorized
pilot after protected release; passing tests does not establish institution access.
References: [SimpleFIN developer guide](https://beta-bridge.simplefin.org/info/developers)
and [protocol](https://www.simplefin.org/protocol.html), checked November 24, 2026.

### Other providers

- Plaid uses `PLAID_ENVIRONMENT` (`sandbox` or `production`), `PLAID_CLIENT_ID`,
  `PLAID_SECRET`, `PLAID_WEBHOOK_URL`, and `PLAID_REDIRECT_URI`. Configure
  the webhook at `/api/trajectory/webhooks/plaid`. New bank sign-ins require the
  registered HTTPS `/trajectory` callback on the configured application origin.
  Business Link requests Transactions history for 730 days only; household Link
  retains optional Investments and Liabilities consent. Actual history dates are shown
  per account. Verify USAA, Chase, and Relay institution/product availability in
  the provisioned Plaid environment before promising support. Relay uses this
  adapter, not an invented direct Relay API. Bank login occurs in Plaid Link.
- Sync is queued, locked, idempotent, and commits its cursor only after a complete
  pagination pass. A caught-up pass also reads the existing consent’s account census
  to refresh balances without rewriting transactions or allocations. New census
  accounts require explicit mapping; changed account type/currency or lost financial
  access stops the atomic update. An account-census failure leaves the cursor and
  stored balances unchanged. Pending-to-posted changes retain corrections. An amended split
  amount returns to review. Disconnect removes the provider item and local token;
  it preserves transactions. Missing debt metadata remains manual setup.
- Plaid normally checks institutions one to four times a day. The signed webhook
  triggers ingestion, and the hourly local fallback checks mapped connections
  whose last successful sync was six or more hours ago. A manual sync reads
  available provider changes. The Accounts view shows the successful local check
  time, Plaid’s last successful Item transaction update when available, and
  whether available history has finished importing. Only an account balance
  timestamp supplied by the institution dates that balance. A mapped transaction
  with a different or missing currency stops the batch before its cursor advances.
  An unassigned account remains pending across partial updates until it is mapped
  and replayed, or a later account census shows it is no longer available.
  [Plaid Transactions](https://plaid.com/docs/transactions/) and
  [Plaid balance timing](https://support.plaid.com/hc/en-us/articles/15373441901207-Why-do-transactions-sync-or-transactions-get-and-accounts-balance-get-return-different-balances-for-an-Item).
- Available debt metadata is a review suggestion. Mortgage principal/interest
  must be separated from escrow/fees; a provider mortgage interest rate is not
  labeled origination APR. Multiple card rate tiers need a reviewed modeling
  rate. No provider value silently overwrites reviewed terms.
- QuickBooks is read-only, using exact-period accounting snapshots already
  available in Everbranch. Square/Shopify summaries describe operational sources
  and are never added to the QuickBooks ledger. Missing snapshots, fee/refund
  reconciliation, and missing material costs remain visible coverage gaps.
- GoldAPI uses `GOLDAPI_KEY` server-side. Quotes share a 60-second cache; an active
  Wealth view refreshes each minute. Last-known quotes carry source timestamps
  and stale/market-closed status. No key means no fabricated metal valuation.
- SMS also requires `TRAJECTORY_SMS_ENABLED`, existing Twilio configuration and
  delivery gates, verified phone ownership, and explicit opt-in. Configure signed
  inbound replies at `/api/trajectory/webhooks/sms`. Reply references expire, are
  sender-bound and single-use; STOP revokes consent. Provider submission does not
  prove handset delivery. Keep existing Twilio delivery monitoring active.

Provider references checked September 2026: [Plaid Transactions](https://plaid.com/docs/transactions/),
[Plaid Liabilities](https://plaid.com/docs/api/products/liabilities/),
[GoldAPI](https://www.goldapi.io/). Production credentials and real institution
access have not been validated by the local implementation tests.

### Mobile bank sign-in and OAuth return (2026-10-19)

This is a shared core Trajectory capability, scoped to each existing authorized
finance space and its current entitlement. It adds no billing, migration or new
module. Bank feeds provide read-only financial evidence; payout-bank setup stays
inside the payment processor's separate onboarding flow.

Before enabling new bank sign-ins in production, register exactly
`https://app.theeverbranch.com/trajectory` in the Plaid Dashboard's allowed OAuth
redirect URIs. Then configure `PLAID_REDIRECT_URI` to that exact value through the
normal release process. Do not append workspace IDs, query parameters or fragments.
The production redirect setting was missing during this change's preparation;
no production/provider setting was changed. Until configured, new sign-ins show a
setup explanation; existing feeds, manual accounts and statement imports remain
available. Institution availability and bank-specific provider approval still
require real provider verification.

Each new Link token has encrypted, expiring server evidence bound to the acting
user, finance space, browser login session and optional existing connection. The
browser keeps only the short-lived Link token and opaque session reference in
tab-scoped `sessionStorage`. After bank-app authentication it reopens the same
unexpired token with the complete `receivedRedirectUri`; it restores a workspace
only from the server-authorized space list. An expired, missing, inaccessible or
changed-browser session shows a restart action and never silently creates a new
token on the OAuth return. Success and exit clear the browser resume state.

Exchange and update completion recheck current financial access and the issued
session binding. Completed callbacks replay their saved result without another
exchange; uncertain/failed exchanges cannot reuse that session. A revoked Item
reconnects in new-item mode and is never treated as a successful update/sync. New
accounts still require explicit ownership mapping before their first import.
Business sync does not fetch household-only debt or investment products.

Verification includes `PlaidLinkSessionTest`, the existing Trajectory feature
suite and `npm run test:trajectory`. Provider references: [Plaid OAuth return](https://plaid.com/docs/link/oauth/)
and [Web Link callbacks](https://plaid.com/docs/link/web/). Full non-Hosted-Link
event retrieval through `/link/token/get` requires separate Plaid Link-events
enablement; this flow does not assume that extra provider feature is available.

## Question summary and dated monthly plans

The overview answers household and business questions from scoped source evidence.
Recorded family support uses confirmed exact category/merchant mappings in
`company_support_source`, with an explicit business link and current financial
access to both spaces. A more specific merchant mapping takes precedence; conflicting
company mappings are excluded. Bank net payroll and draws count once. Accounting
payroll and financial observations are not added to bank receipts. Day/month/year
controls change the receipt period. Missing history remains unavailable.

Business bank operating costs exclude interest, transfers, owner payments and principal.
Exact-period QuickBooks accounting costs are shown separately, including COGS,
Expenses and OtherExpenses. Net income is the reported source net, never Income
minus the Expenses component alone. Legacy snapshots retain their reported net
but need a normal report refresh before missing cost sections become available.
Only a validated single-total report whose group totals reconcile can establish
zero for an absent optional cost section; malformed or multi-column totals remain
unavailable. Accounting profit does not establish distributable bank cash.
New borrowing means reviewed positive loan draws, not a debt balance increase.
Annual balance change requires a reviewed December 31/January 1
`debt_balance_observation` for every listed current loan/card and fresh current
balances. Observations never update an account or create transactions. Listed-account
comparisons still require a refinance/closed/new-account bridge before a full debt claim.

Monthly budgets choose the latest effective cohort per purpose/category and retain
all line items from that cohort. Optional inclusive `ends_on` stops holiday and
one-time allowances; expiry cannot revive an older target. Partial-month targets are
flagged without prorating. The Budget month picker uses those same selected IDs,
so December and Q1 versions never sum into a single monthly cost.

Business `owner_support` targets mean additional distributions, separate from payroll.
Household category-based support mappings can explicitly identify business payroll
income targets; merchant-only receipt mappings cannot classify future budgets.
Outside-business need and additional-earnings requirements remain conditional on
planned support, with affordability unverified. Overlapping draw income targets and
linked owner-support targets block gap calculations. Other income targets are never
silently treated as business support or won proposals.

Debt cash follows actual calendar occurrences, including biweekly withdrawals.
A typed `payment_notice` distinguishes a scheduled payment from a minimum due;
matching notices/schedules count once. The planning debt reserve uses the larger
of scheduled debt cash and the total debt budget allowance, rather than adding both.
Extra principal needs a separately reviewed plan. Incomplete terms, medical coverage,
future statement changes and payoff timing remain explicit limits. Savings reviews
show source-backed interest and reviewed spending flags; uncategorized costs are not
called waste and review amounts are not promised savings.

The summary is read-only, omitted for a single-account filter, and performs no
bank transfer, allocation-rule change or debt payment. Six recorded months and six
planning months keep actuals, drafts, targets and gaps separate. Future income uses
explicit dated targets; holiday sales are never annualized. All new records reuse
existing encrypted storage, authorization, version guards and audit events.

## Imports and financial semantics

### Household evidence cards

`financial_observation` records keep dated, source-referenced household card
figures in the existing encrypted record store. They never enter ledger income,
cash, liabilities, tax calculations, or forecasts. Employee pay is net wages with
optional gross wages; metals use gross sale proceeds, including separately
documented cash. Owner draws remain separate from employee compensation. Take
home excludes borrowing, asset-sale proceeds and reimbursements and includes
each owner distribution only once. These cash observations are not lender
qualifying income or a DTI calculation.

Income cards require the selected period's starting date and show their actual
through-date. Interest paid and interest charged are separate selected-period
observations. Balances use a single actual observation date. A later observation
replaces an earlier card value; values are never added across overlapping
statements. Missing observations stay unavailable and incomplete coverage stays
explicit. Stale debt totals cannot show payoff progress for a different cutoff. The payoff
thermometer requires complete current coverage and a positive dated baseline for
the same set of personal debts; increased debt is reported as an increase.

Day, Month, Quarter and Year use matching calendar dates for the prior-year
comparison (February 29 maps to February 28). Partial months/quarters/years stop
at the same date in each year. Total spending uses the same ledger expense and
refund rules in both periods. Historical cash/net-worth cards require a dated
snapshot at the cutoff; today's balances never stand in for prior-year evidence.

Household users can preview/confirm `financial_observation` CSV/XLSX imports.
Columns are `name` plus the fields in `config/trajectory_records.php`. Money is
integer cents, booleans are 0/1, and every imported row requires a stable
`source_id`. Dated items use one actual pay/sale date and aggregate only inside
the selected period. A period total replaces items in its covered interval;
later dated items may extend it without adding covered dates twice. Source IDs
cannot be changed on edit. An identical reimport is a no-op; changed evidence
requires editing the existing observation and cannot overwrite a later review.
Reviewed ledger receipts can support explicitly partial take-home, draw and
metals-deposit cards; they never establish complete household coverage. Metals
cash retained outside the bank requires a separate dated source observation.

Manual accounts expose Update balance through the existing scoped, audited
balance endpoint. Connected balances continue to come from their bank feed.
New Plaid sign-in readiness is shown separately from existing-feed sync readiness;
a space outside the new-sign-in pilot does not imply that its working feeds lack
provider credentials. No pilot allowlist, credentials or bank consent is changed.

Validate with `HouseholdCardsTest`, the existing Trajectory suite, JS checks and
the normal protected test/build and migration-safety release gates. No migration
is added. All real figures and evidence remain outside the public repository.

CSV/XLSX imports are previewed before confirmation (20-minute, single-use token,
5 MB/5,000 rows). Transaction columns are `id,date,merchant,amount,category`;
amounts are signed dollars, negative for money out. Dates use `YYYY-MM-DD`.
Maintain stable source IDs across repeat imports. Account balances are separate
observations; importing a historical statement does not invent today's balance.
Payroll columns come from `config/trajectory_records.php`: employee, period start
and end, wages, overtime, employer taxes, benefits, contractor costs, source ID,
and reviewed flag. Regular wages exclude separately supplied overtime. Monetary payroll columns are integer cents, not dollars;
missing costs must be supplied or left as missing evidence, never replaced by net
pay. The browser displays exact required column names before import.

Currency is integer cents; rates use basis points and decimal operations use
Brick Math. Only USD accounts are imported. Expense/refund allocations total the
original signed amount exactly. Forecast account movements retain the full source amount even when consumption is allocated. Shared rows expose only their authorized amount,
not the original account, merchant, or unsplit amount. Explicit merchant rules
precede provider suggestions; undoing a review also disables the rule it created.
Broad stores and uncertain money movements require review.

Accounts is the connection surface. It labels each active Plaid feed separately
from manual/imported account evidence; its Connect action opens Plaid directly. A disconnected Item has no usable provider token, so reconnect starts a new Link session rather than issuing a failing update request.
The review queue may show bounded bulk suggestions only when at least two
unreviewed expenses share a consistent reviewed decision or unambiguous title
context. The user explicitly applies each group, transaction versions are checked
atomically, and no bulk action creates a future merchant rule. Broad merchants,
transfers, card payments, deposits, and mixed-purpose titles stay in individual
review.

The authenticated header exposes Personal, Business, and Both when the signed-in
user has authorized access to both space types. Both is limited to a
reconciliation-aware overview and the shared Review transactions queue. It never
adds household and company flows together before the explicit space link allows
matched owner transfers to be eliminated. The review queue returns up to 250
unreviewed imported transactions from the available history, independently of
the dashboard reporting period; categorization still uses the originating,
authorized space.

Face Punched affects actual spending but is excluded from repeating baselines.
Bullshit Spending is a reviewable category profile with purchase exceptions.
Transfers, card payments, reimbursements, asset movements, and confirmed
duplicates do not become consumption. Review classifications and transfer pairs
before relying on totals; equal amounts alone do not prove a transfer.

Forecasts use the latest 90 complete days, per-account history coverage,
confirmed schedules and reviewed debts. Refunds offset category spending before
scenario reductions and savings estimates; they are not earned income. Credit purchases accrue on debt until
payment. Essential-variable bills remain estimates; opt-in seasonal estimates
require at least a year and 12 matching records. Link debt terms to an existing
recurring bill to replace it rather than count the payment twice. Savings goals
reserve cash without reducing net worth; debt goals reduce the chosen loan.
Monthly amortization is an estimate, not a lender payoff quote. Debt-associated
escrow and fees stop at payoff; ongoing property taxes/insurance should be
separate bills. Baselines assume fixed asset prices and no automatic inflation.
Scenario changes never cancel services, move funds, or modify provider records.

Reliance inputs are reviewed estimates: fixed costs exclude existing owner gross
compensation, which is included once; owner net pay offsets household targets.
The retained distribution fraction and business reserves are explicit inputs,
not inferred tax advice. Company-to-household elimination requires matched pairs.
Combined net worth excludes equity linked to the included business; unlinked
business equity blocks the combined figure pending setup.

Metal lots include purchase cost plus acquisition fees. Fine content uses
31.1034768 grams per troy ounce and entered purity. Partial sales proportionally
remove basis and retain history. Cash matches must equal the lot's purchase cost
or sale proceeds and cannot be reused. The pilot supports one purchase statement
row per lot and one proceeds row per sale; split a multi-lot statement entry
before matching. A sold lot's acquisition history is immutable. Resale
adjustments are user-entered; collector premiums are never inferred.

## Verification and monitoring

```sh
php -d memory_limit=1G vendor/bin/pest tests/Feature/Trajectory --compact
php -d memory_limit=1G vendor/bin/pest --compact
npm run build
node --test tests/e2e/trajectory-money.test.mjs
php scripts/ci/lint-migrations.php --base=BASE_SHA
php artisan trajectory:status
```

Run MySQL recovery tests on an **empty disposable database** and the existing
migration rehearsal/baseline verification scripts on a database named with a
`ci`/`test` segment. The twelve-table migration is restartable and registered in
the recovery manifest. The checked-in schema dump is data-free.

The existing scheduler runs `trajectory:refresh --notify` daily; SMS still needs
all opt-in/delivery gates. Daily snapshots retain observed balances, completeness,
next-day forecast, and next-day forecast error. `trajectory:status` reports only
aggregate source/review/delivery health, without names, amounts, or credentials.
Review stale sources, failed queue jobs, incomplete snapshots, unreviewed
transactions and unmatched owner transfers before trusting forecasts.

For local browser QA, use a dedicated SQLite file at
`/tmp/trajectory-preview.sqlite`, local APP_ENV, generated APP_KEY, and
TRAJECTORY_ENABLED. Migrate, run `php tests/Support/trajectory-preview.php`, and
serve at `http://127.0.0.1:8096`. The isolated fictional fixture is
`owner@trajectory.test` / `Trajectory-local-preview-2026!` (intentionally public
local test credentials). `node tests/e2e/trajectory-smoke.cjs` exercises the UI
and writes ignored/local screenshots under `output/trajectory`. It refuses a
non-local host. Never load this fixture into a live or shared database.

Before actual pilot acceptance, reconcile selected household and company
statements, QuickBooks reports, debt terms, material costs and payroll evidence.
Verify representative refunds, mixed-purpose cards, distributions and processor
payouts, then compare observed cash against forecasts. Local fixtures are not
proof of real financial reconciliation.

## Public subscriptions and rollback

Personal, Business and Both packages are declared in the canonical module
catalog. Pilot access uses existing audited entitlement records, not a second
billing system. Public checkout remains closed until the owner supplies Stripe
prices, production provider access is verified, and existing Stripe subscription
fulfillment is extended and tested for package changes, renewal, failure,
cancellation, grace periods and household/business access. This release does not
activate public subscriptions or claim those lifecycle acceptance gates passed.

Rollback sets `TRAJECTORY_ENABLED=false` through release configuration and
refreshes worker configuration. For one pilot, disable its spaces and canonical
entitlement. Do not drop the new tables or reverse the migration in production;
retain bank history, corrections, lots and audit records. Feature-off stops
access, bank synchronization, snapshots and notification processing without
changing Shopify, Square, QuickBooks, or existing subscriptions.

## Medical sharing: Samaritan Ministries and provider bills

The household-only Medical sharing tab keeps ministry needs, provider invoices,
provider payments, incoming member shares, and monthly contribution matches in
encrypted Trajectory records. It does not connect to a Samaritan API or submit
bills. Members still manage submission and eligibility with the ministry; see
[Samaritan Ministries](https://samaritanministries.org/). No eligibility percentage,
sharing guarantee, or medical advice is inferred.

1. Create a need, record its ministry reference, submission date/status, and an
   optional reviewed sharing target. Do not enter diagnoses in financial labels.
2. Add each provider invoice once with its original amount, discounts, and
   payments made before tracking. Do not record an opening payment again as a
   tracked payment. The provider invoice reference prevents duplicate entry.
3. Review each invoice's remaining monthly payment and next unpaid date. These
   plans explicitly assume zero interest and payments from cash. Set the payment
   to the remaining balance for a planned upfront payment. Use an existing
   recurring-schedule replacement when applicable; do not also record the same
   provider balance as a separate debt. Financed lender balances belong in debt
   records after the provider is paid.
4. Record provider payments against one invoice, or choose a need/provider to
   allocate a consolidated payment to its oldest invoices. Explicit invoice
   matches allocate first. Amounts are integer cents and cannot exceed available
   invoices. Link the exact unsplit household statement row and posted date.
5. Record each expected member share, then change that row to received when the
   payment arrives. Multiple receipts can belong to one need. Link received
   deposits to bank evidence. Expected shares are excluded from income, assets,
   and all baseline/scenario cash forecasts; the expected amount remains visible.
6. Create a separate negative monthly recurring health contribution. Match each
   actual monthly payment using **Record monthly contribution**, even if the
   recipient changes. These matches use that schedule without adding a second
   historical-spending estimate and never pay down a provider invoice.

Received shares never reduce provider balances. By default, the need reserves
`min(unpaid bills, max(0, received shares - provider payments))` from available
cash. This reimburses prior upfront payments first and holds excess receipts
for unpaid bills. The household can disable the reserve per need. Provider
payments release the reserve as cash leaves, avoiding a double subtraction.
Provider balances enter net-worth liabilities. Payments stop at payoff, including
replaced recurring schedules, with final payments capped to the remaining bill.
Due/overdue confirmed payments are provisionally placed tomorrow and flagged for
review; unconfirmed plans flag forecast coverage rather than invent payments.

A manual payment/receipt record updates the medical tracker only. It never
fabricates an observed bank balance or adds a second imported expense. The UI
flags unmatched actuals; match statement rows and update observed balances.
Medical payment and contribution flows count once in gross spending, while
received sharing remains separate from earnings. Medical evidence cannot be
split into business books, reclassified by SMS, reused for an asset, or reconciled
as a transfer while linked. Edit/unlink or remove the medical record first;
unlinking restores its previous classification and preserves audit history.
Changed/removed bank evidence is flagged and excluded from medical payment
calculations until reviewed. Dependent references prevent orphaned records.

Acceptance: `tests/Feature/Trajectory/MedicalSharingTest.php` covers upfront
payments, delayed/expected receipts, reserve release, consolidated invoices,
monthly contribution recipients, exact import matching, source amendments,
corrections, duplicate/overpayment rejection, leap-day payoff, recurring
replacement, and household/business authorization. The local browser smoke
covers creating needs, bills and expected shares plus accessible chart tables.
No new migration or production medical data is required to enable this feature.

## Standalone shell and private household imports (2026-09-14)

Marketing lives at `/trajectory/welcome`; authenticated finance remains at `/trajectory` with its own navigation and a return link to Everbranch. No separate identity store or new public checkout is introduced. All API membership and entitlement checks remain server-side.

Concierge import (private files; default is a full validating rollback):

```sh
php artisan trajectory:import-household --owner=verified-owner@example.com --space=HOUSEHOLD_ID --transactions=/private/monarch.csv --observations=/private/observations.json --chase=/private/chase.csv --chase-account=card-key --balances=/private/monarch-balances.csv
```

Only add `--apply` after inspecting the validated private payload and verifying the intended household. Accounts require an explicit kind, a dated balance or null, and a source. The manifest supports dated budget targets, strictly validated observed statement transactions, evidence corrections to exact source IDs and amounts, and ordered record references. It does not create users, enable provider access, invite partners, activate billing, or send messages. Corrections replay without overwriting later user reviews. Never import the same account from two aggregators as independent ledgers; reconcile that source identity first.

Monarch CSV preserves its original row and source categories; Chase preserves posted activity with stable occurrence identities for identical legitimate purchases. Cash balance exports only include explicitly typed cash accounts. Unknown/manual liability rows are excluded, and cash observations never fabricate a historical net-worth series. Budget imports retain their source version; the latest dated version is the default comparison, not a sum of old plans. Receipts are evidence until matched to a posted transaction.

Subscriptions show confirmed schedules and unconfirmed receipt/history evidence separately. Expired/canceled evidence never establishes a future renewal. Payment notices add only the verified next payment when no linked schedule/debt already covers it. Missing APRs and future minimums remain coverage gaps, with unknown card purchases affecting debt rather than immediate cash. Recorded interest by account replaces overlapping lender period totals; a YTD total cannot fabricate individual monthly charges. Fine-weight metal lots avoid applying purity twice; gross-weight lots apply purity before troy-ounce valuation.

Validation: run `tests/Feature/Trajectory`, the complete existing suite including Shopify gates, `npm run build`, and `tests/e2e/trajectory-smoke.cjs` against the isolated fictional local fixture. The smoke script checks standalone accounts/history/budget navigation, subscription/payment cards, chart evidence, existing medical sharing, and mobile width. No schema change is required for these encrypted record additions. Run the migration linter anyway; production release remains GitHub test/build plus migration safety gate, then Forge atomic activation. Rollback disables the Branch without deleting records.

### Finance controls and category review (2026-09-19)

Trajectory now offers an explicit business selector. `Both` combines the household
with the selected business, not all companies; its reporting dates follow the UI.
Owner wages/distributions are eliminated only against explicitly matched pairs in
that business. Unmatched owner income remains visible. Each business must already
have an entitled Everbranch tenant and the user's financial membership.

`WorkspaceService` keeps custom income categories, per-source monthly overrides,
tax profiles, flexible spending, and debt target settings in the space's encrypted
settings, with audit events. Pilot income categories are provisioned only into the
requested household. No global customer categories, prices, or tax elections are
inferred. An LLC's owner count does not establish a corporate tax election.

A bank login may feed multiple spaces. Account reassignment authorizes both spaces
and the original connection owner, locks the connection/account/history, preserves
source identities, and changes allocations with their source records. Split
allocations, linked plans, medical/asset matches, and reconciled transfers block a
move until resolved. Plaid refreshes preserve assigned ownership. Assigned spaces
see only their accounts plus minimal feed status; credential management stays in
the original connection space. New bank connections require per-account ownership selection before first import.
Unassigned new accounts are withheld from every space; mapping resets the cursor
under the sync lock so earlier withheld history imports idempotently. Existing
connections retain their current ownership for backward compatibility.
Account reassignment is an intentional disclosure to the destination's financial
members, and the confirmation names that effect.

Income planning starts from reviewed history, with per-source overrides replacing
rather than adding to the estimate. Loans, transfers, and asset-sale proceeds are
excluded. The planning line spreads monthly amounts evenly; the original daily
forecast remains the timing view. Missing debt terms and history make forecasts
provisional. Avalanche/snowball comparisons allocate one shared monthly budget,
roll freed payments forward, and distinguish escrow/fees from debt principal and
interest. No debt payments are initiated.

Anomaly review separates (1) specific purchase-title fit, (2) this space's reviewed
merchant pattern with three other examples and 80% agreement, and (3) labeled
business-practice guidance. It does **not** have empirical peer categorization
data. No peer percentage or industry consensus is fabricated. Mixed retailers
are excluded. Conflicting signals require a category choice. Marking normal
stores an exception tied to transaction version; a later changed transaction can
return to review. Corrections use the existing audited/undoable classifier.

Tax review measures classification/receipt evidence, not deduction eligibility.
IRS and South Carolina source links, tax year, entity treatment, and state are
visible. Other-state guidance stays explicitly unverified. QuickBooks exact-period
reports remain authoritative for P&L; otherwise the UI labels transaction activity
provisional and excludes borrowing, draws, and transfers. Owner wages are expenses.
Bud Core answers from authorized calculated context and opens supporting screens;
this release does not enable metered generative Bud AI or send finance questions
to support tickets. Provider activation and metering remain separate dependencies.

Verification: `FinanceControlsTest` covers semantic/pattern conflicts, normal
exceptions, private categories, expected income, shared debt budgets, persistent
Plaid account ownership, scope denial, P&L precedence, and combined period bounds.
No database migration is added. The existing release and migration-safety gates
remain mandatory. Rollback disables the Branch and preserves all records.

## Dashboard chart presentation (2026-09-19)

The financial outlook shows cash balances and monthly income rates on separate,
explicitly labeled charts. The income chart uses PlanningService monthly amounts,
not gross deposits, borrowed cash, or asset-sale proceeds. Historical and expected
income may coincide; the caption explains the overlap. Missing history stays
unavailable. Changing an income override changes the monthly plan; it does not
silently mutate the existing daily cash forecast. Cash scenarios are labeled apart.

The cash chart offers 30/90/365-day horizons, shares its first projection segment
with the last observed cash balance, and marks the projection boundary. Coincident
cash/available series collapse into one labeled line. Assumptions remain available
in an expandable section. HTML legend buttons support keyboard toggles and retain
focus; data tables and point drilldowns remain accessible with the return path.

Validation: `npm run test:trajectory` includes anchor continuity, missing/zero
observations, scenario gaps, and monthly-rate fixtures. Run `npm run build` and
Trajectory feature tests. Visually check desktop/mobile, legend toggles, horizons,
income editing, evidence navigation, chart tables and tooltips before release.

Design reference: Shopify's Polaris Viz article documents consistent themes and
accessible contrast (https://shopify.engineering/react-library-consistent-data-visualization).
The implementation retains Everbranch's Chart.js infrastructure and has no new
chart-provider dependency or external financial-data transmission.

### Monthly views and unexpected expenses (2026-09-19)

Looking Ahead is the first dashboard panel. Its keyboard-navigable tabs separate
Trend lines, Month by month, and Actual vs. projected (recorded cash snapshots
beside future closing estimates). Month by month defaults to Income runway:
projected income from matching future dates last year, an explicit matching-period
income reference line, and expected cash-outflow bars. The income-source control
can instead use the editable income plan or recent reviewed-income baseline.
Outflows include scheduled bills, debt payments, and estimated cash spending;
they exclude transfers, asset sales, loan draws, and savings/medical reserves.
Choosing an income source is a comparison only: it does not silently insert the
assumption into the daily cash forecast. Cash balance remains an explicit monthly
mode using projected closing balances and monthly income rates.
The comparison includes six prior calendar months and the selected forward horizon.
Current-month actuals are last observed balances; predictions are not added to them.
These are current forward estimates, not archived forecasts. Missing observations
stay null, including whole missing months. First/last forecast months can be partial;
bar drilldowns expose exact observation/projection dates. No balance is summed over days.

Biggest unexpected expenses uses the month containing the report's end date, capped
at today, and ranks the five largest posted, allocated Face Punched expense/medical
charges. Its total covers all matching charges, before refunds. Transfers, pending,
removed records and ordinary unflagged expenses are excluded. View-all and per-row
links use the existing authorized transaction evidence and back navigation.

Validation adds month-end/leap-day/partial-month, actual-versus-projected, and
income-runway source/gap JS fixtures, plus backend cash-flow breakdown, matching
prior-year income evidence, month selection, ranking, import replay, excluded
flows, and shared-allocation privacy tests. Check all three tabs at desktop/mobile
widths, source controls, chart tables/bar details, the card's empty state and
transaction return path.

### Category doughnuts and period tabs

The overview places paired incoming-money and spending doughnuts immediately
below the summary. Incoming defaults to external cash received with an earned-only
switch; internal transfers are excluded. Spending uses the existing net category
amounts; net-refund categories are listed separately because negative amounts
cannot be represented as doughnut slices. Slice drilldowns use the full scoped
evidence IDs, and legends show exact amounts and percentages. Today, Week, Month,
Year, All history and Custom are responsive segmented period controls; Custom
retains the existing date inputs. No financial calculations or records change.
The default period is now Year (January 1 through today). The cost explanation
section uses the same complete scoped ledger as summary/category totals, lists
the ten largest negative spending records and every positive net spending
category, and shows refund offsets explicitly. Transfers and debt principal are
excluded consistently; repayments do not count card purchases twice.

## Explicit household cash balance sources

The Accounts summary distinguishes missing balances from confirmed zero balances.
If any included cash balance is unavailable, ending cash, available cash and
shortfall dates stay unavailable. The forecast can still report expected inflows
and outflows. A missing valuation also leaves the affected balance-sheet total
and net worth unavailable for that scope. Daily snapshots retain same-day
imported statement evidence and require both an actual and a forecast before
recording a forecast error.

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

## Household planning product candidate (2026-11-04; trajectory branch)

The candidate adds a mobile navigation drawer and skippable animated introduction
with reduced-motion support, a photo-led welcome page, and a derived setup guide.
It reuses existing accounts, membership, private imports and Plaid Link readiness.
No public checkout, provider approval, subscriptions or financial actions are enabled.

The overview explains monthly money needed, received, spent and the remaining gap.
Metals sale proceeds remain a separate one-time bridge, not recurring earnings.
The ongoing monthly need is a rate; historical comparisons disclose use of today's
reviewed plan rather than pretending to hold archived forecasts. Missing evidence
stays unavailable. Inferred recurring bills are labeled suggestions and never paid
or saved automatically. Account filters restrict actuals and source records;
whole-space budgets, business P&L, metal inventory and forecasts are hidden when
they cannot be attributed to that account.

Debt comparisons use recorded, reviewed terms and dated balances. They expose
missing APRs, payment cadence, interest method, next unpaid dates and stale
observations instead of inventing payoff dates. Scenarios assume no new charges,
fees or rate changes, and recorded obligations do not establish inventory completeness.

A business funding scenario requires an explicitly complete current-month cost
review, current cash/debt observations and a server-derived balance/term snapshot.
Editing a plan or changing balances/terms invalidates its capacity attestation.
Cash is not profit or lender qualifying income. Household access to a linked
business still requires FinanceAccess for that viewer.

Ask Everbranch reuses the existing approved Bud provider, tenant access and spend
caps. TRAJECTORY_AI_ENABLED controls only surface availability; existing global
provider, approval and billing gates still apply. Provider requests are selected-
space scoped, use durable request UUIDs and private encrypted request evidence.
Uncertain dispatch is not automatically retried with another identity. Unverified
bank/Square-derived content is excluded from provider context. Budget changes
open explicit versioned review rather than being saved from model output. Local
checks do not establish production provider readiness or real financial advice.

Budget CSV import uses the existing encrypted, expiring preview/confirmation
workflow. EveryDollar exports require explicit planned-amount column mapping,
units and period/purpose review; actual spending columns cannot become budget
targets. Stable source identities protect manual corrections and prevent replay
from duplicating targets. No financial source files belong in this public repository.

Validation: run Trajectory PHP feature tests, npm run test:trajectory,
npm run test:trajectory:mobile and the normal build/quality/MySQL release gates.
Mobile checks use fictional records and cover focus trapping, Escape/return focus,
responsive overflow and reduced motion. This candidate stays on trajectory until
review and protected release; it is not a production acceptance claim.

## Home periods, review and source coverage

Home opens on the current month in the financial space's timezone. Its five tabs
share the selected period and account. In Both, selecting a named account opens
its owning space. Category charts and bill schedules identify their source space.
Combined financial totals use the reconciled linked household and business.

Budget comparisons show the selected month's category plans beside spending for
the preceding calendar month and the same month one year earlier. Account
comparisons show the selected account's posted activity and label the space-wide
plan. Refunds reduce spending. Pending charges and transfers stay outside actuals.
The comparison includes selected-month actual spending and the space-wide envelope
remaining after posted spending, pending reservations and carryover. Account-only
views do not assign a share of a space budget. Dollar changes compare two
complete calendar months. Percentage changes require a positive reference.
Missing coverage stays unavailable. Partial recorded amounts and month-to-date
comparisons carry a label. Future months read the dated plan and bill projections.

For the next 60 calendar months, Home Summary also shows modeled cash income,
cash-funded recurring bills, debt payments, other estimated cash expenses, net
cash flow and ending cash. Card purchases affect cash at repayment. The cash
model uses payment schedules and observed spending; category budgets remain
separate planning targets. Prior months inside the forecast horizon carry a
projection label. Personal and Business show separate source tables in Both.
A missing or stale cash balance suppresses ending cash. Missing recent activity
leaves everyday spending and net flow unknown. Scenario and seasonal settings
follow the existing cash forecast.

The Transaction Review tab presents evidence for explicit confirmation. Regular
bills use native recurring records. Review the cadence and due date when promoting
a transaction, especially for a variable bill. Face Punched keeps its existing
one-time expense meaning. Spending Opportunity uses the owner's discretionary
spending profile. Use the existing edit and undo controls to correct a decision.

Upcoming Bills compares a confirmed fixed schedule with posted charges on the same
account at the same merchant. A single higher expense near the due date opens a
possible price increase for review. The customer can inspect the charge and edit
the schedule after checking the invoice. An unmatched past due date prompts a
statement check. Weekly and biweekly matching windows keep adjacent installments
separate. Retrying the same saved bill form reuses its active schedule. Distinct
named obligations can share a merchant and due date.

For a live ingestion audit, compare mapped accounts, connection status,
`synced_at`, posting dates, actual row creation times and retained queue failures.
Group new inserts separately from provider sync attempts. A webhook-driven Plaid
pass may advance its cursor with no new rows. The SimpleFIN eligibility interval
and scheduled slots are described above. Never use a scheduled snapshot time or
a successful readiness check as evidence that bank transactions arrived.

The personal House page uses dated property valuations and explicitly linked
secured debts. Set the property, lien type, observation date and source in the
native asset and debt editors. Review the list of liens after linking or moving
a loan. Equity and loan-to-value need a dated valuation and the reviewed
inventory. A HELOC limit describes its borrowing ceiling. The outstanding
balance contributes to secured debt. Account filters show only that account's
loan evidence. House uses the latest available dated records as labeled.

Seasonal reports use a subject-specific photo cover, and supported budget rows
use compact thumbnails that carry through to their detail views. The images
illustrate categories. The House door is an illustrative photo.
Merchant marks ship with the app, and category icons provide the fallback for
unrecognized descriptions. The browser sends no merchant text to an icon service.

Transfer rows offer **Match** in the transaction list and review queue. Only
posted entries on different accounts with opposite, equal amounts in one
currency and dates within five days can pair. A match can cross the report
month. Selecting a linked business payment into a household requires choosing
its purpose. Confirmation records both bank entries together. **Matched** opens
the evidence and offers undo while both original versions can be verified.

### Starting a forecast from QuickBooks

In business cash forecast setup, open **Import a QuickBooks profit and loss report** on the Receipts step. Preview the cash or accrual report and select recurring expense lines. Compare the forecast month with its source month. Missing months and unreconciled expense detail have no spending proposal. Existing nonzero inputs take priority. Use bank history for deposits where available, and review cash purchases and scheduled debt payments separately. Choose **Use reviewed amounts in draft**, review and save the forecast, then apply the budget when ready. Each preview requests one report from the linked company.

## Personal household workspace

**Home** compares reviewed earnings with purchases after refunds for the selected period. The inflow total can also include deposits needing review. Open **Review deposits** to see the contributing entries. The transaction type, search and review status filters work together before pagination. The review queue can isolate suggested actions, deposits and transfers. Bill list counts cover the dates shown, including future entries. The totals retain their selected calendar month and carryover rules. Budget filters separate overages, missing targets, spending and review items. A partial budget cannot establish the household's total amount left.

**Plan** always uses the whole household and the household's own calendar date. The first result compares expected take-home with scheduled commitments, medical installments and everyday spending. Savings goals and optional additional debt payments appear separately. The neighboring recorded figures cover the current month. Loan and card payments remain visible separately from spending.

With all accounts selected, the owner can use **Edit monthly plan**. An empty field uses history. Zero overrides the estimate for that source. **Use history** clears the overrides in the draft. The suggested amount changes only the everyday spending field so take-home covers scheduled costs and optional goals. **Save plan** submits only the income overrides, spending override and plan version to the existing workspace endpoint. A conflicting version returns 409. Reload and compare the new amounts before reapplying edits. A successful save uses the owner audit trail and leaves category targets, cash, transactions and dated forecast settings unchanged. Debt comparisons use the same saved spending estimate even while inspecting an alternate historical basis.

**Accounts** and **Cash for your forecast** separate connected USD balances from manual and imported balances. Historical duplicates stay out of these subtotals. Check the observation date independently of the sync time. Undated, stale, unsupported and missing balances prevent reliable opening cash. Confirm source evidence before changing any balances. For reconciliation, compare income to reviewed attributed income flows for the same period, net spending to expenses and allocated refunds, and the monthly target to the saved assumptions. Keep all figures and source details private.

## Household installments with incomplete terms

For a documented monthly withdrawal with unknown payoff terms, choose a
scheduled payment notice with a verified amount, first due date and source.
For a tracked provider invoice use the bill's monthly amount and date and
leave full terms unchecked. On either record, set **Last verified monthly
cash date** to the last date the same payment is documented. Exclude a
smaller or uncertain final installment. Use the original monthly day, clamped
to month end. A blank date retains the previous behavior. Do not link a
second recurring schedule. Use a new observation for separately billed costs.

Plan counts each active schedule once. Open the included installments to see
the next date and last regular amount date. Bills and the dated forecast
use only scheduled occurrences. A matched prior payment can be linked as
a paid bill observation for a loan or as an invoice payment in Medical.
Use the exact bank transaction, amount and posting date. Scheduled amounts
never create transactions, establish APR or mark a bill paid. A fully
reviewed loan or provider plan takes precedence. The optional repeating
monthly preview still holds monthly costs constant across the preview.

For connected cash, compare **Transactions updated** with **Feed checked**.
The first is the transaction update reported by Plaid. The second records
the app check. Neither supplies a missing balance timestamp. Keep account
balances undated until a source provides their actual observation time.
The [Plaid account reference](https://plaid.com/docs/api/accounts/) describes
the availability of `last_updated_datetime`. No new Plaid product is needed.

## Household savings runway

The three shortcuts show the cash horizon, the next confirmed bill and the minimum debt payment when available. Upcoming bills opens the month containing that bill. **Preview cash** opens the forecast directly. Choose **Dated cash forecast** for scheduled events or **Repeat my monthly plan** for the next twelve complete months before optional goals. The repeating preview requires an opening amount for the first month. Enter usable cash after reserves and savings commitments. Changing the method or selecting **Reset preview** clears the local scenario. The forecast setup has its own explicit save.

Tap **Savings runway** and drag across the chart or use the arrow keys for
each closing balance. **Try it** previews the suggested monthly amount from
the displayed start month, including any months before the chart year.
**Reset** clears the extra income. Neither action saves a change.

On phones, open the calendar icon for account, period and add controls.
Transactions displays categories beside dates. Open an entry to confirm or
change a suggestion. **More actions** contains bill promotion, similar
payments and deletion when those actions are available.

Open **Plan → Savings runway** with the whole household selected. Cash starts at the current observed balance after committed funds. The plan uses upcoming cash costs and shows when cash reaches one month of living expenses and when it reaches zero. Dates are monthly estimates. Review any unavailable months, stale balances or missing debt terms before using a result.

The household owner can link a business already available in Trajectory, set the share of gross sales and choose the payment month offset. Confirm that the QuickBooks Income total matches the agreement before enabling it as the gross sales source. Use the history import to load complete months from the linked report and the report’s accounting basis. It is a read of QuickBooks. Existing dated snapshots supply more recent sales. Incomplete current months use actual sales through the latest source day plus an estimate for the remaining days. Past periods without evidence remain open.

Compare expected pay with reviewed or matched household deposits. A business debit and a personal deposit are one payment. A planned contribution moves in the opposite direction and only affects the forecast when the owner adds it. A prior loan exclusion applies to the forecast; the ledger and debt schedule keep the recorded transaction.

Metals appear as a separate estimate after cash. The calculation uses recorded quantities, dated pricing and resale adjustments. Keep any protected silver ounces out of the first sale scenario. An unpriced holding or stale quote can leave the amount unknown. A recorded sale counts through its posted deposit, independently of any what-if.
