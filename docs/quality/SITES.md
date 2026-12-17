# Website editing and theme recovery

## December 17, 2026 · Recovery after a theme change

The [merchant journey](../../tests/Feature/ManagedWebsite/StoreWebsiteJourneyTest.php) reproduced three regressions.

| Before the fix | Verified after the fix |
| --- | --- |
| A private ZIP or backup label became the storefront name. | Download, edit, reimport, apply, restore the checkpoint and publish kept the merchant’s name. The imported style and announcement applied, and recovery undid the announcement. The ZIP excluded contact details and shipping settings. |
| Restoring older site settings changed an active $83 free-shipping threshold to $0. | Restoring the earlier design kept the configured threshold and carrier policy. |
| Applying a saved design after two URL edits created a seventh page on a six-page website. | The design reused the original page. The old public address redirected permanently to the latest address. The intermediate draft-only path stayed private and returned 404. |

A replay with an outdated draft revision stopped with 409. A second merchant could not retrieve or restore the first merchant’s design. A legacy saved bundle containing shipping configuration failed download and restore with 422. These checks used disposable merchants and simulated paid eligibility in the local Laravel application. Temporary media, user accounts and site records were removed. Public responses came from the local test kernel.

Seven related suites passed 130 tests and 2,030 assertions. After the extra cross-store and legacy package checks, the two affected suites passed 16 tests and 622 assertions. The runs overlap. Laravel Pint passed all four changed PHP files.

## Verified locally on December 16, 2026

- All 76 Pest cases passed (1,726 assertions) across WebsiteThemeLibrary, StoreWebsiteJourney, ManagedWebsiteSafety, WebsiteDraftHistory, WebsiteStorePreview, SelfServiceTemplateFlow and ManagedWebsiteEditorMembership. Tests used fictional merchants and in-memory SQLite.
- All 53 browser cases passed via `node --test tests/e2e/website-editor-save-recovery.test.mjs`. The editor and photo controls ran from a dedicated Vite build. Chromium verified section controls at 320, 390 and 768 pixels, then duplicate, edit, move, undo, redo, save and reload at 375 pixels. Chromium and WebKit covered the included storefront preview checks.
- Nine touched PHP files passed Pint.

## What changed

- Import accepts a single enclosing ZIP directory. A Shopify fixture converted ordered FAQ rows and columns, images and text into editable sections. Unsupported and dynamic content received conversion notes. The draft survived export and reimport without duplicating its photo. Ambiguous archives and unsafe paths failed.
- Restoring a theme or starter after renaming a page reused the page and rewrote local menu and section links. Drafts can revert to the live address. Publishing kept the old link working. Private shop previews retained collection and search filters while discarding unrelated tenant parameters.
- Phone editors can arrange sections without dragging, switch between editing and preview, and undo a move without losing the selected section. The editor prevents adding a 41st section.

## Remaining limits

Shopify conversion covers supported JSON sections. Product and collection templates retain the native layouts. Liquid, scripts, app blocks, unsupported links and custom styling require review. Theme restore updates matching pages and leaves unrelated drafts intact. These checks did not connect a live domain, deploy, or publish a real merchant website.
