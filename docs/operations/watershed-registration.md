# Watershed co-op registration

Families register at `https://watershedfellowship.com/register`. In Everbranch,
John and Sarah land in Watershed Fellowship at
`/watershed/fellowship?tenant=wren-family-soccer`. Its photo cards and sidebar
open Wren Family Soccer and Watershed Co-op. Each program has a back link to
Fellowship. The existing `/watershed?tenant=wren-family-soccer` URL still opens
the co-op directly. The workspace uses the existing Wren tenant, soccer entitlement,
and leadership access. Household and release endpoints require program-specific
verified-email sessions.

## Identity and source ownership

Canonical families, children, birthdays and reviewed medical details remain in
`soccer_families` and `soccer_players` for tenant `wren-family-soccer`. Watershed
references those exact IDs; it creates no retail customer master, soccer admission,
Everbranch membership, marketing subscription or rewards ledger. Guardian aliases
remain organizer-verified. New program sessions/challenges cannot authorize Wren
sessions. Existing signed Wren and Watershed releases are immutable snapshots.

Additive `watershed_*` tables own terms, applications, reusable preapprovals,
school-year placement decisions, semester releases, original payment attempts,
audits, encrypted import evidence and email outboxes. Medical data and reasons
are encrypted; emails contain generic status and private links only.

## Rules and transitions

Spring 2027 belongs to 2026–27 and uses September 1, 2026. Nursery is under three,
Kinder is three through kindergarten, Lower Elementary is grades 1–3, and Upper
Elementary begins at grade 4. The maximum is `6 + max(0, school_year - 2026)`;
Upper Elementary expands with it. Age-derived grades are suggestions based on
SC September 1 entry ages, not official school records. A grade edit cannot bypass
the age-derived maximum. Children born after the cutoff who are already born at
registration can use Nursery. Future birthdays are invalid.

Preapproved complete applications with no unresolved exceptions become accepted.
New families and placement exceptions remain pending. Every exception needs a
written reason; approval lasts only through that school year. Leadership makes the
final placement decision. Approving an exception keeps the requested class.
Choosing the recommended class assigns it immediately. Once the last placement
is resolved, the family is accepted and receives the acceptance email and any
tuition next steps. Parents can view the approved classes and leadership notes
in their account. The two-week classroom observation notice appears in the email.

Older applications stored as `needs_parent_review` appear as pending leadership
approval. Leaders can approve them directly, finalizing any previously denied
exception to its recommended class and preserving the original request, notes
and signed releases. Accepting a family does not grant future preapproval.
Leadership decisions use optimistic versions and row locks. Applications puts
outstanding placement requests first, with the cutoff age, requested and
recommended classes, and the parent's reason.
Signed releases reference the submission version even when
later admission decisions increment the application's current version.

Private runtime keys `WATERSHED_SPRING_2027_STANDARD_CENTS` and
`WATERSHED_SPRING_2027_RETURNING_CENTS` set Spring 2027 tuition. Configure both
with positive integer cents before opening registration. A verified household can
see its own rate, which applies to every tuition-paying student, including new siblings.
Nursery is free. A matched historical Watershed roster entry or an accepted or registered
application from an earlier Watershed semester qualifies the household. A Wren account
and admission preapproval alone do not qualify it. Leadership resolves unmatched roster
entries in its existing workspace. The server checks the family's reviewed rate at
submission and preserves its fee ceiling at acceptance. A returning-family match made
before acceptance can lower that fee. Issued invoices keep their original amounts.
Other semesters retain the existing fee policy. Acceptance
creates one invoice; Nursery-only families register without collection. No team
capacities, reserved seats, waitlists or admission expiry timers are used.

Payments use the existing tenant Stripe readiness and destination-charge account.
The provider request and idempotency key are encrypted and committed before HTTP.
Uncertain creates retain the original request for exact retry. Known expired unpaid
sessions can be replaced; unknown outcomes cannot. Verified existing Wren Stripe
webhooks dispatch only Watershed metadata to the Watershed lane. Parent status checks
also reconcile the original session. Registration requires verified amount, currency,
invoice, payment-intent success and original settlement account. Duplicate events
cannot create a second confirmation. Mismatches remain in review.

## Preparation and launch

Release through the repository's protected CI / migration rehearsal / Forge route.
Set `WATERSHED_ENABLED=true` and one random `WATERSHED_BRIDGE_SECRET` of at least 32
characters in the backend runtime and the existing Site's secret runtime settings.
Set `WREN_BACKEND_URL=https://app.theeverbranch.com` on the Site. Never put secrets
in Git, command arguments or logs. Deploy the Site only after the backend is ready.

Preview `php artisan watershed:prepare --roster=/private/source.csv --actor=ID`.
`--apply` initializes the closed Spring 2027 term and records each source fingerprint.
Only one exact reviewed guardian-name match can seed preapproval; unmatched or
ambiguous rows appear in the leadership matching queue. Historical Paid marks are
ignored. Stdin may be used as `php://stdin` so the private CSV need not be saved.
Replays do not reinstate a subsequently revoked preapproval.

John and Sarah are the explicit configured leaders and must also be active tenant
admins. They resolve roster matches, inspect registrations, download releases,
review exceptions, manage preapproval and open/close registration. Creating a new
semester selects the latest school year/term; it begins closed. Confirm dates and
readiness before opening. The first release deliberately leaves registration closed.

`watershed:process` runs every minute and claims each pending email before dispatch.
Accepted mail stores its provider ID. Failures remain uncertain; do not blindly
reset or resend. Initial roster imports are silent. A family's first submitted
application can queue one organizer text with a link to Class rosters. Sibling
applications submitted together count once. Edits, acceptance and payment do
not repeat the signup text. See the organizer signup text section of
`docs/operations/wren-soccer.md` for the approved Wren sender and delivery setup.

## Verification and rollback

Use fictional fixtures. Cover SC boundaries, annual progression, nursery fees,
preapproval, exception review, fresh semester signatures, household/tenant isolation,
role checks, stale decisions, duplicate submissions, original payment recovery and
complete PDF text. Run the Wren workspace/registration/email suites after shared
middleware or webhook changes. Run migration lint, real disposable MySQL recovery,
full-tree upgrade rehearsal and the data-free schema fingerprint check.

Rollback closes registration and disables `WATERSHED_ENABLED`, then uses normal
backend and Site release controls. Keep all new tables, original provider attempts,
payments, signatures, audit and import records. Migration down is non-destructive.

## Church release export

The Site fills the same original CBC two-page PDF template and field coordinates
as Wren Soccer. Only the ministry label and semester replace soccer labels/dates.
The printed medical history, conduct rules, church footer and two signatures retain
the church layout. Complete signed answers continue on additional pages when needed,
including co-op placement, teaching acknowledgement and long medical instructions.
The renderer reads the immutable signed snapshot, never a later edited profile.

Parent downloads require the owning household session. Leader exports use five-minute
relative signed backend links and recheck active verified named leadership, current
tenant admin membership and the Wren entitlement. Site source URLs are origin/path
allowlisted, redirects rejected, and responses use private no-store/no-referrer.
Prefill checks signed releases across both Wren seasons, then applies canonical
reviewed medical profile fields. Fresh consent/signatures are still required.

## Finding a family

In Watershed Co-op, search Applications by parent, signer, child, email or phone.
The list covers all application states for the current semester. A possible
spelling match means a single omitted letter was allowed after no direct match.
Confirm the household before calling. Clear filters restores the semester list.
Counts and rosters remain semester-wide.

The leadership view uses the shared family name and email, submitted contact
snapshot and placements, and the Watershed invoice for each application.
Checkout pending and payment review need confirmation. Medical information
remains in the protected signed releases. Search stays in the browser.
