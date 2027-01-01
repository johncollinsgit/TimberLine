# Maker Dashboard and application assistant

## Shop activity

Approved makers can open the Dashboard, choose shop views, net sales, pickups or shipments, and compare with the preceding period. A report spans 1–90 marketplace calendar days. Selecting a day opens its sources or order details. Each metric lists up to 25 details a day. Totals include every qualifying record. Keep the active shop in the route and recheck access on every request.

- Views start with the first recorded visit for that shop when `MARKETPLACE_WATCH_MEASURE` is enabled. Earlier dates stay blank. The counter skips store staff, previews, common bots and privacy opt-outs. A 30-second per-session cache suppresses immediate refreshes. The report stores daily source counts.
- Net sales use the same merchandise accounting as the maker report, including discounts, refunds and eligible hosted receipts. This is distinct from a bank payout.
- Count completed handoffs on the day of pickup or shipment. A hosted order marked fulfilled without a known handoff stays unclassified.

Shops in review get one useful next action. Keep their saved setup intact and avoid implying they can publish or take orders prematurely.

## Event directory beta

The directory is available to approved shop owners with active planning access and an active catalog for that shop. The dashboard teaser and navigation use the same invitation. An invitation does not enroll a shop in paid billing. Existing temporary Plus grants expire without automatic renewal.

Use an encrypted marketplace operation of kind `maker_directory_catalog` with the shop as subject and the key `directory-catalog/{makerId}` from CoordinatorAccess. Keep the catalog, editorial notes and sales estimates out of version control. The result holds the single approved teaser note. Pausing the operation removes the entry points, direct URLs and new directory handoffs without deleting saved drafts.

Dashed boxes mark provisional weekends. Projected dates can be saved for consideration. They cannot create a confirmed plan or start an application. Prior editions with no reliable weekend appear under **Dates pending** in their previous month. Set confirmed dates in the catalog and remove obsolete projections when the organizer publishes a schedule.

**Application wizard** opens the existing assistant. A dated handoff checks access and the current event again on the server. The owner reviews the organizer link and opts in to blank-form reading and question matching. No draft is sent to an organizer.

## Prepare an application

From an approved shop, open **My applications**. Choose an external listing or enter a private market name and link or upload a blank PDF. Hosted market applications and their approval workflow stay separate.

1. Review matching shop answers. On supported blank forms the owner can also request matching for unfamiliar questions. Only the question labels go to the model. Keep payment, signature, identity and consent decisions with the maker.
2. Each save updates a version. Wait for **Saved privately** before switching devices. Retry interrupted saves. A stale page cannot overwrite a more recent save.
3. Recheck an updated blank form and review changed or affected answers. For supported editable PDFs, download the verified filled draft. For scans, unavailable pages and unsupported layouts, use the saved answers alongside the organizer's form.
4. A supplied Google Forms prefill template may use `https://docs.google.com/forms/d/e/<id>/viewform?usp=pp_url&entry.123=name`. Review the values and explicitly share before opening a prefilled page. The destination receives the values in its URL. Avoid sensitive answers. Ordinary links stay manual.
5. The maker sends the official application. **Mark as submitted** records their confirmation. They can undo it or keep an optional receipt. One supporting document and one receipt can be stored per draft, each a PDF, JPEG or PNG up to 5 MB. Check the expiry warning when replacing a document.

Only the active owner who started a draft can read it for that approved shop. Ending Plus leaves saved work readable. Preparing and changing drafts requires access. Keep encrypted files on a persistent private Laravel `local` disk accessible to all serving processes. Protect and restore the encryption key with the database and files.

## Release checks

- Apply the migrations and verify schema recovery before enabling measurement or intake. Build Vite assets and regenerate browser fixtures after every change to hashed assets.
- Install the [PDF worker](application-pdf.md). Supply `MARKETPLACE_APPLICATION_PDF_PYTHON`, a dedicated secret `MARKETPLACE_APPLICATION_AI_KEY` and an approved `MARKETPLACE_APPLICATION_AI_MODEL`. With synthetic labels, check opt-in, proposed answers, decline, offline fallback and exported fields. Never put keys in documentation.
- Follow [Maker Plus billing](maker-plus-billing.md) before enabling the $8 offer. Test one checkout through a signed callback to the exact shop and confirm renewal, cancellation, a declined card and refund. Keep the legacy price available for pending attempts and accepted terms.
- In isolation, check two shops and separate owners, expiry, an interrupted save, concurrent phones, an unsupported link, a changed blank form and a replacement receipt. Try returning from another browser. Confirm an external application never creates a roster spot or authorizes event pickup.
- If enrollment must pause, disable new billing first. Keep existing subscriptions manageable and maintain private access to prior files.

## Scoped tests

```sh
npm run build
php vendor/bin/pest --compact tests/Feature/Marketplace/ApplicationAssistantTest.php tests/Feature/Marketplace/MakerPlusBillingTest.php tests/Feature/Marketplace/MakerPlusEntryTest.php
MARKETPLACE_CONSOLE_FIXTURES=1 php vendor/bin/pest --compact tests/Feature/Marketplace/MarketManagementTest.php
npx playwright test -c playwright.marketplace.config.ts maker-tools.spec.ts maker-event-finder.spec.ts management.spec.ts
```

Use a disposable database, synthetic shops, isolated PDF worker and sandbox providers. The browser fixtures exercise both WebKit and Chromium. They require a separate provider rehearsal before rollout.
