# Night Watch

Open [Night Watch in HQ](https://app.theeverbranch.com/marketplace/operations/hq/night-watch) from Sales overview. The configured Everbranch user must retain operator approval authority. Other operators retain their existing HQ. Each request checks current authorization before reading the report.

## Reading the dashboard

- Choose Today, 7, 30 or 90 calendar days in Eastern time. The comparison ends at the same local time in the preceding window. Tap or hover a day on the trend or use the arrow keys to compare exact values.
- Purchases has All, Pickup and Shipping. Select Orders, Items, Net sales, Active makers or Active markets. The last two expand into ranked lists with order counts and merchandise sales. Each shop and market counts once per period even if it sold on several days. Each day on the trend counts its own distinct sellers.
- A paid mixed order counts once overall and can appear in both methods and multiple shops or markets. The split uses retained line quantities and merchandise after discounts and refunds. All orders includes fully refunded receipts. Missing fulfillment is disclosed separately. Shipping replacements retain their originating market when verified by the original terms. Unrelated shipping has no market. Upcoming pickup makers have confirmed dates in the next 30 days and may have no sales yet.
- Platform revenue counts earned marketplace commission, verified Maker Plus proceeds and supported hosted fees. Check the incomplete amounts warning before interpreting totals. Money, Shopping and map figures have their own labels and remain independent of the purchase filter.
- The map attributes earned commission only to eligible completed event pickups in a known town with at least three distinct buyers that day. The rest stays outside the map. Scrub a multi-day range to replay commission or saves. Upcoming market dates and pickup coverage are forward-looking.
- The traffic estimate counts active browser sessions over five minutes. It excludes staff, the configured owner, identified automated traffic, previews and opt-out signals. Daily sessions and successful additions to bags start with measurement. Missing samples are gaps. Message counts contain no message bodies.
- Public topics are loaded separately from the cached aggregate. A private Circle incident must have a specific flagged or reported item. Opening its case records access. The queue does not provide general access to private discussions.
- Dot gives advice and evidence. Optional inference receives numeric aggregates and fixed categories through the configured Workers AI service. The local calculation still runs without a provider. Owner-approved invitation drafts are saved for manual use. Dot has no permission to send them, charge anyone or moderate accounts.

## Release and rollback

Use the protected release process. Verify the deployed revision, the login boundary and production account mapping first. No schema changes are required. Do not commit account identifiers, phone numbers or keys.

1. Set MARKETPLACE_WATCH_OWNER_ID and MARKETPLACE_WATCH_MEMBER_ID to the owner's verified user and active matching marketplace identity. Enable MARKETPLACE_WATCH_MEASURE for traffic and MARKETPLACE_WATCH_AI for capped recommendations. MARKETPLACE_WATCH_DAILY_LIMIT defaults to 12.
2. Follow the [owner-only reminder checks](../operations/markets-makers-support-phone.md). Confirm the intended address and the SHA-256 of the existing support alert number in E.164 form. For owner tests, use process-only settings for MARKETPLACE_WATCH_PHONE_SHA256, MARKETPLACE_WATCH_DAILY and MARKETPLACE_WATCH_URGENT. NightWatchAlerts::sweep(true) uses unique sample keys. Verify signed receipts in marketplace_alert_deliveries and never blindly resend an uncertain request.
3. Enable each verified channel independently. MARKETPLACE_MARKET_REMINDERS exposes market reminder preferences. MARKETPLACE_DAY_BEFORE_EMAIL_ENABLED, MARKETPLACE_DAY_BEFORE_SMS_ENABLED and MARKETPLACE_MAKER_DIGEST_ENABLED control opted-in delivery. Leave the general event, marketing, order and payment switches alone. MARKETPLACE_REMINDERS_PAUSED stops these narrow member reminders.
4. For owner delivery persist the verified phone hash, set MARKETPLACE_WATCH_ALERTS_SINCE to the activation timestamp in UTC, then enable the owner channels that passed. The daily summary runs from 8 a.m. Eastern. Urgent cases include safety and fraud reports and repeated unresolved checkout failures. Each alert uses a unique delivery key with an hourly cap on texts. Staff STOP is respected.
5. Rebuild the configuration cache and verify the public readiness response, guest redirect, authenticated report and delivery status. To pause, disable the affected switch. To withdraw the entire dashboard set the owner and member identifiers to zero and disable measurement, inference and owner alerts. Leave delivery and case history intact.

Run the focused NightWatch, CommunityPublishing, MarketReminders, MarketRoleTexts, MakerPlus and SupportPhone tests after changes. Use isolated fixtures for split orders and moderation. Keep real tests restricted to the verified owner.
