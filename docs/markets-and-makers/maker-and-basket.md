# Maker & Basket

**Find markets. Discover makers. Shop small.**

Evergrove Software LLC owns the marketplace. Use **Powered by Everbranch** as a quiet endorsement. Maker & Basket is the new name for the existing Markets & Makers application. Preserve the [return-visit goals](return-visits.md), current permissions, accounts, stores, integrations, data, financial controls and protected release process.

## Approved public rollout

John approved the public identity and additional apex on December 21, 2026, after the design review and subject to protected tests and merge. The approved deployment enables Maker & Basket on the existing verified marketsandmakers.com store. MarketplaceBrand centralizes the production host, environment and rollback checks. Local preview stays independent. Keep checkout, payments, sender addresses, signed links, agreements, sessions and store ownership intact. The public release includes a branded manifest, icons, sharing image and email templates. The public layout omits the private preview’s indexing restriction. Check the [domain runbook](basket-domains.md) before routing traffic. No maker subdomains.

For a brand rollback, set MARKETPLACE_BASKET_BRAND_LIVE=false, refresh cached configuration through the release process and verify the original site and sign-in links. DNS is independent of this switch.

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

When Following is empty, signed-in shoppers can find a maker by city or name and follow directly. Show up to four approved shops, prioritizing an exact match with the member’s optional town, then recent approvals. Omit the member’s own shops and shops associated with blocked members. Keep the stored town out of search fields and URLs. Keep suggestions in place while the shopper selects makers. After a confirmed follow, show See posts. Open the chronological feed on the next visit. Find makers returns to search, where existing follows have a check mark.

### Shopper profile in the local design preview

From a public shopper profile, **Sign in** returns the visitor to that profile and its selected tab. Sign-in makes no friendship or sharing changes. If the profile is hidden or blocked by the time the visitor signs in, they return to Circles and friends.

John preferred the separate John Collins profile study with a watercolor market cover, portrait, short bio, Add friend and one row of Posts, Photos, Top 8 and About tabs. A pinned find links to the featured maker and item. Keep block and report available through the profile menu. The preview uses saved profile settings and the existing friend, moderation and blocking rules. The public location is optional. Members can pin a post and choose up to 24 more from their own published stories. Photos come from those posts. Circle posts, video discussions and replies stay separate. Hiding a story removes it from both tabs. A product link on the pin requires an approved maker and listing with positive catalog stock. The product page still checks current purchase availability. Top 8 requires both public Passport sharing and an active shared list. Do not infer a public profile, public town, personal gallery or public Top 8 from an account, private saves, a channel portrait or purchases.

## Review an item

[Receipt](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/compare/reviews) · [Write and submit](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/compare/verified) · [Published result](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/compare/published)

Keep review and return actions level and equally wide on the collected receipt. Show the photograph, maker and product in the review form. Leave stars and public consent unselected. Keep private order help available. A shopper who left a critical review sees the same private recognition as any other reviewer. See [verified product reviews](return-visits.md#verified-product-reviews) for eligibility and rollout.

The three extra screenshot pairs show the actual review flow at 390, 768 and 1440 pixels. The private study is a visual comparison. It cannot publish reviews to a shop.

## Explore the market day

[Interactive site map](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/site-map.html) · [Pickup path](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/site-map.html#pickup) · [Five-page PDF](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/site-map.pdf) · [Find us between Saturdays](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/elevator-pitch.png)

The private map covers shopper, maker and organizer journeys. Select a step for its purpose and a link into the example or the screen comparison. Solid lines show a next step. Dashed lines show related activity. The pitch uses an illustrative AI-generated market photograph. The private study stores example choices in the current tab. It sends no messages or payments.

- Open [Spring Market](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/market/0) to attend or apply. Try the [cup](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/product/0), add it to the basket and simulate a paid pickup. In that tab, switch to Organizer and open Attending. Check that the total counts the shopper once and names appear by permission. View the [pickup reminder](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/email/reminder) and [application update](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/email/application).
- The [market finder](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/markets) links results and pins. Select a venue for directions and a larger Google map. The private overview uses Leaflet and OpenStreetMap. The app retains its existing Google Maps integration. No provider credentials belong in the study.
- [Watch](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/watch) opens on video. Shorts stay together. Back returns to the prior rail or [Community](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/community) position. Respect reduced motion, data saving and autoplay refusal. Keep controls available.
- Use the [existing Shorts player](https://marketsandmakers.com/watch/clips) as the visual and interaction reference. The separate walkthrough illustrates the journey only. Keep the full phone frame, desktop filmstrip, swipe, wheel, keyboard and playback controls. Align the maker and title with the Follow, Shop, Ask and more icons on one bottom bar. Each icon keeps an accessible name and a 44-pixel target. Hide Ask when comments are off. Keep the follow choice consistent across the shop drawer and other Shorts by that maker. A private save and a public question remain separate.
- The local and testing design flag controls the branded previews of sign-in, invitations, messages, receipts, events and digests. Keep addresses, plain text, opt-outs and signed links intact. Check the email HTML on both engines at 320, 390, 768 and 1440 pixels. Real mail clients and provider delivery require separate verification.

For browser checks use the fixture export with BASKET_PREVIEW_FIXTURES=1 in the isolated test environment. Run scripts/qa/marketplace-basket-{preview,watch,attendance,application,emails}.mjs and scripts/qa/marketplace-shop-again.mjs. See [attendance and repeat purchases](return-visits.md#attendance-and-repeat-purchases) for acceptance rules.

For Shorts, build Vite and run BasketWatchTest with the fixture export enabled before running `node scripts/qa/marketplace-basket-watch.mjs`. The browser test simulates an interrupted follow and retry. The Laravel test checks saved follows, repeat submissions and shopper isolation against the test database.

## Organizer decisions and shipping

[Review an application](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/reviews/first) · [Try shipping](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/product/0)

An offer holds a space for this date. Open View as maker to confirm or release it. Only confirmation adds a vendor to the roster. A waitlisted maker can receive an offer later. Ask for changes with a message, or decline for this date without changing shop approval. The maker can read the decision and feedback. Scores and private notes stay with reviewers.

In the private example, add a cup and choose Ship to me. The $6 per maker rate and delivery estimate are illustrative. The preview keeps pickup-only goods in the basket, creates no shipment and leaves attendance unchanged. Actual prices and service availability come from the applicable shop and shipping configuration. Keep the invited trimmer order on studio pickup.

## Social publishing study

[Post once](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/studio/once) · [Organizer Page post](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/organizer/share)

- Try a maker post with a product, market or shop destination. Choose Facebook and preview the return link. The Instagram sample previews a caption. Import post works in the opposite direction, using local samples. It does not select the source account as a destination. See in Community opens a temporary copy with local reactions and comments.
- Choose Invite shoppers or Recruit makers on an event. The first path opens the date before asking a visitor to sign in to attend. The second opens the maker application for that date. An organizer adding a new date can choose to preview a matching Facebook Page post. No Facebook Event is created.
- The social destinations, import queue examples and sign-in actions in this study are simulated. The study requests no Meta permissions. In the app, keep member login separate from granting a managed Page permission to publish. Require an authorized organizer, a connected Page and a public event before sharing. Recheck on edits, cancellation and retries. Preserve existing links and measure visits through to confirmed attendance, applications and orders.
