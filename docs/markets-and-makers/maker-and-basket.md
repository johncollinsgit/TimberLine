# Maker & Basket

**Find markets. Discover makers. Shop small.**

Evergrove Software LLC owns the marketplace. Use **Powered by Everbranch** as a quiet endorsement. Maker & Basket is the new name for the existing Markets & Makers application. Preserve the [return-visit goals](return-visits.md), current permissions, accounts, stores, integrations, data, financial controls and protected release process.

## Review before rollout

John requested a working design review before any production switch. Keep production DNS, brand assets, sender identities, checkout gates and canonical links intact. Prepare `makerandbasket.com` as an additional domain and retain `marketsandmakers.com`. Domain ownership, binding, certificates and traffic changes need independent verification and John's approval. Keep the verified store tied to the same tenant.

## Design direction

- Use the approved visual direction from the basket logo example. Start with an artisan market tent. Curve its canopy into the handle, weave the counter into a basket and reveal a pottery vessel, candle, folded cloth and leafy sprig. Animate once, allow a deliberate replay in the review and use a finished still for reduced motion, email, install icons and limited clients.
- Use a refined Baskervville heading and DM Sans interface. Use charcoal #292B26 on warm ivory #FAF7EF, olive #344C3B for action buttons, terracotta #A24F36 for the ampersand and emphasis, sage #DDE5D7 for soft surfaces and woven gold #C99555 for the mark. Check contrast at actual sizes.
- Favor maker-supplied product photographs, understated watercolor landscape accents, compact navigation, real controls and one primary next action. Avoid dense paragraphs, decorative arrows, misleading availability or an overwhelming setup guide.
- Shoppers find local markets, meet makers, save discoveries and buy. Makers sell products and find events. Organizers create markets and manage applications, booths and event days. Leave room for Shorts, journals and future livestream shopping without offering unavailable features.

## Release scope

Inventory shared and role navigation, dashboards, marketing, authentication, account recovery, order communications, transactional email and plain text, browser titles, descriptions, social cards, icons, offline states, PWA manifests, native clients, deep links and third-party surfaces. Keep historic agreements, invoices, signed links, customer content and original payment identities intact. Audit both hostnames for sessions, email verification, invitations, domain-bound callbacks, checkout and wallets, media and application links. Do not redirect sensitive callbacks blindly.

Review the shopper, maker and organizer flows on mobile, tablet and desktop. Capture real baseline screens beside the proposed views. Check the tent, transition, final basket and reduced motion. Acceptance requires current functional regression tests, a separate check of both real hosts after approval and a report of legacy references. A private review does not establish a production migration.

## Private review, December 21, 2026

[Open the design review](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/design) · [Compare screens](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/compare/home) · [Brand inventory](basket-inventory.md) · [Additional address](basket-domains.md)

The interactive review has sample products, prices, dates and accounts. Its buttons never submit an order, send a message or sign into the real marketplace. Sample market locations use public venue addresses. The smaller street maps in the review use U.S. Census Bureau TIGERweb transportation data. The application uses its existing map provider and the event's own coordinates.

The comparison includes paired application screenshots from nine screens at 390, 768 and 1440 pixels wide. The additional maker event finder entry compares the earlier flow with a design concept. The role ribbon and review controls appear only in the interactive study.

| Area | Local implementation |
| --- | --- |
| Discovery | Two manually controlled slides feature the full tagline and “Find us between Saturdays.” Swipe, tap or use the arrow keys. Search, saved items and the existing market, shop, story, video and enrollment links retain their destinations. |
| Market details | Put a short description below the heading. Let people open the rest, expand the venue pin and get directions. Use the written address when coordinates are missing. Keep cancellation notices, cover attribution and registration controls. |
| Maker workspace | Prioritize real work, pickup counts, orders, replies and upcoming markets. Keep the shop switcher and booth QR. Reserve space for the phone navigation and safe area. Keep the last task reachable after scrolling. |
| Organizer | Keep the selected market's date and current counts visible. Use two columns for six event tools on phones and three on larger screens. Keep switch-date and additional tools compact. |
| Account and shop | Simplify sign-in, preserve recovery and join paths, label categories, retain maker links and show clear product prices. |
| Logo | Use independent SVGs for dark and light surfaces, a single-line mark when space permits and a stacked mark on narrow headers. Keep the two text lines separated across both letter pairs. Load the still unless the browser allows motion. |

### Reproduce the review

In a local development or isolated test environment, use `MARKETPLACE_BASKET_DESIGN_PREVIEW=true` to select the new views. The default is off. The view composer also checks the Laravel environment, so a query string or a production flag alone cannot activate these pages. Keep `MARKETPLACE_BASKET_ALIAS_VERIFIED=false` during design work. No new host is needed for this review.

In a disposable test database with the normal development dependencies and Playwright browsers, build the frontend with `npm run build`. Set `BASKET_PREVIEW_FIXTURES=1` for the following Pest run. The flag exports only test fixture responses into `storage/framework/testing/basket-review`. Do not publish the raw HTML, which contains test forms and session fields.

```sh
php vendor/bin/pest tests/Feature/Marketplace/BasketIdentityTest.php tests/Feature/Marketplace/BasketLandingTest.php tests/Feature/Marketplace/MakerBasketDashboardTest.php tests/Feature/Marketplace/OrganizerBasketDashboardTest.php tests/Feature/Marketplace/MarketBasketEventTest.php tests/Feature/Marketplace/MarketplaceBasketAliasTest.php
node scripts/qa/marketplace-basket-preview.mjs
```

The review run passed 118 focused application tests and 2,116 assertions, including the six preview suites above and existing coverage for home stories, maker home, market discovery, market media, editorial catalog and core marketplace actions. The nine application screens fit at 16 widths from 320 to 1440 pixels. The committed browser check uses Chromium and WebKit, tests the navigation at two heights and verifies that the browser switches to the static mark on reduced motion. Event tests used local tiles for deterministic behavior and provider failure. A separate Chromium check confirmed that public OpenStreetMap imagery displayed under both pin sizes. Configured Google Maps credentials and physical phones remain unverified.

### Still gated

The public name, host, DNS, session scope, email sender, installed apps, paid checkout and provider registrations remain unchanged. The private email example and installation icons show the design direction. Complete the application-wide email, PWA, social sharing, remaining customer screens, native client and integration review before proposing a switch. Validate ownership, TLS, consent and legacy URLs independently. Use the inventory to distinguish presentation strings from payment identifiers, stored agreements and historical records.

### Directory, market controls and studio preview

[Market map](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/markets) · [Stories](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/stories) · [Watch](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/watch)

The private study uses the original Everbranch mark and three Modern Forestry films. The sample Watch page lets visitors follow the studio and privately save a candle. These actions stay in that browser. Discussion and moderation remain in the existing marketplace. The three sample pins open their market pages. The street and regional illustrations use TIGERweb geometry and support zoom and recentering.

In the application review, the directory starts with all published upcoming dates and keeps explicit search, date and area filters. List pages still contain 60 dates. Matching dates on other pages contribute links and coordinates to the map. Dates without coordinates stay in the list. Nearby venues cluster and dates at one location share a popup. The pointed mark has a 44 pixel hit area. The enlarged market map includes zoom and recenter buttons.

The updated six-suite run passed 18 tests with 693 assertions. The Chromium and WebKit check loads a 62-date fixture and checks both dates on the second page through their shared pin. A separate phone-width check rendered public OpenStreetMap tiles. Google Maps and physical devices still need verification.

### Order history, pickup and Community

John approved the compact MB-1042 receipt as the visual reference. Keep the order number, date and fulfillment state easy to find. Put quantity, item price and photograph together. Align the totals and show contact, return and private feedback controls beside their context. Keep the yes and no controls equally prominent and at least 44 pixels tall. An order opens the existing record dialog. Let shoppers close it without losing their place and open the complete receipt when needed.

[Order history](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/compare/history) · [Order popup](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/compare/popup) · [Receipt](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/compare/pickup)

The order pairs compare successive versions of the private design. The shopper now has a payment breakdown on receipts that qualify for pickup progress. Other order types keep their existing payment displays. The receipt uses amounts stored on the order. It never recalculates a charge or moves money.

[Try Community](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/community) · [Compare Community](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/compare/community)

Keep Community in the existing marketplace. Use the established /stories URL and existing account, follow, moderation and visibility rules. Provide direct access to recent stories, chronological Following, market updates, friends, circles and the current member’s contributions. Watch stays in the main navigation. Sample follows, shared picks and comments in the private study are local examples. They do not publish to the real community or create new permission to post.

The four new comparison pairs add 24 screenshots across three widths to the original 54. Use screenshots from isolated fixtures only. The application test for order history verifies the popup, focus return, receipt navigation, private support and maker link through both browser engines.

## Community continuity

Keep the same rounded frame and gap for adjacent studio, maker, market, product and video posts. More studio stories adds sample posts in the private preview. In the app, /stories fetches the next server page in place and keeps the current filter. A response for another session must never be appended. Keep the ordinary next-page URL available for browsers without JavaScript.

Run HomeStoriesTest with BASKET_PREVIEW_FIXTURES=1 alongside the other browser fixtures. The basket preview browser check measures all four corners of each post and equal tab widths. It also rejects a stale feed, retries in Following and checks that earlier posts remain mounted and new interactions are available.

## Review an item

[Receipt](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/compare/reviews) · [Write and submit](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/compare/verified) · [Published result](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/compare/published)

Keep review and return actions level and equally wide on the collected receipt. Show the photograph, maker and product in the review form. Leave stars and public consent unselected. Keep private order help available. A shopper who left a critical review sees the same private recognition as any other reviewer. See [verified product reviews](return-visits.md#verified-product-reviews) for eligibility and rollout.

The three extra screenshot pairs show the actual review flow at 390, 768 and 1440 pixels. The private study is a visual comparison. It cannot publish reviews to a shop.
