# Maker sign-in and first visit

## Getting to the shop

The public maker entry offers Shopify, social sign-in and email. The Shopify path uses the embedded channel and an online shop owner session. A store URL by itself grants no access. The handoff uses a short-lived one-use proof. Keep mailbox verification and existing account protections in place. No Shopify access token belongs in the browser redirect or member identity.

Website import reads public product data with the existing address checks and bounded same-site discovery. A Shopify collection stays scoped to that collection. A public website import is a snapshot. Inventory sync still needs the authenticated channel and permissions. Every import starts in the maker’s private catalog.

## Welcome and workspace

- An eligible pending owner sees the film on first arrival. Deep links, errors and direct product edits keep their original destination. Replay is available from the workspace. Motion and data preferences are respected. The film uses the active brand’s static mark, existing local footage and the shop's own details.
- The last chapters show the shopper view, then “Let’s Create.” before fading into the actual workspace. Playback has no autoplay audio dependency. Private previews are owner-only and do not publish, sell, or alter inventory.
- Home selection is device-specific and remains editable. The desktop sidebar and compact phone navigation use existing destinations for the current shop.
- Pickups opens the existing handoff list. Quick replies only fill an editable in-app message in an active, permitted pickup conversation. They do not send texts, substitute stock, change pickup terms, cancel, or refund an order. A maker must explicitly send. The existing notification and order-resolution rules still apply.

## Verification

Exercise MakerShopifyLoginTest, BringShopTest, MarketManagementTest, MemberHomeTest and the marketplace Shopify onboarding, member home and management browser suites. Include a private shop, two roles, large collections, a real phone-sized WebKit viewport, interrupted setup, reduced motion and a draft reply edited by the maker. A real Shopify owner must still complete the provider handoff to verify live permissions. Do not send messages to customers during verification.
