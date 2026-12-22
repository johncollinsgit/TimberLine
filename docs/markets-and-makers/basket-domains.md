# Maker & Basket domain rollout

The [design review](maker-and-basket.md) keeps `marketsandmakers.com` as the sole marketplace origin. The additional address is `makerandbasket.com`. The Laravel alias remains off by default. The existing Cloudflare redirect covers nine landing pages. Product links and excluded paths timed out at the placeholder origin during the December 21 check.

John approved adding the new apex after protected checks, merge and deployment of the approved theme. Confirm the original site serves the new identity first. Keep customer accounts and provider flows on the original host. No wildcard or new maker subdomains. An edge redirect can handle public discovery without changing the origin binding. On that route, use a proxied DNS record for the apex with a reserved placeholder origin, an active managed certificate and temporary redirect to a fixed HTTPS host. Only redirect public navigation. Never send signed parameters or bodies to another origin. Verify the destination, TLS and both hostnames, and roll back the added rule and record independently if necessary. This is separate from the optional Laravel alias below.

## Complete public links at Cloudflare

The [entry Worker](../../cloudflare/maker-basket-entry/src/entry.mjs) handles the exact apex only. It has no upstream fetch, session, storage, secret, preview hostname or customer domain. Discovery links keep their paths and use the primary host. An excluded HTML link gets a 404 with Shop goods and Find markets. The page never includes request data or automatically loads the primary site. Other excluded requests receive an empty 404. The primary site still enforces current listing visibility, sign-in and purchase eligibility.

1. Run `node --test cloudflare/maker-basket-entry/entry.test.mjs` and `npx wrangler@4.157.0 deploy --dry-run --config cloudflare/maker-basket-entry/wrangler.jsonc`. The dedicated CI workflow also runs both checks.
2. Deploy only the approved, merged revision. Check the primary pages, certificate, proxied root record, Workers routes and exact Cloudflare zone. Leave any unrelated bindings alone. Do not create a second zone, new store, wildcard, preview or customer subdomain.
3. With the existing authorized Cloudflare account run `npx wrangler@4.157.0 deploy --config cloudflare/maker-basket-entry/wrangler.jsonc`. Keep the nine-page redirect in place during verification. It runs before the Worker.
4. Run `node cloudflare/maker-basket-entry/verify-live.mjs --detail-only`. Once the product and excluded account paths pass, disable only the single redirect named **Maker and Basket public pages** so the Worker handles all nine landing pages as well. Retain the proxied apex record.
5. Run `node cloudflare/maker-basket-entry/verify-live.mjs`. Check the product photo, price and pickup disclosure in a browser. The checks submit no orders. If acceptance fails, restore the original nine-page rule before reverting the Worker route. Never change the primary DNS or tenant settings for this rollback.

## Optional application alias

With the alias enabled, a shopper opening `https://makerandbasket.com/shop` receives a temporary 302 to `https://marketsandmakers.com/shop#`. The empty fragment clears any incoming fragment. The response sets no session cookie, requests no caching or indexing, and suppresses the referrer.

- Accept HTTPS GET and HEAD on the exact apex host. Allow the homepage, shop, makers, markets, stories, market feed, watch, sell and seller fees. Selected category, product, maker, market and video detail links work with simple slugs or numeric video IDs.
- Return 404 for query strings, request bodies, authorization headers and other paths or methods handled by the alias. Share campaign links, invitations, login, carts, orders and checkout only on the primary. Keep provider callbacks and webhooks there too.
- Redirect only while the marketplace is enabled and the verified store, configuration and home route all use `marketsandmakers.com`. Any store or managed website claiming the new hostname blocks the redirect. The bridge grants no marketplace access on the new address.

## If moving the alias to the application

1. Obtain John's approval for the design and domain work. Verify ownership and check for existing domain bindings with the [workspace and domain runbook](../operations/markets-and-makers.md#workspace-domain-and-access). Resolve any conflict before proceeding. Keep `MARKETPLACE_VERIFIED_HOST=marketsandmakers.com` and the existing tenant, store and session settings.
2. After explicit DNS approval, provision HTTPS for the exact new apex. Keep `www` and wildcard hosts out of scope. Pass the original host, scheme and request URI unchanged through the trusted edge. Reject other methods and avoid serving local files, health checks or cached pages on this hostname.
3. Test behind restricted ingress first. Enable `MARKETPLACE_BASKET_ALIAS_VERIFIED=true` only on the approved deployment after verifying the binding. Refresh configuration via the protected release process. This flag records the operator's approval and verification. It does not check domain ownership.
4. Confirm the redirect and headers on both GET and HEAD. Check that `/shop?test=1`, `/account`, `/checkout` and a POST to `/shop` on the new host return 404 with no redirect or session. Recheck the primary and generated links. Verify existing customer, maker and organizer access on the original domain.

For rollback, withdraw traffic to the new host and reset `MARKETPLACE_BASKET_ALIAS_VERIFIED=false` through the same release process. Keep the existing domain running.

## Local regression test

Run `php vendor/bin/pest tests/Feature/Marketplace/MarketplaceBasketAliasTest.php` in the isolated SQLite test environment. Requests stay in the Laravel test kernel. Real ownership, TLS and edge behavior still require independent verification.

Serving full pages on the new origin needs a separate migration review covering session scope, OAuth, signed email links, Stripe and Shopify callbacks, wallets, origins, service workers, mobile links and canonical URLs. Preserve the old domain throughout that transition.
