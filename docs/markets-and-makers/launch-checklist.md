# Markets & Makers launch checklist

December 21, 2026 · [Project guide](README.md) · [Daily review](https://app.theeverbranch.com/marketplace/operations/hq/pilot-checks) · [Launch controls](https://app.theeverbranch.com/marketplace/operations/launch)

**Next sale** · One invited shopper, one [$12 Modern Forestry wick trimmer](https://marketsandmakers.com/shop/goods/modern-forestry-nmeiji/candle-wick-trimmer), native card checkout and studio pickup at Suite 8. Discovery stays public. Keep checkout, automatic transfers and postage closed pending their own approvals.

### Inviting makers and organizers

Use the direct links in a message, or display the QR cards in person.

| Audience | Direct signup | QR card | First result |
|---|---|---|---|
| New maker | [Start a maker page](https://marketsandmakers.com/join/maker?via=invite) | [Maker card](https://marketsandmakers.com/invite) | Submit a shop for review and add a private product. |
| Organizer | [Set up a market](https://marketsandmakers.com/join/organizer?via=invite) | [Organizer card](https://marketsandmakers.com/invite/market) | Find an existing listing or propose a date. The team reviews access and publication separately. |

Use the listing’s own claim link for an existing Travelers Rest business. For a booth application, use the event’s **Apply** action and open the email in the same browser. A general signup or event QR scan does not submit an application, reserve a booth or grant ownership.

In a shared venue, allow up to 12 signup email requests per network and three link requests per inbox in ten minutes, including resends. Once verified, each member gets their own password and submission limits. The email link lasts 15 minutes. A manual maker draft can recover in the same tab and account for an hour. Consent, uploads and shop connections must be made explicitly.

Rehearse with local mail and isolated records. On both a phone and a desktop, follow the email in another browser, confirm, choose a password, submit each role’s form and reload the saved result. Check a mistyped password, a used link, a refreshed maker review and an unlisted market. Verify the review queue before inviting a group. Keep live provider delivery and payment checks separate.

### January 2027 announcement

[Announcement controls](https://app.theeverbranch.com/marketplace/operations/launch#announcement) show the early access state and signup count. On the owner's instruction to end early access, choose **Go live** in the January announcement section. **Restore early access** reverses it through January. The notice expires February 1 at midnight Eastern if left unattended.

For an authorized agent on the current production release, run `php artisan marketplace:announcement status`. Read the current revision N, then run `php artisan marketplace:announcement live --revision=N`. For a requested rollback use `early` and the new revision. A stale revision requires a fresh review. Recheck status and the guest homepage. In live mode the banner and signup dialog are absent and /early-access redirects home.

Only the announcement changes. Leave **Open checkout**, payouts, invites, taxes and messaging alone. The encrypted `mm_opening_email` operations are requests for one opening email, scoped to their campaign ID. Do not enroll them in newsletters or SMS. Launch email delivery needs separate approval and suppression checks.

### Return visits and advertising

[Private preview and acceptance](return-visits.md) · [Advertising review](advertising-review.md). Keep reward previews, sale terms, campaign approvals and subscriptions independent of the first pickup. The preview offers a next-order percentage first. Previously signed agreements remain in place. The managed ad pilot has no automatic charge. Check impression and click evidence separately from reported sales.

### Before the first charge

| Owner and action | Evidence that clears the check |
|---|---|
| State and owner · [MyDORWAY](https://mydorway.dor.sc.gov/) | The owner confirmed the state lookup returned **Valid** for Evergrove Software LLC, DBA Markets & Makers. December 19 was the requested opening date. The lookup does not display the issued effective date. |
| Platform · [Stripe Tax](https://dashboard.stripe.com/tax/locations) | After the reserve settles, use the existing state registration to activate South Carolina collection in Stripe. Verify a live quote for the trimmer at Suite 8 with zero shipping. Stripe returned no active South Carolina registration on December 22 at 4:46 p.m. EST. |
| Bank and platform · [Existing funding](https://dashboard.stripe.com/balance/overview) | Stripe reported $500 pending and $0 available in the dedicated refunds balance on December 22 at 4:46 p.m. EST. After settlement, verify $500 available using the [funds check](../operations/markets-and-makers-funds.md). Preserve the $400 gross cap and let the existing transfer settle. |
| Platform and Stripe · [Card pilot callbacks](../operations/markets-and-makers-connect.md#first-live-pilot) | Verify the dedicated marketplace destination against a genuine signed event and the stored sandbox payment evidence. The shared business destination has its own approval. |
| Platform · [Release](https://github.com/johncollinsgit/TimberLine/pull/874) and [private card settings](../operations/markets-and-makers-connect.md#private-card-pilot) | Require protected CI and automatic exact-revision deployment confirmation. Match web and worker settings. Enable manual capture only for the approved pilot with public admission closed. Confirm the shopper, maker, item, recipient, price and current stock. |
| Operator · [Seller review](https://app.theeverbranch.com/marketplace/operations/sellers?q=Modern%20Forestry#shop-1) and [Payments](https://app.theeverbranch.com/marketplace/operations?tab=payments&launch_review=1#launch-pilot-access) | Approve the saved pickup proof, merchant, tax, signed-in access and delivery for this exact scope. Reject guests, other buyers, other goods, event dates and shipping. Confirm the invitation before admitting the single pickup. |

### Evidence to reuse

- **Store and seller.** [#873 deployed](https://github.com/johncollinsgit/TimberLine/actions/runs/50734919888). Maker agreement, rights, approved listing, invited shopper and saved Test pickup verified. The dedicated US platform supports cards and transfers with manual platform payouts. The only approved maker matches its active Stripe recipient. Leave Evergrove and Everbranch billing separate.
- **Inventory.** Use the reviewed Shopify retail installation and location for inventory only. Last read was 15 units. Exclude the six mirrored units. Recheck availability at checkout. [Reservation tests](../../tests/Feature/Marketplace/ShopifyStudioReservationsTest.php) cover one hold, lost responses, release and competing buyers.
- **Checkout and collection.** The [studio test](../../tests/Feature/Marketplace/NativeMarketplaceTest.php) follows the last unit through a 15-minute stock hold, a 30-minute card cancellation window, capture, rejected pickup code, one collection, one statement and simulated bank reconciliation. The $0.84 fixture tax is fictional. Separate Stripe sandbox authorizations covered cancellation with zero capture and a full refund.
- **Maker earnings.** The accepted standard terms on this item give $12 less $1.20 commission and $0.61 processing, or **$10.19**. Honor the signed order snapshot. The [settlement tests](../../tests/Feature/Marketplace/MakerSettlementsTest.php) cover per-sale holds and deposit attribution. The dedicated sandbox separately matched one $217.25 transfer on a $250 example to a recipient credit and statement. Bank arrival remains unconfirmed.
- **Messages.** The branded receipt preview and reply reached the intended inboxes. [Order email tests](../../tests/Feature/Marketplace/OrderUpdateEmailsTest.php) cover retries, stale ready notices and delivery events. Automatic delivery for a paid order still needs proof.

### The invited order

1. **Shopper and operator** · Match a single deduction, card authorization and capture, tax, [private receipt](https://marketsandmakers.com/account/orders) and automatic email. Confirm the reply lands in the original conversation. Keep refunds and recovery available during a pause.
2. **Maker** · Use [Orders](https://marketsandmakers.com/maker/1?tab=orders) to mark ready. Check the notice and directions, then confirm the code once. Match the order to [Earnings](https://marketsandmakers.com/maker/1?tab=earnings).
3. **Finance** · Reconcile cash, fees, tax and maker credit. Transfers require separate approval and fulfillment. Before the first confirmed deposit, hold each sale for 14 days from payment. Thereafter release on banking day three after payment or upon fulfillment, whichever is later. Match the destination payment to a paid automatic bank batch before calling it deposited.

### Independent work

- **Shipping** · Preserve [draft #854](https://github.com/johncollinsgit/TimberLine/pull/854), which includes #852. Integrate once after #874. Keep the original shipment, rate, account and review holds. [Provider evidence](https://github.com/johncollinsgit/TimberLine/blob/742c8387637c88a9e5e1095393b843df71bbec3c/docs/operations/markets-and-makers-shipping.md) includes two USPS purchases. Confirm original void credits. Keep FedEx on hold under [EasyPost 655094](https://support.easypost.com/hc/en-us/requests/655094).
- **Shopify** · [Submitted for review](../operations/Markets-and-Makers-submission-checklist.md). Await app and protected data decisions. Prove the production channel install, commission and reversal separately. Shop Pay needs an eligible development store. Apple Pay and Google Pay still need real devices.
- **Markets** · Preserve Travelers Rest claims, saved maker details and event-specific application questions. Require confirmed attendance and pickup before preorders. The maker deadline is when final quantities are needed. Test Square booth invoices and reminder delivery separately.
- **Later** · Keep SMS off pending A2P approval, number transfer and delivery proof. Retain iPhone signing and TestFlight, trademark filing, boosts and other paid programs in separate queues.

Keep the watercolor landscape, compact two-column phone discovery and clear touch actions. Record redacted references in [pilot review](pilot-review.md). Keep private data, credentials and raw provider evidence outside Git.

## Earlier discovery and pilot evidence

| Work | Evidence | Before expansion |
|---|---|---|
| Black Clips and discovery grids | **Deployed** in 6308d00b. Direct clip, Play all and menu requests return the black viewer for iPhone Safari. Both checkout switches were off. | Verify a physical iPhone Home Screen launch, swipe momentum, interruptions and Back on a slow connection. |
| Market squares, banner and compact menu | **Implemented** in the next change. The two-column phone grid shows name and date. Map and stop actions live behind the three dots. | Verify the release revision and live phone layout. |
| Owner pricing and agreements | **Tested locally** for access, stale submissions, version restoration, separate processing, preserved historical terms and billing exceptions. | Confirm provider settlement, real money movement and partial refunds separately. |
| Organizer desk | **Tested locally** with editable layouts, duplicate and stale edits, check-in, recurring date submissions, persistent conversations and revocation. | Rehearse weather changes, reminders and outside vendor paperwork at one actual market. |
| Booth payments | **Tested with HTTP doubles**. 100 equal $100 booths leave $75 and allocate $175 across 100 credits. | Prove provider authorization, settlement and credit delivery. Sandbox-only refund work needs review. Organizer, split and offline charges stay uncollected. |
| Wholesale | **Tested privately** for invitations, quotes, pricing and practice orders. | Obtain written brand, cost and freight authority before taking Stave & Rise orders. Build supplier dispatch, returns, payment and tracking proof. |
| Promotion and membership | **Implemented** for inquiry pricing, trial terms and cost estimates. | Delivery guarantees, credits, billing and sponsored consent need independent validation. |
| iPhone | **Implemented** guest API and SwiftUI source. | Build in Xcode, verify actual devices and Universal Links before distributing. |

The table above records the December 13 discovery review. Use the current pickup controls above for payment decisions. Keep podcast work and vendor materials on the media checklist.

## Accounts & trust

| Area | Done in code | Not done or still to prove |
|---|---|---|
| **Accounts and recovery** · Creative pilot | Email sign-in, customer accounts and a separate maker identity exist. | Test first sign-in, expired links, account recovery and sign-out on two real phones. Verify Google returns to Markets & Makers for both new and existing accounts. |
| **Shop access** · Creative pilot | The maker workspace has a shop chooser, profile links and role checks. | Walk a multi-shop owner through first selection, return, switching shops and losing access. Check that order and bank details stay private. |
| **Membership rules** · Creative pilot | The maker promise and content rights confirmation have recorded versions. | Confirm every entry point requires the current promise. Assign a reviewer and document warnings, appeals, suspension and reinstatement. |
| **Customer privacy** · Regional rollout | Optional profiles, friendship, blocking, circles and private order history exist. | Test account export, deletion and retention, hidden profiles, blocked users and children’s content. Review consent and platform terms before opening broadly. |
| **Business verification** · Creative pilot | HQ controls approval and organizer claims. Public directory information is separate from ownership. | Verify a real claim and a duplicate claimant. Confirm no one can edit someone else’s venue, products or payout information. |

## Community & discovery

| Area | Done in code | Not done or still to prove |
|---|---|---|
| **Maker storefronts** · Creative pilot | Photos, story, products, markets, visitor view, follows, sharing and posts are built. | Review a complete and an empty profile on real phones. Check that a clip leads to the right maker, variant and upcoming dates. |
| **Feed and galleries** · Creative pilot | The branch adds continuous loading, return to post, occasional invitations and swipe or zoom galleries. | Test slow data, a large gallery, failed media, keyboard navigation, readable captions and return after sharing. |
| **Community connections** · Creative pilot | Follows, favorites, circles, customer contributions, public favorites by choice and a market passport exist. | Recruit local contributors and confirm new shoppers see current, relevant content without disclosing private activity. |
| **Conversations** · Creative pilot | A following shopper can ask about a specific Shopify option. Local checks cover owner access, retries, replies, direct notification links and blocks in both directions. | Verify abuse reporting, delivery and unread counts on live devices. Group conversations and attachments are separate work. |
| **Reporting and support** · Creative pilot | Post, profile and video reports, operator review and a support inbox exist. | Rehearse harassment, scams, political posts, stolen media and unsafe listings. Assign people to review, respond, remove, restore and handle appeals. |
| **Notifications** · Creative pilot | In-app notices, reminders and preference controls exist. | Verify email delivery, retries, duplicate suppression, opt-out and time zones on real devices. Test any promised push behavior separately. |
| **Search and shopping** · Regional rollout | Browse products, makers, categories, market dates and saved items. Find a maker again from a receipt. | Run real searches for names, scents and places, including no results, sold-out items and missing photos. Check deep links and accessibility. |

## Video & live

| Area | Done in code | Not done or still to prove |
|---|---|---|
| **Clips and Watch** · Creative pilot | Public playback, vertical Clips and long video pages exist. The branch adds a compact theater, shelves and consistent social controls. | Verify published media, captions, shared links and product tags on a physical iPhone and Android phone. Keep private films out of all public surfaces. |
| **Studio** · Creative pilot | Owners can upload in chunks, trim, select thumbnails, tag items, caption, schedule and submit. New approved pilots get reviewed access. | Test an actual phone recording, network interruption, resumed upload, unsupported files and worker failure through publication and withdrawal. |
| **Review and trust** · Creative pilot | The default is human review. HQ can explicitly grant and revoke direct publishing. | Use a second tester to verify re-edits, revoked access, scheduled changes, rights complaints and removal of every public copy. |
| **Playback metrics** · Regional rollout | Edition-specific comments and likes exist. Native plays are deduplicated. Watch Later and history are browser-local. | Check view integrity, moderation and engagement attribution. Cross-device library sync and deeper retention reporting are unfinished. |
| **Imported videos** · Later | Mapped YouTube metadata can preserve original dates. Private originals and rendered versions are separate. | Provide original files for native playback. Confirm quality ladders and playback under load. Native 4K delivery is outside the current renderer. |
| **Live broadcasts** · Later | Provider integrations and a public live directory exist for invited hosts. | Prove go-live and end-of-stream on a real provider. In-page live shopping, live chat, scheduling and a synchronized live cart remain separate work. |

## Maker setup & catalog

| Area | Done in code | Not done or still to prove |
|---|---|---|
| **Guided onboarding** · Creative pilot | Profile only, Shopify, Markets & Makers or both fit in one compact picker. Shop setup points approved makers to the next incomplete step using the saved catalog, agreement, delivery, payout and test records. | Test signup to approval without staff help. Saved steps persist. Unsubmitted measurements resume in the same tab only. Cross-device draft recovery remains open. |
| **Product import** · All paid orders | Selective Shopify catalog and CSV import, site-assisted import and Everbranch connections exist. Product and variant identifiers, images, pricing and available measurements can be carried in. | Connect a test store and compare every selected SKU, weight, image, price and stock count. Missing box dimensions require maker confirmation. Public pages alone cannot establish stock or shipping rules. |
| **Variants and availability** · All paid orders | Makers can select, edit and exclude options, assign packages in bulk and maintain dedicated inventory. | Test a live resync, delete and restore, sold-out sizes, stale changes and simultaneous last-item purchases. Review duplicate-looking product names and size/scent grouping on real catalogs. |
| **Sales channel separation** · All paid orders | Native studio pickup uses Shopify inventory only. Hosted Shopify checkout stays in a separate group. | Test two hosted shops, a mixed bag, returns to the bag and two receipts without duplicate attempts. |
| **Other stores** · Later | Wix and Squarespace have controlled order handoff paths with test fixtures. | Verify each actual provider connection and its inventory, tracking, cancellation, tax and refund behavior before advertising full synchronization. |
| **Maker launch controls** · All paid orders | Per-method checks, versioned submissions and independent HQ verification are implemented. Changing relevant configuration invalidates proof. | Verify the correct method is enabled and that unready products remain discoverable without a working purchase action. Test pausing one maker independently. |

## Markets & organizers

| Area | Done in code | Not done or still to prove |
|---|---|---|
| **Discovery map** · Regional rollout | Date and maker filters, area search, clustered markers, distance choices and an optional Google place search are built. Directory fallback remains. | Maps and Places are configured. Verify real address lookup, location permission denial, quota failure and results around state lines. Provider behavior was simulated. |
| **Venue and booth maps** · Pickup | Approved organizers can move venue pins. Significant moves can require HQ review. Vendor booth placement has its own editor. | Verify a real venue entrance and booth layout. Rehearse vendor reassignment, an address correction and moving a paid event. Confirm affected buyers and vendors are notified. |
| **Attendance and applications** · Pickup | A market can list dates without taking applications. Maker planning and organizer confirmation are distinct. Invitations and application workflows exist. | Run a real organizer through forms, outside vendors, waitlists, duplicate applications, acceptance, deadline changes, withdrawal and cancellation. |
| **Vendor billing** · Regional rollout | Organizer-directed Square payments, fee holds, paperwork tracking and reminders have implementation paths. | Use an organizer test account to verify an external invitation, paid reservation, expired hold, pending verification, refund, register reconciliation and reminders. |
| **Team communication** · Later | Persistent organizer, all-vendor and private linked-shop rooms include replies, pins, reactions, attachments and read markers. | Validate on independent phones. Outside vendors still use private offers. Complete mentions, delivery notifications, blocking and full-history search. |
| **On-site payments and benefits** · Regional rollout | Verified booth sales, passport perks, transaction records, cash closeout and separate central-token and direct EBT entries exist. | Reconcile an actual market day. Separate sales, cash, benefits and incentives. Tracking records alone do not authorize or process EBT payments. |

## Checkout & your money

| Area | Done in code | Not done or still to prove |
|---|---|---|
| **Hosted Shopify fees** · Shopify | The storefront can send a buyer to the maker’s Shopify checkout. Accepted commission terms, metered billing checks and an HQ receipt trail are implemented. | Complete installation, billing consent and a paid order. Match the usage charge to the merchant invoice and actual Partner payout. Prove a reversal. A cart, approval or submitted fee is insufficient. |
| **Marketplace payments** · Native checkout | Native checkout reserves stock, verifies payment and records tax and order history. | Complete the invited order checks above. Prove live capture, any required refund and bank reconciliation before expanding. |
| **Maker earnings** · Native checkout | Per-line terms, statement detail, CSV export and automatic transfer controls are implemented. | Match each maker’s sales, fees, adjustments, payment and bank transfer. Preserve the first-deposit hold. |
| **Financial failures** · All paid orders | Duplicate callback protection, review holds, reservation checks and dispute paths exist. | Test timeouts before and after payment, ambiguous sessions, a lost dispute, an out-of-order webhook and a refund after settlement. Reconcile both inventory and money. |
| **Wallet choices** · Later | Shop Pay and PayPal have their own gated paths. Shop Pay is not the same as Shopify channel billing. | Confirm the exact merchant and domain and test authorizations, capture, tax, refund and settlement for each. Keep unverified wallets off. |
| **HQ reporting** · All paid orders | Sales, seller balances, commissions, postage review, unresolved items and estimated contribution have views. | Reconcile cash to bank and provider statements. Separate tax, shipping, maker liabilities, sponsor funding, reversals and unpaid fees from earned income. Full profit after overhead remains open. |

## Fulfillment & service

| Area | Done in code | Not done or still to prove |
|---|---|---|
| **Customer orders** · All paid orders | Private receipts join available website, store and verified booth purchases. Linked makers and markets are shown when recorded. | Test guest recovery, account matching, mixed delivery, split refunds and missing event information. Confirm a different shopper cannot retrieve the order. |
| **Market pickup** · Pickup | The bag supports shipping, separate markets and one shared pickup. Variant prep time limits dates. Terms, reminders and handoff codes are built. | Run one attended pickup and one missed pickup through expiry. Test no-show terms, maker absence, weather cancellation, alternative offers, refund and inspected restock separately. |
| **Organizer earnings** · Pickup | A confirmed pickup can earn a capped organizer share. Reversal and statement paths exist. | Verify one handoff and its reversal against marketplace margin. A duplicate scan must never create another payment. |
| **Packing** · Shipping | Ship-from, return address, processing time, weight, dimensions, package presets, capacity, fragile and separate-packing settings exist. | Physically pack a candle, a fragile order and mixed sizes. Confirm carrier weight and dimensions with packaging included. Oversized carts must split safely. |
| **Carrier rates** · Shipping | In the shipping draft, USPS Ground Advantage ($6.83) and Priority Mail ($9.96) matched the quoted price and postage fee in sandbox. | Compare rates across ZIP codes and verify stale quotes, bad addresses and outages. Keep pickup available independently. |
| **Labels and tracking** · Shipping | Both USPS tests returned PDFs and tracking, with one purchase per shipment across two attempts. Both FedEx selected rates exceeded their quotes. Voids were submitted. | Confirm credits on the original cases and resolve the FedEx discrepancy. Verify printing, scans, tracking notifications and delivery before live use. |
| **Postage accounting** · Shipping | Shipping credits, actual costs, adjustments and negative-balance holds exist. | Match a carrier invoice, surcharge and void refund exactly once. Prove that a deficit pauses new labels until the balance is recovered. |
| **Returns and refunds** · All paid orders | Item and shipping-only refunds, statement adjustments and inspected restocking have separate paths. | Verify a partial cancellation with a label, the independent label void and shipping-only refund against provider records. |

## Growth & operations

| Area | Done in code | Not done or still to prove |
|---|---|---|
| **App and QR onboarding** · Creative pilot | Installable web app paths, role-specific entry points, QR invitations and sample workspaces exist. | Scan physical signs with iOS and Android. Verify install, login return, camera, deep links, refresh and role visibility outside browser emulation. Native store apps are future scope. |
| **Rewards and promotions** · Later | Maker rewards, sponsor perks, separate roundup and offer preferences and ad inquiries exist. | Test sponsor funding, limits, refunds, labeling, consent and unsubscribe. Confirm payments and fulfillment reporting before selling promotions. |
| **Subscription and event revenue** · Later | The organizer pilot has a price estimate and an Everbranch benefit. Maker Plus has gated content. | Decide how to invoice paid events and subscriptions and prove collections. Count only settled subscription or event revenue. |
| **Security and release** · Creative pilot | There are permission checks, audit records, feature switches, fixtures and automated tests. | Review access controls, secrets, session boundaries, upload abuse, backups and restore. Verify the exact deployed build, migrations, cache and independent rollback with payments closed. |
| **Daily operations** · All paid orders | Scheduled reconciliation, reminders, media work and tracking jobs have code paths. | Verify queue capacity, alerts and retries with responsible staff. Assign daily exception review, refund handling and incident response. Run restore and outage exercises. |
| **Regional launch** · Regional rollout | Market pages, creator profiles and an initial video catalog give the pilot content. | Run a small supervised cohort, check phone accessibility and performance, measure failed imports and abandoned checkouts, then expand to more sellers after clean reconciliation. |
