# Maker & Basket domain rollout

The [design review](maker-and-basket.md) keeps `marketsandmakers.com` as the storefront, account and integration origin. The approved alternate address at `makerandbasket.com` redirects public landing pages through Cloudflare.

## Live Cloudflare route

John approved the alternate apex after protected checks and deployment of the theme. The Cloudflare Single Redirect handles standalone GET and HEAD requests to the home, shop, makers, markets, stories, market feed, watch, sell and seller fees pages. It preserves the path and strips incoming fragments with an empty destination fragment. The rule skips requests with a query, authorization header or body. Always use the original domain for orders, sign-in, signed email links and provider callbacks.

The [fallback Worker](../../cloudflare/maker-basket-public-fallback/src/index.mjs) serves a static 404 on unmatched requests. Bind it to the exact apex path pattern `makerandbasket.com/*`, with failure mode set to Fail closed. Keep its production `workers.dev` endpoint, preview URLs and request logging off. Keep the existing proxied apex record and its managed TLS certificate. This route does not add subdomains, forward request data or change the original site's configuration.

Run `node --test cloudflare/maker-basket-public-fallback/entry.test.mjs` before changing the Worker and `node cloudflare/maker-basket-public-fallback/verify.mjs` after deployment. The live verifier checks the redirect on all nine pages, the static rejection paths and the original home, shop and sign-in. The redirect runs independently of the Worker. Rolling back the Worker restores the previous fallback behavior, which can time out. Withdrawing the alternate address entirely is a separate DNS and redirect change.

## Optional application alias

With the alias enabled, a shopper opening `https://makerandbasket.com/shop` receives a temporary 302 to `https://marketsandmakers.com/shop#`. The empty fragment clears any incoming fragment. The response sets no session cookie, requests no caching or indexing, and suppresses the referrer.

- Accept HTTPS GET and HEAD on the exact apex host. Allow the homepage, shop, makers, markets, stories, market feed, watch, sell and seller fees. Selected category, product, maker, market and video detail links work with simple slugs or numeric video IDs.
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
