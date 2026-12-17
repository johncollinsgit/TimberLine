# Website domain setup

## Included addresses

Open **Website → Domains → Change** as the verified owner. Editable trials can
reserve an address while the draft remains private. The first public address
stays reserved to that workspace. Extra names use the existing unique hostname
registry. The current name has status `included` and its predecessors have
status `previous`. An owner can select an earlier name again. Existing businesses
keep their original address automatically, with no database backfill.

Original sign-in, private order links and secure checkout keep the workspace
origin. Public pages, products and collections redirect directly to the current
name. A product handoff to the stable cart preserves the selected variant.

### Redirects and migration

In Website, open Pages and then URL redirects. Search matches old and new
paths across the full history. Results show 25 links at a time. Automatic
redirects stay attached to the original page, product or collection. Use its
address editor to change the destination.

For a previous website, add a path or upload a CSV with From and To columns.
Each file can contain up to 200 rows. Use local paths such as
`/pages/our-story` and `/about`. Check the preview before adding it to the
private draft. A bad row rejects the entire batch. Review the destination
after publication, including old product variants and campaign tags.
To undo a custom redirect, edit or remove it and publish the draft again.
Shopify collection paths for active handles resolve to the native shop filter.
Changing the primary address does not remove another connection.

## Move a custom domain

1. On the source site, select **Move to another website**. Expand
   **Disconnected domains** for a canceled or disabled connection.
2. Select an eligible published website owned by the same verified account.
   For other owners, request review through Help. Never release another
   business's address on request alone.
3. Add the new TXT proof and check the CNAME. Leave the old records in place
   until cutover. Requests expire in 24 hours. Starting a new request
   invalidates the earlier proof.
4. Select **Verify and move**. The service checks TXT, routing and Cloudflare
   hostname and certificate status before locking the sites, repeating the
   access and publication checks, and changing the binding in one transaction.
   A failed destination check rolls back both sites and the primary selection.
   **Cancel move** keeps the original connection unchanged.
5. Verify both public HTTPS destinations, including the fallback on the old
   site, product variant selection and a private invoice link. The automated
   routing check is internal and requires separate public HTTPS acceptance.
   Check the website event journal for the paired moved-out and moved-in
   records. If a completed move must be reversed, start a fresh verified move
   from the new site and restore any previous primary address.

## Connect a domain

The Website page keeps the included Everbranch address visible and offers a
guided DNS connection or **Handle this for me**. Assistance uses the existing
tenant support queue with a stable domain-specific dedupe key; it never asks for
registrar passwords, changes email DNS, buys a domain, or activates a website.
The connection request retains its original proof on retries, including after
the domain is live. Removing an unfinished setup retains its audit history.

## Provider configuration

The global editor, publishing, rendering, custom-domain availability and
activation gates remain independent and default closed. Configure:

- `MANAGED_WEBSITE_CUSTOM_DOMAIN_TARGET`: the provider-reviewed DNS target.
- `MANAGED_WEBSITE_CLOUDFLARE_ENABLED=true`.
- `MANAGED_WEBSITE_CLOUDFLARE_ZONE_ID`: the platform SaaS zone's ID.
- `MANAGED_WEBSITE_CLOUDFLARE_API_TOKEN`: server-only scoped token with SSL and
  Certificates read/edit access to that zone. Never place it in browser payloads.
- `MANAGED_WEBSITE_RELAY_ENABLED=true` only after the protected application
  release and the matching Worker configuration have been verified.
- `MANAGED_WEBSITE_RELAY_SECRET`: a dedicated, randomly generated secret of at
  least 32 characters, identical to the Worker's `WEBSITE_ORIGIN_RELAY_SECRET`.
  This is not the Cloudflare API token, `APP_KEY`, or a browser credential.

Cloudflare for SaaS and its fallback origin must first be configured in that
zone. **Check connection** verifies the tenant's TXT proof before looking up or
preparing its exact custom hostname. A failed or ambiguous lookup never creates
a replacement. HTTP validation is used for certificate issuance. Provider error
bodies and credentials are not shown to customers.

Activation independently rechecks ownership TXT, the exact DNS CNAME target,
Cloudflare hostname status `active`, SSL status `active`, published site state,
and the activation gate. Ownership alone cannot make a domain live. An existing
unverified hostname cannot resolve another tenant's public site. The Everbranch
address and immutable published versions are unchanged by connection failures.

The guided first release supports a DNS-only `www` CNAME. Apex/flattened/proxied
records require assisted setup and provider review; the UI must not claim those
are automatically supported. No nameserver migration or registrar transfer is
required. Connection checks are explicit and repeatable; there is no background
DNS mutation. Disablement retains the hostname and published snapshots.

## Paid self-service cohort

New verified self-service workspaces receive the canonical 14-day, no-card
private trial from `SelfServiceTrialService`. Its original server-clock record,
owner/profile binding and successful enrollment audit are required; a registration
flag or a legacy pilot allowlist alone cannot create trial access. The trial
does not create a paid entitlement, subscription, Checkout session or provider
resource, and does not make an included address public.

While active, the native Website draft may contain one site, six pages, ten
photos and 50 MiB of uploaded media. Page creation/theme additions and uploads
serialize on the actual site row; fresh page counts/media byte sums are checked
before creating rows or storing files. A failed upload transaction removes its
newly generated file. Explicit module denial and the editor freeze still win.
Catalog offerings, publishing, rollback and domain preparation remain outside
the private trial and require the existing genuine paid policies.

After expiry the Website overview, owned full-site preview and private images
remain readable. Writable editor/setup/upload/page/theme operations are blocked;
the old pilot allowlist cannot reopen a registered unpaid trial. Saved versions
are retained. The owner must explicitly activate the current priced plan and
accept its terms; expiration never starts a payment. A previously purchased
workspace keeps the existing historical-paid snapshot behavior and cannot
restart its old private clock after cancellation or refund.

`SelfServicePurchaseEligibility::paidForTenant()` requires the original durable
verified platform purchase, receipt, applied fulfillment and current paid
subscription. Together with the canonical `managed_website` access decision it
replaces manual per-tenant editor/domain allowlists for newly registered paid
workspaces. Registration metadata alone is never payment evidence. Existing
pilot/contract tenant allowlists keep their existing behavior; explicit module
disablement and global kill switches win over a new purchase.

Paid general websites need a business name/email, a saved design, a valid Home
draft, and their included address before an owner/admin publishes. The old
service pilot's quote-only catalog, service-area, phone and hours requirements
are not imposed on a paid general-business site. Published versions remain
immutable. Expired/canceled coverage pauses new editing, domain activation and
publishing; a historically verified purchase keeps its last published snapshot
public unless access is explicitly revoked. No historical content is deleted.

`website:reconcile-domains --limit=20` runs each minute through the existing
scheduler. It checks pending/verified paid domains after DNS propagation,
prepares an exact Cloudflare hostname only after customer TXT proof, and
activates when CNAME, hostname, certificate, publication and all gates pass.
Failed checks retain the same proof and hostname for retry. A stopped browser
does not stop recovery. Legacy assisted connections are not autoactivated.
The Website screen polls a read-only tenant-scoped status endpoint; it never
passes tokens, triggers provider writes from GET, or runs DNS work in the browser.

Status reads have a ten-second deadline, including the response body. Unused
error bodies are closed immediately. A stalled
read is aborted before the next ordinary fifteen-second check of the same saved
connection. Session expiry (401/419), changed access, missing connections, paused
setup and disabled connections stop browser polling with truthful guidance and an
explicit owned Website review/sign-in GET. The recovery link has no fragment-only
navigation: it must make a fresh authorized request. Active status reloads that
same Website GET. Temporary/unreadable results never activate, replace or cancel
a domain. The server's scheduled recovery, ownership/certificate checks and
explicit retry/cancel actions remain authoritative.
Status URLs, review links and all domain forms explicitly retain the original
workspace query, so switching another tab cannot retarget the saved screen.
The server still resolves current active membership and exact domain ownership.

The registered editor browser entry imports
`website-domain-status-recovery.test.mjs`. It executes the actual guide script
against fictional loopback responses, including held response bodies, terminal
states, explicit review and transient retries, with zero writes/provider calls.
This client protocol coverage is not a live DNS failure/cancellation drill.

Use `php artisan website:domain-readiness --provider` for a read-only deployment
audit. It prints readiness booleans only, including Cloudflare fallback-origin
status. It does not create DNS records, change a fallback origin, or create a
customer hostname. A successful audit still requires owned-domain HTTPS smoke
to prove the origin's host routing and published content.

## Secure origin relay (source candidate; disabled by default)

The Free-plan SaaS path uses the ordinary Worker in
`cloudflare/everbranch-domain-relay`. It forwards customer Website traffic to
the fixed HTTPS app origin with both TLS SNI and HTTP Host set to
`app.theeverbranch.com`. The existing origin certificate can therefore be
validated with Full (strict). No customer certificate is installed on Forge,
no arbitrary customer Host is admitted to the Nginx vhost, and no TLS
verification is disabled. Deployment and route/DCV exclusions are documented
in that directory's README. The deployed origin must still be checked with
real certificate verification, and the zone must retain Full (strict).

The Worker signs these UTF-8 lines, joined with `\n` and no trailing newline:
`v1`, timestamp, uppercase method, lowercase original hostname, raw forwarded
path/query, and lowercase hex SHA-256 of the raw body. The signature is lowercase
hex HMAC-SHA256 using the dedicated relay secret. Header names are
`X-Everbranch-Website-Host`, `X-Everbranch-Website-Timestamp` and
`X-Everbranch-Website-Signature`. The origin accepts at most 60 seconds of age
and five seconds of future clock skew. This window authenticates transport;
it does not create a single-use customer authorization or replace CSRF.

The global middleware verifies the canonical app HTTPS ingress and signature
before routing, tenant resolution or sessions. It restores only an exact active
custom hostname whose published site and current public-access gates pass.
Unsigned canonical traffic keeps its existing behavior. Disabled/missing-key,
partial, stale, malformed or tampered relay claims fail closed. Generic
`Forwarded` and `X-Forwarded-Host` never grant this authority.

Relayed GET/HEAD requests may render published Home/child pages, tenant-owned
media, and the existing public shop/product/cart views. Only the existing
numeric `POST /website/forms/{page}` contact form may mutate, with a maximum
one MiB body, its exact host/site/page boundary and normal CSRF/throttle rules.
Staff authentication, private app/API/webhook routes, shopper-account routes,
and commerce writes are not relay surfaces. A Shopify query or session cannot
replace a verified custom-domain Home page with an embedded app surface.
Sessions remain host-local, responses are private/no-store, and Worker origin
fetches bypass cache so customer domains cannot share an app-URL cache entry.

Uploaded Website images remain in private tenant storage. Public page and catalog
renderers translate only recognized numeric media routes on trusted platform or
that site's included/active custom hosts, after checking the exact media tenant
and site. They emit relative paths, so an image uploaded in the app editor loads
on the visitor's included/custom hostname. Existing absolute app-host references
need no content or snapshot rewrite. Catalog media must also be referenced by an
active product on that same site; its audience check compares canonical aliases,
not a URL built from the incoming Host. General Website media must appear in an
image field of a current immutable published page; a new draft upload cannot be
made public through an already published site or the alternate media endpoint.
Anonymous app-host, foreign-tenant,
unpublished and frozen public-media requests fail closed. An active authorized
editor can still preview private uploads on the canonical app host with private,
no-store responses.

For live media acceptance, upload one fictional raster image through the normal
canary editor and use its returned URL unchanged in both a hero and image/gallery
section. Preview, then publish through the normal checklist. In a clean browser,
verify both included and relayed custom hosts render the image; anonymous media
GETs must return the uploaded bytes and image content type, with no-store on the
relay. Also exercise a real catalog upload/product image and deny a foreign host
and draft product. Stock `/images/` assets and third-party fonts use their existing
public paths and do not replace this private-storage media check. Passing source
tests does not establish that the production Worker, origin disk or TLS works.

`website:domain-readiness` also reports `relay_enabled` and
`relay_secret_configured` booleans without printing a key or making a relay
request. All booleans must pass for exit zero. `--provider` adds only the
read-only fallback-origin GET; it does not prove Worker routes, shared-key
agreement, strict TLS, HTTP DCV or published customer content. Live acceptance
still needs an owned external hostname, TXT/CNAME propagation, active provider
hostname/certificate, rendering on HTTPS, form/CSRF isolation and rollback.

## Acceptance

The Website editor serializes page and design saves and drains newer edits
before reporting Saved. Preview, Publish, the page picker and Back wait for the
latest draft and any pending image upload; a failed save keeps changes in the
editor and blocks that action until Save succeeds. Browser refresh/close warns
when changes or an upload remain. Uploads apply the returned image URL and
description together to the original section without replacing newer copy.
The ordinary customer rollback action honors the publishing freeze and leaves
the current immutable published snapshot unchanged while frozen.

Run `node --test tests/e2e/website-editor-save-recovery.test.mjs` after building
the frontend. It runs the actual built editor against a fictional loopback
HTTP server with delayed writes, network failure, navigation and image upload.
This verifies client save behavior; it does not establish production provider
or custom-domain readiness.

Included Everbranch addresses render published child pages through the final
Website fallback as well as Home. Both included addresses and active custom
domains must pass the site's exact `publicHostAllowed` check; tenant resolution,
a query parameter or a staff session alone cannot publish content on another
host. Explicit platform, authentication, Shopify, checkout and webhook routes
retain precedence. Drafts, unknown/foreign hosts, JSON requests and unknown writes
do not become public Website pages. A flagship site resolved on the app host
cannot replace the app's normal Home redirect. This exception applies only to
the canonical app and public Home hosts: a resolved Website address that differs
from the site's stored subdomain still returns 404 for Home and child pages.

When checking a paid website, publish a Home and a child page, then change the
child draft without republishing. Anonymous requests to the included child
address must show the published snapshot, never the new draft. Repeat after a
public-render freeze or explicit Website access revocation and confirm the
snapshot is unavailable while its stored published pointers remain intact.
Existing custom-domain and relay boundary coverage must remain green.

Website setup validates the contact email using its syntax and DNS records.
Rejected details are shown in an alert with an Edit details action; the saved
input remains available and the wizard reopens at the relevant step. Use a
fictional recipient at a domain with valid mail DNS for local acceptance; a
reserved domain with null MX records can be correctly rejected. Setup itself
does not send a message or enable customer checkout.

Run `ManagedWebsiteCustomDomainsTest`, `CloudflareWebsiteDomainsTest`,
`WebsiteDomainRelayTest`, `PaidSelfServiceWebsiteTest`, `ManagedWebsiteSafetyTest` and `WebsitePilotTest` using
fictional fixtures. They cover tenant isolation, replay, removed proof, incorrect
routing, pending TLS, failed provider lookup, strict hostname parsing, and
published page host boundaries, paid-cohort policy, generic publishing, frozen/
revoked access, status isolation and scheduled recovery. HTTP requests are faked. Production activation
still requires an owned test domain proving TXT, CNAME, certificate issuance,
HTTPS rendering, and rollback with the exact deployed release.

The CMS already provides draft editing, media, preview, published versions,
rollback, and native cart inventory/payment controls. This increment adds page,
design, shop, and domain shortcuts and image-based setup design choices; it does
not replace the commerce lane or enable payment/provider gates.
