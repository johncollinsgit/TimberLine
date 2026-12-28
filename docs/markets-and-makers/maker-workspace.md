# Maker sign-in and first visit

## Getting to the shop

The public maker entry offers Shopify, social sign-in and email. The Shopify path uses the embedded channel and an online shop owner session. A store URL by itself grants no access. The handoff uses a short-lived one-use proof. Keep mailbox verification and existing account protections in place. No Shopify access token belongs in the browser redirect or member identity.

Website import reads public product data with the existing address checks and bounded same-site discovery. A Shopify collection stays scoped to that collection. A public website import is a snapshot. Inventory sync still needs the authenticated channel and permissions. Every import starts in the maker’s private catalog.

## Welcome and workspace

- An eligible pending owner sees the film on first arrival. Deep links, errors and direct product edits keep their original destination. Replay is available from the workspace. Motion and data preferences are respected. The film uses the active brand’s static mark, existing local footage and the shop's own details.
- The last chapters show the shopper view, then “Let’s Create.” before fading into the actual workspace. Playback has no autoplay audio dependency. Private previews are owner-only and do not publish, sell, or alter inventory.
- Home selection is device-specific and remains editable. The desktop sidebar and compact phone navigation use existing destinations for the current shop.
- Pickups opens the existing handoff list. Quick replies only fill an editable in-app message in an active, permitted pickup conversation. They do not send texts, substitute stock, change pickup terms, cancel, or refund an order. A maker must explicitly send. The existing notification and order-resolution rules still apply.

## Everyday use

- The first unfinished task comes first on Home. The left sidebar stays on wide screens. On phones, the workspace scrolls above the fixed tabs. Supporting labels should explain a status, cost, limit or the result of a choice.
- When sound is on, the welcome guitar fades out about ten seconds after the workspace opens. Skip stops it immediately. Test blocked autoplay, reduced motion, mute, replay and the final fade.
- An unapproved shop can preview its page privately. Booth QR, public sharing and cash closeout require approval. Sharing a store link with support does not authorize an import or inventory sync.
- Choose Markets, then Saved answers to reuse application details. Closing and reopening a popup on the same screen restores unfinished answers for that application and revision. Consent requires a fresh choice. Reloading discards the temporary draft.
- Conversation lists show recent activity first. Inside a thread, the newest reply sits at the bottom. Search filters the loaded page. Direct messages, market questions and order contact keep their own access checks. Order summaries use recent shared correspondence only. Private notes stay out. Older messages remain available through order details.

## Verification

Exercise MakerShopifyLoginTest, BringShopTest, MarketManagementTest, MemberHomeTest and the marketplace Shopify onboarding, member home and management browser suites. Include a private shop, two roles, large collections, a real phone-sized WebKit viewport, interrupted setup, reduced motion and a draft reply edited by the maker. A real Shopify owner must still complete the provider handoff to verify live permissions. Do not send messages to customers during verification.

Build the front end and run MakerConversationsTest and OrderInboxTest with `MARKETPLACE_INBOX_RETURN_FIXTURES=1`. Run `node scripts/qa/marketplace-inbox-workspace.mjs` and `node scripts/qa/marketplace-inbox-return.mjs` to check the layout, reading order, filters, composer and sign-in return. The scripts use isolated fixtures and local static assets.
