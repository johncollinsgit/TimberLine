# Change the marketplace identity

John chose **Markets & Makers** as the primary identity on December 22, 2026. This is the target, not proof of deployment. Keep both identities in the same marketplace with the [shared design](maker-and-basket.md). Keep the warm ivory, typography, watercolor, photography, visual hierarchy, navigation and Powered by Everbranch. Keep the shopper, maker and organizer experiences.

## Choose a profile

| MARKETPLACE_PROFILE | Verified primary | Public links forwarded from | Identity artwork |
| --- | --- | --- | --- |
| markets | marketsandmakers.com | makerandbasket.com | public/images/marketplace/tent |
| basket | makerandbasket.com | marketsandmakers.com | public/images/marketplace/basket |

Treat the profile and its matching verified domain as one release. `MarketplaceBrand::profile()` defines the intended pair. The verified domain is an independent approval check. A name change cannot provision a certificate, verify a domain, or move a store. Check the deployed configuration and public responses first. If the primary already matches, leave DNS alone.

Production selects markets by default. The transitional empty value keeps Maker & Basket on marketsandmakers.com for recovery. Set the profile explicitly for a planned move. Keep MARKETPLACE_BASKET_BRAND_LIVE enabled. That historical switch controls layouts and marketplace features. Never flip it to change identity. Local testing uses MARKETPLACE_BASKET_DESIGN_PREVIEW=true. A preview leaves production alone.

## Artwork

John approved the original ivory market tent with tied curtains, warm string lights, the Baskervville wordmark and squared, aligned final s letters. The mark sits directly on the page without a green square. The canopy lifts, the curtains part, then seven lights come on in sequence. The last light finishes at 2.14 seconds. The open, lit still stays visible. Play once per browsing session. A deliberate tap on the home logo replays the opening. Elsewhere preserve the home link destination and play on arrival. With reduced motion or without scripting, use the still. Use the ink and cream versions on light and dark backgrounds. Never overwrite the basket files.

The [SVG master](../../scripts/qa/market-tent.svg) contains the moving and reduced-motion artwork. Keep the final frame and the still identical. Run `python scripts/qa/build-market-tent.py` from the repository root with FontTools and Brotli to outline the existing licensed Baskervville font. Then run `node scripts/qa/render-market-tent.mjs` for install icons, the email mark and share art. Keep the wordmark legible at 320px. Keep the CSS, fonts and scene artwork under the basket directory shared.

## Release one profile at a time

1. Record the deployed revision, active profile, verified primary, store ID, domain routes and Worker version. Compare the protected queue with the branch. Preserve other work. Never use a blanket name or host replacement. IDs, historical terms, provider app names, existing receipts, legal records and opt-outs must survive.
2. Confirm both domains have valid HTTPS and the target serves the same verified store and tenant. Test provider callbacks, sign-in, wallets, sender approval, order links and webhooks first. Do not create a second store. Keep accounts, permissions, inventory and payments untouched. Block a domain move if an old callback or signed link would be lost.
3. If the host changes, finish outstanding logins and payment returns on the original host. Allow outstanding signed actions and unsubscribe links there. Never copy sessions, forward tokens or redirect a payment POST. Customers may have to sign in again. If the old host needs handlers, keep them available before enabling any blanket edge route. Do not retire existing endpoints with unresolved payments.
4. Preview and run checks below. In the protected release set MARKETPLACE_PROFILE and the corresponding MARKETPLACE_VERIFIED_HOST together. Use the deployment process to rebuild config, routes, views and frontend assets. Enable forwarding only on the alternate host, after verifying the primary. See [domain notes](basket-domains.md). The app alias requires MARKETPLACE_BASKET_ALIAS_VERIFIED and a verified store. Confirm public links use a single reversible redirect. Keep brand settings out of request parameters.
5. Verify the merged revision at /ready. Check landing pages, shop, the same product, maker and market date, invitation QR, sign-in, checkout return, notifications and unsubscribe behavior. Check installed icons, stale tabs and offline cards. Verify the visible email header and the display name without changing the authorized sender address. The markets profile embeds the complete lit tent and name from `tent/wordmark-mail.png` rendered from `ink.svg`. The basket profile uses the basket mark and its own text. Do not enable sales or change checkout eligibility.
6. On any failure stop the switch. Restore the prior application configuration, verified host and public routes as a pair using the recorded release and Worker version. Check both domains for loops and verify an existing order remains accessible. Do not roll back customer data. Record results and open issues with the release receipt, without credentials.

## Forwarding at Cloudflare

The application can forward requests that reach it. The existing Cloudflare rule for nine public pages runs before the application. The expanded Worker is a separate release. A successful application deployment or bundle check alone does not establish that the Worker is live.

| Profile | Worker configuration under `cloudflare/maker-basket-entry/` | Only intercept |
| --- | --- | --- |
| markets | wrangler.jsonc | makerandbasket.com |
| basket | wrangler.basket.jsonc | marketsandmakers.com |

Use the same profile for the app, Worker route and acceptance test. Never deploy both routes. For markets follow [the staged procedure](basket-domains.md). For basket first remove any forwarding on the new primary in a coordinated cutover, verify it serves the full application and retain old-host handlers for private URLs. The example reverse Worker covers an entire apex and rejects private requests. **Do not bind it over active private handlers.** Keep application routing or use scoped public routes until the original callbacks, signed actions and subscriptions are handled. Rehearse without external traffic first. Restore the last matching app and edge configuration together on failure.

From the repository root, run `node --test cloudflare/maker-basket-entry/entry.test.mjs` and bundle each configuration with `npx --yes wrangler@4.157.0 deploy --dry-run --config cloudflare/maker-basket-entry/<file>`. After an authorized release set MARKETPLACE_PROFILE in the verification shell and run `node cloudflare/maker-basket-entry/verify-live.mjs`. The verifier only reads public destinations. It does not verify outstanding private links or provider settings.

## Rehearse before publishing

Use an isolated non-production checkout with disposable SQLite, local assets, an array mailer and sandbox providers. Build Vite first. Set BASKET_PREVIEW_FIXTURES=1 and run the following from the repository root.

```sh
php -d memory_limit=1G vendor/bin/pest tests/Feature/Marketplace/{MarketplaceBrandSwitch,MarketplaceBasketAlias,BasketLanding,MakerBasketDashboard,OrganizerBasketDashboard,BasketIdentity,BasketEmails,FieldHq}Test.php
node scripts/qa/marketplace-brand-switch.mjs
```

The browser script uses local fixtures only. Compare both profiles for each role on mobile, tablet and desktop. Open the logo by touch and keyboard. Verify the wide and compact versions, replay, reduced motion and quiet navigation. Confirm public return links in both directions, plus rejection of private paths. Keep protected CI and live verification separate from these fixtures.

## Evidence for the next agent

December 22, 2026, isolated integration built on `2ecd565b`. The same compiled assets served both identities. The browser checks generated shopper, maker and organizer pairs at 320, 390, 768 and 1440 pixels. WebKit and Chromium checked first arrival, replay, navigation and reduced motion. The profile tests switched markets → basket → markets, checked both invitation cards, verified that sign-in email preserved its original URL and covered both redirect directions. Worker tests and both dry runs passed. No public cutover or external account actions are implied by these results.

Regenerate the captures with the commands above. Use filenames like `tent-maker-390.png` and `basket-maker-390.png` under `storage/framework/testing/brand-shots`. Record the final merge SHA, /ready revision, observed name, public redirect results and any unverified provider behavior in the release receipt. Keep the original signed return and unsubscribe endpoints available.
