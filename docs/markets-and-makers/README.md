# Markets & Makers

**Show, don’t tell.** Use the actual shop, market date, saved answer, price or status to communicate what matters. On a narrow screen, read the headings and actions once and cut any sentence that repeats them. Keep costs, consent, exceptions and error recovery clear at the decision point. Put occasional help behind a relevant control.

[Maker Dashboard and private market applications](maker-dashboard-applications.md)

[Owner dashboard, sales trends, regional map and alerts](night-watch.md)

[Squarespace signup, product import and two-way stock](../operations/marketplace-squarespace.md) · Provider clearance and test-shop acceptance pending

[Running an event series, vendor discussions and cancelled pickups](event-operations.md)

**Seller pilot guide · December 14, 2026** · [Done and outstanding by area](launch-checklist.md) · [HQ pilot checks](pilot-review.md) · [Home release](https://github.com/johncollinsgit/TimberLine/pull/826)

The site connects people with local makers through public profiles, market dates, conversations, videos and shopping. Public discovery, Studio access, paid orders, carrier labels and organizer billing have separate switches. Allow creative participation while payment options are closed.

The checklist distinguishes the production inspection from local development. This guide supersedes older rollout assumptions for seller approval, pickup, carrier quotes and Studio. Use the [operations manual](../operations/markets-and-makers.md) for detailed commands and existing deployment controls. Never copy secrets, real address data or banking evidence into this guide.

See [Maker & Basket design and transition](maker-and-basket.md), [Posting from a phone](home-and-stories.md#posts-from-a-phone), [Return visits and maker offers](return-visits.md) and [M&M Advertising, signup and measurement](advertising-review.md).

The [optional return study](return-visits.md#return-visits-in-hq) uses the marketplace identity, signed-in visit days, public video discussions and existing scoped orders. The HQ report is operator-only. This change creates no retail customer, provider enrollment or cross-tenant profile link.

The marketplace identity owns private saves, follows and video alert preferences. Public comment attribution uses the existing authorized actor and moderation record. An active owner membership scopes each maker inquiry, approval and report. Session counters for an ad never create a customer record. Commerce retains each originating shop and order line, rate agreement and provider. Linked retail customers continue to use the tenant’s canonical profile and existing source checks. No cross-shop identity merge, retail rewards write, birthday change or provider cutover occurs here.

## Founder welcome

[John’s welcome](https://marketsandmakers.com/watch/97#clip-97) is a public Clip. `MakerWelcome` checks the approved maker, revision, storage and active brand before showing the film on `/sell`, `/join/maker` or the directory invitation. The signup player opens in place. Invitations link to the public player and keep their claim link separate. Sending invitations remains a separate action.

The founder’s public Community post uses `format=welcome` and `video_ref=97:1`. The author must still own the shop. The profile uses the ordinary pinned post control and follows post visibility. When replacing the film, review the new edition, update the reference in the service and post together, and check the poster, both mobile qualities and signup playback. Run `MakerWelcomeTest` and check signup with the network slowed.

## Start a pilot

1. Invite three to five makers to try a profile and a post. Have one person unfamiliar with the product start at the QR code, choose a shop and return through Google and email on a physical phone. Verify the maker promise, account boundaries, moderation and a genuine Studio upload.
2. Pick one channel and one delivery method for the first commerce rehearsal. Use independent test credentials and a disposable catalog. Compare the checkout, fulfillment record, maker statement, commission and refund against the provider, with no public sales enabled.
3. Use HQ **Seller readiness** to match the rehearsal reference to the method. A passing automated check alone is insufficient. Approve or pause each participating maker and method separately. Open global payment controls only after merchant, tax, support, callback and payout verification. Never mark an unverified carrier or wallet live.
4. With authorization, make a supervised paid purchase, fulfill it, trace the money to the bank and handle a return. Before a larger regional beta, reconcile a full market day including cancellations, held transactions and damaged shipments. Start with 20–30 sellers only after the first cohort is stable.

## Workflows

### Choosing Home

Use **Switch** or [Choose your Home](https://marketsandmakers.com/account/home). Select a shop, Organizer, or Shopper. The logo, Home links and ordinary return sign-in take you there. Community stays available from both dashboards. The public [landing page](home-and-stories.md) and direct links to orders, invitations, search results and Clips still open their own destinations.

The choice lasts up to a year in this browser, separately for each member. Only an explicit switch saves it. A new browser uses the member's valid sign-in preference and asks which shop to use if necessary. **Open once** leaves Home unchanged. `MemberHome` resolves active ownership and approved organizer access on each request. The encrypted, host-only cookie grants no access. Unavailable workspace links preserve the denial and offer a fresh selection or sign-in.

* **Maker** opens the selected shop. Review orders opens its packing list for the relevant market or its open orders. Deadlines, customer replies, setup and unfinished product selection use the underlying records. The seven-day summary belongs to this shop.
* **Organizer** opens **All events**. Current work and dated deadlines can outrank an earlier event. **View balances** opens that event's unpaid vendor records. **Change date** limits the queue. **All events** clears it. The date on the tool heading identifies the event those tools manage. History remains available through **Past dates**.
* **Shopper** opens Community. Switching to Shopper leaves shop access and shopping history intact.

For regression coverage run `MemberHomeTest`, `MakerHomeTest`, `MakerBasketDashboardTest`, `OrganizerBasketDashboardTest` and `MarketManagementTest`. Use the marketplace console fixtures in the workspace CI job for `tests/e2e/marketplace/member-home.spec.ts`. Independently exercise two sessions on an isolated installation. Select a maker shop on one and Shopper on the other, open Watch, tap the logo, then switch shops and reopen an order from the first shop. Home must keep the second selection. Put an overdue fee on date 12, clear it, and confirm that the next task opens the right date. Revoke the original memberships and reopen the old actions. Verify the controls and denied states on phone and desktop before release.

| Who | Start here | Boundaries |
|---|---|---|
| Customer | Community, Watch, Shop Online, Markets, My Orders | Discover and save before purchasing. Receipts and pickup codes are private. Purchases do not opt a buyer into sponsored offers. |
| Maker | Shop setup at `/maker/{id}/launch`, then Products, Pickup & shipping and Studio | Owner chooses profile only, Shopify, marketplace or both. Choose a method, accept applicable terms, complete its checks, preview and submit. Only HQ verifies. |
| Organizer | Approved organizer workspace, event details, applications and venue | Directory-only markets can opt out of applications. A maker’s planned visit does not confirm a vendor space or constitute a pickup offer. Staff confirm organizer claims. |
| Operator | Everbranch HQ, `/marketplace/operations/sellers`, Orders, Watch review, support | Review each seller, proof, unresolved payments, label deficits and content separately. Do not enable commerce to fix a visibility issue. |

Shop setup saves committed steps server-side. Selected measurements and choices can survive a same-tab reload. Addresses, stock, bank details and approvals are excluded from browser drafts. A changed setup can require another rehearsal. Use `MARKETPLACE_SELLER_CHECKS=true` in nonproduction to exercise the gates. Production enforces them independently.

### Market directory and invitations

- **Sign in** with the person icon in the guest header or the button on the Join page. The organizer path carries a selected market through sign-in.
- **Find a market** shows one compact row per date. Use the date picker, search, area or radius and switch between List and Map. The menu offers directions, trip planning and Show on map for pinned events. A shared pin lists each event at that location. Dates without coordinates remain in the list.
- **Claim this market** opens one request for all posted Travelers Rest dates. We use an explicit market key in the venue configuration. A shared name or address cannot combine unrelated organizers. Other events keep individual review until a market is explicitly grouped.
- **Owner review** shows the exact list, including earlier events and vendor records. Check authority over the entire market before granting access. The application verifies the date snapshot again at approval. An added date needs new review. A moved or withdrawn date requires a fresh request. Revocation removes the assignments from this grant and preserves independent approvals. Roster editing remains a separate access decision.
- **Organizer notifications** reach active owners of approved shops in their Markets & Makers inbox after verification. Posting a request sends nothing. Repeated approvals for that organizer and market do not generate another alert. People without a shop may request a one-time organizer alert from the guide.
- **Notify me** on an unclaimed maker opens a one-time inbox subscription. Visitors can sign up with a regular account and return to confirm. Turn it off from the same page. A name claim alone cannot trigger the alert. It requires a published, approved shop.
- **Invite** offers a public claim link for sharing. Authorized roster editors can save a private business email under Manage makers. Saving the address sends nothing. A signed-in member can confirm delivery of one branded invitation to that contact. The sender cannot view or replace it. Attempts are limited to three per member per day and one per listing and address. Uncertain delivery is held for review. No bulk send, seller access, SMS or marketing subscription follows. When a contact is missing, copy or share the link.
- Test email in the local array mailer. Verify the recipient, text and HTML, duplicate prevention, an unavailable contact, opt-out and approval. Use synthetic profiles and keep addresses out of public fixtures.

### Managing products, customers and orders

Open **Your products**, **Customers** or **Orders** from the shop workspace. The five lists share a navigation bar, filter buttons with counts, search, sorting and compact rows with square photos. Open a record to step through the current results using arrows, keyboard left and right, or a swipe. Escape returns to the list. The customer thumbnail is the latest purchase photo. Missing photos use a local icon or initial. Use **Clear** to reset the search and selected view. Search applies to loaded records and stays in the browser. Opening a row, changing the sort or switching a filter does not update a listing, fulfill an order or change storefront order.

| Maker list | What you see | What you can do |
|---|---|---|
| Products | Your marketplace listings and the first 200 publicly visible Shopify products, grouped by store and product. A price range shows the lowest price. | Open a row to check sizes, prices, inventory and its source. Use **Manage Shopify** to change selected variants. Edit marketplace listings, allocate stock or pause a listing from its details. |
| Customers | Buyers from up to 2,000 recent paid Markets & Makers orders for this shop. Test, held and cancelled orders are excluded. | Switch between returning buyers and one-order customers. Inspect order history and net merchandise after item discounts and refunded units. Shipping and tax are excluded. |
| Orders | One fulfillment row per item, 20 per page. Test orders and review holds are labeled. | Use **Open orders** for the full outstanding queue. Filter the current page, expand a row and follow its shipping or pickup instructions. A review hold blocks fulfillment. |
| Pickups | Pickup items from the shop’s orders, including location, handoff status and review holds. | Open requests and alternative arrangements, mark items ready and verify collection by code or a buyer-authorized name. |
| Booth fees | Active offers for this shop with a current organizer. | Review due dates, fees, recorded payments and balances. Unaccepted invitations are separate from accepted balances. Only the private offer handles agreement or invoice steps. |

**Maker desk.** Open **Maker desk** on the shop home page or **Booth fees** in the sales tabs. The summary shows confirmed dates, payments, outstanding balances and missing forms. A roster assignment can appear before the organizer creates an offer. No fee is inferred. Open an invitation to review terms, or a confirmed booking to find the assigned space, payment record, forms, pickup packing list and organizer conversation. Accept and pay only on the private offer. The reminders link opens the maker’s notifications.

**Vendor desk.** Select a date on the organizer dashboard. Use **Applications** to review applicants, **Booth map** to assign spaces and **Check-in** to record attendance. Open a vendor to set the fee, due date, payment policy and paperwork, issue a supported invoice or record an outside payment. A waiver is a zero fee. Offer and reminder controls respect the current date and permissions. Scheduled reminders are optional. Maker inbox, email and verified Square invoicing have separate requirements. A disconnected market can track manual payments. Organizer closeout is separate from a maker’s private cash box.

**Inventory.** Markets & Makers controls stock on local listings. Add or withdraw units per available shipping or pickup location. Check the available units before withdrawing. Previously linked Everbranch inventory continues to use its existing allocation ledger. Shopify owns quantity, variants and price for connected products. Only the approved shop sees exact Shopify online counts, read from its private source snapshot. Totals cover shared variants only and are omitted when a count is unknown. Sort by stock to review the lowest counts first. The public catalog shows availability. A stale or disconnected selection drops out until refreshed.

**Shopping at one market.** Use **Shop this market** on a dated event to browse confirmed makers and their eligible in-stock pickup offers. Open the product, review the terms and choose a quantity. The bag can group different makers at one date when each item qualifies and the buyer accepts each policy. Return from the product, bag or private order to shop other makers. A shared online product is separate from a pickup allocation. Date changes, stock changes or withdrawn offers require another check before a reservation.

**Where orders live.** Keep the Markets & Makers order, order status and receipt accessible in **Your orders**. The customer timeline also includes matching Shopify and verified booth purchases where available. A maker sees its own line items, with a separate **Shopify orders & commissions** view for verified channel sales. The connected merchant fulfills hosted Shopify orders in Shopify. A marketplace pickup does not create another order in that merchant’s store. Shipping, separate pickup groups and separate connected stores keep their own payment flows.

**Order messages.** The buyer opens **Your orders** and selects the maker on a paid receipt. Each maker has a separate contact panel. Once the buyer allows replies, the maker can use **Messages & notes** inside Orders or Pickups. Desktop shows fulfillment and contact together. Phones open messages below the customer. Each shop has its own encrypted history on the order. A pickup contact’s name and optional phone and email are shared only with permission. For separate in-app coordination, the buyer can invite a pickup contact whose email matches an active account. The collector accepts in Notifications and sees only that invitation’s pickup chat. Replacing or removing the contact ends their access. Test, held or unpaid orders do not allow contact. The collector loses access after fulfillment or a full refund. Pickup codes stay in the handoff flow.

The maker’s email link opens the device’s email app. Record phone calls and email summaries as private shop notes. They are separate from the in-app messages. This does not send an email or text, import a mailbox, enroll a buyer in marketing or grant access to another maker’s notes.

The customer view reads only the authorized maker’s order lines. The order’s member identity and email hash separate buyers, including guest receipts. It creates no customer records or marketing consent. It does not import Shopify contacts, link identities across tenants, or change the [canonical customer sources](../architecture/unified-customer-commerce.md). The operator console retains its separate business authorization, latest 100 products and up to 2,000 matching orders, Eastern date range and report filters.

For **Modern Forestry** the authorized launch is a browse-only retail selection. Use its existing Retail connection. Verify that each choice is a published physical retail option with positive tracked online stock. Omit backorders without stock, untracked inventory, subscriptions, gift cards, classes, wholesale and case packs. Recheck online stock before sharing. Preserve the separate wholesale store and keep paid checkout, native wallets, transfers and live text delivery off. Publishing the catalog does not install the Shopify sales channel. Follow the [Shopify submission checklist](../operations/Markets-and-Makers-submission-checklist.md) before enabling channel sales.

For a local check, generate synthetic data in an isolated test environment with `MARKETPLACE_CONSOLE_FIXTURES=1 php vendor/bin/pest tests/Feature/Marketplace/MarketManagementTest.php` after the asset build. Run `npx playwright test -c playwright.marketplace.config.ts management.spec.ts` for desktop Chromium and mobile WebKit. The examples exercise sorting, search privacy, customer history, variant grouping and review holds. Never serve test fixtures on the public site.

### Catalog and delivery

Connected Shopify stores keep their own checkout by default. Review products and variants before including them. For local sales allocate separate stock for each shipping or pickup location. Compare SKU, price, image, stock and weight with the source. Imported quantities are references. A product's weight is insufficient to determine its shipping box. Confirm dimensions and empty weight for each preset, then capacity, units and restrictions per variant. Review local overrides after synchronization.

**Delivery** offers shipping, ordinary pickup and dated markets. A buyer can change one line in the bag. A common market is offered when every eligible marketplace line can be collected there in the requested quantity. The buyer accepts each maker’s displayed terms before the group moves. Hosted stores remain independent. A stale selection cannot move part of the group. Existing payment holds cannot be redirected. The original checkout rechecks stock, agreement and eligibility. Separate locations and shipping are separate payment groups. If the same variant is already split between locations, consolidate manually to avoid overwriting the other line.

A maker can override shop preparation days per variant. A blank value inherits the shop default. Zero means same-day preparation. An earlier market cutoff always wins. Work backward from opening in the market’s local time using Monday through Friday. Holidays are not automatically excluded. Free-text estimates remain display information. Personalized items may require explicit maker approval. Keep the earliest item deadline in a shared order. A payment option may need additional time to complete before the cutoff.

Missed pickup terms allow 24 to 168 hours in daily steps, default 48. Freeze the accepted terms on the order. Process maker absence, organizer cancellation, alternate pickup, weather closure and buyer no-show separately. Use the private QR or manual code for collection. A buyer who explicitly allows pickup by name in **Pickup person** may enter their own name or a delegate’s. The maker must enter the full name and confirm the check in person. The server rechecks the active shop, buyer and order, matches the current name ignoring case and repeated spaces, and records the handoff method. Sharing contact information alone never authorizes collection. Removing or replacing permission invalidates the prior name. Use the code if in doubt. Inspect refunded goods before restoring any stock.

### Who receives the money

| Route | Payment and evidence |
|---|---|
| Shopify hosted | The connected store receives the order. Require a valid store, accepted fees and correct active billing meter. Reconcile attributed receipts, submitted usage, invoicing, cash and reversals separately at `/marketplace/operations/channel-commissions`. Evidence entry is manual. |
| Markets & Makers | The marketplace receives native checkout funds. Use dedicated stock. Allocate fees and credit each maker separately, approve statements and record the actual bank transfer reference. Approval alone never transfers money. For an enrolled Stripe recipient, the owner can send the approved amount separately as described below. |
| Booth sales and invoices | Participating makers receive their own in-person sales. The organizer receives booth fees. Keep customer checkout, organizer invoices, benefit tracking and cash closeout separate. |
| Shop Pay and PayPal | Prove each merchant, domain, callback, tax and refund path independently. The existing wallet is separate from Shopify commission collection. The FedEx pilot uses Stripe cards. |

### Checkout and maker payments

The [Connect rollout and test plan](../operations/markets-and-makers-connect.md) covers the dedicated marketplace account, Express onboarding, automated transfers and bank reconciliation. The feature switches default to off.

Shoppers pay once per compatible Markets & Makers shipping or pickup group. Changing quantities or delivery preserves unrelated groups. An open payment can be resumed or closed before editing. Payment confirmation comes from Stripe. A return to the store alone cannot release earnings. A signed-in shopper's receipt stays private to that shopper.

An approved shop owner opens **More → Finances → Set up payouts**. Stripe collects identity and bank information. Finances separates pending earnings, amounts awaiting transfer and deposit history. Once automatic payments are enabled, eligible balances are scheduled on Mondays. Arrival depends on Stripe and the bank.

A Shopify store connected through an Everbranch Retail workspace needs the same seller rehearsal, approval, publication, item agreement, active Shopify commission plan and individual launch switch as a direct installation. Match the store and maker before activating the channel. Removing the channel revokes its launch selection. Shopify collects the customer payment. Only attributed, confirmed live sales qualify for the usage meter. Never treat a usage event as collected revenue.

At Markets & Makers checkout, processing is separate from the merchandise commission. Review payout entries after fulfillment and reconciliation. Keep existing negotiated agreements intact. For unconfigured makers use the verified bank process. Never send both a transfer and a manual payment for one statement.

**Existing operator-managed Stripe transfers** remain available for separately verified legacy recipients. Keep them separate from self-service enrollment. Enable only after Stripe confirms the dedicated US merchant can act as the transfer platform and the supplier is onboarded there. The Everbranch billing account cannot fund these payments.

1. Store a restricted merchant credential in `MARKETPLACE_SUPPLIER_STRIPE_SECRET` with account read and transfer read/write access. Set `MARKETPLACE_SUPPLIER_ACCOUNTS` to a private JSON mapping of maker IDs to independently verified connected account IDs. Check the recipient's `marketplace_maker_id` Stripe metadata against the maker record. Set `MARKETPLACE_SUPPLIER_TRANSFERS` only after verification.
2. Use **Supplier statements** for eligible live Stripe orders only. Review the balance and any refunds. Approve the statement. The marketplace owner verifies the displayed destination and separately confirms the transfer. A Stripe transfer credits the maker’s Stripe balance. Bank delivery is tracked separately by Stripe.
3. An uncertain response reserves the statement. **Check original transfer** queries the same transfer group without creating a payment. If the provider returns no match, conflicting evidence, a reversal, or the statement reopens for review, pause and reconcile the original operation, ledger, and Stripe history with support. Never reuse the funds or clear a reservation to retry.

### Controls for new agreements

Open **Everbranch → Markets & Makers HQ → Rates & program settings** at /marketplace/operations/pilot with owner access. Review the two $100 sale examples and the booth example, confirm and publish. A conflicting edit returns 409. Review the latest terms before submitting again. History lets the owner copy an earlier version into a new publication. The original actor, timestamp, changed fields and snapshot remain available. Payment activation is separate.

| Program | Initial policy | What changes |
|---|---|---|
| Standard / verified Retail | 10% / 7.5% on merchandise, no item or listing fee | New applicable sales need acceptance. Native processing starts at 3% plus $0.25 once per paid order. Shopify handles processing for hosted orders. Shipping and taxes are excluded. |
| Pickup | 2% of eligible merchandise, limited to available commission | Handoff uses the order snapshot. Reconcile no-shows, late refunds and organizer failures independently. |
| Booth | 2.5% capped at $75 / 2% capped at $50. Offline $1 / $0.75 per paid booth | The first enrolled event is free by default. Standard online payer is the vendor. The organizer may absorb or split. Original event terms survive changes. Verify the actual merchant account, payer consent and refund settlement separately. |
| Promotion | $25 boost, $50 Monday, $75 market week, $200 regional month | Each inquiry carries a quoted price and budget. Existing quotes survive a new price. Advertising purchases and billing stay closed. |
| [Maker Plus](maker-plus-billing.md) | $8 per shop each month plus applicable tax | Verified owners can preview nearby markets and subscribe when billing is enabled, including during shop review. Payment unlocks private planning tools. Selling still requires approval. Verified role badges, the calendar, saved answers and hosted applications stay free under the usual approval rules. |
| Wholesale | 20% minimum quoted margin by default | Use **Wholesale partners** for private quotes. Supplier sets cost and freight per variant, stock and lead time. Owner sets retail. Both approve a snapshot. Practice orders have no payment, warehouse or fulfillment effects. |
| Costs | No allocated overhead until entered | HQ shows direct contribution plus matched Shopify receipts less allocated operating costs. Monthly amounts use 30 days. Allocate only actual marketplace use of shared Codex costs. Do not add estimates, outstanding fees, test invoices or Everbranch subscription revenue to cash. |

Processing is allocated by merchandise value. Apply negotiated terms where accepted. Refunds retain the original supplier share. Review **Shopify → Refund credit review** for usage outside the correction window. A change in an unrelated advertising budget does not require another checkout acceptance.

### Event operations and access

The organizer dashboard links to dates, applications, vendor accounts, the booth map, payments, messages, and closeout. Copying a map to another date leaves vendors behind. Review each recurring date independently. Check assignment conflicts and reconcile attendance before closing the day. See [market applications](../operations/marketplace-applications.md).

Approved organizers can use the Team room. Confirmed linked shop owners have access to All vendors and their own private conversation with organizers. A private offer URL alone never grants message access. File downloads repeat the access check. Search covers one 40-message page at a time. Only send fictional data for rehearsals. Revoke membership and verify that a saved download link stops working.

The [native iPhone project](https://github.com/johncollinsgit/TimberLine/pull/822) consumes the v1 guest endpoint. The installable website remains available for maker and organizer work.

### Carrier and exception handling

For shipping use a funded, approved FedEx account through the configured EasyPost integration. Set `MARKETPLACE_EASYPOST_KEY` and `MARKETPLACE_FEDEX_ACCOUNT` privately, with `MARKETPLACE_FEDEX_ENABLED` and `MARKETPLACE_FEDEX_LABELS` for controlled testing. Leave `MARKETPLACE_FEDEX_LIVE_VERIFIED` off until funding, permissions, label, tracking and void tests are complete. A blocked or unconfigured carrier must not silently fall back to an estimated price.

- US shipping uses the confirmed delivery address and a maximum of 12 parcels per group. Stack compatible items conservatively by maker and box. Fragile or separate items get their own packages. Confirm physical fit and dimensions before inviting that seller.
- The quote defaults to eligible ground service. Show a faster option when available. The 15-minute quote is bound to the cart and package configuration. Checkout has a separate payment window of up to 45 minutes. Do not infer failed payment from time alone.
- Buy and reprint a private label, produce a packing slip, then confirm handoff. Check 4×6 and standard paper at actual size. Verify a void before replacement. An item refund needs its own postage decision. Do not rebuy after a timeout. Review the original request in `/marketplace/operations/labels`. After HQ confirms the carrier never completed a purchase, the maker can request a fresh price for the same box and service. The failed request stays retired and the replacement requires new price consent.
- Credit shipping, deduct actual postage and adjustments, and apply carrier credits once. A negative maker balance carries forward, flags review and stops more label purchases. The scheduled `marketplace:fedex-tracking` job checks verified live handoffs every 15 minutes.
- Proven pre-session failures can release stock. Ambiguous attempts retain their reservations. Use the original merchant, customer and provider references to reconcile. Never create a second charge to recover an uncertain first one. Check the HQ Orders exception list.

For local mobile shipping checks, build the frontend and run `MarketplaceLabelsTest.php` and `MakerDeliveryTest.php` with `MARKETPLACE_CONSOLE_FIXTURES=1` and `MARKETPLACE_DELIVERY_FIXTURES=1`. Then run `node scripts/qa/marketplace-shipping-browser.mjs` in the same checkout. Chromium and WebKit exercise shipping setup, quotes, recovery, voids, packing and handoff using rendered test pages. All browser requests are intercepted. These checks use fictional data and mocked carrier responses. They do not verify an EasyPost account or buy postage. `MARKETPLACE_SHIPPING_EVIDENCE_DIR` can select an output directory for viewport screenshots and the result report.

### Studio, social and markets

Newly approved pilot owners receive Studio access unless explicitly revoked. Confirm media rights. Review uploads until HQ grants trusted publishing. Test removal, re-edits, scheduling and trust revocation. Public playback, private originals, unlisted links and members-only content have different boundaries. Verify storage and the dedicated media worker with FFmpeg and FFprobe. Provider-backed live pages and text threads are separate from native live shopping and persistent group chat.

Use a referrer-restricted `MARKETPLACE_GOOGLE_MAPS_KEY`, optional `MARKETPLACE_GOOGLE_MAP_ID` and, if provisioned, `MARKETPLACE_GOOGLE_MAPS_PLACES=true` for explicit place suggestions. Test denial and fallback with the key absent. Check 5–100 mile filtering, clusters and date changes. Keep organizer-confirmed coordinates separate from imported data. Route material venue moves to HQ, check affected pickups and notify outside vendors. Venue pins do not replace the booth editor.

## Stave & Rise showroom

The verified marketplace host serves the display-only collection at [/stave-and-rise](https://marketsandmakers.com/stave-and-rise) only while the curated maker slug `stave-and-rise` is approved. A matching business name alone cannot expose it. The Shop link and maker profile follow the same rule. Suspending the profile removes both links and returns a 404 on the collection.

Submit the standalone application through the normal maker process with the owner's community promise. Assign the curated slug to that single verified application before operator review. No supplier account, inventory, price, checkout, order forwarding, payment or freight setup is part of the showroom. The three 3D files load on demand. Illustrations remain available without WebGL.

## Verification and rollout

Run against isolated test data. Build Vite first. Use the Marketplace feature tests under [tests/Feature/Marketplace](../../tests/Feature/Marketplace) and the [browser specs](../../tests/e2e/marketplace). The fixture exports require `MARKETPLACE_CONSOLE_FIXTURES=1` or `MARKETPLACE_DELIVERY_FIXTURES=1` in a test-only environment. Use synthetic buyers and a network-isolated browser for the HTML exports.

Local evidence includes Chrome desktop, 320- and 360-pixel Chrome layouts and 390-pixel mobile WebKit. Tested two makers with four parcels, rate switching, stale quotes, the bag’s shared market consent, withdrawal after selection, single-item reassignment, multiple maker deadlines, shipment accounting, account isolation, moderated uploads and local map behavior. The earlier Free Range Apparel handoff reached a Shopify cart. A password barrier stopped full shipping and payment verification. Provider fixtures, PDF output and browser emulation do not prove production callbacks, physical printing or real customer devices.

For incidents, pause the affected seller or method and keep callbacks, reconciliation and customer support running. Preserve pending orders and prior terms. Recheck the deployed revision, workers and caches before re-enabling purchases. See the [50-area launch checklist](launch-checklist.md) for outstanding tests and feature gaps.

## References

- [Selected catalog](../operations/marketplace-selected-catalog.md), [Shopify channel](../../apps/markets-and-makers-channel/README.md), [Wix and Squarespace delivery](../operations/marketplace-maker-order-delivery.md) and [Shop Pay readiness](../operations/shop-pay-wallet-readiness.md)
- [Market applications](../operations/marketplace-applications.md), [Google sign-in](../operations/marketplace-google-sign-in.md), [HQ](../operations/marketplace-hq.md) and [advertising](../operations/markets-makers-advertising.md)
- [Shopify billing](https://shopify.dev/docs/apps/launch/billing/shopify-app-pricing/subscription-billing/setup-usage-charges), [Shop Pay](https://shopify.dev/docs/api/commerce-components/pay), [EasyPost shipments](https://docs.easypost.com/docs/shipments) and [Google draggable markers](https://developers.google.com/maps/documentation/javascript/advanced-markers/draggable-markers)
