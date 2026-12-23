# Maker & Basket domain rollout

See the [brand switch guide](brand-switch.md) first. This document describes the original
forwarding direction and historical setup. Confirm the active primary before using any examples.

The [design review](maker-and-basket.md) keeps `marketsandmakers.com` as the storefront, account and integration origin. The approved alternate address at `makerandbasket.com` redirects public landing pages through Cloudflare.

## Live Cloudflare route

John approved the alternate apex after protected checks and deployment of the theme. The Cloudflare Single Redirect handles standalone GET and HEAD requests to nine public landing pages. The [fallback Worker](../../cloudflare/maker-basket-public-fallback/src/index.mjs) serves a static 404 for other routes. The [live verifier for this setup](../../cloudflare/maker-basket-public-fallback/verify.mjs) covers the redirect, static rejections and the original home, shop and sign-in.

## Complete public links at Cloudflare

The [entry Worker](../../cloudflare/maker-basket-entry/src/entry.mjs) updates the existing `maker-basket-public-fallback` Worker in place. It handles the exact apex only. It has no upstream fetch, session, storage, secret, preview hostname or customer domain. Discovery links use the primary host and keep their paths. An excluded HTML link gets a 404 with Shop goods and Find markets. A plain HTML visit to `/account` gets an explicit Sign in link to the original domain. The recovery page includes no request data or automatic redirect. Other excluded requests receive an empty 404. The primary site still enforces listing visibility, sign-in and purchase eligibility.

Plain links to `/join`, its shopper, maker and organizer choices, `/invite` and `/invite/market` also redirect to the same path on the primary host. Use these for general recruitment. Event-specific applications, signed invitations, OAuth and submissions use the original domain.

1. Run `node --test cloudflare/maker-basket-entry/entry.test.mjs` and `npx wrangler@4.157.0 deploy --dry-run --config cloudflare/maker-basket-entry/wrangler.jsonc`. The dedicated CI workflow also runs both checks.
2. Deploy only the approved, merged revision. Verify the primary pages, certificate, proxied root record, existing Worker name, exact apex route and Fail closed behavior. Keep the existing zone, routes and tenant bindings. Keep preview URLs and request logging off.
3. Record the current Worker version for rollback. With the existing authorized Cloudflare account run `npx wrangler@4.157.0 deploy --config cloudflare/maker-basket-entry/wrangler.jsonc`. Keep the nine-page redirect in place during verification. It runs before the Worker.
4. Run `node cloudflare/maker-basket-entry/verify-live.mjs --detail-only`. Once the product, maker, Shorts, recruitment and excluded account paths pass, disable only the single redirect named **Maker and Basket public pages** so the Worker handles all nine landing pages as well. Retain the proxied apex record.
5. Run `node cloudflare/maker-basket-entry/verify-live.mjs`. Check a real product link and the static sign-in link in a browser. If acceptance fails, restore the original nine-page rule before restoring the previous Worker version. Verify the baseline with the fallback verifier. Use the original domain for orders, sign-in, signed email links and provider callbacks throughout.

## Optional application alias

With the alias enabled, a shopper opening `https://makerandbasket.com/shop` receives a temporary 302 to `https://marketsandmakers.com/shop#`. The empty fragment clears any incoming fragment. The response sets no session cookie, requests no caching or indexing, and suppresses the referrer.

- Accept HTTPS GET and HEAD on the exact apex host. Allow the homepage, shop, makers, markets, stories, market feed, Watch, Shorts, sell and seller fees. Selected category, product, maker, market and video detail links work with simple slugs or numeric video IDs.
- Return 404 for query strings, request bodies, authorization headers and other paths or methods handled by the alias. Share campaign links, invitations, login, carts, orders and checkout only on the primary. Keep provider callbacks and webhooks there too.
- Redirect only while the marketplace is enabled and the verified store, configuration and home route all use `marketsandmakers.com`. Any store or managed website claiming the new hostname blocks the redirect. The bridge grants no marketplace access on the new address.

## Before moving the alias to the application

1. Obtain John's approval for the design and domain work. Verify ownership and check for existing domain bindings with the [workspace and domain runbook](../operations/markets-and-makers.md#workspace-domain-and-access). Resolve any conflict before proceeding. Keep `MARKETPLACE_VERIFIED_HOST=marketsandmakers.com` and the existing tenant, store and session settings.
2. After explicit DNS approval, provision HTTPS for the exact new apex. Keep `www` and wildcard hosts out of scope. Pass the original host, scheme and request URI unchanged through the trusted edge. Reject other methods and avoid serving local files, health checks or cached pages on this hostname.
3. Test behind restricted ingress first. Enable `MARKETPLACE_BASKET_ALIAS_VERIFIED=true` only on the approved deployment after verifying the binding. Refresh configuration via the protected release process. This flag records the operator's approval and verification. It does not check domain ownership.
4. Confirm the redirect and headers on both GET and HEAD. Check that `/shop?test=1`, `/account`, `/checkout` and a POST to `/shop` on the new host return 404 with no redirect or session. Recheck the primary and generated links. Verify existing customer, maker and organizer access on the original domain.

For rollback, withdraw traffic to the new host and reset `MARKETPLACE_BASKET_ALIAS_VERIFIED=false` through the same release process. Keep the existing domain running.

## Local regression test

Run `php vendor/bin/pest tests/Feature/Marketplace/MarketplaceBasketAliasTest.php` in the isolated SQLite test environment. Requests stay in the Laravel test kernel. Real ownership, TLS and edge behavior still require independent verification.

Serving full pages on the new origin needs a separate migration review covering session scope, OAuth, signed email links, Stripe and Shopify callbacks, wallets, origins, service workers, mobile links and canonical URLs. Preserve the old domain throughout that transition.
