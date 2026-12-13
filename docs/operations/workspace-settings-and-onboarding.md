# Guided onboarding and workspace settings

This source candidate extends existing tenant and account systems. It is not a
production release claim. Follow protected PR/CI/deployment and readiness checks.

## First session and operator handoff

For a new maker, choose a business template at `/platform/start`, verify the account and create the workspace. The template preview uses public catalog recommendations. After sign-in, available tools depend on the workspace, membership and trial. The trial guide points to a private Website draft when that action is available. Profile completion and the first business goal are separate. Trial settings use the existing trial read permissions. The service continues to enforce reads and writes independently.

For a paid owner, use **Branches → Browse branches → Add software**. Choose a tool and review its setup, cost and availability. A request can be tracked in **Setup**. Opening a guide or requesting access does not grant an entitlement. Existing tools are in **Your branches**. The owner’s setup checklist is at `/workspace/setup`.

For operators, **Open workspaces** opens the photo grid at `/landlord/tenants`. Search across pages by name or slug. Switch to List for compact rows. The dashboard’s attention count links to `?onboarding_filter=needs_attention`, covering missing profiles, missing users, pending Shopify connections and open integration issues. Healthy describes these checks only. Confirm payment, shipping and financial readiness separately. Manage opens administration for that workspace. Open console and Pin require console access. The grid and login use the same local photo with a landscape fallback.

## Home after activation

For a direct self-service workspace, the saved business template guides Home
until the owner confirms a Business profile. Retail and apparel owners can start
a private website. With a saved site and editor access, Home opens the catalog
including drafts and the website order list. These links and counts do not
establish payment readiness. Customers opens the existing customer directory.
General and professional businesses start with customers and documents when
available. Explicit trade templates keep Field when enabled. The included Field
branch alone does not select a trade.

Confirm both products and services to retain both kinds of work. A saved field
goal or existing field work adds a jobs link when permitted. Partial answers
do not change Home. Existing operating channels, assigned workspace focus,
manual presentation and configured Field workspaces keep their own rules.
No profile answer enables a branch. For field managers, Add materials opens
Inventory under Resources. Invitations require administrator access.

To verify, run `tests/Feature/Dashboard/SelfServiceHomeTest.php`. Check the
private trial redirect, then return after simulated activation with and without
a saved website. Compare Home and action search as the owner and a restricted
member. Verify catalog drafts, website orders and active customer counts stay
in the current business and opening Home creates no records.

## Existing source and entry points

| Purpose | Existing authority | Customer entry |
|---|---|---|
| Registration, verification, reset and invites | Fortify and existing membership/invitation services | Existing authentication URLs, unchanged |
| Create one first workspace | `FirstLoginWorkspaceController` / `FirstLoginWorkspaceProvisioner` | `/workspace/create` |
| Blueprint, template and manual presentation overrides | `TenantBlueprintProfileService`, `tenant_access_profiles.metadata.tenant_blueprint` | Existing operator blueprint; new Business profile |
| Available branches | `TenantModuleAccessResolver`, `TenantModuleCatalogService` | Existing plan/branches screen |
| Setup and first value | Existing setup/completion services; `WorkspaceSetupGuide` reads actual authorized records | `/workspace/setup` and dashboard reminder |
| Settings discovery | `WorkspaceSettingsService` metadata plus existing destination policies | `/workspace/settings` |
| Personal security and appearance | Existing Livewire settings forms | Existing `/settings/profile`, password, appearance and 2FA URLs |
| Embedded Shopify settings | Existing signed embedded-context routing | Existing `/settings` and Shopify URLs, unchanged |

The new hub links to existing forms. It is not another settings backend. Operator
administration remains separate, and no tenant owner gains platform authority.
Independent product consoles retain their existing navigation/authorization.

## Business context and resume

Organization > Business profile has three server-saved steps: business/specialty,
products/services/both and optional channels/customer types, then an optional
first goal. `company_context` extends the canonical business blueprint; it never
replaces operating mode, manual labels, grants, agreements, or source records.
Existing blueprint edits retain this context. Suggestions are reviewable and no
industry is inferred from a business name or an unsolicited website scrape.

Only an active verified current owner/admin membership may edit this context.
A locked profile row and revision hash reject stale submissions rather than
silently overwriting another administrator. Existing profile-less workspaces
receive an honest configuration-help state rather than a newly invented plan.
Changes are recorded in the existing operator-action audit with field names,
actor and tenant; raw business descriptions and secrets are not logged.

Each step persists before continuing. Finishing confirms the profile. Generic
and unknown industries remain useful, and mixed businesses can retain several
channels. Existing customers are not forced to repeat onboarding to keep working.

Before workspace creation, questionnaire progress is saved only in the signed-in
user's existing `onboarding_guide_answers.workspace_draft`. Save requests never
create tenants or memberships. They use a locked account and revision counter;
conflicting tabs receive a retry/reload message. Only questionnaire fields are
accepted, not passwords, appointment contacts, arbitrary tenant IDs or secrets.
The existing creation transaction now serializes repeated submissions per user;
invitees with an existing membership keep that workspace instead of creating one.

Workspace address selection reserves the platform namespaces `www`, `app`,
`admin`, `landlord`, `backstage` and `sites`, along with direct labels used by
configured platform hosts and the Managed Website domain target under the same
base domain. An unrelated external target or a nested hostname does not reserve
another customer's single-label address. Reserved names and existing tenant
collisions keep choosing the next available suffix (`sites-2`, `sites-3`, etc.)
before provisioning; this does not change existing workspace addresses.

## Progress, optional steps and permissions

The guide offers actions supported by effective branches and viewer permissions:
customers, field jobs, classes and existing native website draft products where
available. Existing records count; opening a link or dismissing a reminder does
not complete work. Setup never creates a sample operational record. A failed
record read is unable-to-verify, and connection configuration is not a healthy
provider assertion. Optional connections lead to the existing status/check flow.
Required starting steps are separate from optional improvements, not a new
account-access requirement. No payment method/domain/invite is required for an
unrelated supported first action.

Personal reminder preferences live under the user's existing JSON, keyed by
active tenant. They do not change shared organization progress or another
person's reminders. Dismissed optional steps are explicitly not completed. Setup
is always reachable again from Settings. Tenant changes re-resolve profile,
progress, metadata and destinations; no browser-local draft cache is used.

Confirmed minimal category/specialty/model/channel/goal context can enter the
existing authorized AI help path. Descriptions and private operational data are
excluded. Context stamps refresh after confirmation changes; absent/unconfirmed
context preserves the previous stamp. No AI model/provider is introduced or
activated, and approved voice pilot/rates/caps and all #442/#443 boundaries stay.

## Registering a setting or setup action

Add a metadata row to `WorkspaceSettingsService::catalog` only after its existing
role, membership and effective-branch checks. Define label, description, synonyms,
category, scope and named internal route. Search runs after this filtering and
never indexes stored values. Existing destination and save authorization remain
authoritative. New branch adapters belong in `WorkspaceSetupGuide::goals` with a
real authorized destination and tenant-scoped record query, not a checklist
checkbox. Planned or unentitled capabilities must not become available actions.

## Verification and rollback

Focused feature tests cover owner/member and foreign/inactive boundaries, stale
saves, mixed profiles, independent user reminders, tenant switching, draft privacy
and existing records. Browser fixtures render actual Blade and production assets
for desktop, 1024px tablet-class and 390px phone layouts in Chromium/WebKit.
Browser draft writes are intercepted fictional responses; feature HTTP tests
verify actual server persistence. This is not physical-device or persistent
production-login/provider acceptance. Use provider fakes and fictional records.

Run the feature suite with `GUIDED_SETTINGS_FIXTURES=1` to export synthetic HTML,
then the existing workspace Playwright configuration. Build first so the manifest
contains the new entry points. Standard CI retains opt-in fixture export skips.
No migration/backfill/provider configuration is required. Roll back through the
protected release process; retain additive JSON and existing customer records.

## Website discovery and retail first value

Website discovery reuses the existing authorized Website route. Search terms
include “domain” and “website address”; native and connected editors retain
module, editor, role and tenant checks. Native domain setup is described as
available only under its separate domain rollout; activation is separate.
Connected sites retain their external address/domain process. The hub never
changes a domain. A retail workspace with an eligible existing Website can
prepare a draft product. Completion returns to all product statuses so the draft
stays visible. This proves catalog preparation, not publishing or payment readiness.
