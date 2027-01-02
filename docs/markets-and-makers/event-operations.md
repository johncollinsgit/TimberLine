# Running a market date

## Access and policies

An authorized operator creates an organization, adds a series and attaches specific dates.
Assign a coordinator to the organization, series or one date. A similarly named listing or a matching venue does not grant access.
Confirm cancellation permission separately. Review the assigned dates after a grant and after revocation.

Set the weather policy, public and vendor FAQs, setup details, application questions and fees for the series.
A date override stays in effect across later changes to the defaults. Reset it to return to the series settings.
Read the booth terms with the maker before payment. The agreed snapshot controls any later credit or refund.

## Past maker listings

Event profiles show **Find a past maker** when there are past listings. A booth assignment records
the published plan. It cannot confirm attendance. Search by business, product or booth and choose a date.
Copy link opens that maker on the same event page. The archive never adds a participant, booking or checkout item.

From Markets, choose **Find a past maker**. The [directory](https://marketsandmakers.com/markets/past-makers)
accepts a town, market, product or business name. A search such as “Holiday Fair pottery” opens the matching
business on that event profile. Counts refer to listings. A maker may appear at more than one market.

### Reviewing an edition

- Add a dated program to `resources/data/marketplace/past-event-listings.json` only after checking the year,
  organizer, town and local dates against the published event. Associate any returning dates individually
  through `related`. A changed, withdrawn, cancelled or superseded original date hides its program everywhere.
- Use only business names from private layouts. A booth number is optional. Skip personal names, unchecked
  or unclear labels, contacts, URLs, notes, sponsor-only entries and administrative spaces. Use product
  categories only from public listings. Use `Other` when a category is unclear. Multi-day programs show the
  event range and do not assert individual attendance days. List each business once per edition.
- The 2026 Holly Jolly program uses the dated organizer layout. The public programs include
  [Holiday Fair](https://meetgcc.com/holidayfairvendorlist2026/),
  [Greer artisans](https://www.greerartsandeats.com/artisan-vendors) and [food](https://www.greerartsandeats.com/food-vendors)
  linked from [Greer's October 2026 guide](https://greer150.cityofgreersc.gov/article/3154773),
  [Anderson Soirée](https://www.cityofandersonsc.com/soiree-visual-arts/),
  [Steppin’ Out](https://www.blacksburgsteppinout.com/index.php/guide/festival-map),
  [Pickens Azalea](https://www.eventeny.com/events/map/?id=20566&mid=17316),
  [Yellow Daisy, all four booth loops](https://www.eventeny.com/events/2026-yellow-daisy-festival-23482/),
  [Charlotte artists](https://festivalinthepark.org/festival-in-the-park/artists/) and
  [food vendors](https://festivalinthepark.org/festival-in-the-park/concessionaires/), plus Brevard's
  [White Squirrel Weekend](https://brevardnc.org/event/2026-white-squirrel-weekend-sun/),
  [Plein Air](https://brevardnc.org/event/2026-brevard-plein-air/) and
  [Halloweenfest](https://brevardnc.org/event/halloweenfest/). Organizers can replace a schedule at the same URL.
  Check the edition on the page before reusing a name. No live website requests run in the directory.
- After building Vite, set `BASKET_PREVIEW_FIXTURES=1` for the PHP test below. Run
  `node scripts/qa/marketplace-past-makers.mjs` against its local HTML fixtures to check search, phone layouts,
  deep links and date selection. No private attachments belong in the repository or on the public server.

### Dated booth listings

- Add only reviewed business names, dates and booth numbers to `resources/data/marketplace/past-booth-listings.json`.
  The 2026 Frosty Farmer and Travelers Rest winter maps cover only part of each event. Omit cancelled dates.
  Correct or remove an assignment in this file and check each affected date. Keep original maps, task links,
  contact information and notes private.
- Match a business to an existing directory entry only after reviewing its identity in
  `PastMarketMakers::DIRECTORY_IDS`. Photos and product descriptions come from listed public directory entries.
  Withdrawn entries are suppressed. Season-only listings appear under All past dates.
  Approved makers link to their Markets & Makers profile. Unclaimed directory entries use the existing claim flow.
- Other series use up to 100 completed, published dates linked to the same series. Only approved makers
  with approved participation appear. Replaced and cancelled dates are excluded.
- Verify changes with `php vendor/bin/pest tests/Feature/Marketplace/PastMarketMakersTest.php` and
  `node --test tests/js/marketplace-past-makers.test.mjs`. Check the phone layout with a date and a booth
  that changed hands. The copied link should reopen the same maker and date.

## Questions and weather

Public questions and vendor questions have separate readers. Check the current approved roster and active membership
before sharing a private answer. When using an answer as an FAQ, keep it in the same audience.
Preview a weather notice for the named date. Check who is eligible for each channel. Vendor messages direct people to sign in.
A new opt-out or lost access stops delivery. A published notice alone never starts a refund clock.
The event alerts schedule runs every fifteen minutes when the marketplace and an alert channel are enabled.

## Paid pickup changes

Compare the full window and location with the original pickup terms. Confirm cancellation from the date preview.
Check the number of affected orders and booth payments first. A later opening that still covers the whole booking keeps the pickup.

The scheduled event pickup command checks due items every five minutes. An eligible paid standard item has 48 hours from
cancellation to agree on another arrangement. Its shopper can request a refund earlier. Unstarted personalized or perishable
items are due immediately. Work already started goes through the agreed terms and a private resolution. A work timestamp is
evidence for review. Either party can request a decision. Review disputed work and alternative pickups in the staff queue.
Do not clear a shared order hold until every affected line has been reviewed. A shipping invoice still payable externally
must be reconciled before a refund. Accepted alternatives, fulfilled items and converted shipments are excluded.

The original-provider Stripe refund path reuses one key per pickup and reconciles the result. A request can be pending.
Only show a completed refund once the original item quantities confirm it. Keep other financial holds in place.
**Live automatic refunds default off.** Without a separate approved rollout of
`MARKETPLACE_CANCELLED_PICKUP_AUTO_REFUNDS`, live items go to staff refund review. Non-Stripe payments also need review.
Never use a live order to rehearse a refund. The local tests use fictional orders and a simulated provider.

Booth credits belong to the same maker and issuing organization. Apply them once and check the remaining balance.
Record an external booth refund only after verifying payment. Legacy and custom terms require individual review.

## Personal profiles

Use My profile in the signed-in menu or account page. Create post opens the member’s personal composer.
A member without a public profile can set one up or post in Community without turning on discovery.
A shop owner uses New post in the maker workspace for a business update.

On an owner’s timeline, the prompt opens a text and photo dialog. Closing it keeps the draft on that page until
navigation or refresh. The profile author and public name are checked again at submission. A photo needs a description.
New posts go to moderation. Check My posts for status. Visitor view never provides a composer for that profile.

Only approved personal posts eligible for profile display appear automatically. Hiding a post from the profile leaves
its Community visibility unchanged. Existing curation and private posts retain their visibility. Affiliations are opt-in and
depend on current verified roles. The public profile never grants team permissions.

## Local regression checks

Use the isolated test environment with MarketSeriesTest, MarketDiscussionTest, MarketApplicationsTest,
EventPickupTest, EventPickupReviewTest, NativeMarketplaceTest and SocialNetworkTest. Verify the same grant in
an organizer and a one-date helper session. Repeat the confirmation, cancellation and credit actions, advance the clock,
and verify exactly one effect. Check both the private vendor link and the public page after removing a vendor.
