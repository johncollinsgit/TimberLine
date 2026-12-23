# Markets & Makers pilot review

Use **Everbranch → Markets & Makers HQ → Daily review & pilot checklist**. The route is `/marketplace/operations/hq/pilot-checks` on the Everbranch app host. Current marketplace operators can review the records. Customers, makers and market organizers do not gain access through their public accounts.

## Start the day

1. Read open blockers across all areas. Check who owns each one, who covers the next shift and when follow-up is due.
2. Inspect the seven daily queues. Use **Open records** to navigate to the relevant workspace. Review the provider record separately when money, postage or delivery is uncertain.
3. Record a result, a redacted internal evidence ID such as `QA-184`, the backup operator and a short action note. HQ records the signed-in reviewer and Eastern date. Keep raw statements, contact information, files and private URLs in their restricted source systems.
4. Repeat the daily review after Eastern midnight and whenever a queue count changes. Counts are a snapshot. A new exception can replace another without changing the count. Inspect the underlying records at each handoff.

| Queue | What the count means |
|---|---|
| Import failures | Shops whose latest recorded preview failed after the maker signed in and selected a source. A successfully staged preview clears that shop. Also inspect support reports for failures before sign-in, validation, interruptions and publishing errors. |
| Orders on hold | Non-test orders marked for review plus uncertain checkout sessions. A single incident may produce both records. |
| Video review | Films awaiting moderation. Check interrupted uploads separately with the maker. |
| Vendor reminders | Failed or unverified notices and notices queued or sending for more than 30 minutes. Inspect original message status and current consent before a resend. |
| Postage holds | Label requests still sending, awaiting a void or flagged for review. |
| Supplier statements | Unpaid statements in review or approved for payment. Check due dates and the actual transfer separately. |
| Provider exceptions | Failed payment events and Shopify fees marked for review. Check the original provider event as well as the fee record. |

## Record launch evidence

Use **Makers → Review applications** to review pending maker profiles in submission order. Approving a page makes it public and adds a private notice that takes its active owners back to Shop setup. Review payment eligibility separately in **Seller readiness**.

Each of the three launch areas has eight checks. Open a check, choose its environment and record the date the work occurred. A stage marked **Checked** means the reviewer inspected the referenced evidence. Every stage listed under that check needs a separate review. A sandbox review cannot fill a live evidence slot. Deferred checks remain open.

Only record live evidence from separately authorized work. A complete checklist documents staff assessments. It cannot prove settlement, confirm a backup has been restored, approve a launch, send a campaign or enable checkout. Review the underlying evidence, open blockers, latest release and specific seller methods before any launch decision.

## Contain and recover

When product approval is blocked by a missing agreement, delivery setup, or stock handoff, the product review reopens on the same item with the reason. Resolve the stated prerequisite before approving again. Product publication and payment readiness are separate checks.

- Choose **On hold** for an unresolved issue or **Rollback requested** when an authorized operator needs to roll back a release. Name the affected workflow in the note and set the follow-up date. Recording either status changes the checklist only.
- If private records cross accounts, inventory is wrong or money is missing, duplicated or misdirected, escalate immediately. Use the existing controls for the affected seller or route. Preserve order history, refund access and support. Never repeat an uncertain mutation to find out whether it succeeded.
- Match the original references. Rehearse recovery safely, verify the result with the backup operator, and document the recheck with a new reference. Explicitly confirm recovery when clearing the blocker. Earlier entries remain in **Review history**.
- If another operator saved first, reload and compare their action before recording yours. Do the same if the day or queue count changed.

## Local verification

Run `php -d memory_limit=1G vendor/bin/pest tests/Feature/Marketplace/PilotReviewTest.php --compact` using the repository’s in-memory SQLite test configuration. The tests block external HTTP and use fictional evidence.
