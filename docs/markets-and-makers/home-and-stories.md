# Home and Real Local Stories

See [Return visits](return-visits.md) and [M&M Advertising](advertising-review.md) for the current work. Verify deployments separately.

Clips keep playback and the product drawer in place for private product saves and maker follows. Asking a question creates a public comment. The maker and shopper can open the published thread from their in-app alerts and turn those notices off. A withdrawn thread, blocked participant or superseded video revision must stop appearing. Following stays chronological. Paid placements stay outside Following.

### Fresh from the makers

On Home, show up to 12 distinct products with photos and available inventory. Shop and search also include editorial links that have no stock feed. Shopify cards require a current public snapshot and open the lowest available pictured option. A product with multiple eligible prices shows “From”.

Give each eligible shop a turn before repeating shops. Rotate within groups, favoring followed shops, newly approved shops and products added in the last 30 days. Older stock can fill remaining places. Modern Forestry can fill all 12 while it is alone. Its launch placement in the first six ends when 12 eligible shops are available. A paid Home placement counts toward the 12 and its shop does not repeat. Saving a product restores the original rotation.

Products, markets and Clip previews share four columns on desktop, three on tablets and two on phones. Fit the entire video poster inside its tile so captions stay visible.

### Watch and Clips

The Watch header groups Watch, Clips and Live beside search and Library. On phones, the channels have a separate row while browsing. The player keeps its compact single row. A Home Clip remembers the originating card and position across product visits or a sign-in in the same tab.

The Clips name keeps existing `/watch/clips`, `/watch/{id}` and shared links. A fresh visit starts muted. Within the feed, the viewer’s sound and caption choices follow each swipe. A browser that blocks audible autoplay can still start muted. Data Saver and reduced motion wait for a tap.

The glide after a swipe lasts at most 350 ms. Playback can take longer with a slow connection. On a suitable connection, only the next clip prepares its metadata after the current clip starts playing. Only actual playback counts as a view.

When a long video has no tagged products, featured markets or related videos, it can show up to three public, playable clips by that maker. Opening one stays within the maker’s clips. **Back to video** returns to the original film. Long videos never switch into this shelf on their own.

The discovery pages use Georgia for headings and DM Sans for interface text. Keep the watercolor art, photo previews and compact layouts. Check both platform and shop routes when editing labels.

### Home and Circles

The guest banner rotates through five market days. Each scene gets 6.6 seconds from playback. The town below Search identifies the footage. A shopper chooses pickup or shipping from the options offered for each item at checkout. The current market calendar remains the source for upcoming dates.

The silent background uses one inline player for all towns. If autoplay is blocked, the market photos crossfade on the same schedule. A tap on the scenery or a town dot can start the same player. Search and links keep their own actions. Pause stops either background until Resume. Reduced motion and Data Saver use still photos with manual town selection and no automatic rotation. Playback pauses off screen, in a hidden tab, during search and while the menu or early access dialog is open.

John supplied these market-day recordings. The silent films and WebP posters live in `public/images/marketplace/films`. Each scene loads one MP4 when active, either a 770 × 1370 portrait cut or a 1440 × 810 landscape cut. Keep audio, location metadata and original camera files out of the published assets.

| Town | Film | Destination |
| --- | --- | --- |
| Travelers Rest, SC | `travelers-rest` | Shop |
| Greenville, SC | `greenville` | Makers |
| Anderson, SC | `anderson` | Markets |
| Saluda, NC | `saluda` | Clips |
| Banner Elk, NC | `banner-elk` | Community |

When replacing the Greenville scene, match the first frame to the landscape poster and its centered phone crop. Check the booth sign and candle stacks during playback at both widths. The two cuts run for 130 frames at 24 fps, giving the five-second rotation a short tail without looping. Keep each frame distinct when slowing the source footage.

### Previous craft films

The original files remain available for older cached pages under the [Pexels license](https://www.pexels.com/license/).

| Scene | Footage | Destination |
| --- | --- | --- |
| Made by hand. Found by you. | [Pottery by AP Vibes](https://www.pexels.com/video/a-potter-is-making-a-pot-on-the-potter-s-wheel-28000737/) | Shop |
| Find us between Saturdays. | [Glassblowing by cottonbro studio](https://www.pexels.com/video/blowing-molten-glass-to-make-a-glass-item-7520870/) | Makers |
| Plan your next market day. | [Candle making by Yan Krukau](https://www.pexels.com/video/a-person-pouring-melted-wax-in-a-glass-jar-7234353/) | Markets |
| Social media, made neighborly. | [Weaving by Los Muertos Crew](https://www.pexels.com/video/a-woman-weaving-a-colorful-cloth-on-a-loom-7205821/) | Community |

Signed-in **Home** opens the selected shop, the organizer dashboard or the shopper’s Community. Use **Switch** to change the choice on this browser. Verify with one account on two devices. Choose different roles, reload, sign out of one and return. Check that revoked access removes that workspace even if a previous task is still open. Keep shared caches away from member pages.

Under **Friends & Circles**, choose a community name and enable profile discovery to start a Circle. The limit is five creation attempts per person per hour. Saving preferences and joining a Circle have separate limits. The founder moderates as themselves. Existing shop-founded Circles stay public under their existing approval and moderator rules.

| Action | Public personal Circle | Private personal Circle |
| --- | --- | --- |
| See the discussion and photos | Anyone | Approved current members |
| Reply, react or vote | Verified people without joining | Verified current members |
| Start a post or poll | Join with a discoverable name | Get approval with a community name. Discovery can remain off. |
| Show a business badge | Chosen verified affiliation | Same rule. Colleagues get no access through it. |

A private listing exposes the name and public summary. Invitations still require approval. Keep photos, replies, member lists, votes and notifications inside the conversation. Recheck direct URLs after leaving, removal and blocks. Never alert an outside shop solely because it was mentioned in a private Circle.

**Safety review.** Automated checks screen text, bylines, photo descriptions and poll choices for abuse. A safety flag holds the item for review. An ordinary post about booth fees stays eligible for immediate publication. An operator cannot browse private discussions or fetch their photos. Only the designated Night Watch owner with current marketplace owner access can open a flagged or reported private item in **Community → Pending** or **Reported**. Opening a case or photo logs the reviewer, item, time and reason category. Resolving the case closes that access. A report about a whole Circle grants no access to individual discussions.

Test the queue, photo URL and decision endpoint with a flagged item, a member report and an unrelated private reply. Confirm access closes after review or loss of ownership. If the owner setting is missing, private items stay hidden from the operator queue. Keep that protection in place even when the dashboard is paused.

Polls offer two to four distinct choices and close 48 hours after publication. Tapping a different choice changes the vote. Tapping the selected choice withdraws it. Each person gets one vote regardless of shop roles. Count eligible votes with no names in the response. Voting never joins the Circle or enables notifications.

Stories uses one reading column on phones, with discovery links alongside it on
desktop. Discover includes published maker and market organizer posts. Following stays chronological.
Circle posts, pending content, scheduled posts and private videos remain outside Discover.
Comments, likes, photo viewing, sharing, reporting and moderation keep their
existing endpoints and ownership rules. Phone actions use icons and nonzero
counts in a 44-pixel row without extra vertical padding. Desktop keeps text
labels. Reporting sits behind a three-dot control. Maker introductions use their
small profile icon rather than enlarging a logo into a photo post.

The heading, tabs and all posts share one column. On desktop the column is
sized for a portrait cover and stays the same width as you scroll. Video posts
use Watch’s dark colors. Each preview fills the column at the proportions of
its cover, including a landscape cover on a clip. On phones a single
four-pixel divider separates adjacent posts. The cover and title open the same
`/watch/{id}` link. A native clip opens first in the full-screen viewer.

A failed like retains its prior state and
offers a retry; counts come from the server. Infinite loading preserves scope and
the existing paged Back behavior.

The server checks `MARKETPLACE_CUSTOMER_POSTS` for personal Community posts. It defaults to false until enabled. A completed marketplace sign-in allows ordinary first posts and replies to publish immediately, subject to the chosen author’s current permissions. See [Return visits](return-visits.md) for screening, retry and moderation behavior.

Community rate limits follow the signed-in person across shops, profiles and Circles. Guest limits use the network address. Posts and replies share 12 submissions per minute, including Watch comments. Each person can make 30 Circle membership changes per minute. Creating a Circle has a separate limit of five per hour. Reactions, reports, moderation and votes have independent counters. Someone else on market Wi-Fi can keep participating even when one shopper reaches a limit.

### Maker home

Approved owners can open the selected shop’s seven-day sales report, orders and audience from the summary. Net sales reflect paid merchandise after discounts and refunds. Finances shows payout status. The weekly follow count measures new follows, while the shop total counts current active followers. Messages received and conversations waiting on a reply are separate counts.

My markets separates confirmed roster dates from submitted applications, waitlists, requested changes and offers. Each date opens its event card in Markets. A confirmed booth takes precedence over an earlier application. Private plans, drafts, cancelled dates, superseded dates and past events stay out of these counts. Use an owner of two shops to check that switching changes the calendar, numbers and links together.

### Rehearse with isolated data

1. Run `npm run build`. Set `BASKET_PREVIEW_FIXTURES=1` and run BasketLandingTest, BasketWatchTest, VideoCommentsTest and CommunityTest. Then run `node scripts/qa/marketplace-basket-watch.mjs`.
2. Set `PERSONAL_CIRCLE_FIXTURES=1` for PersonalCirclesTest. Run `node scripts/qa/marketplace-personal-circles.mjs`. CirclePollTest checks voting, permission changes and time limits. CommunityPublishingTest checks automatic publication, flagged text and retries.
3. Check first post, join, request, approval and revocation in separate browser contexts on the same network. React to a post before joining and confirm that voting from Home keeps one vote per person. Use isolated accounts. Circle schema recovery tests and the MySQL baseline remain part of protected validation.

## Posts from a phone

Open [the private comparison](https://markets-and-makers-walkthroughs.john-collins-4163.chatgpt.site/#/changes/studio-write/m). Stories, Community and the market feed use the same list of approved posting identities. A maker opens a shop-specific form. An organizer opens a single published market date. The server resolves that role on submission and again during moderation. Existing short video invitations and upload checks still apply.

- **Introduce** opens from a published date’s approved roster. Drafts opened there belong to that organizer, date and maker. If the maker leaves, the organizer can copy their draft or open a new post. A published introduction keeps its original text behind **Original post** and shows the changed lineup until the event ends. The photo viewer uses the same notice.
- **Quick post** supports an image, a note or both. Photos require a description. **Studio journal** adds a title and up to 12,000 characters. Long entries open from a short feed excerpt.
- A verified Windows Studio export opens **Video elements** with its captions and product timing ready to review. Any product the importer could not match appears beside that review. The maker still decides when to submit.
- The browser stores unfinished text and choices in the current tab for up to one day, scoped to the account and shop or market. A remembered photo requires an explicit **Reattach** or **Skip photo** choice before sending. Only the presence of the photo is saved. The file, filename and photo description stay out of browser storage. Text edits preserve the reminder, including when the browser reloads again. A confirmed receipt clears the matching draft. Replaying the same submission keeps one record. Changed content or another shop requires a new submission.
- To reproduce photo recovery, build Vite, set STUDIO_RECOVERY_FIXTURES=1, run php vendor/bin/pest tests/Feature/Marketplace/CommunityTest.php, then run node scripts/qa/marketplace-studio-recovery.mjs. The HTTP suite tests the actual pending post, moderation state and duplicate submissions. Chromium and WebKit send multipart forms with a local image to a loopback fixture server.

- On supported phones, **Camera** opens the rear-camera capture control alongside **Add photo**. The composer prepares camera shots and oversized selected photos locally as upright JPEGs up to 1,280 pixels on the long edge. Makers and organizers can preview or replace the photo before submission. The server still validates the file and stores only the resized pixels with the author’s description.
- The current tab keeps unfinished text, photo descriptions and choices for up to one day, scoped to the account and shop or market. It encrypts the selected photo in browser storage using a key kept with that tab’s draft. A reload or same-tab sign-in restores the preview and description for the original editor. The photo stays on the device until submission. If the browser loses the stored photo, **Reattach** or **Skip photo** lets the author continue. Removing a photo or receiving a submission receipt clears the corresponding local copy. Replaying a submission keeps the original post and publication status.
- To reproduce photo recovery, build Vite, set STUDIO_RECOVERY_FIXTURES=1, run php vendor/bin/pest tests/Feature/Marketplace/CommunityTest.php, then run node scripts/qa/marketplace-studio-recovery.mjs. The HTTP suite tests the pending post, moderation state and duplicate submissions. Chromium and WebKit verify encrypted local storage, recovery on reload, the missing-photo fallback and the original image bytes in the submitted form.
- The video editor retains draft details, product tags and release choices for up to one day in the same tab. The draft belongs to one account, shop and video revision. Sign in again if the session expires, then select the same video to continue a partial upload. Saving with a different video releases the unfinished upload and keeps the draft details. Video and thumbnail files stay out of browser storage. Publishing still requires a fresh action and rights confirmation.
- After recording in Studio, use **Download recording** to keep a local copy before leaving the page. Reattach that copy to resume the draft. Downloading creates no post and uses no upload.
- **Pause upload** stops waiting for the current request. **Resume upload** checks what Studio already received and continues with the same video. An unanswered request retries the same upload operation after a timeout. The uploaded video stays private until the maker explicitly submits it for review.
- The post keeps references in the nullable JSON column `story_context`. Product links use the maker’s approved, in-stock listings or a reviewed catalog page. External availability and checkout are checked separately. Approved events supply their own date and current booth. Private roster notes stay private. Broken links block approval and fall away from published posts if a product sells out or participation ends.
- **Meet a maker** uses that market’s confirmed roster. After closing, **Market recap** can feature up to four confirmed makers from that date. The recap opens each maker’s current shop and omits booth directions. If a maker leaves the roster, a pending recap needs correction and an approved recap loses only that maker’s link. The author can withdraw a post or manage public gallery consent separately.
- **Find booth** jumps to the confirmed maker in that date’s lineup with the current booth number. Public cancellation notices, removed makers and past dates suppress the booth shortcut.
- **Circles & friends** prioritizes new requests. Anyone can read public discussions. Private discussions, member lists and photos require current membership. Sharing friendships with mutual friends needs both members’ permission. Top 8 sharing, Passport stamps and alerts remain separate choices.
- A circle invitation opens the membership controls for the recipient. For a current member, the alert opens the discussion. Opening a current alert marks that alert read and keeps a link back to the same Notifications page. A new invitation after someone leaves or declines creates one fresh alert. Retrying a pending invitation leaves the current alert in place. Signing in or setting up a public community profile returns to the original public circle and leaves joining up to the shopper.

Build Vite and run SocialNetworkTest with `CIRCLE_ALERT_FIXTURES=1`, then run `node scripts/qa/marketplace-circle-alerts.mjs` to check the circle and Notifications handoff in Chromium and WebKit.

Run CommunityTest, SocialNetworkTest, HomeStoriesTest and the marketplace management fixture export before studio-stories.spec.ts. For rollback retain the nullable column. Legacy updates continue to use their existing text links.

Legacy `/?posts=`, `/?feed=following` and preview URLs still serve the feed.
Bookmarked Home anchors for posts redirect to Stories. Saved product searches and
maker directory links retain their destination. Public personalized responses are
private/no-store and vary on Accept.

The existing marketplace identity/session and membership services remain the
access authority. No customer master, purchase history, rewards ledger, provider
credentials or financial settings are copied or changed. Paid checkout remains
independently disabled during this work.

Verification: `HomeStoriesTest`, the affected marketplace/community/feed tests,
and `public-navigation.spec.ts`. The browser uses rendered fictional fixtures and
blocks external requests. These checks establish layout, routing and access
behavior; they do not establish real email delivery, OAuth, payment or shipping
acceptance. Use a physical phone for final production acceptance after deployment.

### Find an unsent post

**My posts → Unsent posts** lists drafts from this tab for the signed-in maker’s shops and organizer’s dates. Opening an expired editor leads through sign-in to My posts. Continue draft restores the photo, description and original choices where the current member still has access. A roster introduction returns to the same maker, and a recap keeps its confirmed maker choices. Submitted or expired drafts stay out of this list. With the studio recovery fixtures, run `node scripts/qa/marketplace-unsent-posts.mjs` to test the handoff.

Build Vite and run CommunityTest with `BOOTH_LINK_FIXTURES=1`, then run `node scripts/qa/marketplace-booth-link.mjs` to check the path from a published introduction to the current booth and maker details.

An active cancellation notice replaces a published introduction’s directions with **Market canceled** and a link to the exact date. Shoppers can open the original text and keep using the discussion. The photo viewer gives the same cancellation status. Organizers can revise a pending introduction into a market update on the same post. Review rejects an introduction while the cancellation notice is active.

Maker posts and organizer introductions show when a market is canceled, the listing is replaced, or a maker leaves the upcoming lineup. The old directions sit under **Original post**. A replacement links to its public date without carrying over an old booth. A private or missing replacement has no link. The photo viewer shows the updated status as its caption, and pending posts with stale dates or participation need a correction before approval.
