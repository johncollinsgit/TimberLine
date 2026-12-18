# Markets & Makers launch checklist

December 13, 2026 · [Project guide](README.md) · [Live discovery release](https://github.com/johncollinsgit/TimberLine/pull/820)

**Invite a small group to try profiles, posts and video under supervision. Keep paid checkout closed.** The next financial milestone is a fulfilled order that ties the buyer’s payment to the maker’s earnings, the marketplace’s cash and any shipping cost.

**What was live at inspection** — four approved makers with Studio invitations, 52 public Shorts, 11 long videos and 59 geolocated market dates. The inspection found no approved native listings, connected Shopify installations, pickup locations or paid marketplace orders. Payment acceptance and payouts were unavailable. Recheck these counts and account states after deployment.

**How to read this list** — Done means implemented in the reviewed code, including pilot changes awaiting their own release. The last column names the remaining test, operating process or missing feature. Verification depends on the maker’s channel. A pickup seller doesn’t need a shipping test. A profile-only maker doesn’t need a payment account. The sequence is a recommendation, not a new requirement for sellers.

**First sale** — pick one route. For an existing Shopify store, prove Shopify collected and disbursed the fee. For marketplace checkout, prove a card payment, one maker statement and the corresponding bank transfers. In either case, rehearse a refund. Expand to shared carts and shipping only after confirming those paths separately.

## Current release evidence

| Work | Evidence | Before expansion |
|---|---|---|
| Black Shorts and discovery grids | **Deployed** in 6308d00b. Direct clip, Play all and menu requests return the black viewer for iPhone Safari. Both checkout switches were off. | Verify a physical iPhone Home Screen launch, swipe momentum, interruptions and Back on a slow connection. |
| Market squares, banner and compact menu | **Implemented** in the next change. The two-column phone grid shows name and date. Map and stop actions live behind the three dots. | Verify the release revision and live phone layout. |
| Owner pricing and agreements | **Tested locally** for access, stale submissions, version restoration, separate processing, preserved historical terms and billing exceptions. | Confirm provider settlement, real money movement and partial refunds separately. |
| Organizer desk | **Tested locally** with editable layouts, duplicate and stale edits, check-in, recurring date submissions, persistent conversations and revocation. | Rehearse weather changes, reminders and outside vendor paperwork at one actual market. |
| Booth payments | **Tested with HTTP doubles**. 100 equal $100 booths leave $75 and allocate $175 across 100 credits. | Prove provider authorization, settlement and credit delivery. Sandbox-only refund work needs review. Organizer, split and offline charges stay uncollected. |
| Wholesale | **Tested privately** for invitations, quotes, pricing and practice orders. | Obtain written brand, cost and freight authority before taking Stave & Rise orders. Build supplier dispatch, returns, payment and tracking proof. |
| Promotion and membership | **Implemented** for inquiry pricing, trial terms and cost estimates. | Delivery guarantees, credits, billing and sponsored consent need independent validation. |
| iPhone | **Implemented** guest API and SwiftUI source. | Build in Xcode, verify actual devices and Universal Links before distributing. |

No program in this change is financially verified. Automatic supplier orders, card charges, commission activation, label purchasing and ad buying remain outside this release. Advanced global shipping, moderation, discovery and notification settings still need implementation. Keep podcast work and the vendor guide on the separate media checklist.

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
| **Maker storefronts** · Creative pilot | Photos, story, products, markets, visitor view, follows, sharing and posts are built. | Review a complete and an empty profile on real phones. Check that a Short leads to the right maker, variant and upcoming dates. |
| **Feed and galleries** · Creative pilot | The branch adds continuous loading, return to post, occasional invitations and swipe or zoom galleries. | Test slow data, a large gallery, failed media, keyboard navigation, readable captions and return after sharing. |
| **Community connections** · Creative pilot | Follows, favorites, circles, customer contributions, public favorites by choice and a market passport exist. | Recruit local contributors and confirm new shoppers see current, relevant content without disclosing private activity. |
| **Conversations** · Creative pilot | A following shopper can open a private text thread. The maker can reply and either side can stop. | Validate cross-account isolation, blocking, abuse reports, delivery and unread counts. Group conversations and attachments are separate work. |
| **Reporting and support** · Creative pilot | Post, profile and video reports, operator review and a support inbox exist. | Rehearse harassment, scams, political posts, stolen media and unsafe listings. Assign people to review, respond, remove, restore and handle appeals. |
| **Notifications** · Creative pilot | In-app notices, reminders and preference controls exist. | Verify email delivery, retries, duplicate suppression, opt-out and time zones on real devices. Test any promised push behavior separately. |
| **Search and shopping** · Regional rollout | Browse products, makers, categories, market dates and saved items. Find a maker again from a receipt. | Run real searches for names, scents and places, including no results, sold-out items and missing photos. Check deep links and accessibility. |

## Video & live

| Area | Done in code | Not done or still to prove |
|---|---|---|
| **Shorts and Watch** · Creative pilot | Public playback, vertical Shorts and long video pages exist. The branch adds a compact theater, shelves and consistent social controls. | Verify published media, captions, shared links and product tags on a physical iPhone and Android phone. Keep private films out of all public surfaces. |
| **Studio** · Creative pilot | Owners can upload in chunks, trim, select thumbnails, tag items, caption, schedule and submit. New approved pilots get reviewed access. | Test an actual phone recording, network interruption, resumed upload, unsupported files and worker failure through publication and withdrawal. |
| **Review and trust** · Creative pilot | The default is human review. HQ can explicitly grant and revoke direct publishing. | Use a second tester to verify re-edits, revoked access, scheduled changes, rights complaints and removal of every public copy. |
| **Playback metrics** · Regional rollout | Edition-specific comments and likes exist. Native plays are deduplicated. Watch Later and history are browser-local. | Check view integrity, moderation and engagement attribution. Cross-device library sync and deeper retention reporting are unfinished. |
| **Imported videos** · Later | Mapped YouTube metadata can preserve original dates. Private originals and rendered versions are separate. | Provide original files for native playback. Confirm quality ladders and playback under load. Native 4K delivery is outside the current renderer. |
| **Live broadcasts** · Later | Provider integrations and a public live directory exist for invited hosts. | Prove go-live and end-of-stream on a real provider. In-page live shopping, live chat, scheduling and a synchronized live cart remain separate work. |

## Maker setup & catalog

| Area | Done in code | Not done or still to prove |
|---|---|---|
| **Guided onboarding** · Creative pilot | Profile only, Shopify, Markets & Makers or both fit in one compact picker. A soap shop demo and a setup checklist are linked. | Test signup to approval without staff help. Saved steps persist. Unsubmitted measurements resume in the same tab only. Cross-device draft recovery remains open. |
| **Product import** · All paid orders | Selective Shopify catalog and CSV import, site-assisted import and Everbranch connections exist. Product and variant identifiers, images, pricing and available measurements can be carried in. | Connect a test store and compare every selected SKU, weight, image, price and stock count. Missing box dimensions require maker confirmation. Public pages alone cannot establish stock or shipping rules. |
| **Variants and availability** · All paid orders | Makers can select, edit and exclude options, assign packages in bulk and maintain dedicated inventory. | Test a live resync, delete and restore, sold-out sizes, stale changes and simultaneous last-item purchases. Review duplicate-looking product names and size/scent grouping on real catalogs. |
| **Sales channel separation** · All paid orders | Shopify is the default for connected stores. The marketplace path uses dedicated stock. Both can be offered with separate checkout groups. | Verify no unit is promised by both systems. Test two hosted shops, a mixed bag, returns to the bag and two receipts without duplicate attempts. |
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
| **Marketplace payments** · Native checkout | Native checkout has reservation, payment and order records, tax handling and separate provider controls. | Complete merchant verification and tax setup. Prove an authorized end-to-end capture, refund and bank payout. The inspection found payments and payouts unavailable. |
| **Maker earnings** · Native checkout | Per-line fee snapshots, negotiated rates, maker balances, statement review and recorded payment references exist. | Match one shared order to each maker, processor fee, shipping credit, payment and bank transfer. Settle manually until a separate automated payout process is proven. |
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
| **Carrier rates** · Shipping | Eligible makers can test USPS Ground Advantage and Priority Mail through EasyPost with checkout off. Packages and rates are scoped by maker and carrier account. Shopify stays separate. | Use the funded account to compare actual rates at several ZIP codes and verify stale quotes, bad addresses and outages. Ensure pickup still works when shipping fails. |
| **Labels and tracking** · Shipping | The USPS sandbox returned a private printable PDF and tracking, reused the label on retry and accepted a void request. Refund confirmation and delivery transitions have automated coverage. | With explicit postage approval, print a live label on thermal and standard paper. Confirm scan, tracking, notification, delivery, approved void and a duplicate buy attempt with the carrier. |
| **Postage accounting** · Shipping | Shipping credits, actual costs, adjustments and negative-balance holds exist. | Match a carrier invoice, surcharge and void refund exactly once. Prove that a deficit pauses new labels until the balance is recovered. |
| **Returns and refunds** · All paid orders | Requests, item refunds, statement adjustments and inspected restocking are separate paths. | Rehearse partial cancellation after label purchase and confirm the label is handled separately. Define and test a shipping-only refund process before relying on one. |

## Growth & operations

| Area | Done in code | Not done or still to prove |
|---|---|---|
| **App and QR onboarding** · Creative pilot | Installable web app paths, role-specific entry points, QR invitations and sample workspaces exist. | Scan physical signs with iOS and Android. Verify install, login return, camera, deep links, refresh and role visibility outside browser emulation. Native store apps are future scope. |
| **Rewards and promotions** · Later | Maker rewards, sponsor perks, separate roundup and offer preferences and ad inquiries exist. | Test sponsor funding, limits, refunds, labeling, consent and unsubscribe. Confirm payments and fulfillment reporting before selling promotions. |
| **Subscription and event revenue** · Later | The organizer pilot has a price estimate and an Everbranch benefit. Maker Plus has gated content. | Decide how to invoice paid events and subscriptions and prove collections. An estimate, free trial or ad inquiry is not collected revenue. |
| **Security and release** · Creative pilot | There are permission checks, audit records, feature switches, fixtures and automated tests. | Review access controls, secrets, session boundaries, upload abuse, backups and restore. Verify the exact deployed build, migrations, cache and independent rollback with payments closed. |
| **Daily operations** · All paid orders | Scheduled reconciliation, reminders, media work and tracking jobs have code paths. | Verify queue capacity, alerts and retries with responsible staff. Assign daily exception review, refund handling and incident response. Run restore and outage exercises. |
| **Regional launch** · Regional rollout | Market pages, creator profiles and an initial video catalog give the pilot content. | Run a small supervised cohort, check phone accessibility and performance, measure failed imports and abandoned checkouts, then expand to more sellers after clean reconciliation. |
