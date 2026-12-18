# Everbranch Store quality review

December 16, 2026 · Local release candidate · [Review changes in PR 840](https://github.com/johncollinsgit/TimberLine/pull/840)

For the latest results across all 29 Branch entries, see the [Branch, checkout and fulfillment retest](BRANCH_RETEST.md).

## Short phone screens · December 17, 2026

The [merchant journey](../../tests/e2e/store-merchant-journey.test.mjs) covers the homepage, signup, captured email verification, trial, first product, save, reload, edit and both private previews. WebKit also resizes to 320 × 640 for signup and preview. The test checks that the focused description remains accessible at 300 pixels high and after rotation to 720 × 335. Both test stores stay private, each with one saved product and no orders or billing receipts.

- On the 320 × 640 WebKit run, **Create account** moved from 682 to 582 pixels from the top. The entire 44-pixel button now fits along with the U.S. eligibility, trial, price change and consent text.
- The description, price and title compute to 16 pixels. In a short viewport, Save moves to the end of the form so that it cannot cover the text being edited.
- On the starter theme, the mobile shop keeps the store name in its navigation and displays the first private product and price without scrolling. The private preview omits the ordering prompt and the single default option. Real choices remain selectable.
- Two additional touch runs used a longer title on 320-pixel WebKit and 360-pixel Chromium. Both saved the item, changed its name, reopened the persisted values and previewed the shop and product. The disposable databases, verification links and sessions were removed.

Browser emulation cannot verify native keyboard movement, autofill, font weight or camera uploads on a real phone. Repeat the journey on iPhone Safari and Android Chrome. Measure time and errors separately with new users before comparing the experience to Shopify.

Six signup, offer, preview and rendering suites passed 117 tests with 1,359 assertions. The browser journey passed with WebKit and Chromium, and all 14 retail control checks passed in a separate run.

## Mobile experience

The Store menu opens in two columns on small screens. A customer, product or order opens in the current workspace. The active destination stays marked. The menu closes on Escape or an outside press, and the links remain available if the menu script fails. Desktop keeps the links visible.

| Screen | Changes |
| --- | --- |
| Website | Current draft, sales status, editing and domain controls. No large empty preview before the first page. |
| Products | Add product stays visible. Extra tools, sorting and bulk actions appear on demand. Typing during form initialization is preserved. |
| Collections | Search and create actions first. Larger controls for ordering products. |
| Customers | One-step entry, search, archive and restore. Separate contact management, CSV review and store accounts. |
| Orders | Tap a summary to open the order. Filter by status without scrolling sideways. Print and shipping tools share one disclosure. |
| Inbox | Messages come first. Filters and assignment expand when needed. A matching sender email does not establish a purchase link. |

## What ran

The following runs overlap. Counts should be read separately.

| Evidence | Result |
| --- | --- |
| New merchants | Direct homepage link in 390px touch WebKit and Pricing in 1280px Chromium. Both signed up, verified through a captured link, named a business, created and edited a product and viewed private shop and product previews. |
| Paid Store navigation | Six links, order search filters and draft detail in Chromium at 390px and WebKit at 320px. The final 390px pass also verified the active link on all six screens. |
| Customer operations | Signed-in browser sessions covered creation, editing, reload, duplicate review, archive, restore, inbox read status, CSV preview, import and download. The 320px and desktop passes reused an existing fictional contact. Paid eligibility was simulated. |
| Inbox history | 57 eligible order notices returned. Unlinked email-only purchases, simulated orders and conflicting customer links stayed out. |
| Catalog and site editor | 85 catalog tests, 76 website tests and 53 editor browser checks passed. The catalog ran at three widths in two engines. |
| Customer, website, trial, navigation and membership regression | 183 passed. The opt-in settings fixture was exercised separately in a 19-test pass and 16 browser checks. |
| MySQL | 143 tests passed with 1,376 assertions. Both extra billing tests for historical pricing and JSON replay passed. |
| Sales and rewards | 596 passed with 4,049 assertions using isolated fixtures. The two MySQL-only cases skipped by SQLite passed on the disposable MySQL database. |
| Branch directory and billing | 71 feature tests passed with 1,149 assertions, including the opt-in browser fixtures. 26 Chromium and WebKit tests passed. Those browser cases intercept writes. |
| Existing Modern Forestry guard | 183 passed with 959 assertions. |
| Build | Type checking, 284 JavaScript checks and both production builds passed. Vite flagged large chunks. |

The local tests used fictional accounts and provider responses. The browser customer and merchant databases were removed. The disposable MySQL database reported zero tenants, users and inquiries before shutdown. No live charge, refund, customer communication, fulfillment or activation was performed.

## Release boundaries

- The private builder is ready for protected review. A production deployment has not been verified.
- Rewards require merchant opt-in, a verified shopper and an approved customer link. New credits use the merchant rate on eligible paid merchandise after discounts. Tax and shipping are excluded. Refunded merchandise reverses credit. Spent credit and mixed refunds without a reliable breakdown require review. Live earning remains off by default. [Native credit redemption](SALES.md#using-credit-at-checkout) requires separate owner approval and remains disabled by default.
- New Additional Channels purchases require review. [Second-store access and disconnect](CHANNELS.md) passed with a simulated provider. The [diagnostic export](DIAGNOSTICS.md) covers email delivery issues.
- [Add-on purchase checks](BRANCHES.md) now enforce assisted review for setup-fee requests in the directory and hosted checkout paths. Hosted provider confirmation remains outstanding.
- The Windows membership file command fails closed because Unix owner-only permissions cannot be confirmed there. Linux preview and apply require protected Linux execution.
- A verified pilot still needs real provider evidence for payment, tax, inventory, fulfillment, refunds and receipt delivery. Live domain setup and rollback, physical devices and a timed first-time merchant comparison with Shopify remain outstanding. The original 29-claim audit is not a full pass.
