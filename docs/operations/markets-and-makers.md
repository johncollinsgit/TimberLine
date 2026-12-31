# Markets and Makers

## Private Studio gifts and editorial features

Deliver reviewed files atomically on the private marketplace video disk. Use the active owner and approved shop with `MakerStudioKit::folder`. A private kit has a kit.json manifest with up to three Clip titles, descriptions, themes and MP4 SHA-256 values. Each slot has a clip-N.mp4, matching JPEG poster (.jpg) and .vtt caption file. Banner, logo, phone and desktop proofs are owner downloads. Optional welcome text pre-fills a separate composer draft. Owner-selected copy edits match only the same domain, item key, title and original text hash. Never create a listing or a member post as part of delivery.

Public features use a separate, explicitly reviewed directory at `MakerFeatures::folder`. Add the maker's reviewed photos, source product IDs and Clip keys to the marketplace maker configuration. Verify the public MP4, JPG, VTT, banner.webp and logo.webp files before placing edition.json with the exact maker ID, slug and ordered Clip keys. A private kit alone never enables public files. The owner can hide a feature from Studio, including its product link. Withdraw the edition manifest to remove the entire feature. No inventory, order, payment or maker moderation settings change.

## Shop discovery and import review

Nood Clean’s public catalog is a reviewed snapshot in resources/data/marketplace/nood-clean.json, keyed by source product ID. It contains sizes, prices, photos and option labels. A photo index of zero uses the product cover. Refresh the snapshot against the public source when prices or variants change. Never publish a private selection, stock, checkout claims or unreviewed product copy from this file. Hidden features stay hidden. An approved native product takes precedence over a preview.

For support-assisted website imports verify the saved selection in a fresh session, separately from public visibility. The owner confirms rights when creating private drafts. Share the public shop’s Products tab with visitors. Only the shop owner can use the review link.

Home, Shop, bag suggestions and shopper interests use populated categories. Approving a public listing adds its category automatically. Removing the last visible product hides the category. Older built-in category URLs still resolve. Only approved attendance adds a maker to an event lineup.

Public features point to the matching product in the same shop by source product ID. Until a listing is public, a reviewed item opens a local preview with a follow action. A showroom piece opens its own viewer. Neither takes orders. Keep standard checkout, payment, inventory and rate acceptance checks in force. An external link alone does not earn commission.

For a local check, import two products with a duplicated opening that names only one of them. Expand the warning in the picker and review just the affected item. The warning should remain. Compare similar menus with an omitted letter and a heavily reused image. Alerts are advisory and scoped to the current preview. Saving drafts must leave the source store untouched.

## Discovery, private feedback and alerts

The home page displays a reviewed home placement first when eligible, followed by relevant makers and a mix of other shops. One eligible Modern Forestry product rotates through the first six positions. A sponsored placement for that shop counts as its one appearance. Local Ad labels identify the placement type. Geographic targeting and automatic billing are outside the pilot. A change to creative requires another review. Searching shows matching products without inserting an advertisement. A Save returns to the same rotation even with another tab open.

Buyers can answer the private repurchase question on eligible fulfilled orders, change the answer or remove it. This creates no public star rating, comment, ranking boost or notification to the maker. Reporting a problem is a separate private request tied to a buyer-verified order.

Text preferences live at `/account/event-alerts`. Customers, makers and organizers share one page. They choose events, pickups, deliveries and cancellations separately. See the [support number, SMS registration and verification runbook](markets-makers-support-phone.md).

## Product selection, delivery and customer accounts

At `/maker/{id}/store-catalog` start with a Shopify collection. An owner can choose a whole collection, filter options, clear individual checks and review the result. A batch contains up to 800 published options. Larger collections load additional complete products on demand. Products with more than 800 variants are flagged and excluded. The server binds the one-hour review to the maker, store, domain, collection and displayed IDs. It checks every submitted option against Shopify before the transaction. A removed item cancels the entire write. New collection members stay private. Bring your shop also supports collection selection with undo, including multiple collections. The picker shows a Shopify collection cover, then a product photo or a neutral icon if needed. Channel collection names and covers stay in the encrypted seller reference. The variant dialog stages changes until Done. Undo reverses that edit as a unit.

At `/maker/{id}/delivery?step=items` select zero-stock drafts to mark a private shipping, pickup or combined plan. A plan is tied to the listing revision. Confirm shipping dimensions, boxes and return address separately. Pickup needs an approved open location and a valid cutoff. Finish the option to replace the private plan with validated listing settings. Review, inventory allocation, seller terms and checkout are independent. Keep Shopify stock in Shopify unless the merchant explicitly allocates stock to an independent listing.

Registration can resume after an expired email link. Account settings group profile, photo, workspace and access controls. Following a venue saves a private preference. Attending saves an individual date in My Markets. Both use the current marketplace identity and neither grants reminder consent or vendor status. The Travelers Rest banner starts paused for reduced motion and has a playback control.

Shoppers can find an active shop under New message at `/account/messages` or start from a claimed maker page. Shop inboxes live at `/maker/{id}/audience`. The latest conversations and replies appear first. An active owner can reply after a shopper writes or opts into contact. Each reader has independent unread notices. Message notifications link to the thread without including message text. Opening a thread marks the displayed messages read for that reader. Filtering notifications by Messages scopes the mark-all action to chat. On visible inbox, notification and conversation screens the bell refreshes unread counts every 20 seconds and when returning to the tab. The count request carries no message bodies, opens no threads and leaves drafts intact. These alerts are in-app only. Existing encrypted messages, follow consent, membership and report or block rules still apply. No customer login, Shopify identity, marketing profile, birthday or reward record is created from a message or follow.

## Market day updates

In **Customize page**, expand the section you need. A venue editor can post one active announcement for the venue or a selected upcoming date. Date editors can post only for their own date. Clear the message and save to remove it. Notices expire after the selected day in the market’s time zone or when the date ends, whichever comes first. A date-specific cancellation takes priority over an ordinary notice. It hides application, attendance, calendar and pickup actions on the guide. It does not change event status, cancel bookings, close an application form elsewhere, refund orders or send a broadcast. Manage those separately in the event tools.

**Plan your visit** shows populated notes only. Dates inherit venue notes where they have no entry. TR starts with [city park information](https://travelersrestsc.com/visit/trailblazer-park/), the [park restroom guide](https://kiddingaroundgreenville.com/trailblazer-park), the market map and the [market dog policy](https://www.greenville.com/news/2026/10/travelers-rest-harvest-market-plans-costume-parade-october-29th/). Blank notes stay hidden on a venue. A new market starts with its own information. **Banner photos** supports up to five photos, with position, description and order controls. Save applies the whole edit. Removing the last custom photo restores inherited or built-in photos.

**Vendor applications** reads each organizer’s actual application settings. When there are no managed calls TR links to its [official portal](https://www.travelersrestfarmersmarket.com/vendor-portal). **Contact organizer** opens private messages for the next eligible date or the selected date. TR falls back to its [public contact page](https://www.travelersrestfarmersmarket.com/contact) without an eligible organizer. Guests who sign in on the same browser within 20 minutes can resume the composer. Only the shopper and the original date team with current access can read an inquiry. Replies close when the date ends or either side closes the thread. In-app notices contain no message body. No email, SMS or marketing consent is triggered by these actions.

## Market pages and organizer access

On the organizer dashboard, open an approved upcoming date and choose **Customize page**. The editor previews a public name, logo, color and welcome message. Clearing a name restores the original title. A display name does not rename bookings, rewrite links or change a verified source. Use the event tools for times, location changes and new dates. A venue shows the next three published dates in local time. Dates with a saved design are marked. Venue defaults apply to dates without overrides. The owner can manage a venue in **Markets → Organizer access → Market logos and colors** and can also customize an individual listing. Restore defaults clears that page’s customization, visitor notes, photos and announcement.

Claimed market pages use the Travelers Rest layout with their own dates, directions, approved participants and tagged public videos. Shopper follows, attendance, messaging, saved makers and playback controls remain separate actions. A date claim cannot change the venue design, logo or season roster. The TR map, seasonal directory and cross-market film search stay specific to TR.

The owner can add, edit, remove and restore directory entries at /marketplace/operations/tr-makers. Open **Who can manage the TR directory?** to grant an approved organizer access to **Manage makers** and **Customize TR page** at /Tr/admin. Revoking the grant or its underlying assignment ends that access. Reapproving a date does not restore the grant. Access also requires a current published date and active identity. Each grant is independent.

An organizer can select an existing approved maker or create an unclaimed listing. Removing a maker hides that listing and pauses new claims. Restore it under **Removed**. Resolve pending claims before removal or renaming. Claimed business names, seller ownership, orders, bookings, payouts, shop policies, platform fees and stock are independent. Name and logo changes create no customer record and do not grant marketing consent. Existing verified market records, maker membership, canonical tenant profiles, historical behavior, rewards, birthdays and source attribution remain authoritative.

## Travelers Rest directory and market dates

The public /Tr guide uses the reviewed [2026 directory](https://travelersrestfarmersmarket.mymarket.org/profiles).
Its season roster is separate from event attendance. The featured winter
pop-ups use the [market calendar](https://www.travelersrestfarmersmarket.com/events).
Review the guide and event copy as the calendar changes. The front tent
example only identifies booths supported by the vendor map.

The operator claim queue at /marketplace/operations/tr-claims has a confirmed,
idempotent import for the roster and Modern Forestry dates. The 2026 manifest
uses dated Event Calendar records with recorded sales and previously verified
events. No private notes, payment amounts or staffing details are included.
Review ambiguous names before import. Stable directory identifiers keep existing
memberships intact. Importing grants no new ownership and sends no notices.
Unclaimed profiles are excluded from the ordinary seller queue. Check the
signed-in claimant and website independently before granting ownership.
Only a separate seller decision can activate sales.

The /Tr/admin desk uses existing per-date organizer approvals and vendor
operations. Square billing and vendor email retain their existing enablement
and account checks. The /Tr/media gallery starts with public approved videos
explicitly tagged to published TR dates. Search can select a different event.
Market attendance alone never tags a video. No customer records are imported.

## Joining, profiles and seller imports

- /join offers Shopper, Maker and Market organizer. /join/shopper, /join/maker
  and /join/organizer set the role server-side for email and OAuth. Legacy role
  links and printed QR invitations still work. A path identifies a destination.
  Shop ownership and organizer approval are checked separately.
- Email verification and any second factor precede provider linking. Shopper
  Facebook signup can suggest an editable name and email. Importing a profile
  picture requires a separate check. Only a resized, private JPEG is saved,
  with no replacement of an existing portrait. Google remains in More ways to sign in.
- Going saves a private plan in My Markets. It never grants attendance,
  alerts, ad consent, points or a stamp. Private history uses eligible paid
  order lines, unrefunded Shopify receipts and verified, signed-in booth
  receipts. Plans are separate from verified visits. Only discoverable
  profiles with activity sharing enabled show Marketplace item, market and
  pickup totals. These exclude private booth records. Change this setting in
  Community preferences. Passport sharing has its own switch.
- A maker can use a public shop page, a product CSV or manual setup. Select
  specific options before submission to create only private, pending drafts.
  No selection keeps the existing review flow. The encrypted preview expires
  after 20 minutes and belongs to the signed-in person. Shopify channel sync is
  separate and requires a connected store, publication and maker selection.
  Never use a SKU alone as a variant identifier. A file is a snapshot and
  does not make stock sellable. Recheck source images, price, weight, quantity
  and delivery before publishing. This change does not enable payment.
- Smoke-test a shop with reused and empty SKUs, three option axes, mixed
  weights and more than 20 variants. Confirm a second page imports, excluded
  variants stay hidden and a withdrawn source disappears. Exercise draft and
  unpublished exclusion separately from positive fixtures. Use test data only.
- The home link preview uses /images/marketplace/between-saturdays.jpg
  (1200 × 630). Verify the absolute image URL in the initial HTML and check
  the JPEG directly after deployment. Messaging apps can cache old previews.

Start with the [seller pilot guide](../markets-and-makers/README.md) and [launch checklist](../markets-and-makers/launch-checklist.md) for channel choice, implementation status and evidence. Native checkout is the site provider. Connected Shopify sellers can use the independent hosted channel with metered fees, subject to its own launch gates.

Markets and Makers is a dedicated Everbranch merchant workspace and independent
US/USD storefront. It sells approved Upstate South Carolina makers’ goods and
pays makers as suppliers. Everbranch owns the catalog, allocated stock, checkout
snapshots, orders, fulfillment, and supplier statements in `marketplace_*` tables.
Standalone makers do not need an Everbranch subscription. Native checkout is the
default (`MARKETPLACE_CHECKOUT_PROVIDER=everbranch`). Shopify/Wix reseller
publishing and dropshipping remain phase two.

## Organizer pilot and shopper rewards

- The maker QR at `/invite` opens maker signup with sign-in, browsing and the app available on the same screen. The organizer QR at `/invite/market` leads to the public market demo and claim process. Both QR codes and public assets are available offline. The examples at `/demo/soap` and `/demo/market` use sample data.
- Only an active account with an approved market organizer assignment can install Market Desk at `/organizer/app`. Its manifest at `/organizer/app/manifest` requires the same signed-in session. The installed app opens `/organizer`, where the dashboard checks current access again. A chosen account role or a pending claim grants no organizer access.
- A listing can remain public without hosted applications. Organizer status and claim review still control access. In the vendor list, an approved organizer can invite an existing maker or give an outside vendor a private offer. Share private links only with their intended recipient. The list tracks form and license status and links to the organizer’s portal. Keep documents in that portal.
- Paid offers default to a 72-hour hold after acceptance, bounded by the start of the event. The organizer can change confirmation, duration and expiry handling. Manual review is the default. Open invoices and payments under review prevent automatic release. The reminder task runs every 15 minutes. Event schedules require explicit opt-in. Email delivery also requires the existing marketplace email configuration. Outgoing reminders recheck the missing items.
- **Booth payments** offers optional enrollment for each date. The [booking estimate](#booking-estimates-and-closeout) uses the terms accepted for that event. HQ keeps platform estimates separate from rent paid to organizers.
- Organizers receive booth payments in their own Square location. Customer card sales remain with the selling maker. Online orders retain the storefront checkout. Manual payments and waivers stay available separately. For closeout, compare counted cash to expected cash and reconcile direct EBT, market tokens and vendor reimbursements separately. Record totals only. Never enter card numbers, PINs or customer benefit account details.
- The private `/account/my-markets` passport accepts verified Pay sales from reviewed links or eligible collected pickups. Sponsor reservations use the event budget. The organizer checks one-use codes and current transaction eligibility at redemption. Existing maker rewards are independent. Market Mondays and sponsored offers have separate opt-ins. The public roundup is at `/mondays`. HQ can review event links, placements, budgets and operational exceptions.

### Booking estimates and closeout

The first enrolled event is free by default. Later events use the rates in effect at enrollment. The initial standard offer is 2.5% online, $1 per booth paid elsewhere and a $75 combined event cap. A connected organizer with a verified current paid Everbranch receipt qualifies for 2%, $0.75 and a $50 cap. HQ can change these defaults. Existing pilot-1 dates keep their original $1 or $0.75 per booth and $40 or $30 maximum.

Count each fully paid, confirmed booth once. An outstanding net Square payment on the reservation selects the online rate on the booth price, including a deposit followed by a balance. Otherwise the organizer covers the fixed outside-payment fee. Online fees default to the vendor. An organizer can cover them or split them evenly, taking any odd cent. Processor charges are separate.

Saving the final organizer day stores a separate booking estimate. The event cap applies across all contributions. Retained cents are allocated proportionally, with leftover cents going to the largest fractional remainders and ties resolved by reservation ID and payer. For 100 vendors paying $100 each at 2.5%, the estimated $250 becomes $75 after $1.75 in credits per vendor. If a payment changes later, review the HQ alert and save the final day again. Earlier calculations remain in the audit trail.

**Collection is off.** Existing Square invoices collect rent only. Normal closeout issues no financial transactions. The sandbox workflow below supports verification with fictional data. Live collection still requires vendor disclosure and consent, confirmed merchant and application fee settlement, organizer credits, outside-payment billing and a verified refund and dispute process.

#### Square sandbox rehearsal

1. In an isolated local or test environment, use a fictional market and the Square sandbox with the existing invoicing connection. `MARKETPLACE_BOOTH_SANDBOX_FEES` defaults off. Enabling it exposes optional [application fee permission](https://developer.squareup.com/docs/payments-api/take-payments-and-collect-fees) during Square connection. Reconnect with that permission for a rehearsal.
2. Enroll a chargeable date and accept a fictional offer with no partial payment or open invoice. Open the vendor’s private offer, review the location, fee and total, and authorize **Test payment**. The organizer’s payment screen cannot initiate a vendor payment. The server verifies the merchant and [Square application](https://developer.squareup.com/reference/square/o-auth-api/retrieve-token-status), uses a [sandbox token](https://developer.squareup.com/docs/devtools/sandbox/payments), then reads the payment back before updating the reservation. Check rent, application fee and the organizer amount before processing. A known payment or refund ID is checked again by ID. A lost response keeps the original idempotency key.
3. Set a low test cap before enrollment to exercise vendor credits. Save the final organizer closeout, then after the event ends use **Test refund** for a queued credit. Only verified sandbox application fees can generate those requests. Check the credit against [Square refund details](https://developer.squareup.com/reference/square/objects/PaymentRefund). Rent should stay fully paid. Never retry with a new payment intent. Restore the flag to off when testing is complete.

### Activation and recovery

Keep `MARKETPLACE_BOOTH_INVOICES`, `MARKETPLACE_BOOTH_LIVE_VERIFIED`, `MARKETPLACE_BOOTH_DEPOSITS` and `MARKETPLACE_MONDAY_DELIVERY` off until their respective workflows are ready. Never use live provider credentials in local tests. For invoicing, verify the consented organizer, merchant and location, invoice creation, payment, duplicate delivery, cancellation and refund in a local or testing Square sandbox. Verify event attribution and closeout with the seller’s device before offering it at a market.

The Square webhook is `/webhooks/booth-invoices` on the configured public HTTPS host. Configure the exact public URL and a dedicated `MARKETPLACE_BOOTH_SIGNATURE_KEY` through the deployment secret store. Reauthorize only the participating organizer for invoice, order and customer scopes. Investigate a pending or ambiguous invoice in Square and reconcile it before issuing another request or releasing the space. The scheduled reconciler runs every five minutes when enabled. Keep existing obligations under review even if new billing is paused.

Market Mondays uses the existing email configuration and checks consent at delivery. The Monday delivery window is 8 am to 6 pm Eastern. Review the audience selection and sponsorship disclosures with test recipients before enabling. To pause the roundup, disable `MARKETPLACE_MONDAY_DELIVERY`. To stop scheduled vendor requests for one event, disable that event’s schedule.

## Community publishing

Shoppers sign in on the verified marketplace host to submit posts and replies at `/community`. Personal contributions use the public name entered for that submission, with “Market member” as the default. Active maker owners can represent an approved shop. Verified organizers can represent their assigned published market. The operator checks attribution again before publication.

Review pending contributions and reports at `/marketplace/operations/community` on the app host. Operators can publish, reject or hide a contribution. Hiding or withdrawing a parent post removes its replies from public threads and photo routes. The author’s private contributions page retains its submission history. Contributors receive inbox updates when a submission is reviewed and when someone likes or comments on their published work. Removing a like or hiding a comment removes the corresponding activity from the recipient’s inbox.

Each contribution accepts a JPEG, PNG or WebP image up to 4 MB with a written description. The server stores a resized JPEG without the original file metadata. A published attachment can appear in its thread. The separate featured gallery requires both the uploader’s explicit permission for that photo and an operator’s selection. Withdrawing permission immediately removes access through the featured image URL.

## Release state and appearance

The Maker Feed links to Community (`/community`). The public header opens Market Feed (`/market-feed`), Maker Feed (`/`), Markets (`/markets`), Makers (`/makers`), Watch (`/watch`), Watch Live (`/watch/live`) and Sell (`/sell`). Shop (`/shop`) is beside the account controls. Market Feed shows published posts written as approved market organizers through Community, with photo, comments and likes; event listings and roster changes are not posts. Markets orders public events by their dates. Watch Live uses the existing broadcast heartbeat and player.

All availability and collection flags default off. This change does not connect
an actual merchant, create a business entity, change DNS, deploy production, or
verify real payments on customer devices. The local preview contains fictional
makers, products, and markets, and checkout stays disabled.

Public shopping opens on a chronological feed of published videos, approved goods and approved maker profiles. Customers can join by email and edit a private display name, town, biography and photo. Followed makers appear on the customer’s profile and in their Following feed. The market uses Free Range Humanity’s forest and sage colors. Self-hosted Barlow Semi Condensed headings match the block wordmark, while Barlow is used for posts, navigation and form controls. Sign-in email uses the existing verified sender address under the Markets & Makers display name, a direct one-time button and a plain-text version. A shopper who starts sign-in from a shop returns there after confirming.
Management follows the user's newer Teams preference: a scoped forest sidebar,
compact white header, warm canvas, loaded-list search and expandable details.
The account preview, operator and maker surfaces share presentation only, never
the Teams task runtime or a tenant-resolving shell. Read the
[management capability map](../architecture/markets-makers-management-console.md).
Source photographs are documented in `public/images/marketplace/README.md`.
Browser checks use emulated viewports; no physical Android tablet was attached.

Watch and Shorts support published video. Invited hosts can connect live providers and the directory can link to their players. Native live shopping, synchronized carts and live chat are outstanding. A video link never bypasses purchase eligibility.

## Event pickup reservations

Each checkout line records the maker’s preparation estimate when the buyer starts checkout. The buyer’s order displays that original wording for native and Shopify checkout. When an older checkout has no estimate, the order says so. Market pickup instructions and the confirmed collection window appear separately.

A verified organizer opens pickup for a published event with an active pickup location. If several approved organizers share the event, an operator designates the participating organizer under **Pickup operations**. A maker on the approved roster enables a product at that location, opts into the event, selects its item type and allocates inventory. Buyers see the earlier of the event cutoff and 5 p.m. event-local time the day before the event. Native payment sessions expire by that cutoff. Card checkout requires enough time for Stripe’s minimum session duration. Unsubmitted PayPal and Shop Pay holds release their stock when their sessions expire. Previously issued Shopify-hosted checkout links are controlled by Shopify. A payment recorded after the cutoff goes to operator review before fulfillment. [Stripe Checkout session expiration](https://docs.stripe.com/payments/checkout/managing-limited-inventory)

A private request never charges or creates a paid order. With no allocated units the product offers **Ask maker first**. Perishable and personalized products require item-specific collection and no-show terms and a maker-approved request for that buyer and quantity. The buyer accepts the displayed item terms before adding an event pickup to the bag. Checkout verifies the original terms, entitlement and stock again. Existing paid orders keep their original agreement.

The marketplace inbox delivers pickup reminders and proposal updates. A maker enters the customer’s pickup code and records who collected the goods. The private handoff record is available to authorized staff. The organizer sees aggregate counts. The maker sets a window of 24–168 hours after closing in 24-hour steps, defaulting to 48. The accepted terms are frozen for each order. A confirmed new pickup moves the window. The scheduler submits a due refund through the order’s original provider with a stable request key and closes the pickup after the reconciled units are refunded. Provider disputes or ambiguous refunds remain in review. Perishable and personalized no-shows go to the maker and operator under the accepted terms.

For a shipping alternative the buyer supplies an address in their private order page. Staff create a customer-paid shipping invoice in the original merchant account, using the shipping reference displayed under **Pickup operations**. Stripe and Shopify use the **mm_pickup_reference** metadata/custom attribute. PayPal uses the invoice reference. The server reads the provider’s invoice, checks the reference, amount, currency and buyer, then presents the quote for explicit consent. Shipping is enabled only after a matching provider payment. Staff must void an unused invoice at its provider when instructed, so a late payment cannot race a refund.

Collection earns the verified organizer 2% of net merchandise, capped at the available platform commission after discounts. Confirmed handoffs accrue once. Refunded quantities reverse the corresponding share, with rounding reconciled when the final unit is returned. Test orders, shipped alternatives and unconfirmed handoffs have no organizer earnings. Operators approve a completed Sunday-ending weekly statement and refresh it against intervening returns before paying. The recorded amount and external payment reference must match the reviewed statement. A fully reversed balance closes without a transfer. Under **Event pickup**, the maker inspects refunded no-show units and enters how many can be sold again. Zero keeps them off sale. Each decision is recorded once. Native stock returns to the original pickup allocation. Shopify inventory uses its original listing, merchant and location and the existing inventory synchronization.

## Workspace, domain, and access

Sign-in email embeds the marketplace wordmark and a JPEG crop of the Blue Ridge watercolor. The sign-in button, expiry notice and plain-text link work independently of the images. A mail scanner opening the link does not use it. The member confirms on the marketplace, and links expire after 15 minutes. Used or expired links return a private retry screen. A replacement request keeps the selected workspace, including when the link expires on the confirmation screen.

The sign-in sender defaults to the existing verified application address. After the owner approves the rendered email, authenticates the marketplace sending domain, and verifies the forwarding inbox, set `MARKETPLACE_SIGNIN_FROM_ADDRESS=signin@marketsandmakers.com` in the deployment environment. Only marketplace sign-in mail uses that From and Reply-To address. Remove the setting to restore the existing sender and reply behavior. Open and click tracking stay disabled.

Marketplace members can turn on authenticator-app sign-in at `/account/security`. Setup pairs a locally generated QR code or manual key with the member's app and displays eight single-use recovery codes. Customers, makers and organizers confirm their email link, then enter an app code or saved recovery code to open their workspace. The email link and the pending challenge each work once.

Settings changes require sign-in within the last ten minutes. Replacing recovery codes or disabling the authenticator also requires a current app code or an unused recovery code. Each change signs other marketplace sessions out. Staff manage their separate Everbranch authenticator at `/settings/two-factor`.

### Private account preview

`/marketplace/preview` is a separate, read-only example-data console on the
canonical app host. Verified active accounts explicitly listed by numeric ID in
`MARKETPLACE_ACCOUNT_PREVIEW_USER_IDS` receive a **Markets & Makers** Switch Console
entry. The source default is empty. Resolve the exact existing user from actual
data before granting one ID; never infer access from an email pattern or role.
An account must use normal Everbranch login. Inactive/unverified/unlisted accounts
are denied; tenant/store query parameters cannot select another workspace.

This preview does not read merchant/customer/provider records, select a tenant,
create memberships or entitlements, connect providers, or accept mutations. It
does not grant the merchant operations routes. Keep `MARKETPLACE_ENABLED`, all
collection flags and the verified host unchanged. Deployment of this route alone
does not grant anyone access. An authorized operator may set the exact account
allowlist and rebuild the active release's cached configuration; verify the
resolved IDs, unchanged runtime guards and actual account response afterward.
Remove the ID and rebuild configuration to withdraw only this preview.

### Merchant workspace (separate launch)

For the dedicated Stripe account, maker enrollment, callback proof and weekly settlement, use the [Connect rollout and test plan](markets-and-makers-connect.md). The deployment and live payment decisions remain separate.

Prepare the dedicated workspace using a verified existing owner:

```sh
php artisan marketplace:prepare-store --owner=EXISTING_USER_ID
```

The command requires the exact independently verified configured host. It creates
or binds the dedicated tenant, verified store binding, active owner membership,
and audited internal Markets and Makers module entitlement without creating a
subscription or enabling checkout. Binding an existing tenant requires an existing
owner/admin relationship; this command is not a way to acquire another workspace.

- Set `MARKETPLACE_VERIFIED_HOST` only after domain control, protected application
  routing, and TLS are verified. Public ownership requires both the exact configured
  host and saved verified Store. Unknown domains never select a fallback tenant.
- Staff use normal Everbranch authentication at `/marketplace/operations` on the
  canonical app host. Active verified owner/admin membership of the dedicated
  merchant tenant is required. Landlord status or email similarity grants no access.
- Shoppers and standalone makers use optional single-use email links, isolated
  from staff and Website Commerce identities. GET only previews a link; POST
  consumes it. Configure actual email delivery before the pilot.
- Shoppers see only their own purchases, tracking, pickup instructions and support.
  Makers see only their own catalog, stock, fulfillment details, earnings and terms.
  Private supplier business details are encrypted and available to the maker and
  authorized merchant operators. Makers never receive other makers’ order lines.
- An operator who also manages the seller workspace can request a new application under their own verified email with `php artisan marketplace:apply-workspace-maker --operator=USER_ID --tenant=WORKSPACE_ID --story="Public maker story"`. Supply `--city` when the local city is known. The command records the workspace authorization and active maker membership, leaves the application pending for normal review, and does not select products, accept rate terms or invite the maker to Studio. An existing independent application must use its owner’s normal connection flow.
- An existing Everbranch maker must authorize a current owner/admin workspace
  session and explicitly choose native products. Imports are drafts and recheck
  permissions. Email matches cannot connect workspaces.

## Merchant operations

The owner view includes live sales by Eastern date, maker and customer; merchandise,
marketplace-funded discounts, quantities/refunds, customers, orders, maker business
profiles and contacts, products and stock, supplier statements and bank references,
market/show schedules, maker participation and booths, pickups, shared storefront
links, and integration activity. Operational order review can include test orders;
test orders never contribute to live reporting or eligible bank payments. Reports
are bounded to 2,000 orders and disclose that limit; narrow the dates for complete
results. Other operational lists are also bounded for the initial maker pilot.

Create markets/shows as drafts or published events. Only operator-approved maker
participation can enable pickup at a market. Published pickup locations require a
structured US tax address. Pickup ordering stops at the event cutoff/end; that does
not cancel already paid purchases. Public lineups show approved makers only.
Changes to a paid order’s market schedule/location or maker participation create
a financial/fulfillment review hold. Maker withdrawal immediately marks uncollected
pickup orders for owner review. Contact the customer and record a reschedule or refund; saving an event
does not send customer messages. A checkout snapshot preserves the original pickup
instructions. Operators can save revised instructions on the order after contact.

Shared Shopify, Wix, Etsy, Square, WooCommerce and other storefront links are
explicitly marked as links without catalog sync. They do not grant credentials or
reseller publishing. The existing authorized Everbranch source connection supports
explicit native product selection and inventory allocation.

## Payments

Connect the Markets and Makers business through its Everbranch Accept payments
screen. The shared payment setup remains behind its existing global and exact
`TENANT_PAYMENT_SETUP_TENANTS` rollout gates and canonical module entitlement.
Do not reuse Modern Forestry, Evergrove, another tenant’s account, or old tokens.

### Cards and device wallets

The native adapter uses the dedicated tenant’s ready Stripe direct merchant
account, a frozen platform/account/environment context, Stripe-hosted checkout,
US shipping, USD and automatic tax. Cards and eligible Apple Pay/Google Pay use
that merchant account; wallet display still depends on actual device eligibility.
For pickup, a merchant-bound Customer records the frozen physical pickup shipping
address so automatic tax uses that address. Canonical payment reads verify it.
No Website Commerce or legacy order/customer record is created by this lane.

Configure a live connected-account snapshot destination at
`https://app.theeverbranch.com/webhooks/marketplace/stripe` for
`checkout.session.completed`, `checkout.session.expired`, `charge.refunded`,
`refund.created`, `refund.updated`, `refund.failed`, `charge.dispute.created`,
`charge.dispute.updated` and `charge.dispute.closed`. Store its signing secret
in `MARKETPLACE_STRIPE_WEBHOOK_SECRET`. Check for an existing endpoint at that URL
before creation. Stripe delivers events for all connected accounts, so deploy
the checkout and merchant filter before enabling delivery. Only events matching an
existing checkout's original merchant and payment mode are retained.
Raw-body signatures, timestamp tolerance, merchant account, environment, nonce, captured funds, line
items, currency and totals are verified. Browser returns never record payment.
Before approving or recording a supplier bank payment, the platform checks Stripe's
dispute history for each native card payment on that statement. An open or lost
case, an incomplete history or a failed provider read puts the unpaid statement
back in review. Open the original merchant's Stripe Dashboard to inspect the case.
A won case, closed inquiry or prevented dispute can clear the hold after
reconciliation. Other reviews continue to apply. A lost dispute needs a financial
decision on allocation. Previously recorded bank payments keep their original amount
and reference.
Live collection additionally requires the existing direct-payment readiness gate,
`MARKETPLACE_STRIPE_LIVE_VERIFIED`, and a genuinely signed reconciled test payment
for this Store and connected account. Confirm the actual merchant’s tax settings,
payout setup, US delivery and payment acceptance before enabling collection.

#### Validate the payment callback while public checkout is closed

Use an existing authorized Stripe sandbox and its connected merchant. In that sandbox,
configure a connected-account event destination for the snapshot event
`checkout.session.completed` at the canonical application URL
`https://app.theeverbranch.com/webhooks/marketplace/stripe`. Configure the
application host through its secret manager.

- `MARKETPLACE_STRIPE_TEST_STORE_ID` is the verified Markets & Makers store's database ID.
- `MARKETPLACE_STRIPE_TEST_CONNECTED_ACCOUNT_ID` is the sandbox merchant account.
- `MARKETPLACE_STRIPE_TEST_SECRET_KEY` is the sandbox platform API key with connected-account Checkout Session write/read and PaymentIntent read access.
- `MARKETPLACE_STRIPE_TEST_WEBHOOK_SECRET` is this sandbox destination's signing secret.
- `MARKETPLACE_STRIPE_TEST_BOUND_LIVE_ACCOUNT_ID` is optional. To count a test toward live checkout readiness, the operator must explicitly map the authorized sandbox merchant to the verified store's current direct live Stripe account before starting the test. A changed merchant or platform requires a new test.

In **Marketplace operations → Payments**, open the $1.00 sandbox Checkout and use
a Stripe test card and synthetic email. Return to Payments to see the signed
callback result. Everbranch independently reads the captured test PaymentIntent
from Stripe under the scoped account. A browser return never proves payment.
The check creates no marketplace order, stock movement or payable. It validates
only the sandbox payment callback. Keep the separate live callback, tax, fulfillment,
refund and payout checks in the launch runbook. [Stripe sandbox testing](https://docs.stripe.com/testing)
and [Connect webhooks](https://docs.stripe.com/connect/webhooks) describe the provider setup.

### Shop Pay

Shop Pay is a separate merchant-specific Wallet connection for the Everbranch
store. It does not host the catalog or own marketplace stock. Complete Shopify’s
[Shop Pay platform onboarding](https://shopify.dev/docs/api/commerce-components/pay),
register the verified HTTPS storefront origin, configure automatic capture and
USD, and obtain the approved Wallet client and merchant-owned API credentials.
Use the operator’s encrypted credential form. It verifies API merchant identity;
that alone does not prove customer checkout readiness.

Subscribe the installed merchant app to `orders/create`,
`order_transactions/create`, `orders/paid`, `orders/updated`, `refunds/create`,
`fulfillments/create`, `fulfillments/update`, and `app/uninstalled`. Dispute callbacks
`shopify_payments/disputes/create` and `/update` require the appropriate approved
access. The form displays the saved connection-specific signed webhook endpoint.
Callbacks bind the exact merchant and event ID. Old purchases retain their original
encrypted merchant credential revision.

`MARKETPLACE_SHOP_PAY_ENABLED` independently gates offering Wallet. Session and
payment totals are generated on the server. Merchant-scoped Stripe Tax calculates
shipping/pickup quotes; the signed short-lived quote is frozen before submission.
A one-time Wallet payment method token cannot change prices, quantities, fees or
tax. Receipt reconciliation requires the exact checkout source identifier,
captured original merchant order, lines and totals. Stock settles once. Tax sales
and refund reversals have durable UUIDs and block earnings until reconciled.
Unknown submissions stay held and cannot be cancelled into a replacement charge.
Live Wallet requires genuine signed test-payment proof for the same merchant and
signing secret. Actual SDK, pickup, discount, tax, fulfillment, refund and device
acceptance remain required with the dedicated merchant; local HTTP fakes are not
provider acceptance.

### PayPal buyers

Native PayPal approval/capture and original-account refunds are implemented behind
independent default-off gates. Connect this Store's business PayPal account in the
shared payment setup. New order/capture requests recheck its current partner
permissions and original merchant context. Tax and USD amounts are server-generated;
the provided US delivery address is frozen before approval. A browser return never
records payment. Canonical capture, merchant, currency, items, address and breakdown
checks settle inventory once. Pending/unknown payments remain held; definitive
canonical declines release allocated availability once. Approved unpaid attempts
may be explicitly cancelled before any capture starts.

Configure the app's /webhooks/marketplace/paypal endpoint and webhook ID for
CHECKOUT.ORDER.APPROVED, PAYMENT.CAPTURE.COMPLETED/PENDING/DENIED/REFUNDED,
PAYMENT.REFUND.COMPLETED/PENDING/FAILED, and CUSTOMER.DISPUTE events. Signature
verification uses PayPal's verification API; merchant-bound events are encrypted
and deduplicated. Signed callbacks and canonical reads continue while collection
is off. Refunds require the original capture, amount, immutable local refund
invoice reference and canonical capture link. Lost responses are reconciled without
replaying money movement. Native tax transactions/reversals are durable and supplier
payment remains held while provider/tax work is unresolved.

MARKETPLACE_PAYPAL_ENABLED, MARKETPLACE_PAYPAL_WEBHOOK_VERIFIED, and a configured
webhook ID gate test-mode buyer availability. Live additionally requires the
approved platform integration, MARKETPLACE_PAYPAL_LIVE_VERIFIED, exact
MARKETPLACE_PAYPAL_LIVE_MERCHANT_ID, signed sandbox test proof for the dedicated
Store, and matching live tax/payment environments. These controls do not assert
actual PayPal approval, seller onboarding, buyer acceptance or device verification;
those remain external launch evidence. No real PayPal credentials or payments were
created during implementation. See the official [partner checkout guide](https://developer.paypal.com/platforms/checkout/standard/integrate/).

An explicit optional `shopify` checkout provider retains a separate hosted-catalog
adapter and its original signed reconciliation tests. It is not the default native
store architecture and must not be enabled implicitly. Its merchant credentials,
publication, inventory, shipping and tax setup require a separate reviewed rollout.

## Listings, stock, prices, and supplier obligations

Operators approve makers and initial listings. Material edits return to review;
pauses and reductions apply immediately. Native product imports require explicit
selection and dedicated allocations. Allocation locks the originating variant,
excludes active Website reservations, reduces source availability and records the
movement in the same transaction. Native checkout reserves only allocated units.
Verified payment commits that reservation once; confirmed unpaid expiry restores
marketplace availability once, without returning those units to the original
channel. Refunds do not silently restock inventory.

In production the native shipping pilot requires a verified carrier setup and an unexpired packed FedEx quote. Historical flat estimates and other local test paths do not establish shipping readiness. Review the [carrier and payment instructions](../markets-and-makers/README.md#carrier-and-exception-handling).

The cart shows separate shipping and pickup-location payment groups. Multiple
makers may share shipping; pickup items must share one eligible pickup location.
Paid groups are cleared once while other groups remain. Pending changed terms
cannot create an overlapping replacement checkout. Unknown outcomes stay visible
for reconciliation rather than assuming payment failed.

The default U.S. agreement charges 10% of merchandise before marketplace-funded
discounts, or 7.5% during a verified active Retail benefit. Native processing starts at 3% plus
$0.25 once per paid order. Listings and units carry no additional charge. Tax and
shipping are excluded. The checkout allocates processing across ordinary lines
by merchandise value in listing-ID order. Negotiated listing terms take priority
over maker terms and then the global rate. Negotiated lines retain their agreed
fees. Each ordinary line freezes the fee breakdown and exact supplier total.
Partial refunds reverse the cumulative share of that original total in cents.
Older lines retain their original per-unit earnings. Fees above merchandise value fail.
Every applicable new rate requires maker acceptance before new sales. Immutable
checkout snapshots preserve prices, effective terms, fees, supplier earnings,
delivery choices and authorized promotion funding.

Marketplace-funded promotions preserve agreed maker earnings. The combined
discount and shipping subsidy cannot exceed the marketplace margin plus the
operator’s explicit saved additional subsidy limit. Default shipping is charged
once per maker, with per-product overrides. Makers buy labels and provide tracking.
Free-shipping promotions require an explicit positive per-maker label credit and
operator funding authorization; checkout freezes that credit and approval. Shipping
credits balance collected shipping plus approved marketplace funding.

Supplier statements contain fulfilled items, shipping credits, and refund
adjustments. Shipping allocation and financial reviews block release. Pickup
collection requires the buyer’s code. Operators approve the current positive
statement, make the bank payment outside Everbranch, and record the exact amount
and actual bank reference. V1 does not move supplier money automatically.

### Customer returns

A buyer signs in with their checkout email, opens the order, and requests a return from the maker of a fulfilled item. Each maker reviews their own requests in **Maker orders → Manage customer returns**, replies with return instructions or a reason for declining, and confirms when the goods arrive. Private notes stay encrypted. Both parties receive scoped in-app updates. A buyer can request another partial return after the preceding one is declined or its refund is reconciled.

The operator opens **Customer orders → Review returns received by makers** to preview the original payment refund and confirm the amount. All attempts for the same return use one durable provider operation key. The receipt shows **Refund confirmed** only after the supplier ledger contains the matching provider refund on that order line. Receiving the goods does not add inventory. Uncollected event pickups continue to follow their separate deadline and no-show agreement.

Refunds go through the original payment account, with original paid amounts/tax and
durable request IDs. Confirmed refunds reverse original supplier merchandise
obligations once; shipping refunds and retained actual processing costs are separate.
Refunds reopen approved unpaid statements. Adjustments after bank payment carry
forward without rewriting historical bank payments. External unmapped Stripe refunds
are held for original line/supplier reconciliation and cannot be dismissed by a
generic review checkbox.

## Recovery, validation, and pilot release

`marketplace:reconcile` runs every five minutes, including while checkout is off.
Activity shows native payment events, checkout failures, signed Wallet/Shopify events,
operator audit and durable provider mutations. Stored event retries perform canonical
reads. Operations marked `sending` or `unknown` cannot be blindly resent. Confirm the
original provider’s payment/refund/stock evidence before an audited correction.
An interrupted Stripe creation without a known session or an ambiguous Wallet/tax
mutation may require manual provider reconciliation; no timeout implies failure.
Preserve encrypted original credentials for historical reconciliation/refunds.

Run marketplace/application tests, migration lint, real MySQL partial-DDL recovery,
data-free schema baseline/fingerprint checks, previous-release upgrade rehearsal,
and frontend build. Browser checks cover 390/1024/1440 widths and normal account
flows. Automated tests cover native and optional hosted adapters, tenant/maker
isolation, stock/checkout retries, canonical signed payments, refunds, promotion
funding, original supplier earnings, and market permissions. Real merchant and
customer-present device checks are separate launch evidence.

Launch only through GitHub’s test/build gate and the protected Forge atomic-release
process with `/ready` verification. Configure real mail, merchant accounts, signed
callbacks, tax, delivery, approved policies and pilot makers first. Keep both
`MARKETPLACE_CHECKOUT_ENABLED=false` and the operator switch off until accepted.
To stop new purchases, disable checkout while retaining orders, statements,
credentials, fulfillment and reconciliation. Never delete tables to roll back.

For a local fictional preview only, use the exact SQLite database
`markets-makers-preview.sqlite`, `MARKETPLACE_DEMO=true`, local mail logging and
checkout off. `marketplace:demo` refuses other environments. Normal staff
authentication and dedicated Store owner/admin membership still apply.

## Video shopping catalogs

An invited, approved maker opens **Video shopping catalog** from the video editor. For Shopify, register a dedicated, non-embedded merchant-distributed app with the `read_products` scope, the authorization code grant, and expiring offline access. Register `https://<verified-marketplace-host>/integrations/video-catalog/shopify/callback` as an allowed redirect. Configure `MARKETPLACE_VIDEO_SHOPIFY_CLIENT_ID` and `MARKETPLACE_VIDEO_SHOPIFY_CLIENT_SECRET` server-side. The maker enters their permanent myshopify.com domain, completes Shopify authorization, browses published variants, then selects the items they want in the editor. The marketplace stores credentials encrypted, serializes token refresh, and checks variant publication and availability with a 45-second cache. Disconnecting the shop immediately removes its purchase links. [Shopify authorization code grant](https://shopify.dev/docs/apps/build/authentication-authorization/access-tokens/authorization-code-grant) · [Shopify product variants](https://shopify.dev/docs/api/admin-graphql/2026-10/queries/productVariants)

For Everbranch, the maker links their workspace and a workspace owner or administrator uses **Share in maker videos** beside each published retail variant. The resulting product URL preselects that variant in the seller’s store. A matching approved marketplace allocation uses the marketplace purchase route when checkout, stock, and the maker’s accepted terms allow it. Disconnecting a catalog preserves the video.

For a made-to-order Everbranch product, an owner or administrator can share a published quote product with one available option. **Request a quote** opens that exact product on the seller’s published site. A changed destination requires the owner to share the option again. A disconnected site or an additional available option disables the link until an exact quote destination is available. The visit counts as a product click. It creates no order, stock reservation, referral charge, or verified sale.

During the pilot, a direct Shopify or Everbranch visit earns the marketplace a 0% referral fee. The maker’s store keeps payment, fulfillment, and refund authority. External referrals report clicks. Marketplace video sales derive from reconciled, non-test order lines after discounts and refunded units, excluding orders held for review. A fully refunded line contributes zero sales and revenue. Checkout continues to apply the maker’s accepted marketplace rate once. Production services and sponsorships are separate bookings.

### Public market dates and locations

The Markets directory opens on the South Carolina Upstate and nearby communities, using `marketplace.discovery_bounds`. Its pins cover the geocoded dates on the displayed page; manually published events without a verified pin remain in the default list. Moving the map and selecting **Search this map area** restricts the results to verified coordinates within those bounds. Name search and **All markets** can find events outside the default region. Market Feed defaults to the same region but **All markets** and text search can discover posts from elsewhere. Each occurrence has its own URL. Maker profiles link to the dates for which both the maker and their participation are approved.

The Travelers Rest profile links to the organizer’s calendar and photo gallery. Its holiday and winter occurrences use the [organizer calendar](https://www.travelersrestfarmersmarket.com/events), the event-page location metadata and the [market contact page](https://www.travelersrestfarmersmarket.com/contact). Pendleton dates use the [town calendar](https://www.townofpendleton.org/Events-directory/Christkindlmarkt-2026) and its [vendor map](https://www.townofpendleton.org/files/assets/town/v/1/news-amp-public-notices-amp-events/vendor-mrketing-8.pdf). The location pin marks the [northeast corner of the Village Green](https://www.hmdb.org/m.asp?m=9614). Landrum’s [organizer calendar](https://landrumfarmersmarket.com/calendar) provides its craft-fair date and address. Its pin uses the U.S. Census address match. The [City of Greenville holiday calendar](https://www.greenvillesc.gov/holiday-happenings) gives the TD Saturday Market date, with the pin at the [South Main and McBee intersection](https://www.hmdb.org/m.asp?m=315621).

The additional holiday schedules use the organizers’ public listings for [Bavarian Holiday Fest](https://downtownbelmont.org/bavarian-holiday-fest/), [Christmas at BridgeWay](https://www.bridgewaystation.com/event-details/christmas-at-bridgeway-2026-12-11-14-00), [Swamp Rabbit Holiday Flea](https://www.swamprabbitcafe.com/events), and [Village Holiday Market](https://www.millcommunity.org/events). The [Florida Strawberry Festival](https://flstrawberryfestival.com/information/admission/) lists daily March hours. Its pin marks the main ticket gate on West Oak Avenue. Coordinates use Census street-address matches and BridgeWay’s own event coordinates. A dated booking or public vendor roster is required to attach a maker to an occurrence.

The 2027 Florida Strawberry Festival runs March 4–14. The reviewed manifest combines the eleven earlier date keys into `berryfest:2027`. Preview lists every legacy link to consolidate. Applying archives those source-mapped rows in one transaction, redirects their public links to the entire festival and preserves their history. The importer stops for pickup commitments or a mismatch in name, location or date range. Approve maker participation on the consolidated listing only after verifying its booking. A repeated import preserves organizer edits and withdrawals.

Use **Visit on** to match any date within a multiday show in Eastern time. **Fit all pins** brings the current page of venues back into view. The calendar link adds timed visits in UTC or multiday visits as all-day events. The claim link keeps the selected occurrence through sign-in. Organizers can use the listing without accepting applications here.

Preview the separately reviewed December 11 regional calendar with `php artisan marketplace:import-market-events --file=resources/data/marketplace/southeast-2026-12.json`. The file contains 31 South Carolina dates, 10 western North Carolina dates and eight north Georgia dates. Each has a public source and a Census address match near its venue. Street festivals use a point in the event district. The file grants no organizer access and assigns no vendors. After checking the preview, an authorized operator can use the same command with `--apply --operator=<operator-id>`. Replaying the file uses the existing source keys. Recheck the Neely Farm entrance and closing time and Brevard’s tentative schedule before treating the hours as final.

### December 26 calendar review

For Upstate SC, western NC and north GA through April 30, preview `php artisan marketplace:import-market-events --file=resources/data/marketplace/southeast-2027-spring.json`. The original review matched 32 published dates and added 70. The same operator-controlled import with `--apply --operator=<operator-id>` is idempotent. A deployment alone never inserts dates. Keep the source keys, reviewed pins, local hours and venue slugs. This file makes no bookings or claims.

Each entry in `vendor_guides` describes one series in this file only. The event and source must still match. Date-only deadlines include the local calendar day. A timed midnight cutoff closes at the beginning of that day. The event finder and event page fall back to the reviewed details only on unclaimed dates. A claim, cancellation, reschedule, supersession or changed source retires the fallback. A link does not establish availability, receipt of an application or a payment. Check the actual organizer form before extending deadlines or reusing fees. Avoid substituting a jury decision, acceptance, booth payment or performer deadline for the vendor deadline.

For follow-up, check the Greer public opening on January 29, the Valdese January release and the February 1–28 TD Saturday Market application period. Recheck Asheville and Braselton before using a new season's form. Greenwood lists 2027 on the event but 2026 in the agreement. Direct makers to verify before paying. The Helen listing and Art Hop have no verified public vendor intake. No membership, trial, badge, price or billing changes accompany this review.

### Event photography

Organizers can open their dashboard, select an assigned market date and use **Add an event photo**. They supply the original, its public source, credit, alt text and permission to crop. Card and event page previews share the same adjustable focal point. Photos are scoped to that occurrence unless the organizer also selects other dates at the same market. The original stays private. Replacing or withdrawing a cover invalidates its public URLs and removes its stored derivatives. Reviewed editorial assets and source permissions are recorded in `public/images/marketplace/README.md`. When no photo is available the listing displays the event date and hours. Run `php artisan marketplace:import-market-events --photo-coverage` to audit upcoming dates. The feed, directory and detail pages show organizer post titles with direct credit links. They do not load Instagram frames. Organizers can use **Add an Instagram post** or **Manage organizer Instagram post** to provide, replace or withdraw an official event permalink, post title and account credit. The reviewed starter set lives in `config/marketplace_event_instagram.php`.

### Reviewing community reports

Signed-in members can report a video, business, post, comment, public profile or circle. In **Review community posts**, use **Reported** for published posts and comments, then follow the open reports link for the remaining queue. A report alone does not take anything down. Video removal applies only to the reported edit, requires feedback to the maker and withdraws the public player and shopping links. Business suspension uses the existing operator controls for the entire store. Confirm the result before separately resolving the report. Decisions record the staff user and target in the marketplace audit log. Avoid copying identifying information into feedback.

Preview the reviewed seed from the active release.

```sh
php artisan marketplace:import-market-events
```

Publish with `--apply --operator=<verified market operator user ID>`. For future events use `--file=<reviewed JSON path>`. Use the schema in `resources/data/marketplace/verified-events.json`. Each row represents a single occurrence with a stable source key, public organizer URL, verification date and local start/end in its IANA time zone. A reviewed Asana export can use an `asana:<task-id>` source key. Include only verified public schedule fields in the manifest. Booking deposits, waitlists and tentative invitations can require further verification before publishing an appearance.

Add a confirmed maker using their exact approved marketplace slug. An organizer roster or confirmed booking supports an appearance, and a documented booth can be attached. The importer preserves existing roster decisions and skips unapproved or unmatched accounts. Replaying the manifest keeps occurrence IDs and URLs. If an operator has edited a schedule or the event has pickup commitments, a conflicting source revision stops the batch and identifies the occurrence for operator review.

### Watch and maker Studio

Watch at `/watch` and long-film pages share a dark theater and a compact header. Search matches published video titles and maker names. Open **Library** for Watch later, optional playback history, topic filters and live shows. Short links preserve the selected shop, topic and playlist. On a phone, swipe sideways for more covers. Use **Play all** to enter the vertical feed.

Open **Shorts** at `/watch?format=short` or follow a shared Short to start there. Swipe, scroll or press the up and down arrows to move through published films. The current maker and theme filters carry over as more films load. Only the visible film should play. A new visit starts muted. The speaker button, M key and native controls change sound for the rest of that feed, including newly loaded films. A browser may need a tap to allow audio. Reduced motion and data saver use tap-to-play. English captions remain available without forcing text over a Short. Film details and sharing use the current film’s own URL.

For a long video, open the maker, featured market, or tagged items beside the player or below it on a phone. To feature a market, put its local market page URL on its own line in the video description. Only published markets with a matching site URL appear. Add a timed product tag in Studio to give viewers a button that jumps to the relevant moment.

Watch is public at `/watch`. A viewer can open a maker, tagged goods or a linked market. Eligible published videos allow comments and likes. Views count deduplicated native plays. Viewer reports go to operator review.

Newly approved pilot makers get Studio with editorial review unless access has explicitly been revoked. A marketplace operator grants Studio access to an approved maker in **Watch review queue**. Only an active owner of that invited maker can create or submit a video at `/maker/{id}/studio`. Studio supports camera capture, file upload, editable English WebVTT, trim points and timed variant tags. The reviewer sees the trimmed output and can return it for changes or schedule publication in the marketplace time zone. Editing a published video withdraws the previous cut. Operators may select **Trust selected channel** for an invited maker. Its owner can then choose **Publish now** on individual videos. Rendering rechecks the same active trust grant before release. **Require editorial review** revokes that permission. Choosing **Submit for review** still sends a trusted maker’s video to the editorial queue. The source recording is private.

For a PC-made episode, choose **Import a Windows Studio export** and select its approved public revision folder. The browser verifies the selected MP4 and caption file against their size and SHA-256 in `studio-package.json`. The maker reviews the proposed catalog matches and chooses the Watch theme. Draft, members-only and private manifests are ineligible. Available signed-in owners can download their product keys from **Manage your video catalog**.

The owner can enable review submissions or trusted direct publication when issuing a desktop key in **Maker Studio → Connect Everbranch Studio**. Previously issued keys keep their original permissions. The creator application at `/sell` links both Watch feeds. Approved makers can request video access from their Studio and operators see those requests in the review queue.

The app and long-running worker must share persistent private `storage/app/marketplace-video` storage. The maker editor uploads videos over 1 MiB in sequential 1 MiB parts over HTTPS. Current uploaders send each part as a raw binary request with its SHA-256 header so a 1 MiB part fits a 1 MiB request limit. The server also accepts older multipart clients when the request limit includes room for the form wrapper. The application enforces `MARKETPLACE_VIDEO_UPLOAD_MB` on the completed video (512 MiB by default). Private staging supports same-session retries, verifies each part and the final source, and expires after 24 hours. Run the application's scheduler to prune expired staging. Install FFmpeg with H.264/AAC and FFprobe on the worker; `MARKETPLACE_VIDEO_FFMPEG` and `MARKETPLACE_VIDEO_FFPROBE` accept executable paths. Run `php artisan queue:work maker_video --queue=maker-video --timeout=7200 --tries=2` with a supervisor stop grace period longer than the job. This dedicated database queue uses a 7500-second retry interval. Worker, codec and upload limits must be exercised with a real pilot upload before launch.

The review queue summarizes the preceding 60 days of first submissions and attributed paid orders. The team can enter production minutes and costs on each video. Processing costs include only recorded fees on orders whose merchandise was entirely video-attributed. The summary marks missing or shared fees and unrecorded production spend so the operator can reconcile the result.

Check the worker’s FFmpeg build with `ffmpeg -hide_banner -h filter=scale`.
It must support `force_divisible_by`. Verify the configured FFprobe executable
and run the rendering cases in `tests/Feature/Marketplace/MakerVideoTest.php`
with both worker binaries available. Skipped codec tests do not verify uploads.

### Maker Studio uploads

An invited, approved maker owner can choose Upload video or Create Short from the shop’s Studio. Save draft keeps a private edit. Editing an existing release withdraws it until the replacement clears processing and any required review. A YouTube entry needs an attached file before conversion. A previously published provider link stays unchanged if the owner tries to save it without a file.

From YouTube appears for mapped shops with an authorized read key. It lists eligible public uploads from the 50 newest entries, rechecks each selection, and skips videos already imported for that shop. The original YouTube public timestamp stays with that source across draft edits and native uploads. Show the date in Pacific time to match YouTube, independently of the market’s schedule and moderation. Pre-Studio archive rows use their verified historical publication time. It copies only metadata. Use the original file or the channel owner’s YouTube Studio download. Never use provider IDs as local file paths. Choosing an upload does not grant publishing rights.

The editor supports a thumbnail from an image or playhead, trimming, English captions, chapter timestamps in the description, timed product cards, market links and a related public video from the same shop. A playlist groups releases on that shop. Custom images are re-encoded privately and copied into the reviewed render. Review the poster along with the cut. Check disclosures and permissions manually. The local checks do not detect copyright claims.

The scheduled time uses the marketplace time zone. An editorial decision can delay a scheduled release. It cannot advance the maker’s requested time. Direct publishing still requires the same active trust grant at render completion. An unlisted release uses a revision-specific link with separate access checks for its poster, captions and film. Anyone with the link can watch, and a new edit invalidates the link. Unlisted releases stay out of public results. Children’s videos and unlisted releases have comments off.

### Modern Forestry’s official story film

The owner-approved replacement uses the official Modern Forestry channel’s public
YouTube film `HvqxBaLTTiY`. Its candle-pouring cover is generated editorial artwork.
Everbranch checks the channel ID, public status, embedding permission, title and
runtime with YouTube’s Data API before changing either publication.

On the deployed application host, `php artisan marketplace:modern-forestry-film`
shows the verified source and current publication. `--publish` creates a separate
long-film post and withdraws “Pricing a first candle batch” in one transaction.
`--restore` restores the old post and withdraws the film. Each post retains its
own views, media and original history. Provider-only videos open at the official source.
External visits do not count as local plays. Uploaded films retain inline playback,
captions and timed products. The live link checks the current session before leaving the site.

### Market Passport and profile privacy

The account page calculates stamps from distinct paid pickup orders with a collected, positive-value line, approved favorites in Top 8 and saved items. Test orders, purchases under review, imported receipts and fully refunded pickups are excluded. Removing a save or favorite adjusts progress. The passport is private until the member opts into both a discoverable profile and sharing their passport in **Community preferences**. Only achieved milestones appear publicly. Favorite maker names also require the member to enable Top 8 sharing. Disabling either permission withdraws those names from the profile.

### Maker Plus

Start at [Maker Plus](https://marketsandmakers.com/maker-plus), **Selling fees → Explore Maker Plus** or the Maker Plus shortcut on the maker dashboard. Signing in returns the owner to the offer. Owners with multiple approved shops choose one first. New subscriptions begin with the first paid month. Opening the offer never grants access or initiates a charge. Existing access expires on its original date with no automatic conversion.

An approved shop owner confirms payment at Stripe Checkout. New enrollment costs $8 per shop per month plus applicable tax with no trial. Keep accepted $5 terms, pending payments, renewals, receipts and paid periods intact. Check existing published settings before enabling new subscriptions. [Billing setup and verification](../markets-and-makers/maker-plus-billing.md) covers paid enrollment, which defaults to off. If signup is paused, owners can still use the free event finder. Verified Maker and Organizer badges remain free. Only shops with active access show the additional Plus badge.

- **Markets** compares calls for vendors, organizer links, available fees, categories and deadlines. Owners can filter by category and distance from a ZIP code. Public market dates, eligibility, organizer links, direct applications and invited or confirmed participation stay available without Plus.
- **Tracker** stores filters and progress privately for each owner and shop. External status labels never submit a form, change a roster or pay a fee. Official application decisions take priority. Calendar files add private opening and closing reminders seven days and 48 hours in advance when still possible. A downloaded calendar is a snapshot. Recheck the organizer’s dates after a change.
- **Costs** compares booth budgets, break-even sales and take-home amounts in memory. Reloading clears inputs.
- **Booth kit** supports confirmed appearances, printable QR signs, Story graphics and aggregate saves and delivery counts. Advertising and ad spend are separate.

Market Monday delivery still requires configured email, operator verification and shopper consent. Shop subscriptions never enable email delivery. Legacy manual invitations remain under **Marketplace operations → Makers → Maker Plus invitation requests** for review only. Shoppers can manage saved events and consent under **Account → Event alerts**. Saving an event never changes an order or reserves a pickup.

#### Private Maker Plus films

The maker and organizer dashboards show a rotating Short from the same private catalog. A new tab starts with the day's pick. The next film starts after playback ends, and returning to the dashboard in that tab advances from the last film played. Sound starts muted. The player pauses out of view. Reduced motion and data saver use manual playback. **Discover Maker Plus** opens the private collection at the displayed film. The signed-in screening room at `/maker-plus/films` is also linked from **Promote your shop** and **Upcoming markets**. Every page, poster, caption and video request, including byte ranges, rechecks the current marketplace identity and a qualifying role. Active owners of approved shops and approved organizers of published, unsuperseded markets that have not ended can watch. Organizers can direct makers to the offer. Only an active owner of an approved shop can subscribe. The films stay out of public Watch.

The maker dashboard opens the selected shop’s Maker Plus workspace. **Request an invite** on the market dashboard records one separate request per organizer and market under **Marketplace operations → Makers → Organizer requests**. Staff can see the market, date, requester and request time while the assignment and market remain eligible. No invitation is sent automatically. No vendor is enrolled or billed. The selected market is rechecked on submission.

Stage media outside the web root on the private `marketplace_video` disk in `storage/app/marketplace-video/maker-plus/`. For each ID from 91 through 110 supply a nonempty `.mp4`, `.jpg` and `.vtt` named by ID. Publish `catalog.json` last by atomic rename. It is a JSON list of 20 objects in playback order with unique integer `id`, nonempty string `title`, string `caption` and positive numeric `duration` in seconds. No paths or storage URLs are used from the manifest. Remove the manifest before replacing assets or to withdraw the screening room. Missing or malformed collections disable the links and return 404. Check an approved member can seek the video and a signed-out request to `/maker-plus/films/91/video` gets 404. Keep these routes out of shared caches.

#### Market Monday and event reminders

The existing marketplace identity owns each preference. A follow, purchase, pickup or phone number supplied for an order does not enroll the customer. Market Monday groups appearances into one email per participating shopper. Texts require a shopper to confirm from their own number and opt in for the individual occurrence. The scheduler rechecks event date, cancellation, roster and consent before sending. STOP disconnects the number. Contact details are private to the platform.

The email and SMS switches default off. Set MARKETPLACE_EVENT_EMAIL_ENABLED only after verifying the sender domain and delivery receipt webhook. For texts, set MARKETPLACE_EVENT_MESSAGING_SERVICE_SID and MARKETPLACE_EVENT_SMS_ENABLED after verifying the support number is an approved sender in that Twilio service and confirming inbound and status webhooks. Plus enrollment leaves both channels unchanged. Run the existing application scheduler for delivery and video processing. It checks the dedicated maker-video queue, starts a bounded worker when work is ready, and can coexist with the supervised worker.


## Shopify product selection on mobile

Open the maker workspace and choose Shopify. Retail catalog access and the
Markets & Makers sales-channel grant have separate statuses. A prepared request
is waiting for Shopify. It expires in 30 minutes. If Shopify rejects a fresh
request, check the [app's distribution settings](https://shopify.dev/docs/apps/launch/distribution/select-distribution-method)
for that store. Do not change the distribution method to troubleshoot a link.
A signed Shopify launch may resume an expired workspace request after the
same maker, retail store and tenant are verified. The staff member who starts
that return must finish it. Publishing and paid checkout retain their own gates.

For an existing retail catalog, new checkboxes start clear. The select-all
control updates only visible variants on the active page. The count includes
checked options hidden by a subsequent filter. Share checked products saves
only explicitly submitted options, up to 24 per page. Save before changing
pages. Previous selections remain intact. Remove them under Shared products.
A separate Shopify channel import uses Bring your shop for private review.
Its future product option starts off.

Shopify remains the source of stock and price. For the connected retail
catalog, use Enable or verify updates under Shared products after sharing
the first variant. Product and inventory notifications invalidate matching
rows and queue fresh reads. The scheduled fallback runs every five minutes
and queues rows older than twenty minutes. Public selections age out after
an hour, and the item preview checks the source again. The direct channel
uses its own publication sync. Neither picker writes Shopify stock.
