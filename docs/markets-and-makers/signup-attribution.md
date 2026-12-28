# Signup attribution

Night Watch counts newly verified members when `MARKETPLACE_WATCH_MEASURE` is enabled. The date is the first successful sign-in that creates an account. Later sign-ins, role switches and dashboard visits do not add records. Existing members stay out of this survey. The report groups signups by their initial role over 1, 7, 30 or 90 Eastern calendar days through the selected time.

## What the numbers mean

- **Link** records the first recognized guest arrival within 24 hours. The existing maker and organizer invitation routes count separately. A maker invitation with an event ID counts as `market_qr` only for a published, unsuperseded market that has not ended. People can also share that same link directly, so this measures market-specific invitations and cannot confirm a physical scan.
- **Tagged links** accept `utm_source` or `source` equal to market, maker, friend, facebook, instagram, google or email. For example, use `/join/shopper?utm_source=instagram`. The Community **Invite friends** button adds `utm_source=friend` to its Find People invitation. Other values yield no attribution. A signup without a recognized arrival counts as unknown.
- **Answer** is the member’s optional choice. It never overrides the link. A skip means the member dismissed the question. Pending means no response was recorded by the reporting cutoff, including members who left before seeing it. The first response wins.

Dot summarizes the active role and date range. In **What people said**, Dot counts answers and shows the most common choice. Skips and pending responses stay visible in the report. In **Tracked links**, Dot counts recognized arrivals and shows the leading channel. No channel gets credit for an unknown arrival. Ties are explicit.

## Privacy and reliability

Do Not Track and Global Privacy Control suppress collection. The 15-minute email handoff carries only category codes in cache. If the handoff is missing, signup still works and contributes no attribution. The optional question appears only on ordinary home, dashboard, community or account pages during the initial verified session. Password setup, checkout and return links take priority. Signing out, changing accounts or reaching 24 hours ends answer eligibility.

The member and record IDs used to authorize a response stay in the server session. The anonymous `signup.source` audit stores only role, channel, optional answer and standard timestamps. It omits account identifiers, market IDs, referral URLs, tokens and free text. The general operator audit feed excludes these rows. Night Watch receives grouped counts only.

Run `php vendor/bin/pest tests/Feature/Marketplace/SignupAttributionTest.php` on the isolated test database. The tests use fake mail and exercise the actual verification and response routes.
