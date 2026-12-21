# Markets & Makers · Mac handoff

**December 21, 2026** · [Resume the invited pickup here](docs/markets-and-makers/launch-checklist.md).
Shopify received the channel submission. Keep the existing retail stock connection.
The December 17 notes below are historical and do not authorize activation.

## December 17 handoff

**December 17, 2026** · [Modern Forestry maker sign-in](docs/operations/modern-forestry-maker-sign-in.md) · [Shopify submission checklist](docs/operations/Markets-and-Makers-submission-checklist.md) · [Shopify channel guide](apps/markets-and-makers-channel/README.md)

**Shopify pricing and privacy.** The public plan is enabled at $0 per month plus commission. The listing pricing issue cleared. Modern Forestry remains browse-only at the standard 10% rate. Use the [agreement](https://marketsandmakers.com/policies/merchant-data) and [privacy workflow](docs/operations/Markets-and-Makers-submission-checklist.md#privacy-operations) before connecting a seller. Check the actual privacy draft and storage evidence before submission. Never enable paid checkout, wallets or transfers as part of a pricing review.

**December 17 update.** The four previous commerce failures were fixed. The Partner development shop completed an isolated paid-order and full-refund rehearsal. The wallet attempt returned to ordinary checkout. Keep the wallet off. The approved release scope includes the [Maker desk, Vendor desk and shopper order views](docs/markets-and-makers/README.md#managing-products-customers-and-orders), shared market shopping, order and pickup contact controls, booth fee tracking, the privacy controls and Modern Forestry’s explicitly selected retail products for browsing only.

For the **Maker desk**, open the shop workspace and choose **Maker desk** or **Booth fees**. For the **Vendor desk**, select a date on the organizer dashboard. Check the compact rows and record dialogs on desktop and mobile. Use two shops on a test order to verify private conversations. Name pickup requires explicit buyer permission for that order and shop, an exact name match and confirmation at handoff. QR and manual codes remain available.

Verify the deployed SHA and check the signed-in owner’s workspace before sharing. Use only positive tracked online inventory for physical retail options. Exclude subscriptions, gift cards, classes and wholesale. Keep checkout, paid billing, transfers and live texts off. The Shopify listing, pricing, protected data and separate channel installation still need verification. Use the submission checklist below. The original handoff steps and prior test evidence follow.

**Directory follow-up.** Verify the guest sign-in icon and the sign-in button on Join. Compare the same search in the [list](https://marketsandmakers.com/markets) and [map](https://marketsandmakers.com/markets#map). On [Travelers Rest](https://marketsandmakers.com/Tr), check one market claim and the unclaimed maker actions. The [directory guide](docs/markets-and-makers/README.md#market-directory-and-invitations) explains scope and notification delivery. Use a local mail capture for invitations. A directory listing or invitation grants no account access.

## Get the branch

For a fresh checkout on the Mac, run from a project directory without an existing TimberLine folder. No ZIP or Git bundle is needed.

```sh
git clone --branch codex/mm-mac-handoff-20261217 https://github.com/johncollinsgit/TimberLine.git
cd TimberLine
git status --short --branch
git merge-base --is-ancestor 07b4792cd41168d06635c3882824505f85e8a354 HEAD
```

For an existing checkout, inspect the remote and working tree first. Explicitly fetch `refs/heads/codex/mm-mac-handoff-20261217` from origin if the clone tracks only main. Preserve local edits and any newer commits. Follow [AGENTS.md](AGENTS.md), [README_FOR_AGENTS.md](README_FOR_AGENTS.md) and the [access runbook](docs/operations/agent-access.md). Read the [marketplace guide](docs/operations/markets-and-makers.md) and [selected catalog guide](docs/operations/marketplace-selected-catalog.md).

The integrated code is at `07b4792c`, based on main `d5ed1a25`. Compare current main and PR heads before integrating newer work. This commit already includes [#837](https://github.com/johncollinsgit/TimberLine/pull/837) at e5763a54, [#841](https://github.com/johncollinsgit/TimberLine/pull/841) at 843e8299 and [#838](https://github.com/johncollinsgit/TimberLine/pull/838) at ac0ff579. At handoff #841 targeted #837. Avoid duplicate merges, forced pushes or discarding changes. Preserve the rest of the integrated work, including TR, messaging, feedback, text preferences, catalog selection, discovery and saved maker settings.

## Four failing tests

The integrated Vite build passed. Both MySQL baseline checks matched and 26 recovery tests passed. The combined commerce run had **182 passes and 4 failures**. Reproduce against an isolated local test environment using the repo's toolchain, test configuration and a fresh compiled-view directory. Never use a shared, review or production database for Pest. These line numbers refer to `07b4792c`.

| Start here | Observed failure | What to verify |
|---|---|---|
| [Pilot owner retry](tests/Feature/Marketplace/EvergroveChannelInstallationTest.php#L391) | HTTP exception on retry | Check the expired prepared grant, owner check and Retail guard. Preserve existing Retail credentials and keep checkout off. |
| [Embedded shop](tests/Feature/Marketplace/EvergroveChannelInstallationTest.php#L453) | The assertion at line 463 expected “Development store · Test orders only”. | Inspect the rendered label and encoding. Keep the test warning visible. |
| [Public privacy policy](tests/Feature/Marketplace/MarketplaceTest.php#L93) | Line 104 expected “Sign in to contact support”. | Verify the accessible path to request help and the public disclosure copy. |
| [Operator launch and pause](tests/Feature/Marketplace/MarketplaceTest.php#L1095) | HTTP 500 at line 1107. Blade reported an unexpected end of file. | Inspect inline directives and compiled PHP for [launch.blade.php](resources/views/marketplace/launch.blade.php). Verify launch, pause, permissions and revision checks. |

Reproduce the affected tests first. Preserve the intended behavior when resolving stale assertions. With repository dependencies installed, rerun this combined set, the build and the required scoped checks. Check both mobile and desktop.

```sh
APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=':memory:' VIEW_COMPILED_PATH="$(mktemp -d)" \
php -d memory_limit=1G vendor/bin/pest \
  tests/Feature/Marketplace/EvergroveChannelInstallationTest.php \
  tests/Feature/Marketplace/HostedShopifyCheckoutTest.php \
  tests/Feature/Marketplace/ShopifyChannelDisconnectTest.php \
  tests/Feature/Marketplace/ShopifyProductFeedbackTest.php \
  tests/Feature/Marketplace/HostedShopBagTest.php \
  tests/Feature/Marketplace/EditorialShopPayTest.php \
  tests/Feature/Marketplace/SelectedShopifyCatalogTest.php \
  tests/Feature/Marketplace/ShopifyDirectCommissionTest.php \
  tests/Feature/Marketplace/ShopifyCommissionReportTest.php \
  tests/Feature/Marketplace/NativeMarketplaceTest.php \
  tests/Feature/Marketplace/MarketplaceTest.php --compact
```

## Reconnect and test in Chrome

1. **Confirm the store and the app.** Use the approved Modern Forestry retail account for `theforestrystudio.com`. Keep wholesale and the separate Retail integration intact. Open Evergrove's public **Markets & Makers** Partner app, handle `markets-makers-1`, and match it to [the Partner configuration](apps/markets-and-makers-channel/shopify.app.partner.toml). Verify current hosts, signed callbacks and webhook destinations. Version 3 targeted the isolated review environment. Do not bypass Shopify review through a different registration.
2. **Clear the Shopify blockers.** Follow the [submission checklist](docs/operations/Markets-and-Makers-submission-checklist.md) for pricing, subscription verification, nine privacy answers and the final review. Use existing approved access. Ask the owner about any new organization-wide permissions, fees, terms or unverified declarations. Keep private evidence and secrets outside source control.
3. **Reconnect when eligible.** Modern Forestry shares a browse-only catalog through its Retail connection. Preserve that selection. Start a fresh signed channel connection as the authorized owner when eligible. Modern Forestry uses the **standard 10% merchandise commission** as of December 17, 2026. Connecting the store does not grant a fee discount. Keep processing fees separate and exclude shipping and tax.
4. **Verify catalog consent.** Show all collections collapsed with photos and checkboxes. Expand into two columns of products. A selected product includes all variants by default, with a popup for narrower selection. Check page selection, overlapping collections, privacy and shipping versus pickup eligibility. Never import or publish everything automatically.
5. **Verify the correct Shop Pay path.** The hosted pilot sets `buyerIdentity.preferences.wallet` to `["shop_pay"]` in [MarketplaceHostedShopify.php](app/Services/Marketplace/MarketplaceHostedShopify.php#L145). Test opt-in, cart isolation and ordinary checkout fallback. Keep the separate native wallet and optional payouts off. The API 2026-10 correction is already in [MarketplaceWallet.php](app/Services/Marketplace/MarketplaceWallet.php#L157). Session creation sends only `sourceIdentifier`. Submission still includes `paymentRequest`. Check the [regression assertion](tests/Feature/Marketplace/NativeMarketplaceTest.php#L559) against the supported API version.
6. **Rehearse on the Partner development shop.** The Juniper Clay fixture was reinstalled on the Partner QA store. Have the connected owner review the data agreement before resuming synchronization. Use an approved test gateway. Never switch live Shopify Payments into test mode or place a real order. Verify inventory refresh, order attribution, webhook deduplication, fee posting, full refund, stock restoration and fee reversal. Verify the actual Shop Pay handoff separately.

**Prior evidence.** Development order #1001 used a $20 fixture. Inventory went 3 → 2 → 3 and commission went $1.50 → $0 after the refund. Real funds moved were $0. The earlier test did not establish automated billing or Modern Forestry checkout on this build. Record fresh results separately.

## Release and verification

- Preserve required checks and use protected PR auto-merge, normal Forge deployment and automated exact-SHA `/ready` verification. Do not use 6.3 to watch releases, poll checks or wait for deployments. Use the automated verifier or a background script. Skip routine GitHub updates. Never push directly to main.
- Keep unready commerce paths gated. Leave live texting and unrelated services unchanged. When Shopify permits retail installation, verify the production app and owner connection. Rehearse without a charge at `/maker/{id}/launch`, review the seller at `/marketplace/operations/sellers`, and confirm required seller and HQ approvals before enabling only Modern Forestry through `/marketplace/operations/launch`.
- Check the [public site](https://marketsandmakers.com), [Travelers Rest](https://marketsandmakers.com/Tr), maker page, selected products and checkout entry. Report verified links and deployed SHA. Distinguish site release, Shopify submission, approval, connection, billing and live checkout. If blocked, give the owner the exact remaining action and link.
