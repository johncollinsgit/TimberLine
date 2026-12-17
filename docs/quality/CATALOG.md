# Catalog and stock acceptance

Checked December 16, 2026 on an isolated local build with fictional businesses.

## What changed

- Products now links to Inventory for eligible native catalog editors. Receive stock, correct a count, or remove damage. The screen shows on hand, active checkout reservations, available units and the latest five changes per option. Search by product, option or SKU and filter for low stock, sold out or reserved stock.
- The editor checks each original quantity at save. Adjustments check the product revision and count. Updated exports carry original_quantity. A later sale invalidates those stale quantities even when it did not change the product revision. Held units cannot be removed through these forms. Trial users cannot open or submit the inventory tool.
- A partial CSV with a matching SKU now targets that option. Multi-option updates without a clear target and duplicate SKUs in the same product return actionable errors before application.
- First-product photos can be added across picks, reordered by making a cover and removed before submission. Option names differing only by case no longer create duplicate combinations. Recovery tells merchants when local files need to be picked again. Product and collection rows reflow on narrow phones.

- Products now places Add product next to the title, keeps Inventory visible, groups CSV and fulfillment tools under More options, and shows bulk actions when products are checked. The first item fits on the initial 390px screen. The missing-weight prompt keeps the count and Add weights. Zero wishlist counts are omitted.
- The product and collection editors read native title and handle values so typing during initialization survives. A generated handle follows the title until the merchant supplies a different address. Collection address controls open on demand or validation errors.

## Local evidence

- 85 tests passed with 940 assertions across StoreMerchantJourney, WebsiteCatalog, WebsiteRetailStorefront, WebsiteWishlist, WebsiteStorePreview, WebsiteCommerceOperations, WebsiteCommerceSafety, WebsiteTrialCatalog and WebsiteCheckoutReadiness in tests/Feature/ManagedWebsite. Pint and node --check public/js/website-catalog.js passed.
- StoreMerchantJourney uses two businesses, real sign-out and sign-in requests, the same handles and SKUs, multipart image uploads to fake storage, active and manual collections, export/preview/import, bulk changes, shopper selection, cart limits, paused checkout, archive and access checks across sites. It verifies database counts and empty fake storage after rollback. Eligibility was simulated and outgoing provider traffic blocked.
- WebsiteCatalog tests include receipt, damage, recount, stale replay, a foreign option, paused publication and a simulated sale. With four units held out of five, attempts to set three or disable tracking were rejected. Changing inventory without changing the editor revision also invalidated the old form and exported CSV.
- Local Playwright loaded test-rendered Laravel pages, shipped JS, Livewire and compiled app assets through intercepted requests in Chromium and WebKit. First product, edit, products, collection editor and inventory fit 320, 390 and 1366 CSS pixels with no document overflow or script errors. At 390px both engines added two files, changed the cover, removed one, generated six unique size/color options, recovered title, options and quantity after reload, showed the missing-file reminder, serialized variants, recovered manual collection membership and previewed a receipt. Form writes were intercepted in those browser checks. Server persistence was verified separately by the HTTP tests.

- The final weight and wishlist changes passed 20 tests with 173 assertions in WebsiteShippingReadiness and WebsiteWishlist. The wishlist tests overlap the previous run. A separate Blade cache compiled and parsed all eight catalog views, two Branch partials, the Branch directory and request form.
- With the new shared Store menu, Chromium and WebKit passed 36 screen and width combinations across Products, Collections, Inventory, first product, edit product and create collection at 320, 390 and 1366 CSS pixels. The browser opened and dismissed the menu, opened filters and CSV controls, and selected and cleared a product. Deliberately delaying startup preserved typed titles, edited handles and recovered values on all three forms. The two-business HTTP test verified database and file cleanup. Temporary fixture HTML was removed.

## Remaining checks

Physical phone cameras, native file pickers, simultaneous MySQL checkout and stock writes, and production billing were not exercised. Old CSVs without original_quantity cannot detect a sale since export. Re-export before manual stock edits. Draft recovery is tab-local and excludes unsaved file contents. Inventory is a single stock count per option and does not support warehouse transfers.
