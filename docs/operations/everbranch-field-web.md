# Everbranch Field installable web application

## Collins Field web 2.3.30-web.20

The Collins client comes from Everbranch Mobile PRs 75 and 76 at `359b422541adb302549b44179277c46b2cac48e8`, fingerprint `88082692be59a7d6`. Ship this package and API change together. Keep the previous fingerprinted assets and worker for open installations. The company app keeps its scope, sign-in return path and push registration.

Check a message with a photo and a PDF, a multi-photo job note, a material request and a job file in a private workspace. Verify preview, remove, recovery and reopen. A pending message photo is local to the open thread. Finish or remove it before updating. Check that switching from a conversation to a job prompts before discarding a pending selection.

Field API limits now use separate counters for browsing, upload starts, transfers, messages and clock actions. The clock routes share one write budget. Media downloads and chunks keep their own limits. Web job notes can claim an uploaded team image once, with the same user, job and tenant. No schema or credential change is required.

On an installed iPhone with a long Activity list or job picker, check that Close and Settings remain below the status bar. Open a keyboard and dismiss the panel. Check the owner's current shift on Today and the crew's elapsed time and breaks before clock-out. Confirm the latest range in My hours after switching dates quickly. Verify a draft can be matched by address and the intended job is shown before confirmation.

## Collins Field web 2.3.30-web.19

The Collins client comes from Everbranch Mobile PR 74 at `79c399d7d16de7eb3f99b9963daeed53b13c3623`, fingerprint `b18bccb4339ea6cd`. Deploy the company shell and Google return handling together. Keep the previous fingerprinted assets and the separate shared Field build. This change needs no schema or provider configuration update.

Use the company link in regular Safari, select the account invited to Collins and verify Today loads. Check a wrong account and a canceled attempt return to the same sign-in screen with a recoverable message. No user should be created, linked or signed in for an unrelated Google account. The company callback requires the matching temporary proof in the same browser profile. The server still checks membership and the registered redirect at code issuance and exchange.

Verify the dismissible install prompt floats above the Today tabs. Dismiss it and reload, then open Account to find Add to Home Screen. Install the mountain and bolt icon and reopen it to check session recovery and phone alerts. Confirm the company worker caches 37 public assets and the shared build still matches the previous release. Roll back the paired changes through the protected release workflow if necessary.

## Collins Field web 2.3.30-web.18

The Collins dashboard opens `https://app.theeverbranch.com/field-collins/`. The paired client comes from Everbranch Mobile PR 73, source `b6ff9393c4a733e93afe3ea45d26fc90d114678c`, built with `npm run build:web:collins` and fingerprint `baa92b00955cc3db`. It reads the workspace logo. Keep both the shared `public/field` installation and the existing native clients in place.

The company install uses its own app ID, cookie, cache and worker. It accepts the exact company redirect, limits workspaces to active members of `collins-electric`, and enforces the regular role and module checks. Sign in with the existing account and finish pending uploads in the old installation. Add the company link to the Home Screen separately. The old icon continues to open the shared shell. No sample records or account imports are part of this release.

Field starts dark, honors existing appearance choices, and lets a crew member clock in from the first scheduled job. The job title leads the row, with a thumbnail only when a photo exists. A quoted reply can be restored after reload. Web job photos and the photo on a new request can be retried on the original device within the local retention and space limits.

### Material receipts

1. Apply `2026_12_29_190000_create_field_material_handoffs` with the paired API using the protected release process. Check the recorded MySQL baseline and the new table. The table retains retry keys after a request is deleted. Historical purchases are left alone.
2. Serve the paired client only after the API is ready. Check `job.material_handoffs_enabled` and `X-Everbranch-Material-Receipts: 1`. Receipt tracking is limited to Collins. New clients keep purchased requests open until receipt. Old clients keep the buying list. All server writes still check the active actor and tenant.
3. Rehearse two buyers on a single request, then receive 8 of 10, interrupt the reply, and retry the same receipt key. Confirm the two outstanding items on both sides before receiving them. Check the existing warehouse quantities and role permissions.
4. If a rollback is needed, restore the prior shell and compatible API through the protected process. Keep the receipt table, recorded events and older fingerprinted assets. Reconcile outstanding deliveries before processing further purchases.

### Field Web Push

1. Provision a dedicated Web Push VAPID key pair through the environment's secret store. Set `FIELD_VAPID_PUBLIC_KEY`, `FIELD_VAPID_PRIVATE_KEY` and a contact URI in `FIELD_VAPID_SUBJECT`. Leave all three empty to keep enrollment unavailable. Keep native, store and other Web Push settings separate.
2. The existing push devices table stores encrypted Field subscriptions under `field_web`. Push does not require a separate migration. Reload configuration and restart the queue workers through the protected release workflow. Verify the default queue consumes `SendFieldWebPush` jobs. The job resolves recipient membership, preferences, read status and active token at send time. A test result means the push service accepted the request.
3. On the company link, install to the iPhone Home Screen and launch from its icon. In Account open Phone alerts, tap Turn on and Send test. Confirm a locked phone receives the test. Check a direct message, group message and job alert from a second authorized account. Verify the intended destination after closing the app, check unread counts, then exercise mute, disconnect, session revocation and a different signed-in account. Repeat on Android.
4. Verify the exact merged SHA at `/ready`, the descriptor at `/field-collins/version.json`, the fingerprinted worker and its full cache inventory. Check the shared descriptor remains unchanged. Exercise interrupted uploads and relaunches with test fixtures. Verify physical delivery with a consenting recipient.
5. To suspend delivery, clear the Field-specific VAPID configuration and refresh worker configuration. For rollback use the same protected workflow to restore the shared dashboard link and compatible API. Retain the previous worker and its assets. Check version, worker control and sign-in on an installed device after rollback.

Local checks use fictional workspace fixtures for browsers and simulated push transport. Physical delivery, store builds and deployment remain separate release steps.

## Paired tablet/native presentation, web.13 candidate

Field web `2.3.30-web.13`, fingerprint `a6960ddfc1a3233d`, comes from mobile PR 64 source `59da1c2b9ca99237dba227b0dd970499792f0a3d`. It shares the native candidate's home hero, operation shortcuts, materials list, document preview layout and bottom navigation. Tablet sign-in is bounded and operation cards use compact rows; missing branding falls back to the tenant name. Browser session/install/update and native bridges retain their original transports. No API/provider settings or workspace rollout change.

Actual checks: 101 shared frontend tests, production native/web builds, manifest/worker asset integrity, and WebKit portrait/landscape iPad plus phone and Chromium Android-size native-layout rendering with read-only fictional reviewer data. No page errors, failed authorized reads or overflow. Old fingerprinted assets are retained for existing clients. The protected deploy, exact `/ready` SHA and `/field/version.json` still gate the web live claim. Store signing/export, device acceptance and App Review remain separate.

## Customer purchases and rewards, web.12 candidate

Every tenant includes the capability to associate a customer with online and
in-person purchases and the existing rewards history. Field consumes the
tenant-authorized `customer_commerce` v1 snapshot; connections and program setup
determine coverage. The paired source candidate is `2.3.30-web.12`, fingerprint
`f0319c0bbbeffd35`. It adds no device-side payment or rewards mutation. Read
`docs/architecture/unified-customer-commerce.md` for the platform contract,
remaining payment adapters and two-tenant live acceptance. The protected backend
release, `/ready` and `/field/version.json` remain required before claiming it
is live; a native App Store release is a separate step.

The shared Field client is served at `https://app.theeverbranch.com/field/` by the existing production site. This source candidate is not a live-release claim: verify the normal protected deployment and `/field/version.json` before distributing its link.

The first build is `2.3.30-web.1`, based on the newest local Field Showcase release 2.3.29 plus the scoped crew assistant. Source is `johncollinsgit/everbranch-mobile`, branch `codex/collins-field-webapp-showcase-20261028`, commit `1ea26a4`. It remains the shared Field source; Collins branding and access come from its existing workspace. No native binary is submitted and no other workspace is migrated or activated.

Sign in with the existing Everbranch email/password and 2FA when applicable. On iPhone open the verified URL in Safari and use Share → Add to Home Screen. On Android use Install app or the browser's Add to Home screen menu. Users need their existing active Collins membership; the public shell grants no workspace access. Existing jobs, tasks, photos, messages and hours stay in the same database.

`FieldWebSession` exchanges the existing mobile password response for an encrypted Secure/HttpOnly/SameSite=Strict cookie. JavaScript receives a noncredential marker. The same revocable mobile token, Sanctum abilities, tenant resolver and resource guards apply to every API call. Origin/fetch-site checks fence the cookie lane. Persistent token access, revocation, cross-origin refusal and streamed-photo handling are covered by tests.

Job priority order is personal, stored by user and workspace in existing preferences with current visible-job validation and locked merge. Public Showcase covers are decorative fallback images only; real team-visible job/task photos take precedence and are never replaced. Home overlays workspace branding on permitted current-work photography. Existing photo names/bytes remain unchanged; new web captures use context/date names.

The asset service additionally accepts checksum-checked local JPEG/PNG/WebP chunks, retains exact uploaded bytes and verifies actual image type/dimensions before promotion. Existing PDF rules remain. Task/material links validate tenant, job, uploader, current work authority and immutable target identity. Job-note image uploads use the same linked asset IDs as existing PDF comments. Team message uploads retain their existing checked channel transport. Text line breaks and blank lines are preserved in sent rendering, and the visual viewport keeps an expanding composer above the keyboard.

My Hours adds day/week/month charts over server totals. The saved server clock continues when the web app closes. A web clock action with an unknown network outcome requires reconnect/refresh, rather than silently replaying the action later with a new payroll time. Browser background GPS and lock-screen notifications cannot replace the native app; keep the native app on phones that must report continuous crew location. Authorized fleet viewing uses the existing Fleet Tracker and vehicle integrations. Web push is not added here.

The worker caches only the public shell/assets under `/field/`. It does not cache API records or authenticated files. The shell works offline; fresh business reads and confirmed writes require connectivity. Messages retain local drafts by user/workspace/channel; logout clears them. Foreground checks find new bundles, and a waiting update offers a safe reload. Mobile browsers may suspend uploads and cannot guarantee closed-app work.

## Read-only crew assistant and Collins activation

The new crew adapter is separate from owner financial/write assistant authority. It uses the existing `ResponsesTransport`, configured AI credential, approved model/rates and `TenantAiUsageEvent` ledger. It retrieves bounded current permitted jobs/tasks/materials/team notes, excludes owner notes, customer contacts, financial records, private channels and other employees' hours, and rechecks membership and source access before returning an answer. User/workspace request hashes bind exact retries; uncertain usage stays reserved. Replies in retry receipts are encrypted.

Activation is existing `TenantAccessProfile.metadata.field_crew_assistant = {enabled: true, monthly_cap_cents: 2500}` plus enabled `AiBranchAccount` with the approved 2500-cent cap. Preserve unrelated metadata and ledger rows. Record the actual operator approval with `LandlordOperatorActionAuditService`, including before/after values and the user's explicit $25/month direction. Do not copy credentials, use a fictional demo grant, create a paid subscription, reset usage, or modify another tenant. Normal Field/AI module entitlement and active verified membership remain required.

The account-row lock serializes reservations in both the crew adapter and existing owner chat. Their combined settled/reserved/uncertain provider spend is bounded by the cap over the America/New_York calendar month. This rollout does not charge an invoice or replenish credits. Current approved model pricing expiry remains fail-closed. Disable only `field_crew_assistant.enabled` for an adapter rollback; preserve usage and any later owner-approved account changes.

After protected deployment, verify Nate's canonical bootstrap still contains Fleet Tracker, verify original data counts are preserved, activate only Collins with an audit receipt, and make one bounded live-provider question under its current role permissions. Do not alter an employee's payroll or send a team message as a smoke test. The focused tests cover actual clock contracts; browser clock tests use fictional responses.

## Retained verification

- Frontend: 72 tests and TypeScript/production web build.
- Backend: focused Field web/cookie/photo/access/shared-budget tests plus existing message, employee clock, Collins employee-access and owner-AI contracts.
- Browser: actual compiled bundle in Chromium and WebKit, 390×844 and reduced 390×490 viewports, fictional API fixtures; sign-in/greeting, fleet visibility, reorder/save/reload, multiline messages, gallery controls/gesture, composer, clock controls, three hours views and assistant UI.
- Chromium: manifest, service-worker public-shell cache, offline shell, absence of API data in the cache.
- These are browser/viewport checks, not physical iPhone or Android installation, keyboards, camera permissions, GPS or push acceptance. Ask the recipient to install the verified deployed URL and confirm their own current jobs, clock and photos; do not report those device checks as already run.

## Google sign-in and app sharing follow-up

Field web.2 adds Sign in with Google through the existing stateful Google OAuth connection and the mobile S256 PKCE broker. The fixed HTTPS Field return and code exchange are bound to the original challenge; browser return parameters are scrubbed before exchange, and the existing HttpOnly cookie lane receives the token. Field Google login refuses unverified/unknown/inactive accounts and does not use the legacy stateless fallback or create memberships. Native callback behavior and existing non-Field Google flows remain unchanged. Source895b430. No new Google client, callback registration, Gmail inbox scope or credential is added.

Share app invokes navigator.share from an explicit tap with only the public canonical app URL; unsupported browsers copy that URL. It does not claim to open Safari’s Add to Home Screen action. Android installation uses its existing browser prompt; iPhone installation still requires Apple’s system action.


## Field web.3 voice, navigation and phone layout

The microphone above Send starts an explicit browser speech conversation: one final spoken question uses the existing scoped crew endpoint, the answer plays through browser speech synthesis, and listening resumes after playback. The microphone stays off during requests and speech. Stop, hidden/pagehide, session replacement and unmount stop capture/playback; late answers never restart capture or navigate after Stop. Exact request IDs and pending request history survive uncertain attempts in memory. Sessions are bounded to 12 turns/10 minutes and retain the existing shared budget and route throttle. No new voice provider, key, subscription, billing activation or customer access is introduced. Browser speech may be processed by the device/browser service; real microphone and speaker acceptance remains a physical-device check.

Explicit open/show requests use `FieldCrewNavigation`, never model-generated URLs. Fixed work pages are allowlisted; named/current source jobs are rechecked against current tenant/job access, ambiguity asks for a choice, and customer/contact navigation requires current admin authority plus the existing Collins client guard. The client refreshes bootstrap and verifies job access before routing, and keeps unsent job/message drafts from being abandoned. Conversational context can focus on the open job; a foreign or unavailable context is rejected before provider dispatch. Other read-only answers retain the same sampled permitted records and cap.

Field keeps bottom tabs available in branch views and gives an opened team chat room above the bottom bar, including employee preview. Native layout is unchanged. Documents and job PDFs use a scrollable three-column preview grid. Near-visible first PDF pages render with pinned PDF.js 6.4.299, two loads at a time, using the existing authenticated/signed-range reads; image cards use checked thumbnails. A failed thumbnail still opens the existing full preview. PDF workers use `.js` on the existing host. No private document bytes are added to public/offline caches.

The home branding banner cycles through up to eight distinct permitted current-job cover photos every four seconds. Its logo/text stay fixed; rotation pauses while hidden and for reduced-motion preference. These changes do not redesign the broader assistant interface or add durable assistant conversation storage; those remain paused follow-ups.

Share app is now in Account only, with the same explicit system-share/clipboard fallback and canonical public URL. It is removed from the top of all Field pages. Sourcedfb7bd0, web.3 buildd08540dcf4e2e25d.


The admin home tile Materials requested sits beside Manage Employees under Contact Team and opens a full list with Home/Work controls, job links and cursor pagination. The server requires an active tenant admin/owner, selects outstanding manually requested materials across permitted jobs (including older jobs), and excludes purchased/recycled/foreign records. It uses a currently permitted material-linked team image, then a job image; the client retains the decorative electrical fallback. Employee Home adds View Jobs directly above Clock In. These are Field-only presentation changes; native controls retain their current contract.

Ask Everbranch answers live clock status through the same manager/crew boundary as Dispatch: managers/admins may see active crew clock status; members receive only themselves. Running and paused/break status are distinct and inactive memberships are excluded. Hours questions use canonical `FieldServiceTimeHoursService` analytics behind the existing Time Tracking module guard. A member receives only self totals, while a manager may name a permitted workspace person or request the crew total. Ambiguous names and missing periods ask for clarification; a period-only follow-up retains the prior hours question. Today/yesterday, current/previous week/month, the current pay period and valid bounded ISO date ranges are explicit. Answers identify dates/timezone, include submitted/approved completed time and exclude active timers. Rejected/foreign entries are excluded by the canonical totals contract. No time entry is changed and these direct reads make no paid model call.

The minimized voice Stop control remains above opened chat/file panels so the user can end microphone capture from the page they asked to open.


## Field web.4 first-question throttle and speech modes

Ordinary authenticated mobile reads and the assistant previously shared Laravel's unprefixed per-user throttle key. Twelve normal startup reads could therefore make the first assistant question return HTTP429 Too Many Attempts. The assistant now uses the distinct `field-crew-assistant:` prefix while retaining ten turns/minute/user and the enclosing120/minute mobile guard. The HTTP regression keeps middleware enabled:12 startup GETs, ten successful direct clock questions, eleventh429 with Retry-After, another ordinary GET and an independent second user. It sends no provider request and writes no AI usage event.

Dictate, above Send, captures final text into the current draft without sending it. Voice conversation is a separate explicit control: one final utterance, existing scoped assistant answer, browser speech playback, then another listening turn. Mute, Interrupt and Stop retire old callbacks; capture remains off during requests/playback and stops on hidden/pagehide/unmount. The initial empty silent speech activation happens synchronously during the Conversation tap before microphone capture, matching WebKit's user-gesture restriction. Real iPhone speaker/microphone acceptance is still required; synthetic recognition/synthesis tests are not acoustic proof.

Retry-After controls a visible countdown with no automatic retry. Expired sign-in blocks new questions and leaves the draft; Check sign-in only verifies an already-restored session. Deliberate Retry question reuses the original request ID/payload. Unknown provider usage remains held for review. Slow/late responses cannot restart speech or navigate after Stop, and an in-flight question prevents overlap or an update reload. Typed drafts stay separate from spoken questions. Existing workspace/job/customer/clock/hours scope, monthly2500-cent cap, ledger reservations and native controls are unchanged. No activation, credentials or paid smoke rerun is part of this release.

Source `b4e01b4ee1e0646a20b5e230d8c02ce81568f06d`, web.4 build `3bba8aafdd18e7c2`. Local verification:86 frontend tests and TypeScript/web build;23 focused backend tests/407 assertions. The broader local Collins usability suite has one missing backend Vite-manifest failure (56 other tests pass); the normal exact-head CI builds those assets and remains the release authority.


The full release gate exposed an unrelated synthetic image-fixture clock boundary: collaboration, attachments and images computed separate second-precision expiries. One shared fixture expiry preserves their intended equality and the unchanged production attachment<=collaboration guard. A controlled1.1-second gap reproduced the original503 refusal; the corrected fixture passed the same delayed case (1test/15assertions), then its unchanged full class passed23tests/280assertions without the probe. No probe delay, application access change, test removal, scanner activation or workflow change is retained. The corrected candidate requires fresh exact-head checks.


## Field web.5 updater identity and activation

The live CDN served `/field/sw.js` with a four-hour max-age and the prior web.3 cache ID while the network shell and version descriptor were web.4. New shells now include an allowlisted same-origin fingerprinted worker URL in their HTML and matching version descriptor. Each build emits `sw-<build>.js`; `sw.js` is retained only for compatibility. No CDN credential, purge or host configuration change is required. Foreground checks request a cache-busted, no-store public descriptor, validate the exact build/worker pair and discover a later fingerprint even when the app stays open. Legacy/mismatched/external worker descriptors are refused.

A fresh shell already running a build activates only its matching public-shell cache without another prompt or reload. A genuinely newer waiting worker offers Update. Activated/redundant worker references are cleared. Only a deliberate update can reload an older page; concurrent activation in another tab does not discard this tab's draft. Existing input/in-flight guards remain, and an unsent assistant draft stays protected even after its dialog closes. Drafts begun during activation defer reload to an explicit Reopen. Timeouts do not cause automatic retry/reload loops. Public-shell-only caching, login, authorization, clock data and AI cap are unchanged.

Source `429cc11a09f2da9f76761951a755c227c71bd677`, web.5 build `8d341e053b343f2e`. Validation:96 frontend tests and TypeScript/web build; fingerprint/descriptor/cache asset closure checked. The browser fixture retains an old stable worker while the new release uses a distinct fingerprint; current-shell activation and reopening leave no update banner, and a later descriptor is detected without reopening. Physical iPhone standalone acceptance remains separate from browser fixtures and the required exact-head protected release.


## Field web.6 live workspace voice

The Talk to Everbranch control uses GPT-Live over browser WebRTC for a continuous, interruptible voice conversation. The signed-in display name is used for the initial greeting. Live speech delegates work questions to the existing Field crew assistant endpoint, which supplies current scoped records, applies the same role/job/customer guards, and returns only permitted answers and navigation destinations. Voice can navigate to authorized jobs and pages; it cannot modify jobs, messages, clocks, or other workspace records. Customer contact data stays admin-only. Dictate remains available as a separate speech-to-text draft action.

The session is created server-side with the existing Everbranch AI API key and `store:false`. A ten-minute maximum duration is reserved in `tenant_ai_usage_events` under `field_crew_assistant`; the voice reservation and delegated assistant queries both count against Collins' existing shared $25 monthly cap. GPT-Live duration is currently $0.05/minute and billed per second; delegated assistant calls retain their existing model-cost accounting. Graceful session close waits for final usage; if usage cannot be confirmed, the maximum reservation remains held. No new provider, credential, workspace access, or native-app change is introduced. Physical iPhone/Android microphone, output, and installed-app acceptance remains required.

Source and paired web build: `2.3.30-web.6`, build `1e615c72ed0a78df`. TypeScript and the production Field bundle build pass locally. No paid-provider smoke call was made for this candidate. Protected exact-head CI and Forge `/ready` evidence remain the release authority; do not distribute the candidate until the paired backend release is live.

## Field web.8 job-message review and dashboard entry

The selected job page can request an on-demand summary of only that job's latest eight permitted channel messages. Each included message is capped at 500 characters. The assistant returns source-message references, explicit material-request drafts and an optional job-team reminder. Message text is treated as untrusted input; no orders or messages are sent automatically. Material requests require a confirmed quantity and use an idempotency key. Reminder text opens the existing job chat composer; recipient, channel and timing require confirmation, and the user presses the existing Send button.

Before a reviewed write, the server verifies the signed-in user's current job access and checks that all captured source messages remain present and unchanged and that no newer channel message arrived. Retries of an already completed reviewed write return the original receipt without another notification or message. Source text, tenant/job scope, the existing AI provider and shared monthly cap remain unchanged. The regular signed-in dashboard now exposes an explicit Field link only to active tenant members who currently have Field access; `/field/` keeps its existing guards.

Source and paired web build: `2.3.30-web.8`. The backend adds a narrowly scoped material-review idempotency index and MySQL recovery coverage. The focused mobile/dashboard tests, TypeScript checks and web production build pass locally. MySQL recovery executes in the protected disposable-MySQL CI job; the local environment has no `.env` or disposable MySQL, so that integration test could not run here. Physical iPhone/Android acceptance remains required.

## Field web.10 touch-safe job ordering

Long-pressing the dedicated job grip enters a visible Move mode. The dragged job remains in its original list position while the pointer is captured; the candidate drop card is outlined, and release applies and saves the order once. This avoids moving the keyed React subtree that owns pointer capture, which previously caused `lostpointercapture` to cancel the reorder before pointer-up. Releasing outside the job list, pointer cancellation, an early move before the hold, and workspace changes discard the gesture. Job cards remain ordinary buttons so a short tap still opens the job; the wider 40 by 48 pixel grip is the reorder target, with accessible Move up and Move down controls retained.

Source `2.3.30-web.10`, build `1da8e0d92fbae058`. Chromium mobile touch emulation reproduced the old pointerdown → pointermove → lostpointercapture → pointerup failure and passed the updated release-to-drop flow. It also verified a single save, persistence after reload, no save on cancellation/outside/scope change/early movement, and normal tap-to-open. This is synthetic Chromium touch input, not a physical iPhone acceptance test. TypeScript and production Field web builds and 99 frontend tests pass locally. The normal exact-head protected release and live version/asset checks remain required.

## Field web.11 admin invoice preview and draft preparation

The owner/admin Field screen can build a branded invoice preview and use a typed conversation or the existing invoice-scoped GPT-Live delegation to prepare draft fields. Every request rechecks the current finance-admin scope and charges against the existing shared $25 monthly assistant cap. The client clears the draft when the workspace changes and ignores late preview, AI and voice results; a manual edit made while AI is working wins over the response. The draft is not an issued or persisted invoice. No payment link, Stripe collection, QuickBooks write or email send is available on this screen. Encrypted AI retry receipts may retain draft values. Use the text conversation unless a real Live offer/key handshake and physical microphone/audio have been separately verified.

Paired source PRs are Everbranch Mobile #62 and TimberLine #521. The installable Field bundle is `2.3.30-web.11`, fingerprint `14232cae43cab2af`, generated by `npm run build:web` from merged mobile main `0a9396c0f73c30442712ce2e2f2baab1c924c1ee`. Include `/field/` assets in the same protected backend release as the scoped API routes. GitHub's exact-head production run and `/ready`, then `/field/version.json` plus a safe authorized preview, are the release evidence. No physical voice acceptance is claimed by this bundle build or mocked session tests.

## Keyboard dismissal — build .14

Field web 2.3.30-web.14 comes from mobile source `04b5705817eaa4dfd4f3a156bfa4cc376936e7e8` (native candidate 2.3.30 build 47). Software keyboards have a down-arrow Hide keyboard control and downward page swipe. Drafts remain intact; text-field and horizontal/media gestures retain their behavior. Native iOS additionally uses interactive dismissal. The toolbar occupies the keyboard navigation area without covering message composers. Source, hosting and store acceptance remain separate.
