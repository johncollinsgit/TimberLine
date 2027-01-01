# Trajectory customer readiness

## Personal transaction decisions

Historical matching in `HouseholdReviewService` preserves transaction IDs
when filtering approved versions. `SmartReviewTest` reproduces a gap in
the ID sequence and checks that an omitted or stale leg stays open, a
fully selected pair links in both directions, and replay has no effect.
The follow-up release checks the signed-in review counts against the
inspected list after deployment. Keep account details outside this file.

For enrolled households, `HouseholdReviewService` checks posted rows and
`PurchaseClassifier` applies saved direction rules, confirmed bills, bank
details and clear merchants. `CategoryMemory` learns from two independent
answers. `ReviewInbox` and `decision-inbox.js` bring unresolved questions
across all dates to the existing review link. Prior reviewed suggestions
stay separate. Review email delivery, account permissions and the schema
are unchanged.

Coverage includes `SmartReviewTest.php`, `trajectory-decision-inbox.test.mjs`
and non-admin Chromium/WebKit walkthroughs of search, grouped decisions,
undo and the email destination. The release PR tracks the protected checks,
deployment and live verification. Missing issuer proof and mixed purchases
still require evidence. Keep private cleanup counts and receipts outside Git.

Baseline audit opened December 1, 2026 against `bdddb8569`. The production readiness endpoint and active Forge checkout both reported this SHA. Existing financial data and bank connections are read-only during acceptance. Use dedicated fictional customers and disposable databases for changes. Store customer-specific evidence outside Git.

## Household installment evidence and connected cash

Plan, Debt and Bills can now count dated monthly withdrawals while payoff
terms remain under review. `CashInstallmentService` reads a bounded schedule
from a provider bill or scheduled payment notice. The dated forecast releases
applicable medical reserves once and excludes matched posted installments
from everyday spending history. `monthly-plan.js`, `personal-tools.js` and
`plan-debt.js` show included amounts, end dates and separate bank feed clocks.
There is no migration or change to bank permissions.

Local coverage includes `CashInstallmentTest.php`, the Trajectory feature and
JavaScript suites, the production build and Chromium/WebKit walkthroughs at
phone and desktop widths on an isolated customer fixture. Protected release
and live readback are tracked on the pull request. An absent institution
timestamp still requires balance evidence. Future statement amounts and
unmatched payments remain open until verified.

## Household planning wizard and savings runway

The fictional reporting day in `trajectory-money-flow.browser.mjs` and
`trajectory-bootstrap.browser.mjs` is December 16, 2026 for the lender
and planning scenarios. January 1 had collapsed both statement cutoffs,
put a reconstructed opening and current card balance on the same day,
and left no completed day of income. The Plan walkthrough in
`trajectory-plan-trajectory.browser-helpers.mjs` now verifies that the
income basis exists before checking all 12 months. The money flow walkthrough
also waits for the balance panel above the purchase buttons to finish its
check before opening annual and all-time evidence. Chromium and WebKit
passed the money flow and focused planning suites locally. Protected
checks and release verification are pending. Customer calculations and
the separate seasonal Home scenario retain their existing behavior.

The goal picker now previews the household cash horizon and the extra monthly
income needed to keep one month in reserve. The next confirmed bill and the
reviewed minimum debt payment use the same Plan response. `plan-wizard.js`
and `plan-wizard.css` support month selection and a reversible income preview.
Local Chromium and WebKit runs covered 320, 390, 430 and 1440 pixels with a
disposable household. Device and live provider acceptance remain open.

Release #1043 stopped at the WebKit phone check for credit card evidence.
`trajectory-money-flow.browser.mjs` now waits for the updated reporting period
and scrolls the purchase button into view before checking the account, credit
movement and older purchase. `trajectory-visual-finance.browser.mjs` serves
the Home card preferences module in the isolated browser fixture. Both flows
ran locally in Chromium and WebKit. Production verification remains pending.

The customer setup regression exposed a race between saving a manual account
and opening the refreshed account list. In `app.js` the save sheet now stays
in place until the Accounts refresh finishes. The customer onboarding browser
test holds the response to exercise that interval and uses a portable temporary
SQLite path. Live phone and provider confirmation remain open.

After the card evidence check passed, the release browser caught a resize
loop. `app.css` and `visual-finance.css` isolate chart layout from canvas
dimensions. The visual finance browser test switches between phone and
desktop widths before tapping a real chart bar. The money flow suite
retains its zero-error assertion and reports the browser, width and path
for any exception. The protected rerun and on-device check remain open.

The three starting goals are savings runway, upcoming bills and debt payoff.
Runway separates the one-month warning from the first month cash reaches zero.
It compares updated gross-sales estimates with reviewed household receipts
and shows the cash effect of a dated business contribution. A forecast-only
loan exclusion keeps past proceeds from repeating in the debt and cash models.
Dated quotes and saved holdings support a separate metals scenario.

The implementation uses `HouseholdRunwayService`, `RunwayRevenueService`,
the existing household Plan context and `plan-wizard.js`. Local fixtures cover
cross-month receipt matching, historical sales import, exclusion of a one-time
loan, forecast updates and dated price fallback. The workflow still needs
protected release and acceptance with the intended provider connections.

## One-time QuickBooks forecast import

Business forecast setup can preview one company-scoped monthly P&L, match the calendar months to the first forecast year and map expense accounts to funding accounts. Historical income is an optional receipts estimate. Booked COGS and cash purchases have separate inputs. Saving a scenario and applying its budget remain explicit actions.

## Category cash planner

The default annual planner groups recorded purchases and refunds across accounts, including split allocations and card purchases. It estimates missing months from available history, suggests category shares, and publishes category funding into monthly budgets. The account worksheet remains available from the category view. Local coverage includes prior imports, allocated entries, refunds and card settlement treatment, changes to income and shares, monthly publication and stale writes. Production status follows the protected release.

Reviewed loan payments with an unchanged source category of `uncategorized` display as **Debt payments** in both transaction ledgers. Reviewed card payments already show as **Card payment** through the transfer-match control; a regression check covers that existing behavior. The category planner labels debt payments explicitly; unreviewed purchases still request a category. This presentation change touches `transaction-review.js`, `visual-finance.js`, and `CategoryCashPlanner.php`. The two focused Node suites, PHP syntax and diff checks passed. Protected CI, deployment and live customer verification remain pending.

Newly learned exact merchant rules store the source amount sign and only apply to future entries moving the same direction. Existing rules without a sign remain compatible. An optional `match_merchant` allows an outgoing-only rule to be staged under a nonmatching source key and take effect when the sign-aware matcher is deployed. `ClassificationService.php`, `LedgerService.php`, and `LedgerChangeTest.php` cover this behavior. The targeted Pest test passed; protected CI and deployment remain pending.

## Rolling annual cash planner

Tested for Personal and Business in PR #771. The AnnualCashPlanner and AnnualCashProjection services build a rolling monthly worksheet from synced balances and reviewed bank history. The annual cash plan view previews income and allocation changes, identifies the first account shortfall, and publishes monthly cash targets from a saved plan. Eight focused tests passed with 99 assertions. Desktop and phone browser checks covered recalculation, filtering, and navigation from a shortfall to its account and month. Production release and live verification are pending.

## Standalone signup

**Tested locally.** The dedicated host runs the existing Trajectory app with its
own session, sign-in and verified household setup. Existing customers keep
their finance permissions. See the [standalone sign-in runbook](operations/trajectory-runbook.md#standalone-trajectory-sign-in).
The implementation lives in `routes/trajectory-signup.php`,
`SignupController.php`, the host and Fortify middleware, and the Trajectory
auth views. `StandaloneSignupTest.php` checks the access boundaries, signup
replay, existing login and both host and space restrictions on the bank
callback. Scoped Trajectory, host and auth regressions passed 66 tests. A
desktop Chromium customer completed signup and opened a private plan using
the built app and a disposable database. DNS, mail delivery, physical phone
checks and protected production acceptance remain pending.

## Task register

Use Investigation, Not Started, In Progress, Implemented, Tested, Deployed and Verified. A local test result applies to the fixture and commit under test. Each row carries the requirement, acceptance, status, files, test evidence, open issue and release status. The production release section records the deployed commit, protected checks and live customer results. A deployment result applies to the shipped code. Each row records the acceptance evidence for its own workflow.

| Task | Requirement and acceptance | Status | Affected files or baseline evidence | Test result and open issue | Deployment |
|---|---|---|---|---|---|
| P0-01 | Establish a persistent roadmap and agent handoff. Future contributors can locate requirements, tests, evidence and remaining work. | Verified | AGENTS.md and this document | AGENTS.md points to this roadmap on the deployed main branch. | Deployed in #712 |
| P0-02 | Audit providers, accounts, actual inserts, sync history, duplicate controls, subscriptions, bills, totals, budgets and all three scopes. Separate observed behavior from unresolved claims. | Tested | trajectory-runbook.md, TrajectoryStatus, bank jobs, ledger, Home and budget services | Read-only live queries found posted transactions, a mapping-required feed, unique source keys and dated history. See P0-05 and P0-06 for financial reconciliation and customer workflows. | Baseline deployed |
| P0-03 | Exercise signup, login, Personal, Business, Both, account connection, manual accounts, imports, suggested classifications and budget setup as a new customer. Include Add Account in the dashboard and account selector. An owner can inspect source, balance, sync health and designation and manage their account. Empty and failure states offer a recovery action. | Tested | Trajectory welcome, Accounts, bank-link modules and finance access | Desktop Chromium and phone WebKit passed registration, admitted non-admin login, business self-setup, manual unknown/zero balances, credit and loan accounts, nickname changes, invalid CSV recovery, confirm/replay, saving a monthly budget and Both-space routing. Production public registration is disabled. The access link leads to contact when registration is closed. Personal admission and user approval remain operator steps. | Deployed in #712 |
| P0-03a | Open every guide destination in Personal and Business, show space-specific balance instructions and surface stale balances before expanding Accounts. | Tested | resources/js/trajectory/welcome.js, resources/js/trajectory/app.js, tests/e2e/trajectory-welcome.test.mjs | 199 JavaScript tests passed, including all eight guide destinations in both spaces and stale balance reminders. Local desktop Chromium and phone WebKit passed the four previously broken actions in both spaces with the built Vite assets. Provider consent and live customer acceptance remain open. | Pending protected release |
| P0-04 | Verify automatic and manual sync, timestamps, historical imports, progress, retry, deduplication, pending replacement, and source health. Show actual coverage and preserve customer decisions on replay. | In Progress | PlaidService, SimpleFinService, LedgerService, SyncBank, account views | SimpleFIN’s public demo matched all three balances and all 1,082 provider IDs after sync and refresh. Bounded historical windows, currency updates, pending replacement, replay and removal passed automated checks. Credentialed Plaid Link onboarding remains open. Existing production Plaid feeds supplied read-only ingestion evidence. | Deployed in #712 |
| P0-05 | Reconcile source balances, income, expenses, refunds, returns, transfers, card payments, category totals and obligations. Require integer cents, matching periods and explicit missing evidence. | Tested | Money, EconomicActivityService, HomeBudgetComparisonTest, source reconciliation runbook | Original archived transaction exports and dated cash observations matched the deployed amounts and dates. All posted allocation totals agreed with their source cents. Dated lender extracts matched some historical obligations. One installment amount matched while its source due date was missing from the terms and notices checked. Current outstanding balances and reviewed transaction purpose require separate statements. | Baseline deployed |
| P1-01 | Suggest subscriptions, bills, returns, Face Punch, Spending Opportunity and established categories. Show confidence and history, require confirmation for subjective decisions, and support change, undo and remembered preferences. | Tested | HomeReviewService, ClassificationSuggestionService, ledger actions | Scoped backend and browser checks cover explicit confirmation, decline/change, idempotent promotion, undo and historical merchant decisions. | Baseline deployed |
| P1-02 | Detect weekly, monthly, quarterly, annual and variable recurring obligations. Promote once, edit terms, and flag new charges, missed payments and price increases. | Tested | MonthlyBillsService, PaymentPatternService, bill-promotion and bills-home modules | Fixed-price increases now request review; later weekly charges do not silently settle missed installments. Native form replay reuses a matching bill. MonthlyBillsTest, HomeReviewTest and the bills-home browser fixture passed. | Deployed in #712 |
| P1-03 | Share month, account and Personal/Business/Both across Summary, Transactions, Pie Graphs, Upcoming Bills and Transaction Review. Check desktop/mobile, month picker, previous, next and return to current month. | Tested | Home Blade view, home-period.js, home-scope.js, Home tabs browser suite | The month chooser now returns to the current month in one step. The Home browser fixture passed the five scoped views on desktop Chromium and phone WebKit. | Deployed in #712 |
| P1-04 | For each budget category show plan, actual, remaining, previous month, prior year, dollar and valid percentage variance. Preserve partial coverage, refunds and account scope. | Tested | BudgetEnvelopeService and budget-comparisons.js | Actuals, remaining and month/year changes are rendered with coverage and scope. HomeBudgetComparisonTest and BudgetEnvelopePerformanceTest passed. A selected account has no assigned share of a space-wide budget. | Deployed in #712 |
| P1-05 | Show dated budgets and recurring obligations, estimated income/expenses/debt payments, projected cash flow and ending cash. Distinguish historical actuals from prior future projections. | Tested | ProjectionService, Home future view and forecast tests | FutureCashTest and desktop/phone Home passed; fixtures covered dated income, bill and debt timing, partial inputs, currencies, source accounts, prior projections, and the 60-month horizon. Stale or unknown authoritative cash and unsupported debt terms withhold the affected totals. | Deployed in #712 |
| P1-06 | Model all business cash accounts, reserve runway, cash COGS and debt strategies; preview allocations and apply monthly funding to Budget. | Tested | CashForecastController, CashForecastFunding, cash-forecast engine and wizard, native Budget funding table | Tenant isolation, historical receipts, version conflicts and exact cents tested. A fictional owner completed setup, what-if, save and apply in desktop Chromium and mobile WebKit. | Awaiting protected release |
| P1-07 | Put bank status and sync in compact Accounts cards; place manual and Monarch imports and the full account list in upper-right controls, following the QuickBooks bank-page pattern. Keep account ownership, reconnect and disconnect available. | Tested | `resources/js/trajectory/app.js`, `app.css`, `tests/e2e/trajectory-simplefin.browser.mjs`, customer onboarding and money-flow browser flows | Build plus SimpleFIN, customer onboarding and account activity flows passed in Chromium/WebKit at desktop and phone widths. A live customer smoke is still due after deployment. | Awaiting protected release |
| P1-08 | Keep tester Plaid connections on Transactions only unless another product is explicitly introduced. A routine household sync must not activate Liabilities or Investment Holdings subscriptions. | Tested | `PlaidService.php`, `TrajectoryIntegrationTest.php`, `PlaidBalanceSyncTest.php` | Pint and 54 targeted Pest tests passed. Existing Plaid subscriptions, if any, require provider-side review because code changes do not cancel an active Item subscription. | Awaiting protected release |
| P1-09 | Open Transactions from the phone bar, keep navigation fixed, and make category edits and splits easy to reach. Paint Personal Home while budgets and editing details load. | Implemented | Trajectory shell, transaction list, split editor, scoped transaction projection and visual bootstrap | 192 JavaScript tests, the mobile navigation shell, and the split editor in Chromium and WebKit passed locally. The protected run covers the authenticated bootstrap and scoped ledger endpoint. Live Personal startup is pending. | Awaiting protected release |
| P1-09a | Simplify phone transaction review, show scoped Accounts before reports, and give each user control of their Home photo cards. | Implemented | DashboardService, phone-finance.css, transaction-review.js, report-controls.js and the Trajectory shell | Local Chromium and WebKit fixtures covered category and date labels, selection, search, suggestion confirmation, Undo and the compact detail sheet. The scoped Accounts access test covers observed balances and rejected account or household IDs. Real-device Safari and live acceptance remain open. | Awaiting protected release |
| P1-10 | Make Personal usable from recorded activity through an editable monthly plan, a reversible cash preview, and a debt comparison. | Implemented | AnalysisService, DashboardService, HouseholdTrajectoryService, HouseholdRunwayService, CashBalanceSourceService, WorkspaceService, PlanningController, Trajectory shell, monthly-plan.js, personal-tools.js, personal.css, Plan, bills, visual finance and review modules | Local household checks cover signed income, an account filter, source dates, version conflicts, return to history, saved estimates and forecast isolation. Chromium and WebKit exercise the editor, monthly runway and debt. Private read-only reconciliation checks the reported figures against ledger flows and the saved settings. Real-device Safari and provider acceptance remain open. | Awaiting protected release and exact revision verification |
| P0-06 | Exercise registration through planning in the browser. Verify isolation, failures, duplicate recovery, nav, filters, review, projections, mobile and desktop. Record expected and observed results. Capture key workflows. | Tested | tests/Feature/Trajectory and tests/e2e/trajectory-* | Full Chromium/WebKit customer suite passed with disposable customers, including signup, isolation, import replay, budget setup, monthly tabs, review actions, forecasts and stable ledger controls. Seven workflow screenshots are retained in the private handoff. Provider-specific consent coverage is listed in P0-04. | Deployed in #712 |
| P0-07 | Run the protected test/build and migration gates, merge through the normal process, verify exact deployed SHA and customer smoke. | Verified | README_FOR_AGENTS.md and Forge release workflow | All 19 checks passed. Forge, /ready and the deployed assets matched. The dedicated non-admin passed signed-in desktop and phone smoke. See the dated evidence below. | Deployed in #712 |

## Initial audit

- **Bank feeds.** A read-only production audit checked provider, mapping state, sync timestamps, actual insert dates and recent retained SyncBank failures. Posted bank-feed activity was observed. An unmapped connection requires its owner's account selection. The private evidence records the dated counts and institutions.
- **History.** Provider and file-import histories were measured separately. Their earliest and latest posting dates do not establish continuous coverage for each account. Exact source keys were unique. Independent source identities can still represent the same purchase.
- **Review and obligations.** The deployed system had active recurring records and posted items awaiting review. Completeness of subscription and bill detection requires an independent source for comparison.
- **Customer availability.** The runbook describes an unbilled, entitlement-gated pilot. Production status reported checkout disabled. A dedicated approved non-admin customer signed in to the baseline and could see only its isolated personal household. Existing Plaid consent and public signup are separate checks. Preserve independent entitlement and provider rollout gates.
- **Planning.** The source separates financial spaces, dated records and confirmed plans. See P1-03 through P1-05 for the specific missing customer-facing comparisons. The supplied screenshots describe agent organization. Use the existing customer dashboard and browser fixtures as the visual baseline.

## Financial and customer acceptance evidence

| Scope | Expected | Observed |
|---|---|---|
| Source import audit | Filing dates and integer-cent amounts match available original exports. Each posted allocation sums to its transaction. | Matched original Monarch and Chase file identities and amounts and imported daily cash observations. Active and superseded source rows were counted separately. Some reviewed card returns carry a different economic purpose. Current institution balances need same-date statements. Counts and dates are in the private handoff. |
| Recognition and bill review | Customer-confirmed decisions survive replay. A late weekly payment does not hide a missed installment, and a possible fixed-price increase requests review. | Local tests on synthetic ledger entries and desktop/mobile bill screens passed. |
| Calendar and budget | Period and account persist across Home tabs; closed comparable periods show dollar and percentage changes; unknown coverage stays blank. | Desktop Chromium and mobile WebKit passed calendar navigation. Budget API tests reconciled scoped net purchases and refunds, excluded card payments and withheld remaining amounts when data was incomplete. |
| Customer access | An authorized non-admin can use the customer controls and another customer cannot see their finance records. | CustomerAccountsTest and the dedicated non-admin Chromium/WebKit workflow passed. Personal invites require the correct verified identity. Existing verified, entitled business owners can create their own finance workspace. |

## Acceptance and release evidence

The change passed 766 Trajectory PHP tests with 5,405 assertions, the production asset build, and the full Trajectory browser suite on Chromium and WebKit. The protected workflow runs the wider application tests and the migration gates. Reproduce the local finance checks with `vendor/bin/pest tests/Feature/Trajectory` and the browser phases in `.github/workflows/tests.yml`. The release record contains the exact tested and deployed revisions. [Customer readiness release and verification record](https://github.com/johncollinsgit/TimberLine/pull/712)

The SimpleFIN public demo returned 618 initial transactions and 1,082 distinct in-range IDs across initial sync and backfill. All 1,082 were stored. Repeating the newest request returned the same 166 provider identities and dates. The four future-dated rows were excluded. An independent read matched each of the 162 in-range rows and all three balances. Coverage remains partial until backfill finishes. Plaid onboarding still needs a credentialed Sandbox Link session. Current production balances and completeness of recurring obligations require independently dated institution evidence.

The production aggregate audit used read-only queries on the pinned Forge host. Source exports, customer identities, screenshots and account-level transaction details remain in the private verification handoff.

## Production release, December 1, 2026

The protected PR merged at 12:18 p.m. Eastern. All 19 checks passed on `52dd4c4405a768858b57e79e9bdad318e92251e4`, including the aggregate PHP/browser and MySQL migration gates. Forge deployed `fbeeedf9ee5195920d1feaa229363d3b4fd82710`. The public readiness response and active checkout reported that exact SHA. The public Trajectory JavaScript and CSS matched their deployed files byte for byte. [Release PR](https://github.com/johncollinsgit/TimberLine/pull/712) · [Protected CI](https://github.com/johncollinsgit/TimberLine/actions/runs/46697803653) · [Forge deployment](https://github.com/johncollinsgit/TimberLine/actions/runs/46701659827)

| Live production check | Result |
|---|---|
| Guest access and login boundary | Passed in desktop Chromium and mobile WebKit. The welcome page and Request access destination returned HTTP 200. Guests opening the protected dashboard reached the sign-in form. The production registration flag is closed, so Request access opened the contact page. |
| Dedicated pilot customer | Passed on both devices. The approved non-admin signed in through the regular login form and saw only its isolated, unbilled personal household. Both devices opened all five Home views, switched from December to November and back to the current month, and opened Add Account. The empty household displayed the guided setup entry point. |
| Create a manual account and preserve its balance state | Passed on desktop. The QA customer created and renamed a fictional manual account. A fresh server read returned the saved name and an unknown balance. A separate read confirmed zero ledger rows and zero business memberships. |
| Live bank data and outstanding source checks | Existing production Plaid ingestion and archived observations were audited read-only. A new credentialed Plaid Link flow, current institution balances and completeness of outstanding obligations remain open. The checked SimpleFIN connection used the official public demo with disposable application storage. |
