# Maker sign-in and first visit

## Getting to the shop

### Squarespace website import

In **Use your website**, paste the storefront homepage, shop, category or product URL. Confirm permission, preview the collection, choose options and save private drafts. A homepage can identify a same-site shop at `/shop`, `/store`, `/products`, `/shop-online` or `/online-store`. For a custom path, paste the shop page itself. The importer reads one public Squarespace JSON page within the existing time and size limits. A partial catalog needs a narrower link or a product export. A single product never expands into neighboring products.

Product cards show the cover. Each variant uses its assigned photo first and keeps the gallery. Active USD sale prices and option labels belong to each variant. Repeating an import leaves existing drafts alone. Changing a title or price preserves larger galleries. Replacing photos still allows six new images. Copies keep public photo URLs, so check them before removing originals. Stock and delivery remain manual. This flow does not use the [Squarespace inventory connection](../operations/marketplace-squarespace.md).

### Sign-in and connection status

Maker signup starts with email. Keep `MARKETPLACE_MAKER_PROVIDER_SIGNUP` off until a new maker can complete each provider handoff. Existing members retain their sign-in options. New public Shopify connections require the partner app and `MARKETPLACE_SHOPIFY_PUBLIC_INSTALL` in production. Confirm store eligibility, actual installation and callback before enabling it. The Shopify path uses the embedded channel and an online shop owner session. A store URL by itself grants no access. The handoff uses a short-lived one-use proof. Keep mailbox verification and existing account protections in place. No Shopify access token belongs in the browser redirect or member identity.

Website import accepts up to two HTTPS redirects on the starting page to add or remove www or a trailing slash. Each hop repeats the public address check within the same time budget. Other hosts, path changes, loops, and redirects from catalog and blank application requests stay blocked. URL queries and fragments are discarded. A Shopify collection stays scoped to that collection. A public website import is a snapshot. Inventory sync still needs the authenticated channel and permissions. When public installs are off, signup shows Shopify inventory sync as disabled with a Coming soon label. Website import and manual entry remain available. Every import starts in the maker’s private catalog. Website previews use a short-lived, identity-bound reference. Refresh the results, open a second preview and confirm each selection still resolves to the original source. A missing or expired preview should ask the maker to retry.

## First shop by email

1. **Start a shop** opens `/join/maker`. Keep the email form on the left on desktop and reachable in the first phone screen. **Continue with email** sends a single-use link. Open the email within 15 minutes and choose **Confirm sign-in**. Opening the URL alone leaves the link unused.
2. A recognized Gmail, Outlook, Yahoo Mail or iCloud address gets an inbox shortcut such as **Open Gmail**. It opens a fixed webmail address in another tab without sharing the address, sign-in link or referrer. Every address gets **Send another link** and **Use a different email**. A maker returning to an event application gets a reminder to use the same browser in place of the inbox shortcut.
3. On **Start your shop**, enter the business name, town and what the shop makes. Enter advances through the first two fields. The town accepts free text. An unambiguous town from this member’s discoverable public profile can be suggested. Private addresses, search preferences and other members’ profiles stay out. A validation error keeps the submitted fields and requires a fresh promise.
4. **Submit application** continues to shop setup. Eligible first-time owners can choose **Submit & preview Maker Plus** instead. Both are free. Imports and market applications keep their own destinations. See [how to count the actions and check the paid handoff](maker-plus-billing.md#joining-from-the-homepage).

## Welcome and workspace

- An eligible pending owner gets a full-screen invitation on first arrival. The Enter button starts the animated opening and existing guitar from the same gesture. Sound is switchable before entering and during playback. Reduced motion and data saving use still chapters. Deep links, errors and direct product edits keep their original destination. Replay is available from the workspace. Motion and data preferences are respected. The film uses the active brand’s static mark, existing local footage and the shop's own details.
- The last chapters show the shopper view, then “Let’s Create.” before fading into the actual workspace. Playback has no autoplay audio dependency. Private previews are owner-only and do not publish, sell, or alter inventory.
- Home selection is device-specific and remains editable. The desktop sidebar and compact phone navigation use existing destinations for the current shop.
- Pickups opens the existing handoff list. Quick replies only fill an editable in-app message in an active, permitted pickup conversation. They do not send texts, substitute stock, change pickup terms, cancel, or refund an order. A maker must explicitly send. The existing notification and order-resolution rules still apply.

## Everyday use

- Account shows the authorized shop shortcut, or a chooser when the owner has several shops and no selection. Keep personal orders and messages separate from the shop. The bell opens the five most recent alerts without marking them read. Its URL remains available if scripting or delivery fails.
- More puts six regular destinations above setup and billing. Try “bank”, “video”, “inventory” and “sales” in Find a tool. Community stays in the sidebar and More instead of adding another icon beside the notification bell. Keep the five bottom tabs fixed.
- For an approved shop, use **Create** on Dashboard for a post, a vertical clip or a longer video. Upload requires the existing shop invitation. Otherwise show the request or pending state and link to Studio. Watch offers the same studio only for an unambiguous approved shop. Never select a different shop automatically to post media.
- Stats uses two columns on handheld screens and includes net merchandise sales, paid orders, items sold and refunded items. Keep lifetime video counts distinct from period totals.
- Guests see search and market films on Home. Order and saved-find shortcuts belong to signed-in members. Blocked autoplay must expose a one-tap retry without rotating away. Respect reduced motion, data saver and explicit pauses.
- Review [Maker Plus usability and value](maker-plus-value-plan.md) before expanding paid promotion.

- The first unfinished task comes first on Home. The left sidebar stays on wide screens. On phones, the workspace scrolls above the fixed tabs. Supporting labels should explain a status, cost, limit or the result of a choice.
- When sound is on, the welcome guitar fades out about ten seconds after the workspace opens. A same-tab handoff preserves the original deadline across signed-in marketplace pages. Browsers that block playback after a full navigation may need another click. Skip, stop, another audible player or expiration ends playback.
- Personal profile opens the Profile preview tab at `/community/network#preferences`. Changes stay in the form until saved. Existing profile revisions, verified roles, block rules and discovery choices still govern public display. Settings contains alerts and recognition. Preserve the legacy fragment and the ordinary profile and compose links.
- Product photos, price, estimated marketplace and processing fees, shipping and eligible pickup locations appear in the editor. Package settings open for the selected item. The fee illustration assumes one item before tax and shipping. Order accounting remains authoritative.
- Add variant creates a separate SKU for each option under one maker-scoped family. New variants inherit photos and selected delivery methods and start with no allocated stock. Only approved options of approved shops can appear publicly. Connected variants stay under their source catalog. Do not backfill families by title. Restore the earlier code without dropping the additive column on rollback.
- An unapproved shop can preview its page privately. Booth QR, public sharing and cash closeout require approval. Sharing a store link with support does not authorize an import or inventory sync.
- Choose Markets, then Saved answers to reuse application details. Closing and reopening a popup on the same screen restores unfinished answers for that application and revision. Consent requires a fresh choice. Reloading discards the temporary draft.
- Conversation lists show recent activity first. Inside a thread, the newest reply sits at the bottom. Search filters the loaded page. Direct messages, market questions and order contact keep their own access checks. Order summaries use recent shared correspondence only. Private notes stay out. Older messages remain available through order details.

## Verification

Use `MarketManagementTest`, `CommunityLoginTest` and `BasketEventApplicationTest` to check the one-use link, resend, correction, application return and town suggestion. Include a lookalike email domain, a hidden town and a town shared by two states. After building the front end, run the “export maker Shopify onboarding browser fixtures” test with `MARKETPLACE_CONSOLE_FIXTURES=1`. Run `tests/e2e/marketplace/shopify-onboarding.spec.ts` with `playwright.marketplace.config.ts` on desktop Chromium and phone WebKit. The local pages replay synthetic responses. The handoff check inspects the inbox destination without opening a real mailbox.

Exercise MakerShopifyLoginTest, BringShopTest, MarketManagementTest, MemberHomeTest and the marketplace Shopify onboarding, member home and management browser suites. Include a private shop, two roles, large collections, a real phone-sized WebKit viewport, interrupted setup, reduced motion and a draft reply edited by the maker. A real Shopify owner must still complete the provider handoff to verify live permissions. Do not send messages to customers during verification.

Build the front end and run MakerConversationsTest and OrderInboxTest with `MARKETPLACE_INBOX_RETURN_FIXTURES=1`. Run `node scripts/qa/marketplace-inbox-workspace.mjs` and `node scripts/qa/marketplace-inbox-return.mjs` to check the layout, reading order, filters, composer and sign-in return. The scripts use isolated fixtures and local static assets.
