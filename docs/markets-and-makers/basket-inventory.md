# Maker & Basket brand inventory

[Design brief](maker-and-basket.md) · Baseline `f1ad1971587f94457b0f18c186316365908796bc` · Historical inventory

**210 implementation files contain a brand, domain, identifier or visual reference.** Keep `marketsandmakers.com` working. Prepare `makerandbasket.com` separately. The snapshot predates the approved rollout. See [release scope and rollback](maker-and-basket.md#approved-public-rollout).

## What the scan found

| Area | Files | Distinct matching lines |
| --- | ---: | ---: |
| Marketplace views | 88 | 180 |
| Application logic | 69 | 123 |
| Other views, configuration and routes | 18 | 29 |
| Messaging templates and dispatch | 13 | 28 |
| Web assets and PWA | 12 | 26 |
| External apps and native | 10 | 33 |
| **Implementation** | **210** | **419** |
| Tests and QA | 112 | 579 |
| Documentation | 44 | 232 |
| **Total** | **366** | **1,230** |

The scan covered 7,987 tracked source, configuration, test and documentation files, including 412 marketplace views. Of the 210 implementation files, 164 contain a name match, 39 a visual reference, 50 an identifier and 17 a host reference. Categories overlap. These are review candidates. Shared layouts also affect screens without a direct match. Binary artwork, database content, provider dashboards and deployment settings require separate inspection.

## Protect first

| Location | Preserve during the rename |
| --- | --- |
| `MarketplaceStripePlatform.php:52` · `EnforceCanonicalRuntimeHost.php:86–87` · `config/marketplace.php` | The `markets-and-makers` tenant slug gates payments. Keep the existing tenant, verified host, account bindings and host-only `markets-and-makers-session` cookie. Test authentication separately on each origin. |
| `MarketplaceOrders.php:307` · `ExternalOrderSubmission.php:23,33,98` | Refund recovery matches `Markets and Makers refund ` including its trailing space. Wix order verification compares `channelName` with `Markets & Makers`. Retain that match and the stable payment UUID seed. Replay an existing refund and an old order without duplicating either. |
| `MakerAgreement` · `ChannelAgreement` · `MarketplaceRates` · `MarketplaceCancellationTerms` · `policy` | Keep accepted versions, signatures, amounts, invoices and prior receipts reproducible. Introduce any revised agreement as a new version under Evergrove Software LLC. |
| `MarketFollows` · `MarketBranding` · `MarketNotices` · `DirectoryConnections` · `TravelersRest*` | Keep the domain-derived UUID namespaces. Confirm existing follows, notices, roles and directory records still resolve. |
| `AppearanceCalendarController` · `tr/market.js` · `marketplace-stops.js` | Keep calendar UIDs stable across exports. Check that updating a saved event replaces the same entry. |
| `partials/feed-post:50` · `partials/channel-panel` | The seller CTA checks a literal `https://marketsandmakers.com/sell` suffix. Test historical and proposed links, exact allowed hosts and the current fallback. Preserve original posts. |

## Review the new identity

Paths below use `resources/views/marketplace/` for marketplace views and `app/Services/Marketplace/` for marketplace services. View names omit `.blade.php`.

| Surface | Priority review |
| --- | --- |
| Shared frame | Start in [layout](../../resources/views/marketplace/layout.blade.php), `management-layout`, `partials/maker-shell`, `partials/footer` and `partials/app-head`. Update page titles, icon, home-link name, image text and regional description. Use the new tagline on discovery pages and a quiet **Powered by Everbranch** in the footer. |
| Navigation and media | Replace the `tent-opening.webp` presentation with the tent-to-basket animation. Provide the finished basket for reduced motion and static clients. Retain old wordmark and mark URLs for cached clients. Check `videos/theater-header`, `videos/viewer-logo`, `tr/layout` and `trfm/index` independently. |
| Discovery and sharing | Review `landing`, `shop`, `invite`, `get-app` and `partials/share-preview`. Inspect the actual 1200 × 630 `between-saturdays.jpg` card, its SVG and social metadata for old lettering. Keep maker, event and product images specific to each shared page. |
| Sign-in and recovery | Review `account`, `verify`, password and recovery views and `MemberAuthenticator`. Preserve previously issued codes, authenticator enrollments and signed links. Review the issuer shown on fresh QR enrollments. |
| Shopper | Follow a maker, view a clip, save a product, open `cart` and `partials/card-window`, then check `checkout-status`, `orders`, messages and support. Keep the maker’s store name and pickup details prominent. |
| Maker | Check `seller-setup`, `launch`, `applications/popup`, `partials/payment-settings*`, `advertising`, `partials/sales-*`, `packing-slip` and `support-inbox`. Preserve compact controls and the active shop identity. |
| Organizer and staff | Check `market-design`, `hq`, `tr/desk`, `plus/booth-kit`, `operator`, `pilot-checks` and `label-operations`. Keep market-specific branding, event-day shortcuts and access boundaries. |
| Email and alerts | Review `app/Mail/Marketplace*`, `app/Jobs/NotifyMarketplaceSupport.php`, `resources/views/emails/partials/marketplace-masthead` and `welcome/wordmark-email.png`. Render HTML and text for sign-in, invitations, order updates, event digests and Market Mondays. Check sender labels, subjects, footer, alt text and SMS copy in `MarketplaceAlertTransport`, `TextEnrollment` and `MarketChangeAlerts`. Keep verified sender addresses, inbound conversation routing, opt-outs and signed links. |
| Everbranch and Evergrove | Review `config/evergrove_site.php`, `module_catalog.php`, `product_surfaces.php`, `UnifiedAppNavigationService`, `platform/watercolor-home.php`, `marketing/modules`, `platform/branch-builder`, `managed-website/catalog/nav`, billing and Evergrove views. Inspect the wordmark, workspace photo and Branch cover under `public/brand/` and `public/images/branch-covers/`. |

## Installed apps and integrations

- **Five manifests** cover `app`, `invite`, `invite-market` and `modern-forestry` under `public/images/marketplace/` plus `resources/data/marketplace-organizer.webmanifest`. Review the shared 192 and 512 pixel icons, install labels and screenshots. Retain the Modern Forestry and Market Desk identities, IDs, start URLs, scopes and invitation QR destinations.
- **Offline use** depends on [marketplace-worker.js](../../resources/js/marketplace-worker.js), `/mm-worker.js`, `routes/marketplace-field.php`, `offline.html`, `marketplace-install.js` and `marketplace-mobile-menu.js`. Update the asset list with a new cache version in the `mm-public-invite-` family. Test both invitation cards offline, installed-client upgrades and exclusion of private pages.
- **iOS** uses `native/markets-and-makers-ios/MarketsAndMakers.swift`, `GuestCatalog.swift` and the Xcode project. Review the display name, icon and loading state. Retain the bundle identity, scheme and working origin for existing installs.
- **Shopify** uses `apps/markets-and-makers-channel/`, its partner configuration, channel and attribution extensions, navigation icon and root `shopify.app.toml`. Review display names and listing artwork separately. Preserve handles, OAuth and privacy endpoints, plan keys, commission history, `HostedOrderReceipt` tokens and webhook bindings.

## Verification before moving customers

Published products, maker profiles, market dates and playable video pages use subject-specific share cards. The canonical link stays on the original public origin and omits order, alert and sign-in context. The card uses a photo already approved for the page or the Maker & Basket fallback. Existing stored film titles and upload assets stay intact. Build Vite, run `BasketIdentityTest` with `MARKETPLACE_SHARE_FIXTURES=1`, then run `node scripts/qa/marketplace-share-cards.mjs` for the link previews and destinations.

1. Compare shopper, maker and organizer screenshots on phone, tablet and desktop. Inspect the logo at actual header size, mid-transition, at rest and with reduced motion. Check focus, accessible names, wrapping, unread badges and layout stability.
2. Keep compatibility cases in `CommunityLoginTest`, `MemberAuthenticatorTest`, `MarketplaceOrderEmailRenderingTest`, `MakerAgreementTest`, `RefundRecoveryTest`, `HostedShopifyCheckoutTest`, `EvergroveChannelInstallationTest`, `AppearanceCalendarTest`, `FieldHqTest` and `ModernForestryAppTest`. Exercise `public-navigation`, `maker-invite`, `studio-stories` and `management` in `tests/e2e/marketplace/`.
3. Reconcile each remaining reference as visible copy, approved historic content, stable technical identity or a pending provider change. Check both actual domains after authorization. This source inventory alone establishes neither provider readiness nor a successful release.

<details>
<summary>Reproduce the baseline counts with Git and Python 3 from the repository root</summary>

The scan counts each path once and each matching line once per path. It checks name variants, encoded ampersands, initials, identifiers, named hosts and known visual filenames. Filters omit environment files, dependency trees, build outputs, minified files, production fixtures and generated QA records. The script reports counts only.

```python
from pathlib import Path
from collections import Counter,defaultdict
import re,subprocess
ref='f1ad1971587f94457b0f18c186316365908796bc'
def git(*args): return subprocess.check_output(['git',*args]).decode('utf-8','replace')
files=git('ls-tree','-r','--name-only',ref).splitlines()
exts={'.php','.js','.mjs','.jsx','.cjs','.ts','.tsx','.html','.css','.scss','.less','.webmanifest','.md','.markdown','.txt','.svg','.json','.swift','.pbxproj','.xcscheme','.toml','.yml','.yaml','.rb','.xml','.sh','.py','.ps1','.htm','.plist','.vue'}
exclude=re.compile(r'(^|/)(?:vendor|node_modules|dist|build|cache|storage|legacy-campus|docs/qa|fixtures\/production)(?:/|$)|\.min\.|(\.env\S*|package-lock.json|pnpm-lock.yaml|.*\.lock)$',re.I)
files=[f for f in files if Path(f).suffix.lower() in exts and not exclude.search(f)]
terms={
'Name':r'\bMarkets(?:\s+|(?:\s*)(?:&(?:amp;|#38;|#x26;)?)(?:\s*)|\s+and\s+)Makers\b',
'M&M':r'\bM&(?:amp;|#38;|#x26;)?M\b',
'Host':r'marketsandmakers\.(?:com|test|net|org|local|example)(?![a-z])|MARKETPLACE_VERIFIED_HOST',
'Identifier':r'markets(?:and|[_-](?:and[_-])?)makers(?!\.(?:com|test|net|org|local|example)|-(?:wordmark|mark|logo))',
'Visual':r'(?:markets-makers-(?:wordmark|mark)|markets-makers-logo|tent-opening|wordmark-email|between-saturdays|app-(?:192|512)\.png|(?:images/marketplace/)(?:app-(?:192|512)|[\w-]*\.webmanifest)|mm-public-invite|mm-worker\.js)',
}
patterns={k:re.compile(v,re.I) for k,v in terms.items()}
def area(f):
 if f.startswith(('tests/','scripts/qa/','.github/','native/markets-and-makers-ios/Tests/')):return 'Tests and QA'
 if f.endswith('.md'):return 'Documentation'
 if f.startswith('resources/views/marketplace/'):return 'Marketplace views'
 if f.startswith(('app/Mail/','resources/views/emails/','app/Jobs/')):return 'Messaging templates and dispatch'
 if f.startswith(('apps/markets-and-makers-channel/','native/')) or f=='shopify.app.toml':return 'External apps and native'
 if f.startswith(('resources/views/','config/','routes/')):return 'Other views, configuration and routes'
 if f.startswith(('resources/','public/')):return 'Web assets and PWA'
 if f.startswith('app/'):return 'Application logic'
 raise AssertionError(f)
data=defaultdict(lambda:defaultdict(set))
targets=set(files)
raw=git('grep','-n','-I','-E','-i','markets.{0,12}makers|M&(amp;|#38;|#x26;)?M|MARKETPLACE_VERIFIED_HOST|tent-opening|wordmark-email|between-saturdays|app-(192|512)\\.png|images/marketplace/(app-|[a-z-]*\\.webmanifest)|mm-public-invite|mm-worker\\.js',ref,'--',':!*.lock',':!*.map',':!*.min.js',':!*.min.css',':!*.sql',':!*.env*',':!vendor/**',':!node_modules/**',':!docs/qa/**',':!public/build/**',':!resources/legacy-campus/**')
for entry in raw.splitlines():
 parts=entry.split(':',3)
 if len(parts)!=4:continue
 _,f,n,t=parts
 if f not in targets:continue
 for term,pattern in patterns.items():
  if pattern.search(t):data[f][term].add(int(n))
counts=Counter(area(f) for f in data)
def stats():
 print(len(files),len(data),dict(counts))
 for a in sorted(counts):
  group=[f for f in data if area(f)==a]
  print(a, sum(len(set.union(*data[f].values())) for f in group),[sum(t in data[f] for f in group) for t in terms])
 print('Distinct',sum(len(set.union(*d.values())) for d in data.values()),[sum(k in d for d in data.values()) for k in terms])
 print('Views',sum(f.startswith('resources/views/marketplace/') for f in files))
stats()
```

</details>
