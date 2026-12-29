# Community feed

The light Community view at `/stories` ships under the existing brand selection. The public profile is `markets` (Markets & Makers). The alternate brand and theme controls are unchanged.

## What changes

- For you, Following and Circles are the three main destinations. On phones, Find people and Messages are in the header and the main navigation stays at the bottom. On desktop, profile and friend shortcuts sit to the left. The right side has up to two upcoming markets at different venues, makers and any existing labeled placement. That placement moves back into the feed on mobile.
- Show friends I’m going is optional on each RSVP. Only accepted friends can see a discoverable member’s shared name on that date. Blocks, a changed start time, removing the RSVP and hiding the name stop that display. Sharing with the organizer, saving a market and scheduling a pickup never grant this permission.
- For you keeps the latest post first. Eligible recent stories from friends, nearby makers and organizers get space before repeats. Following keeps its time order. A visible founder welcome replaces its matching standalone video in For you. The original Watch URL, edition and discussion stay available.
- One eligible inline video plays after it settles in view. New visits start muted. Unmuting carries through this visit when the browser permits. Backgrounding the page, opening a dialog or scrolling away pauses playback. Only intentional playback can report a view. Reduced motion, data saving, unavailable media and external video embeds retain ordinary Watch links.
- Members can write personally or open the editor for a shop or event they can represent. The personal draft stays in the current page while the dialog is closed. It is not copied to another identity. Public gallery permission remains separate.
- A top comment can open a reply in place. A panel request must pass the same audience checks as the full discussion. Inaccessible replies stay unavailable. Circle discussions use their original audience-specific controls. Retry uses the same request key.
- A product or date is resolved against the current shop and event records. Community can show a verified rating summary. A private save goes to Saved Finds or My Markets. It never reserves stock, confirms attendance, opts into reminders or places an order. Provider-only items continue through Watch and the existing checkout checks.

## Verification

Build Vite assets. In the testing environment with isolated SQLite and no outbound connections, run the Marketplace Pest tests for MarketManagement, MarketLife, MarketReminders, CommunityPeople, StoryDiscussions and StoryFinds. Set `MARKETPLACE_CONSOLE_FIXTURES=1` for the MarketManagement browser fixtures. Run `npx playwright test -c playwright.marketplace.config.ts community-experience story-playback story-discussion story-finds`. The browser uses generated HTML, loopback media and simulated writes. The PHP tests exercise the endpoints.

Check phone and desktop as guests, shoppers and authorized publishers. Check narrow names, keyboard focus, private saves, declined replies, a withdrawn video, hidden comments and the Back path from Shop and Watch. Keep the legacy public-navigation tests for poster-only feeds.

If inline playback must be disabled, set `MARKETPLACE_STORY_AUTOPLAY=false` through the normal deployment configuration and refresh cached configuration. The rest of the feed remains available. No data migration is required.

After deployment, verify the exact release and inspect the public feed on iOS Safari and Android Chrome. Test with first-time shoppers before claiming a usability score. Compare return visits and successful answers, follows and saves alongside reports, hides, playback errors and speed. Use aggregated measurements only. This change does not introduce new tracking.
