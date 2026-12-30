# Markets & Makers return visits

[Local supporter levels and personal Home proposal](local-supporter.md)

**Current design brief** · [Maker & Basket](maker-and-basket.md). Review the redesign first. Keep both domains and the existing launch controls.

This is the product plan for the period between market days. Keep the [invited pickup](launch-checklist.md), public marketplace sales and this work independently gated. The private role walkthrough covers 146 baseline views at 390 × 844 and 1440 × 900. Rehearsals, estimates, staging screenshots and private concepts are not evidence of a production transaction.

## What can already be reused

- The discovery feed mixes creators. Following is chronological. Native clips support playback, comments, sharing, product moments and market links. Watch later, a saved product, a public comment and a maker follow are distinct actions.
- [Find people](https://marketsandmakers.com/community/people) requires a signed-in member with a discoverable personal profile. Nearby uses the town or region on that public profile. Supported areas are Upstate SC, Western NC and North Georgia. An unrecognized town starts with its exact label. A missing town starts in Upstate SC. All areas includes profiles without a town. Filters never change a profile. Private addresses, order history and device location stay out of matching. Recheck discoverability, active status, blocks in both directions and selected role badges when displaying results.
- **Suggested friends** stays on the left of Community and Find people for every signed-in member. On smaller screens it follows the first post, starts an empty feed or sits below the people search. Up to three public profiles show a photo or initial, name, town and Follow. The directory respects its current filters. Exclude the viewer, existing friends, outstanding requests and people already followed. Visitors see no profile suggestions.
- **Invite friends** shares a public shopper signup link or offers a copyable link. It never includes a member identifier or sends an invitation automatically. Members who have yet to enable discovery see profile setup instead of names. If nobody else is discoverable, Find people offers Circles instead of an empty search across all areas.
- **Follow** adds a person’s public, profile-linked posts to Following in chronological order. The choice is private and sends no friend request. Find people → Following lists these profiles for one-click unfollow. Blocking clears follows in both directions. Private profiles, other bylines, posts hidden from the profile and Circle conversations stay out of this connection.
- After a completed marketplace sign-in, eligible posts, photos, comments and replies publish immediately, including the first contribution. The same rule applies to maker and organizer stories and Watch discussions. The shop, organizer, circle, product and video access checks still apply. Sessions that lack a completed sign-in cannot publish immediately.
- **Posted** confirms publication. **In review** means the contribution stays private pending a decision. Screening checks the text, byline, heading, photo description and poll options for link floods, apparent payment or prize scams, credential requests and direct threats. Moderators see a reason for matches in the current text. Criticism alone does not trigger review. A report on a published entry sends it to **Reported** and leaves it visible until a moderator acts. Retrying a submission preserves its original time and sends no duplicate alerts.
- Market Passport counts personal milestones for verified pickups, Top 8 makers and saved finds. MarketPerks checks separate event eligibility, funding evidence, commitments and redemption. A regular studio purchase cannot automatically redeem an event benefit.
- The order-level buy-again question is private. Never republish that answer as a review. The existing card checkout uses Stripe Elements, eligible wallets and a separate eligible merchant Shopify checkout.

[Compare maker posts](https://markets-and-makers-walkthroughs.john-collins-4163.chatgpt.site/#/changes/studio-write/m) · [Market introductions](https://markets-and-makers-walkthroughs.john-collins-4163.chatgpt.site/#/changes/studio-intro/m) · [Friends and privacy](https://markets-and-makers-walkthroughs.john-collins-4163.chatgpt.site/#/changes/studio-request/m)

[Posting and review](home-and-stories.md#posts-from-a-phone) now covers photo posts, journals, date-specific introductions, recaps and interruptions. Reopening a draft that had a photo requires the author to reattach it or choose Skip photo. The approved roster opens a maker-specific introduction. Removing the maker keeps the discussion and market link while replacing directions with a lineup notice. The walkthrough uses isolated accounts and the changes retain existing access checks and posting restrictions.

## Delivery plan

1. From a clip, open the featured product, save it privately, follow the maker, ask a public question and reopen the right approved reply. Keep the clip, scroll location and moderation context. Make an empty Following screen useful. Verify both the original upload and an approved re-edit.
2. Make posting easy on phones. Offer camera, photo, short note and a longer studio journal. Reuse moderated attribution and image permission. Let an approved organizer introduce confirmed vendors, link to the correct date and booth and recap the show. Keep products and pickup promises current. Make circles, friends, Top 8, report, block, visibility and alert controls easy to find.
3. On a collected receipt, show private progress and one useful next step. For a durable purchase like a wick trimmer, prefer a new candle or a gift from that shop. Recheck stock, current prices, taxes, cutoff and fulfillment before placing a fresh order.
4. Accept a voluntary public product review only for an eligible, retained, fulfilled order line and its verified shopper. Keep concerns and return requests private. One recognition per member and eligible line, regardless of sentiment. Disclose the incentive before submission and on the review. Exclude duplicates, self-awards and test activity. A refund can reverse an award without silencing criticism. [FTC guidance](https://www.ftc.gov/business-guidance/resources/consumer-reviews-testimonials-rule-questions-answers).
5. For returning buyers, evaluate [Stripe saved payment methods](https://docs.stripe.com/payments/save-customer-payment-methods) with a platform-scoped Customer and CustomerSession, an unchecked opt-in, signed-in customer selection and removal. Card details stay at Stripe. Preserve eligible wallets, verification, manual capture and explicit purchase confirmation. Never use maker bank accounts, login email matching, a different platform’s customer IDs or off-session charging.
6. Improve mobile setup. Prioritize a camera, manual entry and a website. Keep CSV a secondary desktop import. Separate Shopify catalog health from checkout status, put booth decisions before submitted answers and separate internal scoring from applicant feedback.

### Organizer decisions and booth assignment

On a listing-only date, **Set up applications** opens that date’s application settings. An organizer can keep the listing as it is, use an external form, invite makers directly, or enable the hosted form. The dashboard opens the review queue when there are submissions ready to review.

Open **Application settings** from a specific market date to edit the questions for that date. Presets and standard question groups start collapsed. Each group shows its selected count. **Preview questions** shows the working selection, including additional questions and which answers are required. It opens without submitting the settings. **Save this date** stays within reach while editing. A maker who opened an earlier form must reload after the organizer changes the questions.

Run `MarketApplicationsTest` with `DATE_QUESTION_FIXTURES=1`, then `node scripts/qa/marketplace-date-questions.mjs`. The HTTP test saves a date’s questions, submits the updated maker popup and checks the organizer’s saved answers. The browser exercises the organizer preview, preset undo, save and maker popup from phone to desktop widths with those fixtures.

A maker can use **Find a market** from a product’s pickup settings and **Back to delivery** to return to the same item. Only a confirmed roster place with eligible pickup can become a pickup option. Applying does not publish the product or enable pickup.

After saving a draft in Find an event, use **Continue draft** on the same card to reopen the form with its saved answers. The dialog still offers a full-page view. Submitted applications and drafts from closed events open their status page.

New alerts show the maker and market. **Open application** takes an approved organizer directly to that submission, including a confirmation or withdrawal. Older notices still open the market’s application desk. Superseded dates and revoked organizers lose access to these notices.

Open an application to offer a space. Application answers and organizer-only scoring each have their own section. After saving or correcting a decision, return to the same application. The maker sees only the decision and their message. Confirming adds the maker to the roster. Assign booth then opens the confirmed maker’s row on the map. Only the organizer can save an assignment.

Saving or moving a booth returns the organizer to the same maker, confirms the booth alongside the controls and links back to the application. A stale roster or reserved space leaves the original assignment in place and shows the current options beside the affected maker. The maker’s application and the public lineup use the confirmed booth.

Build the Vite assets and run `MarketApplicationsTest` with `REVIEW_CAPTURE=booth-return`, then run `node scripts/qa/marketplace-booth-assignment.mjs` for phone and desktop interaction checks. The HTTP test verifies the saved assignment, denied access and public lineup.

Assigning, moving or clearing a confirmed maker’s booth refreshes one in-app notification for that shop and date. **View booth** opens the maker’s current assignment. Each change is recorded in the audit history. An unchanged save keeps the notification’s read status. The link follows the roster, including dates without online pickup. A later cancellation replaces booth directions with the canceled date. The notification disappears when participation ends. Application email and text choices still apply to application decisions.

**Find a booth** takes shoppers from Directions to the confirmed roster on the same market date. Search puts an exact booth match first. On market day the branded guide shows makers saved on that device ahead of other makers when their booths are assigned. An existing link from a maker introduction still highlights that maker first. Cancelled or past dates hide booth directions. Reassigning a booth updates the public guide without changing any pickup terms.

Run EventBoothsTest with FIND_BOOTH_FIXTURES=1 and run node scripts/qa/marketplace-find-booth.mjs to exercise the current roster in both event layouts.

### Top Maker private pilot

The optional `MARKETPLACE_TOP_MAKER_PREVIEW` flag defaults to false. Approved owners can open More → Top Maker when enabled. Only the shop owner and authorized operations team can review progress or a correction request. The private pilot grants no public badge, money, discount or search boost. Establish timing coverage and review the impact on shipping and studio pickup shops before considering any award.

- Count the last 90 days of paid, fulfilled orders from at least five distinct active shoppers with matching member and email records. Ten orders are required. Count each order once per maker when all retained items for that maker qualify. Skip test data, team purchases, complete refunds, unresolved returns and financial holds.
- Top Maker uses a 95% on-time target with complete timing evidence. Market pickup still requires every retained item ready by opening. Late shopper arrival has no effect. Keep the HQ pickup report separate from shipping.
- Makers can set a ship-from time zone in Delivery. New native shipping checkouts save the item or shop preparation time and zone. The estimated ship date counts weekdays from confirmed payment. Same-day estimates roll weekend payments to Monday. Changed settings do not rewrite existing orders.
- For a shipped order, compare each package’s earliest verified FedEx scan to the original ship date. The last package determines whether it shipped on time. A label or a maker-entered tracking number alone provides no timing evidence. Missing estimates or scans leave the target incomplete. Preserve the original review evidence when ownership changes and only notify the requesting owner while still active.
- Review order timing lists recent eligible orders and finds an older order by its exact number. Each item shows the market opening and first ready timestamp when recorded, or explains what makes timing unavailable. An appeal can attach that order's timing evidence at submission. The shop owner and the authorized review team can see the attached evidence. An answer does not change the order or award a badge.
- A helpful week starts Monday in UTC. Count three separate weeks when someone likes a public maker reply to their own original post or video comment. Use reply publication time. Exclude blocked pairs, team activity, reported content, old editions, purchases of advertising and rating sentiment. Top comment hearts have no other effect on maker standing.
- Request a review keeps one open request per shop. The operations community queue links to Top Maker reviews. Store the submitted counts, reason and the owner’s note in an encrypted operation. The reviewer checks the original records, handles any justified correction there and sends a private answer. The requesting owner gets an in-app alert that opens the exact answer, even after they submit a new request. The alert omits the request and answer text. Neither action changes fulfillment records or issues an award. A later owner cannot read a previous owner’s note or response.
- Independently, a new shopper’s empty Following page rotates one recently opened local shop each UTC day. Shops must match the saved town and have been created and approved in the last 30 days. Search stays explicit and the chronological Following feed stays untouched.

For isolated UI checks, build the Vite assets, run MakerQualityTest with `MAKER_QUALITY_FIXTURES=1` and run `node scripts/qa/marketplace-maker-quality.mjs`. HTTP tests verify storage and authorization. Chromium and WebKit use isolated rendered pages with simulated responses.

## Personal profiles and business pages

Open /community/network/me. New profile setup preselects verified roles and new follows. Publishing the profile is still a choice. Each selected active shop ownership or approved organizer assignment links both ways. Losing access, taking a page offline or removing the link hides the role. Only public scheduled appearances and booths appear. A shopper’s own attendance and the full Friends list stay private. Existing mutual friend permissions still apply.

New follows made while discovery and follow sharing are on appear on the profile. Old private follows stay private. Unfollowing removes the entry. Showing a name in messages and a shop’s follower list remains a separate setting. Use View as a visitor to check the result. Blocked profiles and shops must be absent from counts, pages and author links.

For a maker with multiple shops, write an update in the intended shop and select **Also show on my personal profile**. Every post starts unchecked. The original author, shop, review status and thread stay together. Hiding the post on the profile leaves it on the business page. Verify private, pending, withdrawn, unrelated and blocked entries never surface. Personal posts under a matching public name can be hidden individually. On touchscreens the post editor opens without activating the text field. Tap the field to type, or use the photo button to open the picker directly.

An interrupted personal profile post keeps the draft text and retry key in the current tab for the original account for up to a day when tab storage is available. Closing the editor keeps the selected photo on the page. After a reload or sign-in, reattach the photo or choose **Skip photo**. A confirmed submission clears the draft, including one held for review.

Run CommunityPublishingTest, SocialNetworkTest and MarketLifeTest with BASKET_PREVIEW_FIXTURES=1 and MM_PREFERENCE_FIXTURES=1 after building assets. Then run node scripts/qa/marketplace-basket-shopper.mjs and node scripts/qa/marketplace-profile-preferences.mjs in the project. ProfileFollowTest covers separation of public follows from private messaging.

## Saved finds and Top 8

Saved finds opens the saved products view. A shop’s Your Top 8 action and the Maker fan Passport stamp open the ranked makers. The saved, liked and maker lists have separate URLs. The existing favorites URL opens the first populated list. Private product choices stay off the shared list and no preference changes on navigation.

Opening a bookmarked favorites tab while signed out returns to that tab after sign-in. The saved shelf shows current public prices. Retired or disconnected saves stay under **Unavailable saves**, with a private Unsave action and no unpublished product details. A public item that returns to the catalog reappears automatically. The tab and sign-in links carry no preference changes. Run the favorites browser check with `SAVED_RECOVERY_ONLY=1` to exercise sign-in and removal with isolated fixtures.

From Circles & friends, Top 8 opens the ranked list even when there are saved products. Add makers searches the approved directory by name or city and puts followed shops first. Adding a maker returns to the results so the shopper can add another. The button identifies a shared list before it changes. If a session expires, sign-in returns to the list or picker without adding a maker.

A public profile can show a ranked Top 8 independently of Passport badges and anonymous links. New profiles with no previous list start with Show my Top 8 selected. Existing private and link-only lists stay hidden. Legacy profiles keep their combined link and badge behavior until edited. The shop and picker show the audience. The server rejects stale additions when that audience changes. Creating or revoking a share link in Favorites controls the link. Profile settings control the named list. Saved and liked products remain private.

Run CustomerFavoritesTest with `FAVORITES_FIXTURES=1` after the Vite build, then run `node scripts/qa/marketplace-favorites.mjs`. The browser script uses local fixtures and substitutes for writes, clipboard and device sharing. HTTP tests verify access, ranking, private choices, stale actions and link revocation.

Circles & friends opens Top 8 directly, even when the shopper also has saved products. Your circles puts invitations first and shows joined circles and pending requests for the member’s current profiles. Open a joined circle at its discussion. Friends alerts and changes open the Friends panel. Public circle listings never include a visitor’s membership state.

Build Vite and run SocialNetworkTest with `SOCIAL_HUB_FIXTURES=1`, then run `node scripts/qa/marketplace-social-hub.mjs` for the phone and desktop journey. The HTTP tests accept the real invitation with isolated records and verify which profiles can see it. The browser uses test responses and never sends a live invitation.

## Following local makers and markets

Guests can browse makers or sign in to return to Following. The fixed destination survives password, email, password setup and Facebook sign-in. It never follows a maker on its own. A block by either person filters both Community feeds and the sidebar before pagination. It also excludes shops where the other person is an active member from suggestions and prevents a stale Follow button from adding them. Unfollow remains available.

Following opens local suggestions when empty. A shopper can follow several makers, undo a selection or retry an interrupted request. See posts and the Following tab open the chronological feed. Find makers & markets returns to the picker. Default maker suggestions skip existing follows. A direct search shows existing follows as checked. No private town is added to the URL. The desktop sidebar links to the member’s followed shops. Without JavaScript each follow opens Following immediately.

The same picker shows up to two upcoming markets. Default suggestions match the public address to the shopper’s saved town and state, when provided. An explicit search can also match a market or venue name. Earlier dates from a different town or state, cancelled dates and repeated dates at the same venue do not crowd out eligible markets. Following from the card opens the existing chronological feed and stays separate from attendance, saved event reminders and notification preferences.

Use **Set your town** in the picker to save the town to your private profile and refresh local suggestions. The form updates the same town as Account → Profile. Saving a town leaves the rest of the profile, follows and feed order intact.

The public maker directory offers **New shops** based on creation and approval in the last 30 days. Signed-in shoppers with a saved town can use **My town** without putting that town into the URL. Sparse searches show a separate short list of new makers, local first when a town is saved. Cards use the maker’s public cover or a photo from an approved product. Following from the directory returns to the same search and card. The directory and suggestions omit shops attached to a blocked person.

Run MarketplaceTest with MAKER_DIRECTORY_FIXTURES=1, then run node scripts/qa/marketplace-makers-directory.mjs. The browser uses isolated pages and exercises search, visiting a shop, and returning to the same card after following or unfollowing. HTTP tests verify the writes, authorization, and location filtering.

Choose or clear a town from Find makers. Save only the existing private profile town. Keep the public profile town independent. The saved value stays out of feed HTML and URLs. One-off searches do not change it. If there are no town matches, show general suggestions and say so. Choosing a town does not follow anyone or reorder the Following feed.

The first page of a populated Following feed offers one **New nearby** shop from the same daily rotation as the maker picker. Open the shop or follow it in place. The suggestion skips blocked, already followed and team shops. It stays outside the post list and disappears when there is no eligible shop or when the shopper clears their town.

On a followed market, **See updates** opens the same feed. Public organizer posts appear among maker posts by publication time. Following a venue includes its public dates and recaps. Following an independent event applies to that date. Cancelled, superseded, unpublished and blocked posts are excluded before pagination. Following a market makes no attendance or notification changes.

Following loads older posts from the last ordered publication, using the post type and ID to break ties. Newer arrivals and removed posts do not shift the next group. Back from a discussion or clip can reopen the same group and post, while the Following tab opens the latest posts. Existing numbered links still work. Follows, visibility and blocks are checked again on each request.

Run HomeStoriesTest with BASKET_PREVIEW_FIXTURES=1 after building Vite, then run node scripts/qa/marketplace-following.mjs. The HTTP suite verifies persistence and visibility across sessions. Chromium and WebKit exercise the generated pages with local responses, including a lost maker-follow confirmation and retry, following a market, opening its original discussion and unfollowing it.

## Saved cards in native checkout

The optional `MARKETPLACE_SAVED_CARDS` flag defaults to false. Keep it off until an isolated Stripe account verifies the provider form and the owner authorizes launch. Preserve the current platform API version for existing PaymentIntents. Guest, hosted Shopify, and maker payout flows stay independent.

A signed-in shopper with a fresh native quote can use the [Payment Element with a Customer Session](https://docs.stripe.com/payments/existing-customers?platform=web&ui=elements). The encrypted marketplace operation binds the member, verified store, platform and mode. It stores a Stripe Customer reference. Never match by email or store card data. Keep the same customer on retries and reconciliation. Customer Session secrets are short-lived, sent only in the owner's private payment form, and never persisted. Missing sessions fall back to one-time card entry. A customer creation that cannot be confirmed within 22 hours needs reconciliation before reuse.

Stripe owns consent, saving for on-session use, choosing another card and removal. Only explicitly redisplayable methods qualify. No default future usage, automatic confirmation or off-session charge. The buyer confirms the current total. The existing wallet, bank challenge, reservation, cancellation and webhook paths still apply.

If the saved-card form fails after loading Stripe.js, **Enter a one-time card** reopens the same checkout without creating a Customer Session. The existing reservation and amount still apply. The usual account and bag checks run before a shopper can confirm payment. Reloading the one-time form keeps saving off for that view.

Run NativeMarketplaceTest with MARKETPLACE_CONSOLE_FIXTURES=1 and the current Vite build, then `node scripts/qa/marketplace-card-window.mjs`. The browser uses offline controls. Separately verify an unchecked save box, decline and retry, a different shopper, re-entry after signing out, a subsequent purchase, removal and a bank challenge on the real sandbox form before enabling this feature.

### Interrupted checkout

One-time card entry stays selected through bank verification, payment status checks and sign-in on the same browser and reservation. The session stores the selected checkout reference and original expiration. A different buyer cannot reopen the payment. **Try saved cards again** reopens the saved-card option. Neither action extends the stock reservation.

Sign in to continue returns the shopper to the same browser’s bag. Switch account offers the same route when someone else is signed in. Only the checkout owner sees Resume checkout and its current total. Signing in leaves payment confirmation to the shopper when they reopen the form.

For an idle payment form linked to a Stripe customer, switching apps or leaving the page conceals the checkout body. On return the original order status endpoint checks the session and buyer before revealing the form. A failed connection keeps it hidden and offers a retry. A different buyer returns to the bag. Only an active card-ready response with time remaining restores the form. This read cannot approve a pilot payment, create another Stripe session, renew stock or send a confirmation. An active wallet or bank confirmation follows the existing payment reconciliation path.

An in-progress confirmation shows a payment status message and offers **Check payment status** after 12 seconds. That action starts reconciliation for the same checkout once. A late provider response cannot send a second status request from that page. If the payment countdown reaches zero while the wallet sheet is open, leave the sheet in place. Closing it or trying to confirm after expiry checks the original order without offering a fresh payment.

Adding to the bag, starting checkout, verifying access, checking status and canceling each have their own rate limit. A shopper can still check a payment or cancel it after reaching the limit for starting checkout.

Run the card window browser suite after exporting current fixtures. The offline payment stand-in exercises a simulated app switch, a cached page return, a temporary outage, retry and a rejected member. Validate a physical app switch and wallet handoff separately when testing a supported device. These tests leave the saved-card flag unchanged.

### Stripe form evidence, December 21, 2026

A local rendering of the signed-in card window used real Stripe.js, sandbox PaymentIntents with manual capture and fresh Customer Sessions in the dedicated test account. The bag access and refresh responses were local fixtures. The save choice started clear. The first card declined. Explicit opt-in on retry produced an authorization. A fresh browser showed the saved Visa. Choosing another card and returning to Saved caused no authorization. Place order authorized a second test payment. Removal detached the card at Stripe and a fresh session showed no card. A separate test customer saw no saved method. A simulated 3D Secure challenge reached authorization with Save unchecked, and Stripe listed no attached card for that customer. All temporary authorizations were canceled and test customers removed. No funds were captured.

The wallet element rejected a row limit combined with disabled overflow. Keep overflow automatic with a row limit. Keep the card form expanded and Link out of both elements. Require a matching sandbox publishable key for the same platform that creates the intent. Only accept sessions that confirm saving for on-session use, removal and explicit redisplay. Otherwise fall back to one-time entry. These checks do not verify a real device wallet, a full deployed sign-in cycle, live money or production availability.

### Marketplace checkout sandbox evidence, December 22, 2026

The application routes ran against a disposable database and the dedicated Markets & Makers Stripe sandbox. A buyer signed in, opened a $12.84 pickup checkout, retried a decline on the same intent, and authorized with on-session saving. After canceling, signing out and signing back in, the buyer reopened checkout with the same Stripe customer and authorized the saved card again. Removing the card left a fresh Customer Session with an empty list. A one-time card authorization left the list empty. A second signed-in shopper could not open or approve the first shopper’s checkout, and received a separate customer with an empty list.

Stripe confirmed four canceled intents, zero captured, and removal of both test customers. The app rendered the private payment form with real sandbox Customer Sessions. This run used Stripe test payment methods for confirmation and fixtures for inventory and tax. The earlier Stripe.js exercise covers the provider controls, and physical wallet and deployed checkout acceptance remain separate.

## Back to a clip from a private question

When a shopper opens a featured product from a clip, the product question and the sent conversation offer **Back to video**. Cancel reopens the selected product with its return link. Returning rechecks the clip edition and refreshes the tagged item in the shop drawer. Close it to continue the video. The existing Community or Watch return path retains the feed position. A private question stays separate from public video comments.

Only a same-tab transition from the product into the matching maker conversation carries playback. Each handoff expires in one minute and contains only the public product path, maker ID and existing clip playback information. No message text, recipient contact details or private message IDs are copied into storage or shared URLs. There is no return prompt on ordinary inbox visits. Browsers that disable tab storage still allow normal messaging.

A shopper can open the item question before the product's JavaScript has loaded. The thread restores the clip only when the referrer, recent same-tab clip handoff and the question's item agree.

Build assets and run BasketWatchTest with BASKET_PREVIEW_FIXTURES=1. Set CLIP_QUESTION_ONLY=1 and run `node scripts/qa/marketplace-basket-watch.mjs` to exercise the clip, follow, cancellation, private send, return and original feed position using isolated pages and a local test video.

**Open message** on a private shop alert goes to the exact incoming question or reply, including messages on older pages. Product questions show the item and option in the recipient’s alert. The alert keeps message text and the shopper’s name private. On open, resolve the existing notice key in the signed-in recipient’s conversation and confirm current shop ownership when opening as a maker. The conversation highlights the message and clears that alert after rendering it. **Back to alerts** restores the selected filter and page. Existing invitations still open the thread, and a deleted message or lost permission returns to alerts with a short explanation.

**Reply to question** in a maker’s inbox keeps the original item with the answer. The shopper can open **View question** from that answer to jump to the original message, even after the conversation spans several pages. The link stays inside the private conversation and leaves other alerts unread.

The original question shows **View latest reply** when the shop has answered that specific question. It opens the linked reply on its actual history page. An ordinary chat message does not become an answer. If the latest reply is removed, the question links to the previous linked reply when one exists. Opening an unavailable reply leaves other alerts unread. Build Vite and run `BringToMarketTest` with `MARKETPLACE_LINKED_REPLY_FIXTURES=1`, then run `node scripts/qa/marketplace-linked-replies.mjs` to check the two directions on phone and desktop.

When a private product question starts from a clip, the focused question and its linked replies offer **Watch original clip**. Opening an alert in a fresh tab brings the answer into view within the message list and keeps the maker and Back to alerts visible. Only the public video, edition and exact tag are saved with the private question. If the edition changes, the tag disappears, or the viewer blocks the maker, the conversation remains readable and the video link disappears. The public link contains no conversation details. Playback time and feed position stay in the original tab.

Opening an inbox, alert list or private thread while signed out prompts for sign-in. The original browser keeps a short-lived destination for the exact message, product question or linked reply. After sign-in, check the shopper’s own thread or the maker’s current ownership before opening it. The sign-in URL carries only a temporary handle. An expired handle, different browser or account without access opens that account’s own inbox.

Build Vite and run `MakerConversationsTest` with `MARKETPLACE_INBOX_RETURN_FIXTURES=1`, then run `node scripts/qa/marketplace-inbox-return.mjs` to verify the sign-in form and focused message in shopper and maker views at phone, tablet and desktop widths.

**Mute alerts** in conversation settings keeps that thread out of the member’s Notifications and bell count while muted. The Inbox keeps the conversation and its unread count. The choice applies to the current member only, including when a shop has several owners. Unmuting restores alerts for any messages still unread. Members can continue the conversation and change the preference without unfollowing the maker.

Run MakerConversationsTest for an older reply, a prefetched page, retries, separate unread counts and lost access. BasketWatchTest covers the item-linked question and the separate return to video.

Renaming a still-public product leaves **Watch original clip** on its linked question and reply. The message keeps the item name shown at the time of the question. Delisting the item, removing its tag or replacing the published clip edition removes the shortcut and keeps the message readable.

## Opening video notifications

**Sign in to comment** on a longer video reopens that video's discussion after sign-in. An explicit sign-in click from a native player keeps only the public video ID, edition and playback position in this tab for ten minutes. If the edition still matches, the cover offers **Play from** the saved time. Returning opens the discussion with playback paused and leaves the comment form empty. The continuation works without tab storage. It is separate from the Watch preference to remember viewing positions across visits.

Show only the public display name and an excerpt of the current approved comment. Use the video's maker image if available. The notification list and its open action both check the recipient's inbox, current membership, blocks, edition, publication, playable media and comment settings. Messages stay separate. The open action is a CSRF-protected POST. The server chooses the target from the notice, clears that single unread flag and redirects to the existing public discussion URL. No notification key or account information goes into the shared URL. If the discussion disappears while the list is open, return to notifications with a short explanation. The public discussion permalink retains its existing behavior.

Build Vite, then run VideoCommentsTest with BASKET_PREVIEW_FIXTURES=1. Run node scripts/qa/marketplace-video-alerts.mjs for shopper and maker trips at four widths in Chromium and WebKit. VIDEO_ALERT_OUTPUT sets the local capture prefix. Browser fixtures use a loopback redirect. The feature tests cover the real permission checks, read state, replay, moderation and selection of older answers.

## Signing in from a clip

A guest who chooses Follow sees the maker and an explicit **Sign in and follow** action. After sign-in the server rechecks the published clip, playable file and maker. The player reads the follow state from the signed-in response. A missing film can still lead to the followed maker's page. A return destination alone can never follow a maker.

Ask, Like and Report reopen the relevant control. The shopper must still type and submit a comment, press Like or send a report. Signing in does none of these. The browser keeps only the clip ID, revision, position, playback state and public feed location for up to 20 minutes in the same tab. It discards the timestamp for an edited clip. No draft, password or verification link goes into that handoff. When browser storage is unavailable the account flow can still return to the clip.

Run BasketWatchTest with BASKET_PREVIEW_FIXTURES=1 after building Vite. CLIP_LOGIN_ONLY=1 runs the focused sign-in trips in scripts/qa/marketplace-basket-watch.mjs. CLIP_LOGIN_OUTPUT selects a local capture prefix. The player uses a synthetic clip and the browser intercepts account writes. Application tests verify real records in an isolated database.

If a session ends while saving an item, liking a product or following in Clips, **Sign in again** reopens the product or the same clip. The same tab restores the selected item and playback position when the edition still matches. After sign-in, choose the action again. A still-active account can return directly with fresh controls. If the selected item disappears from the clip, the shop shows its current availability. Run the browser test with `CLIP_EXPIRY_ONLY=1` to exercise failed requests, sign-in and explicit retry.

## Saving a connected store option from Clips

A public Shopify option uses one private favorite across the clip, product and saved list. The catalog source, maker, store domain and variant must match exactly one public selection. Unmatched video items keep their own tag. Older saved tags resolve to their current public selection without a write. Removing that option also clears matching older bookmarks for that shopper.

Sign in to save returns to the selected store option. Signing in alone creates no preference or order. The shopper chooses Save, then Back to video restores the paused moment and rechecks the shop. A product opened from the saved list in another tab has no video history. Sold-out options can be removed from the saved list.

The player records a short-lived same-tab return for product forms as well as preview links. The server still rechecks the product and handles the redirect. Playback details stay out of shared links and account callbacks.

Build Vite and run BasketWatchTest, CommunityTest and VideoCommentsTest with `BASKET_PREVIEW_FIXTURES=1`. Run `node scripts/qa/marketplace-basket-watch.mjs` separately with `CLIP_LIVE_ONLY=1` for a native form redirect and `CLIP_STORE_ONLY=1` for the connected product. Both use loopback responses, a local video and simulated sign-in. The HTTP suite separately verifies session routing, the stored bookmark, other shoppers, removed options and the absence of public responses.

## Returning from a featured item

The product drawer checks current options every time it opens, including on Browser Back. The maker’s shop stays accessible during the check, after a failed request and when the option is missing. A valid timed tag switches to a compact view of that product and its tagged options. The full Shop drawer keeps the maker link. Each current option has its own price, product button and private bookmark. Favorites shows the exact saved option. The listing links back to the video for same-site visits.

An immediate return uses the player's browser history entry when available. The fallback opens the exact clip and keeps valid maker, playlist and theme filters. Both paths recheck the clip and edition. Playback state stays out of shared links. The player respects reduced motion, data saving and autoplay limits. Opening the shop pauses playback. Closing it resumes a playing clip where supported, and a clip that was already paused stays paused. From the player, Back returns to the Community or Watch card.

A guest opening a tagged marketplace item can sign in or create an account. The public listing ID travels through the password, email or provider flow. After authentication the server checks the current listing and maker and uses the current slug. An unavailable listing returns to Shop. A separate tap is required to save or like. This handoff has no effect on checkout or the shopper's default workspace.

For a same-tab sign-in, Back to video can restore the tagged option and paused time for up to 20 minutes. A new tab or browser can still open the product from the email link. The link carries no playback state. Browser storage contains no authentication details. A return to a different film or revision discards the old position.

Run the guest browser case with CLIP_GUEST_ONLY=1 and set GUEST_OUTPUT to a local screenshot prefix if needed. CustomerFavoritesTest and CommunityLoginTest cover sign-in and provider callbacks with fake mail and providers.

Build Vite and run BasketWatchTest, ClipShopTest, CustomerFavoritesTest, VideoCommentsTest and CommunityTest with BASKET_PREVIEW_FIXTURES=1. Run node scripts/qa/marketplace-basket-watch.mjs to test the return trip in Chromium and WebKit with a local video and rendered pages. CLIP_ITEM_ONLY=1 selects the product flow. CLIP_ITEM_OUTPUT sets the capture prefix. The isolated application tests cover the underlying preference, response and visibility rules.

## Video questions and replies

On a video from a shop you actively own, **Reply as maker** selects that shop. The reply composer shows the question and the public author. You can still select Yourself. Other viewers start with a personal reply. The server checks current authority, blocks, the video edition and the parent again at submission. Only a published reply can alert the shopper.

Each unfinished comment or reply keeps its text, public name, author, consent choice and retry key separately in the open page. Close a reply to return to the original comment. **Resume reply** reopens that question’s draft. Leaving or refreshing the page clears drafts. A long video stays in place while sending and offers **Write another** after confirmation.

Run VideoCommentsTest with BASKET_PREVIEW_FIXTURES=1 after a Vite build. Then run node scripts/qa/marketplace-video-alerts.mjs. It uses local pages and a synthetic film to check questions, separate drafts, interrupted delivery, reply alerts and paused playback. The application tests cover persistence, loss of shop permissions, duplicate requests and moderation.

In a clip, Ask opens the discussion without leaving the player. The consent checkbox and Send button appear while composing. The public name is optional. Expand community rules for details. A successful submission shows its moderation status and offers My contributions or Back to video. Closing and reopening the sheet keeps unsent text in the open page. If a send is interrupted, the same tab can restore it for 20 minutes after a reload or sign-in. Only the original account and video edition can restore it. The shopper must confirm the rules again and can discard the draft.

Keep the request key until confirmation. A retry with different text, author, parent, public name or edition cannot silently succeed. Approval, hiding, withdrawal, member blocks and alert preferences remain server decisions. A reply notification points to the specific answer even when newer comments have pushed it to another page.

Open **Video alerts** on a question or reply notification to mute that video's new comments and replies. **Notifications → Alert settings** lets a member restore individual videos, switch all video alerts on or off, or open text preferences. A mute applies to the video across editions and preserves follows, visible discussions, prior alerts and order messages. Restoring video alerts delivers future activity. The return study counts an enrolled member once if they have a mute or all video alerts switched off.

Build Vite and run BasketWatchTest and VideoCommentsTest with BASKET_PREVIEW_FIXTURES=1, then run `node scripts/qa/marketplace-basket-watch.mjs`. Use only disposable test data. Browser checks simulate an interrupted send and return to a server-rendered, approved answer. HTTP tests exercise the actual writes and moderation. No live alerts are sent.

Build Vite and run BasketWatchTest and VideoCommentsTest with BASKET_PREVIEW_FIXTURES=1, then run `node scripts/qa/marketplace-basket-watch.mjs`. Use only disposable test data. CLIP_COMMENT_RECOVERY_ONLY=1 runs the interrupted send, reload, account and edition checks. HTTP tests exercise the actual writes and moderation. No live alerts are sent.

## Shop rewards and marketplace sales

[Try the shopper and maker examples](https://markets-and-makers-walkthroughs.john-collins-4163.chatgpt.site/#/social/funding) · [M&M Advertising review](advertising-review.md)

The calculator is an optional preview in **Shop tools** and **Finances**. It cannot enroll a shop, issue credit, change a sale or deduct a fee. The default preview is **% off next order**. The second choice is **Store credit**. Both are limited to the issuing maker. Rewards remain off until the owner explicitly enrolls. Never show an aggregate shopper wallet across unrelated makers.

| Maker choice | What the shopper sees | Standard example |
| --- | --- | --- |
| Off | No reward | On a $12 order the maker keeps $10.19 |
| 5% off next order | “5% off your next Modern Forestry order” | The original $12 sale still pays $10.19. A later $20 candle sells for $19. The maker keeps $16.28 after $1.90 commission and $0.82 processing |
| 5% store credit | “You earned 60¢ at Modern Forestry” | The $12 sale sets aside 60¢. The maker keeps $9.59. Applying the funded 60¢ to a later $20 candle leaves $19.40 before tax |

For coupons, present terms, eligibility, expiry and the saving at checkout. Apply once, never stack with another discount on the same item and restore unused eligibility after a cancelled purchase. No deduction until used. In a mixed bag, never reduce another shop’s proceeds. Confirm the final price, pickup date, eligibility and stock again when a shopper returns.

For store credit, a monthly maximum is optional. Show the most the maker wants to give. Read the amount shoppers already earned from posted records. Never require the maker to key it in. If shoppers already earned $49.75 of a $50 maximum, the next eligible $12 order can earn 25¢, leaving $9.94 for the maker. In the preview, a clearly labeled example simulates that month. Issuance, redemption and real balances still require implementation and approval.

### Separate agreement for a marketplace sale

New, standard native agreements may include the separately versioned sale allowance below. Preserve original receipts and agreements, including legacy rate acceptance. Omission never supplies permission. Shopify checkout and negotiated pricing stay separate. The source control setting is `MARKETPLACE_MAKER_SALE_TERMS`, disabled by default. Do not switch on terms or an operator discount during a walkthrough or release.

> Markets & Makers may discount your eligible items by up to 10% for a marketplace sale. You cover the discount. We calculate commission on the discounted merchandise price, excluding tax and shipping. Discounts do not stack. Larger discounts and paid ads each need separate approval.

A 10% sale takes a $20 item to $18. At standard rates, $1.80 commission plus $0.79 processing leaves $15.41. For two participating shops selling a $20 candle and a $15 mug the shopper pays $31.50 before tax. If only the candle qualifies, the shopper pays $33. The standard processing fee is 3% plus 25¢ once per paid order, allocated by discounted merchandise value. Preserve existing negotiated and retail rates. A separate marketplace-funded subsidy follows its own original fee basis.

When available, operator control starts at zero and accepts 0–10%. Recheck the exact shop, signed clause and applicable rate when creating checkout. Round item savings down to a cent to stay within the signed maximum. Freeze the original price, markdown, payment price and receipt reference. Test stale offers and existing holds, one eligible shop beside one excluded shop, refund retries, shipping, tax, and account statements before activation. Larger discounts, paid ad invoices and recurring placements must stay off until the owner separately approves the quote, scope and dates.

### Acceptance before any reward enrollment

- Record shop, actor, policy version, selected method and rate, effective date, timezone and optional maximum. Keep historical agreements, pending commitments and reserves intact. Agree on closure, refunds, accounting and outstanding obligations before issuing real rewards.
- Reserve any budget atomically across concurrent orders. Expire abandoned reservations. Issue once after eligible paid fulfillment. Reverse unused credit on refunds, send spent-credit cases to review and preserve earned amounts when future issuance pauses.
- Use integer cents and immutable policy and order references. Reconcile reserved, issued, redeemed, reversed and outstanding amounts per shop. Never deduct prepaid credit twice or combine it with platform income, sponsorships, other makers’ funds or the refund reserve.
- Test opt-out, concurrent claims, order retries, month boundaries and cross-shop rejection. Keep private issue resolution, critical reviews, recognition and paid advertising independent.

## Private product questions and replies

On a shared Shopify product, a signed-in shopper can follow the maker and open a private question about the selected option. Followers go straight to review. Only **Send question** sends a message. A changed price requires review and an explicit resubmission. The question keeps the original price and quantity in the conversation. An unavailable option loses its current photo and link. Messaging creates no order or inventory hold.

A new message notification points to the specific message inside its authorized thread. Resolve the page at open time, since newer messages can move the reply onto an earlier page. Existing notifications and invitations keep their original conversation links. Blocking in either direction prevents new messages, including attempted sends from an already open page. Conversation history remains readable. A closed thread stays closed after an unblock.

Build assets and run BringToMarketTest with OPTION_CHAT_FIXTURES=1, then run `node scripts/qa/marketplace-option-chat.mjs`. The HTTP tests cover a price change, retry, ownership, 31 later messages and withdrawal. MakerConversationsTest covers both directions of blocking. The browser uses captured server pages and intercepts writes. MarketplaceChatTargetMySqlRecoveryTest verifies old notifications and migration retries on disposable MySQL.

## Advertising and repeat sales

Use the [advertising review](advertising-review.md) to compare the shopper card, owner signup and approval, one-time placement versus a monthly subscription, and renewal and cancellation controls. Review impressions, CTR, fulfillment, refunded sales and incremental contribution after spend. The existing managed flow takes a free inquiry. The [interactive walkthrough](https://markets-and-makers-walkthroughs.john-collins-4163.chatgpt.site/#/social/ads) uses sample numbers. It cannot book a campaign.

## Evidence and success measures

The baseline ran ten local feature suites covering social, video, follows, feedback, favorites, discovery and perks. 98 tests passed initially. The three not run initially passed in separate fixture and encoder runs after enabling browser fixtures and supplying a compatible local FFmpeg/FFprobe. No production provider calls were used to validate social behavior. Demo orders, comments and submitted photos are isolated fixtures.

For the first eligible cohort, compare 7-day and 28-day return visits, questions receiving a meaningful reply within 48 hours, opens of the correct reply, repeat fulfilled purchases by 60 days and on-time handoffs. Report each numerator, denominator, window and cohort size. Exclude test accounts, self-interactions, unfulfilled orders and fully refunded purchases. Track blocks, muted alerts, missing replies, refund and complaint rates alongside discovery share for new makers. Insufficient data is unknown. Avoid storing private message content, payment data or public purchase histories for analytics.

### Return visits in HQ

The optional study is off by default. A small roster of genuine marketplace member IDs in `MARKETPLACE_RETURN_STUDY_MEMBERS` makes the invitation available in Notifications. Keep out staff, testers, demonstration identities and paid traffic experiments. An invitation never enrolls anyone. A member must choose Join the study. The first 90 days start at that choice. Removing the roster stops observation and hides the report. Existing participants can still erase their observations. Withdrawal clears the encrypted study payload and rotates the form version to reject stale submissions. It leaves operational records and notification preferences alone.

Only authorized marketplace operators can open HQ → Return visits on the app host. The study follows each participant for 90 days. It compares distinct orders in a 60-day window, while the [HQ sales overview](../operations/marketplace-hq.md) counts customers buying on separate days in the selected period. The report shows each numerator and denominator. Unknown means there is no eligible denominator yet. The first and last days of separate participants may differ. This is an opt-in sample, so avoid extrapolating to all visitors.

- Count successful signed-in browsing pages, including the Community feed, once per UTC day. Skip previews from Studio, prefetch, JSON, guest traffic and requests with DNT or Global Privacy Control. Count another day within days 1–7 and 1–28 after first observation. Wait for the full window in each case.
- Review visible top-level video questions containing a question mark after 48 hours. Exclude the maker’s team and hidden or reported content. Keep the earliest qualifying window for each question. Count an approved answer from the featured maker within 48 hours once, even across multiple replies. The asker's like on such an answer is a helpfulness signal. A focused open requires the right reply on the asker’s rendered page. Neither metric establishes that someone read the full reply.
- Members can separately opt in to private product question measurement from the study’s Notifications panel. Start with questions successfully sent after that choice, skip requests with privacy signals, and count one answer within 48 hours per mature question. A reply must explicitly refer to that question in the same private conversation. An open counts only when the shopper opens the exact timely reply. The team sees aggregate counts. Only question and reply references enter the encrypted study record, and members can erase those references without leaving the study or deleting their messages.
- Count a second distinct, fulfilled purchase within 60 days of the first qualifying purchase in the study. Exclude guests, test orders, team items, unresolved holds, full refunds and unfulfilled purchases. Late reversals can reduce a previous count. Report verified fulfillment for cleared marketplace orders with paid items remaining. Count item refunds and private help requests across paid orders, including orders under review and fully refunded orders. A help request does not establish fault.
- A settled partial refund leaves the paid merchandise the buyer kept eligible once it is fulfilled. The Shopify handoff panel shows confirmed, refunded and fulfilled receipts for checkouts the member started, using the latest locally verified Shopify status. The 60-day repeat rate uses verified marketplace orders. Missing Shopify fulfillment status is shown as missing coverage. No provider calls or additional observations are needed for this report.
- Ready by market opening reuses the Top Maker evidence. The collection rate compares verified collection times with the original event pickup window for each retained item. Timing coverage uses orders marked collected at a market, including missing or rearranged timing evidence in its denominator. Shipping and studio pickup are outside the timing rows. For a market pickup, both fulfillment and recorded collection must occur within the study window. Both must also fall within the repeat deadline for the order to count as a repeat. Count the first set of local suggestions per member-day. Current video mutes and people blocks come from existing choices. Missing timing or an incomplete measurement window cannot produce a pass.
- Each member has one encrypted `mm_return_study` operation for enrollment, UTC visit days, focused reply references, opted-in product question references, private order-help references and suggestion totals. Existing consented source records supply the rest. No additional card data, URLs, message bodies, IP addresses, raw search terms or browsing paths are stored. The collection window closes after 90 days. Encrypted observations remain for reporting until withdrawal. Review retention, privacy notices and the invited roster before enabling the feature. The roster is installation-specific and does not change commerce permissions or invitations.

Build assets, run ReturnStudyTest with `RETURN_REPORT_FIXTURES=1`, then run `node scripts/qa/marketplace-return-report.mjs`. The private captures use simulated shops and dates. Browser fixtures exercise the controls, while HTTP tests verify authorization, persistence, removal and calculations.

## Find a maker from a previous purchase

Open **Your purchases** at `/account/purchases`. **Shop again** opens the current catalog. **Receipt** opens the original order. Each maker appears once, with one receipt link per order. Marketplace orders show retained quantities. Partially refunded Shopify receipts show the original items with a refund label. Verified booth sales disappear if reversed.

On eligible orders, the bag review offers at most one available refill from the maker of a retained tool. If the first tool has no match, the next tool can still qualify. A suggestion never goes into the bag automatically.

To add an outside receipt, search for a maker and select the shop. The buyer must consent to share the receipt details and account email. Pending requests can be withdrawn. A confirmed receipt is a removable private note. It creates no order, automatic follow or award.

For a local browser check, build Vite, run PurchaseHistoryTest with `MAKER_HISTORY_FIXTURES=1`, then run `node scripts/qa/marketplace-purchase-history.mjs`. The browser uses local response snapshots and intercepts submissions. PurchaseHistoryTest and VerifiedMarketSaleTest cover the database, ownership and reversals.

## Pickup receipt review

In Community’s **Privacy & alerts**, shoppers can choose to display aggregate purchase and pickup totals on a discoverable profile. Existing profiles need to choose this setting because the old checkbox state did not record an explicit choice. Only retained, fulfilled marketplace orders tied to the shopper’s account contribute. A shipment can count as a purchase, with no market visit or pickup. Historical guest receipts, connected-store receipts and linked in-person purchases stay private. Amounts, order numbers, products and market names are never included in the profile totals.

[Compare a collected receipt](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/compare/pickup) at phone, tablet and desktop sizes. The two captures use the same synthetic pottery order and review branding.

MarketPassport counts each member's qualifying order once, even after repeated visits and partial refunds. Shipped alternatives, missing or future handoffs, test orders, staff purchases, guest email matches, held sales and fully refunded lines do not earn pickup progress. An unresolved refund pauses recognition for the order. An open return pauses recognition for that item. A cleared order can still count when the shopper kept a verified item. A historical shop membership also excludes that maker from the member's count. A stamp is personal progress. It never issues credit or redeems a perk. The buyer can reopen the approved maker or view their Passport if the maker is unavailable.

“Would you buy again?” stays private. The separate support form retains the order reference. A public review has its own form, consent, moderation and private recognition. Run OrderFeedbackTest with BASKET_PREVIEW_FIXTURES=1 and a current asset build, then node scripts/qa/marketplace-pickup-passport.mjs. Keep generated HTML local.

The order popup, receipt and private review form use the option saved at checkout. Catalog edits cannot rename a purchase. Older orders without a recorded option show the purchased title on its own. Refunded items are labeled **Refunded**, while a retained collected item can still count toward Passport. The pickup receipt keeps its payment breakdown through pickup and refunds. Its original total comes from the order and the refund label comes from recorded refunded quantities.

## A maker answers a shopper in Community

Reply opens one public composer under the chosen comment. The maker chooses the shop under Post as. Switching the target or canceling preserves unsent text. The original comment stays visible during composition. Personal names apply only to personal responses.

Answers keep the story as their parent and point to one original comment on that story. Show them in publication order with a link to the question. Only the question author receives the reply alert, once published. Do not alert the author for a self-reply. Recheck visibility, blocks and shop or organizer access before publication. Removed questions take their answers out of public results. Answers may earn hearts. Only original comments qualify for Top comment.

Build Vite and run CommunityTest.php with ANSWER_CAPTURE=after, then run node scripts/qa/marketplace-comment-answers.mjs for keyboard and touch interactions on the rendered test pages. The feature suite exercises submission, moderation, retries, alerts, photo viewer, page links and blocking.

## Verified product reviews

[Compare receipts](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/compare/reviews) · [Submission and moderation](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/compare/verified) · [Published review](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/compare/published)

The private walkthrough uses a one-star example. It shows actual screens rendered with an isolated order. No shopper text from production appears in the study.

- From a receipt, **Review item** opens a separate form. The shopper chooses one to five stars and writes a review. Publication requires explicit consent. Private answers, order help and returns each keep their existing purpose.
- A review link keeps its exact item or published review through sign-in. The return checks the signed-in buyer and original order. An expired submission opens a fresh form and never replays the POST. The latest unfinished rating and review text can be restored in the same tab for 20 minutes, for the same buyer and line. The draft carries no publication consent or private support message. Once the tab displays a saved or ineligible review, it clears the draft for that item.
- Report a problem privately opens the support form on the receipt or review. It sends the support message and validated order context to marketplace support. The verified buyer can reopen the receipt to see their latest report reference and reopen an item review to see the reference for that item. Only the reference is shown. Retrying an older request returns its original reference without replacing the newer one. Editing a delivered request requires a separate confirmation. Support reports never publish a review, contact the maker or grant a stamp. The optional return study counts the new report once per order, without collecting text.
- If sign-in expires while sending a private report, keep the message in the open tab and offer sign-in in a new tab. An explicit retry checks the same buyer and receipt or item before sending with a fresh session token. Keep the original request ID so a lost response cannot create another report. The text stays out of browser storage.
- At submission, verify the signed-in member and order email, retained value, fulfillment or event handoff, active listing and maker, prior shop memberships, payment holds and returns. A guest email match alone does not qualify. Recheck the purchase under a lock. One unique review belongs to each order line across retries and quantity changes.
- Operators use Community moderation. Review text appears without the star rating in the queue. Publishing, rejecting, hiding or dismissing reports requires an authorized operator and creates an audit entry. Rejections and removals require a reason. Reports alone leave a review visible. The shopper can withdraw a review even after a refund. Withdrawal removes rating and body and keeps a record to prevent another award.
- An approval, rejection or removal appears in the buyer’s private Notifications with the original item and a link to that exact review. Opening marks only that notice read and checks purchase ownership again. Back to alerts returns the same buyer to the original notification page and decision. A direct visit to a review keeps View order as the primary way back. The inbox shows no review text, rating or moderation reason. A newer decision replaces the old notice. Withdrawing the review removes its notice. These updates stay in the app.
- Public product pages show approved reviews for that exact listing and maker. Editorial items require a confirmed catalog binding. The public view omits reviewer names, profiles, order references and private feedback. Other signed-in viewers can report a review. The author can open **Manage my review**. That route checks review ownership and order access again. The public product link carries only the review identifier. It locates the author’s page using visible reviews in publication order, with higher IDs first for ties. Blocked relationships and inactive authors are excluded. A full refund explains the missing stamp only on the private review screen.
- **Save draft** keeps a rating or text private to the buyer. **Continue review** on the receipt reopens the current draft. A buyer can still discard a draft after a full refund. Saving a draft never records publication consent. A second tab must reload when the saved version changes.
- **My reviews** in the private Passport shows moderation status and eligible review stamps. Each edit requires fresh consent and a new moderation decision. Private support messages stay separate.
- Display one private, nonmonetary review stamp on the receipt and review status for each published, eligible line. Every rating gets the same treatment. A settled partial refund leaves the paid, fulfilled units the shopper kept eligible for review and recognition. A full item refund removes recognition and leaves the review available. This never grants Passport pickup progress, a coupon, cash, a MarketPerks redemption or a change in maker payouts.
- When a product has visible reviews, its rating and verified review count link to the reviews. The rating filter includes counts for each star level. Filtering leaves the product-wide average intact. Both the summary and the list use the same visibility rules.

When a product review is declined or hidden, its verified author can choose **Edit and resubmit** from the receipt’s review page. The editor shows the reason, keeps the rating and text, and asks for fresh public consent. Sign-in returns the author to the editor. Text entered in the same tab can be restored for that moderation decision. The replacement stays private until an operator approves it. The review keeps its original purchase and review ID. A retry keeps one submission, and an operator viewing older text must reopen the queue before deciding. Fully refunded purchases can still correct a previously verified review. The stamp remains tied to an eligible purchase and carries no cash value. Private order help uses the separate support form.

### Release and verification

The additive migration creates marketplace_product_reviews and marketplace_product_review_reports. Apply it before enabling MARKETPLACE_PRODUCT_REVIEWS. The flag defaults to false, independently of the brand preview. Keep it off in production pending review. Turning it off retains data. The marketplace checkout, financial settings and production DNS are unchanged.

Run ProductReviewsTest, OrderFeedbackTest and CommunityTest in the isolated test environment. With a current asset build, set BASKET_PREVIEW_FIXTURES=1 for the tests, then run node scripts/qa/marketplace-product-reviews.mjs and node scripts/qa/marketplace-pickup-passport.mjs. The HTTP tests perform the writes. The browser checks use the resulting local HTML and capture form submissions without sending them to a provider. Keep fixture HTML local.

Set REVIEW_DISCOVERY_FIXTURES=1 when running ProductReviewsTest to exercise the product rating link and filter with node scripts/qa/marketplace-review-discovery.mjs.

Set `REVIEW_DECISION_FIXTURES=1` and run `node scripts/qa/marketplace-review-decisions.mjs` to open a decision on a phone or desktop, view the exact verified review and find its separate private help form.

## Attendance and repeat purchases

[Walk through the private pickup example](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/site-map.html#pickup).

- Distinguish saving a date, choosing to attend and paying for pickup. Only the latter two count. Tell shoppers before payment that a paid market pickup includes attendance and an email reminder. Do not require a separate RSVP. Store pickup and shipping do not count. Count a shopper once per event, even across maker lines, orders and voluntary plans. A full reversal removes that reason for attending. Keep an independent RSVP or another eligible order intact.
- A shopper can withdraw permission to show a name independently of attendance. Recheck the visible community name and organizer assignment. Never include shopper email addresses or phone numbers in the roster. Vendor check-in and expected shopper count are separate.
- Use the event pickup schedule for paid orders. Queue one buyer reminder per order and market starting 24 hours before opening, including a later payment before the end of the market. Recheck the current date, market status, remaining quantities, identity, sender, merchant scope and delivery suppression. Skip collected, refunded, canceled or rerouted items. Avoid sending a second voluntary reminder for the paid visit. Keep optional text messages subject to verified consent and current event preferences.
- Applications use one market per submission. Restore the intended event after sign-in and show existing drafts or decisions. Save alert choices per member, maker and market. The application alert preview is limited to local and testing environments with MARKETPLACE_BASKET_DESIGN_PREVIEW enabled.
- The organizer dashboard opens **To review** when there are applications that organizer can decide. **Follow-up** groups open offers, change requests and waitlisted shops. **All applications** keeps the full record and status filters. An offer or another decision keeps the current application open and offers the next undecided application. Maker confirmation and booth assignment stay separate. Use MarketApplicationsTest with QUEUE_CAPTURE=1 and run `node scripts/qa/marketplace-organizer-queue.mjs` for the dashboard-to-booth flow.
- [Shop again](https://maker-and-basket-preview.john-collins-4163.chatgpt.site/#/compare/again) is a fresh basket. Recheck ownership, variant, availability, current pricing and pickup terms. Do not silently add suggested products, charge the shopper or change an old receipt. Keep hosted checkout separate.
- When both marketplace and maker-store bags are empty, a signed-in shopper can reopen current saved products or visit the latest public maker from their own fulfilled marketplace order. Each find opens its exact product page. Inventory, availability and terms are confirmed there before the shopper can add it. Refunded lines with nothing retained and test orders never suggest a maker. Guests can browse the shop. Set EMPTY_BAG_FIXTURES=1 for CustomerFavoritesTest and run node scripts/qa/marketplace-empty-bag.mjs to check both paths on mobile and desktop.
- When a deadline passes on Shop again, disable the expired offer and clear its consent. Keep other options for that product available for explicit selection. With no options left, omit that line from the total and form, offer the maker’s shop and retain other lines. Only a shopper action adds the remaining items. The server rejects an expired selection as a whole, leaving the existing bag intact. Build assets, run ShopAgainTest with BASKET_PREVIEW_FIXTURES=1 and use node scripts/qa/marketplace-shop-again.mjs to exercise both expiration paths.

Apply the RSVP choices and application alert migrations before enabling these paths. MARKETPLACE_MARKET_REMINDERS and MARKETPLACE_SHOP_AGAIN default to off. Required transactional pickup reminders also depend on the existing order mail configuration and scheduler. Verify mail and callback delivery in an authorized environment before enabling the pickup rollout. Private screenshots and in-memory delivery tests do not establish live readiness.

A published cancellation keeps the date, applications and assigned booth history accessible. The application desk rejects offers and booth edits from previously opened forms. The booth map, check-in and outside vendor desk also reject stale assignments and attendance updates while the cancellation is active. Organizers can still review payments, record a refund and clear the notice from **Customize page**. The vendor reminder worker rechecks the notice before sending. A booth payment that arrives late is recorded without confirming the maker for the canceled date. The public guide retains the cancellation and removes visit actions.

New cancellations posted from the announcement editor stay in the date’s history until the organizer clears or replaces the notice. An earlier display deadline cannot reopen application intake or booth assignment for those cancellations. Existing timed notices, weather and schedule announcements keep their chosen expiration.

If a pickup address changes and stock falls, show the revised details and available quantity together. Require fresh consent before changing the bag. If a delivery option becomes unavailable after a repeat item enters the bag, offer another eligible option even when it can supply fewer units. Show the new quantity on the action. Recheck stock and any new pickup terms on submission. A stale choice leaves the bag intact. The shopper reviews current shipping and tax and confirms payment in checkout.

### Signed-out shoppers opening an order

Ready orders have a **Show pickup code** button outside the details panel. The order list never renders the code itself. The button opens the exact item on the private receipt, including after password or email sign-in. The receipt rechecks ownership and readiness on every request. A collected or refunded item shows its current status and the old link no longer reveals a code. Orders with multiple ready items link to the first ready item, with the other ready items following on the receipt.

Build Vite, run ShopAgainTest with PICKUP_SHORTCUT_FIXTURES=1, then run node scripts/qa/marketplace-pickup-shortcut.mjs. NativeMarketplaceTest also uses the existing maker handoff action on an isolated test order and verifies the link before and after collection.

An Orders, receipt, pickup or Shop again link keeps its destination through sign-in. Only the view name and numeric order or line references travel with sign-in. Check the signed-in buyer again before redirecting. A missing or unrelated receipt opens the buyer’s own Orders with a neutral notice. Older guest receipts remain viewable by the verified buyer. They cannot start Shop again. The separate Shopify receipt flow remains unchanged.

Returning to the review page refreshes the offer. Do not replay a submission, accept pickup terms, add merchandise or start checkout during sign-in. A priced native bag shows the current net amount beside the item, using the same line discounts as the summary. Held payments keep their frozen values.

If a Shop again form expires before Add to bag, the old POST is rejected and the browser opens a fresh review. Sign in again if prompted. The same tab restores quantities and delivery choices still offered to this buyer, including edits made on a revised review. Review today’s price, then accept current pickup terms and submit again. A rejected form does not change the bag. Run the Shop again browser suite with `REPEAT_SESSION_ONLY=1` to verify the interrupted form and fresh confirmation.

Build Vite, run ShopAgainTest with BASKET_PREVIEW_FIXTURES=1 and run node scripts/qa/marketplace-order-return.mjs. It checks the rendered password and email controls across phone, tablet and desktop. Server tests cover login retries, mailed links, ownership, paused ordering and refund changes.

### Reviewing a repeat purchase

After a reconciled partial refund, **Shop again** opens a fresh review for fulfilled items the shopper kept, starting with the retained quantities. Items fully refunded are excluded. A disputed or unsettled receipt cannot start a repeat order. The new bag uses current availability, prices and delivery options.

- New marketplace checkout lines record the source variant, Shopify variant when present and printed option label in the encrypted checkout snapshot. Receipt metadata is separate from provider requests and the retry fingerprint. A changed product name, changed option or older receipt without enough variant evidence sends the shopper to the current item. Plain items and older receipts with matching Shopify variant IDs remain supported. Existing receipts are never rewritten.
- Rebuild choices using the current offer, available quantity and local deadline. A previous pickup or delivery method that is no longer offered leaves delivery unselected. A failed offer check keeps the selected lines, quantities and delivery choices for 30 minutes in this signed-in browser. Refresh, visit the suggested product or open the bag and return to that review to see the selection against the current offers. The receipt opens the standard Shop again page separately. Each review is scoped to its form, buyer and receipt and clears after a successful add. Agreements must be accepted again. For invalid quantities, show the required action in place of a partial subtotal. The merchandise subtotal stays visible while the shopper chooses delivery.
- Offer one optional item from the same maker when a compatible refill or gift has current inventory and delivery. A candle can accompany a wick trimmer, a soap bar can accompany a dish, and a coaster set can accompany a ceramic cup. If the first pairing is unavailable, check the other items from the receipt. A shopper can select the item, choose current delivery and accept any pickup terms before adding it. Suggestions never enter the bag automatically. The app rechecks price, inventory and pickup deadlines on submission.
- A shopper can open an item or maker from the review and use **Back to Shop again**. The same tab remembers selected products, quantities and delivery choices for 20 minutes for that account and receipt. A new review shows current prices and availability. A closed pickup loses its selection, and an open pickup needs fresh acceptance. The tab keeps no prices, offer tokens, acceptance or payment details in the draft. A successful add clears the draft.
- Build assets, run `ShopAgainTest` with `BASKET_PREVIEW_FIXTURES=1`, then run `node scripts/qa/marketplace-shop-again.mjs`. The redirected stale-price example changes a candle holder’s price after the shopper selects three and omits a trimmer. Verify the new subtotal and exactly one bag line. Also exercise a moved market, a closed deadline and a fresh explicit shipping choice.

If a shopper adds the suggested item to their bag, **Resume Shop again** returns to the same receipt and choices. The bag keeps the suggestion as a separate item. The review recomputes its prices and pickup details, and the shopper confirms the current pickup terms before adding any more items.

Run the same browser script with `REPEAT_REFILL_ONLY=1` to check that adding an available refill requires a separate selection and leaves the old order untouched.

**Open checkout** takes the shopper to the existing payment in the same bag session. Prefer the delivery already in the bag when it differs from the old receipt. The shopper can explicitly add a refill with a separate, available delivery while the original payment stays open. **Back to Shop again** restores the review and checks current offers. Opening either page leaves the payment and its hold as they are. Run `node scripts/qa/marketplace-shop-again-recovery.mjs` with the ShopAgainTest browser fixtures to check the round trip.

### Pickup email verification

The order email queue retains the Stripe scope for ordinary receipts. For pickup reminders only, native Shop Pay and PayPal orders must also match the active merchant or wallet, recorded checkout, provider, capture, identity, pickup group, live environment and store. Recheck at dispatch and check provider identity again when processing delivery evidence. Keep external hosted orders out of this path. Cover changed account, test mode, mismatched order, changed buyer and changed tenant. No new live capability is enabled by the local tests.

## Post once proposal

Let makers and organizers create one original post in Community and optionally publish it to their own connected Instagram professional account or Facebook Page. The maker chooses each destination. The canonical post, product, replies, saves and checkout stay within Maker & Basket. Keep the audience and interactions on each external account independent.

Reuse the existing Marketing Desk social publisher, its permission checks and per-destination delivery tracking. For makers who post elsewhere first, offer a private import queue for their authorized content. Start with the existing manual Instagram snapshot and invited maker video picker. A connected account alone never implies permission to publish.

- Preview each import, verify ownership and music rights, and let the author tag the correct product or event. Apply normal visibility, moderation and reporting rules. Exclude comments, likes and other people's posts.
- Where platform terms require a backlink or a media license prevents reuse, skip the import and let the maker upload their original. Keep source IDs private for deduplication and removal handling. No third-party embeds or traffic redirects in the shopping flow.
- Prevent loops across platforms and duplicate imports after retries. Check revocation and deletion handling. Start with explicit review. Verify account eligibility, platform permissions and reuse terms before introducing an optional automatic sync.

No automatic Facebook or Instagram feed has been enabled in Community.

## Returning after a market

At the scheduled end time the organizer can submit a recap with up to four confirmed makers from that exact date. The chooser remembers selections in the unsent draft. The event keeps its local date, approved lineup, maker pages, market posts and existing follow action. Both event layouts stop showing booth numbers, calendar and visit prompts, pickup deadlines and order instructions. No reservation or fulfillment record changes. The event directory heart still saves to this device.

The recap shortcut selects the latest published, unreported top-level recap for the exact date from an active account that still represents the market. It respects blocks in either direction. The shortcut stays hidden for a cancellation notice, a date moved into the future or an unlisted date. The shared link goes to the original discussion and the featured maker opens their current shop.

On a past date at a known venue, **Next market** opens the earliest future published date in that venue's calendar. For independent markets, dates match by event name, address and an active organizer approved for both dates. Cancellations, superseded dates and unpublished drafts stay out of the suggestions. The recap and maker links remain available when there is no eligible date.

Run CommunityTest with RECAP_FIXTURES=1 and then run node scripts/qa/marketplace-recap.mjs. HTTP tests cover submission, approval, blocks, reporting, end time and loss of organizer access. The browser uses isolated rendered pages and captures the form locally. It exercises draft recovery and the shopper route through the approved recap, roster and shop.

## Announcing a canceled market

For a published date with an active cancellation notice, use **Post update** to tell shoppers what changed. The editor hides introductions and booth links. Pending introductions must be revised before approval. Maker posts cannot select a canceled date. When a temporary notice expires, links use the current lineup. A notice set to keep the date closed also prevents a recap after closing.

Build Vite and run CommunityTest with INTRO_FIXTURES=1, then run node scripts/qa/marketplace-market-notice.mjs. The isolated browser check opens the announcement from the organizer desk, follows the canceled post to the public notice and checks the original post.

## Visiting a maker at a market

A maker’s overview shows a direct booth link for their next confirmed appearance when it has an assignment. Each dated Markets card with a booth opens the maker’s entry on that roster. The link continues to find the maker after an organizer reassigns the booth. A cancelled date drops out of upcoming recommendations, stays visible under Cancelled dates, and stops offering directions, saves and calendar downloads. When a booth is assigned, calendar files link to the current roster entry so the link survives a booth change.

Build Vite and run MakerTourTest with MAKER_APPEARANCE_FIXTURES=1, then run node scripts/qa/marketplace-maker-appearance.mjs to verify the profile, roster and cancellation flow.

## Joining a maker circle

Your circles shows memberships, requests and invitations. Browse circles shows other groups. Moderators see the count of reviewable requests and can act above the circle discussion. Members can start discussions. Signed-in people can reply in a public circle without joining. Private discussions and photos require current membership, even for a former member’s own posts. People can disable circle invitation and approval alerts in Community settings. A repeat request or approval keeps the existing state and does not send a duplicate alert.

## Correcting a pending post

My posts checks the current product, confirmed maker and event date before offering **Edit post** or **Fix post**. A maker can unlink an unavailable listing. An organizer can replace a withdrawn vendor, post an update or turn a past event into a recap. The original post, photo and gallery permission stay together. Withdraw and create a new post to replace the photo.

Only the original author with current access to the same shop or event can change the pending text and links. Each edit gets its own draft in the current tab. Publishing or rejecting a stale version requires reopening the review queue. Retrying the same save keeps one post. After publication, My posts links directly to the comment or video reply on its current page. A superseded video edition loses that shortcut.

Build Vite, run CommunityTest with STORY_REPAIR_FIXTURES=1, then run node scripts/qa/marketplace-story-repair.mjs. The browser check loads test HTML, edits, reloads and inspects the request. HTTP tests exercise real database writes, owner changes, retries and competing moderation.

## Returning to a discussion

A guest can sign in from a post, comment box or reply heart. After sign-in, check visibility and blocks for that member. A reply link recalculates the current page. An unavailable discussion returns to Community. Opening the destination does not add a reaction or submit a comment.

Opening comments or a journal from an older feed page gives the discussion a link back to that page and post. Following uses the same chronological cursor after the return. If the post has been withdrawn or the viewer loses access, the page gives them a way back to the same feed position without rendering the post. Shared links stay independent of a reader’s feed and all content is checked again for the current visitor.

To reproduce locally, build Vite assets, run CommunityTest with DISCUSSION_LOGIN_FIXTURES=1, then run `node scripts/qa/marketplace-discussion-login.mjs`. The browser follows a simulated sign-in using the rendered forms. HTTP tests cover password retries, email links, simulated Facebook signup and a repeated comment submission.

## Comments and recognition

A heart likes one public comment or reply. It does not save the product, follow the author or like the video. Tapping again removes the like. Retries send the desired state. The original thread remains in place during the interaction.

- Award one Top comment badge per story or published video edition. Count one like per active member on an approved original comment. Ignore self-votes and blocked pairs. With no qualifying votes there is no badge. Earlier publication wins a tie, then the earlier record.
- The badge sits by the public name on that comment. It can move when the vote changes. Reported and withdrawn entries cannot win. A reply to a video question can earn hearts and stays with its question. The badge gives no money, review credit, Top Maker status or permanent profile distinction.
- Open a video discussion with the winner first. Resolve reply notifications using the same ordering even across pages. Keep story comment links chronological and link to the winner if it falls on another page. When a like changes the winner, update the link and badge together, including likes made in the photo viewer. Preserve photo discussions, reporting and withdrawal.
- For local browser checks, build the app, run BasketWatchTest, VideoCommentsTest and CommunityTest with BASKET_PREVIEW_FIXTURES=1, then run node scripts/qa/marketplace-basket-watch.mjs. The browser uses local pages and simulated responses. Separate HTTP tests verify persistence, identity, moderation and ranking.

## Preview a product privately

Preview product shows the listing’s photos, price and description privately before publication. The preview uses the existing storefront layout and gallery, checks shop permissions, and returns to the exact product record. Checkout, saves, reviews and photo sharing are excluded from the preview.

## Returning to Community from alerts

Open a comment approval, a like or a response from Alerts. The server checks the signed-in recipient and current visibility, locates the comment among visible replies, and marks only that notice read. Back to alerts points to the original page and alert. The timestamp remains a public permalink. Private moderation decisions open the author's own contribution, with no rejected text in the inbox.

A pending comment links back to its visible discussion. An identical retry reuses the receipt. If the shopper edits an already submitted comment, show the saved contribution link and keep their edits for a separate submission.

To check the return path locally, build Vite, set STORY_ALERT_FIXTURES=1 for the CommunityTest.php feature suite, then run node scripts/qa/marketplace-story-alerts.mjs. The feature suite tests database writes and access. The browser script uses the resulting HTML with simulated navigation in Chromium and WebKit at four widths.

## Bringing the first product

From Bring your shop, an owner can open Add a product or preview a website. An existing store selection and any private import stay intact. A CSV export is a secondary, collapsed option, with its own permission and template.

When a website preview contains one product with up to 12 options, show its photo, option photos and prices directly. Start with every option unchecked. The existing review and content permission still apply before creating private drafts. An unreadable link stays in the form, and **Add a product by hand** opens the photo editor. Collection previews use the full picker. Run BringShopTest with WEBSITE_PICK_FIXTURES=1 and MARKETPLACE_BRING_FIXTURES=1, then run `node scripts/qa/marketplace-website-product.mjs`.

New makers can open the first product directly from Shop setup or their maker home while the profile is under review. Photos and product details can be saved as a private draft before choosing delivery. The product is eligible for review only after the maker adds shipping or an approved pickup location.

The product editor puts photos first. A compatible phone can combine camera shots and library files, preview them locally and remove individual selections. Public image links remain optional. The six-image limit includes both sources. The server checks selected pickup locations before storing uploads. A product needs a delivery method before submission for review. With JavaScript, a new product’s rejected submission keeps its fields and selected files in the open form. The standard form still restores text and asks for the files again.

**Save private draft** accepts a title or a photo before price, description and delivery are complete. The draft appears in Products and opens in the same shop after signing in on another device. Draft uploads are stored privately and served only to the shop. Repeating a draft creation opens the original product. Completing and submitting the draft moves it into the existing review flow with its photos. A stale edit cannot replace a newer draft.

Submitting a new product opens its exact record. After a lost response, **Retry save** uses the same product, photos and submission ID. **Retry private draft** keeps the private save action and the original draft request. If sign-in expired, reopen it in a second tab and retry from the original form. The retry reads a fresh session token from Products before it submits. Processing the same new submission twice returns the existing record and leaves its files intact. A listing stays hidden while awaiting first review.

When the browser lets the form edit the selected file list, a batch with an unsupported or oversized file keeps its supported photos. The form names a single rejected file or gives a count for several. If the usable files would exceed six with the existing photos and links, choose a smaller batch.

When the file picker omits a media type, a JPG, PNG or WebP extension lets the photo reach server validation. The server checks the image contents before storing it.

When you save a complete product without delivery, **Add pickup or shipping** opens the options for that product. Selecting an option changes **Save product** to **Submit listing for review**. Website and CSV products keep their import details and require delivery before approval.

Build the app and run BringShopTest with MAKER_PHOTO_FIXTURES=1, FIRST_MAKER_PRODUCT_FIXTURES=1 and PRODUCT_SAVE_CAPTURE=retry, then run `node scripts/qa/marketplace-maker-intake.mjs`. The browser check feeds files into both controls and follows validation, a dropped response, session renewal and the resulting product. The HTTP tests verify actual private listing state, idempotent uploads, scoped storage and preservation of a separate import. Physical camera capture requires a device.

**Preview product** opens the saved record in the storefront layout, including its private photos. Missing details show **Untitled product** or **Price not set**. The shop’s access controls also protect the preview and its photos. **Back to product** returns to the exact record for editing. The private preview omits purchase, review and photo-sharing controls.

Add PRIVATE_PRODUCT_CAPTURE=owner to BringShopTest and run `node scripts/qa/marketplace-private-product-preview.mjs` to check the saved-record handoff and gallery. The HTTP tests verify saved records, storage permissions and upload retries.

## Recovering a Studio upload

If a large video upload loses its sign-in session, keep the editor open, sign in from the link in a separate tab, and choose **Retry upload**. Studio checks access and the current draft version, then continues from the last part the server verified. If another tab saved a newer version, open the current draft to review it. The original tab keeps its unsaved edits and selected file. Only the original account and shop can resume this draft. Canceled markets leave the tag list and existing public links identify the cancellation.

## Return from a Shopify receipt

**Orders → Shopify receipts** lists checkouts for the signed-in shopper. A guest can reopen a checkout only in the original guest session. **Check status** reloads the same receipt. It makes no new cart and submits no payment. An expired link can still receive a later confirmation. **Return to Shopify checkout** appears only for an eligible cart and the existing server checks run again when pressed.

A receipt retains the original option, quantity and shop total. Refunds appear separately. **Shop again** opens current products for an approved maker. A changed price applies to a future purchase only.

Build Vite and run HostedShopifyCheckoutTest with `SHOP_RECEIPT_FIXTURES=1`, then run `node scripts/qa/marketplace-store-receipts.mjs`. The HTTP tests simulate Shopify responses and check ownership, partial and full refunds, single-cart retries and late confirmation. The browser test uses intercepted local pages for the handoff and reopens a product after its price changes.

## Featuring a shop option in Community

Makers can search by product name or finish when writing an update or a journal. A post stores the selected catalog reference. The editor and published card resolve the current photo, name, option and price from that shop. Reloading an interrupted draft keeps the selection. If it disappeared, the maker can choose another or post without a link.

A shared Shopify option has to belong to the approved maker and pass visibility, freshness and availability checks at submission, moderation and display. Opening the card rechecks the selection after the catalog refresh. A withdrawn or sold-out option returns the shopper to the same visible post and offers the maker’s shop. Direct product links keep their existing behavior. Checkout eligibility is unchanged.

Build assets, run CommunityTest with STORY_PRODUCT_FIXTURES=1 and run `node scripts/qa/marketplace-studio-products.mjs`. The browser test uses isolated server renders, including a price change and an unavailable option. The HTTP test simulates a sellout during refresh.

Makers can link a published clip or longer video alongside a product and a market date. The editor lists recent playable uploads from their own shop. A post points to the approved video revision and opens it in Watch. Viewers return to the original Community card or post. Removing a video or publishing a new revision removes the old link and leaves the story intact. Pending posts with an unavailable link can be edited from My posts.

Run CommunityTest with STORY_VIDEO_FIXTURES=1, then run `node scripts/qa/marketplace-studio-videos.mjs` to check draft recovery, playback and return on mobile and desktop.

## Shopify settings

Catalog connected means a maker can choose products. View checkout status opens the exact store from Shopify settings or Seller setup. The page shows shared variants, app billing and live checkout status. A maker can ask Shopify to verify the app plan for an eligible live store. The result applies to that check only. Launch review still requires Seller setup and the existing per-item commission, stock, ownership and checkout checks. Test stores show Test only. Shop Pay remains a separate preference.

Opening a connected catalog starts with the options already shared for that store or Everbranch collection. Review shows how many options will be added or hidden. If price, inventory or catalog details change during review, Refresh catalog keeps choices for options still in the preview and shows the current details for a fresh confirmation. Already shared options temporarily missing from the same source keep their saved selection. Website and CSV imports still start as private drafts.

Build the assets and run EvergroveChannelInstallationTest with MARKETPLACE_CONSOLE_FIXTURES=1, then run node scripts/qa/marketplace-shopify-settings.mjs. The isolated test changes a preference and verifies the checkout status stays separate.

### Personal blocks in discussions

A personal block works in both directions while signed in. Filter authors and the parents of replies before pagination in Community, the photo viewer and Clips. Recheck discussion links, photos, reply alerts and likes. If the top comment is hidden, leave its badge out. Keep the same winner for everyone else. Recheck the parent before publishing a pending reply.

Private members can manage their own personal blocks from a public profile and the Friends tab without enabling discovery. Unblocking leaves prior friendships disconnected. Public content remains available to guests. Authors retain their own history and withdrawal controls. Moderator review and maker-to-maker connections have separate permissions.

While signed in, Watch, Clips recommendations, and home, maker and market media shelves exclude videos from shops with an active member involved in a personal block. Watch later hides these videos without deleting the original bookmarks. Storage and privacy links to the member’s existing block controls. Explicit public and shared video links still open, with the same signed-in discussion rules.

Build Vite, run CommunityTest, SocialNetworkTest and VideoCommentsTest with BLOCK_FIXTURES=1, then run node scripts/qa/marketplace-blocks.mjs. PHP covers persistence, visibility, blocked submissions and unblocking. The browser submits to isolated fixtures and checks the controls and the return to Friends on four screen widths.

Run WatchLibraryTest with `WATCH_BLOCK_FIXTURES=1` and then `node scripts/qa/marketplace-watch-blocks.mjs` to exercise the video shelves, Watch later and the block settings link.
