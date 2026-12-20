# Event applications and pickup

## Claiming a date

An organizer can start on a listing or choose Market organizer at signup. Choosing the workspace, proving email access or proposing a date never grants access. Everbranch HQ links to **Organizer access**. The host owner should check the applicant against a known public organizer contact, then match the exact date and location before approving. An unlisted request can be matched to a draft or published upcoming date. Revoke access from this same queue. Each occurrence needs its own decision.

## Opening a date

An approved organizer opens **Applications & booths** on a market date. Existing dates default to listing only. A date may instead link to an external HTTPS form, show an invitation-only message, or collect applications here. The organizer can use direct invitations in any mode. Public enrollment requires a published, upcoming date with an active organizer. A deadline uses the venue time zone. Changing intake modes preserves existing submissions, open offers and requested revisions. Closing pickup reservations is independent.

Choose only relevant questions in the hosted form. The 20 standard fields are off, optional or required. Presets suggest groups. Up to six written prompts can supplement them. A five-photo jury request asks for three pieces, a booth and a process image. No private document uploads are required. Ask about readiness and arrange confidential verification separately. For the same shop and signer, a previous submission can supply a biography, process, authorship, usual pricing or a public handle after the signer opts in. Site requirements and contact details are specific to the event.

Shop owners can save a private draft. Sending requires an approved shop and explicit acceptance of the displayed event details. Gallery selections reference current public shop photos. Removing a gallery photo removes its availability to the jury. Submitted answers and review notes are encrypted at rest. A reviewer cannot score or decide their own application. Requests for changes must include feedback. A changed schedule or address requires the organizer to return a submission for revision before confirming it.

The organizer can score submissions, request changes, waitlist, decline or offer a space. An offer reserves capacity. Only maker confirmation adds a hosted applicant to the public roster. Invitations also hold capacity. The organizer assigns booths after confirmation. If two editors attempt to place different makers in the same booth, refresh the map and choose another space. Use the regular roster to release a confirmed shop or withdraw from a confirmed date. A release can affect paid pickups and should be reviewed immediately.

An organizer can enroll a date under **Booth payments** before the event starts. The estimate counts each confirmed reservation with a positive fee once the balance clears, including outside vendors. Waived, unpaid, partly paid and released spaces are excluded. The organizer chooses who covers online fees. The event keeps its accepted terms when HQ changes rates. See [booking estimates and closeout](markets-and-makers.md#booking-estimates-and-closeout) for caps and credits. Enrollment makes no charge.

## Pickup

**Booth directions.** A confirmed maker can accept eligible preorders while the event map shows **Booth pending**. The organizer and maker must each enable pickup. The public date and shop list only approved, available offers with time left to order. Shoppers collect from each maker at the event.

Assigning, moving or clearing a booth updates directions in order details and future reminders. Each affected buyer gets one private notice per change, even with several items from that maker. The link opens the item on their own order. A payment that finishes during a move uses the latest assignment. An assignment leaves the paid price, pickup terms and handoff checks intact.

Each shop manages a policy under **Event pickup**. The defaults allow a replacement pickup and separately approved shipping quotes, with 48 hours to resolve a missed collection. A shop may set a window of one to seven days and choose either, both or neither option. New policy versions require fresh buyer approval. Keep previous paid snapshots unchanged. Personalized and perishable goods still require item-specific terms and maker approval.

The existing marketplace event-pickup scheduler sends private inbox reminders to the buyer and current shop owners. Verify the scheduler is enabled in the target environment. The packing list uses the order’s remaining quantity, pickup code and collector name. Do not release an order on a review hold. A cancelled or changed event and a maker withdrawal pause missed-collection processing. The order must be resolved before fulfillment. A paid shipping quote still requires the original provider, explicit buyer acceptance and confirmed separate payment.

For an unresolved returnable line, use the existing original-provider refund reconciliation. For personalized or perishable goods review the specific accepted terms. Do not mark inventory as resellable before inspection.

## Local checks

Run the Marketplace feature tests for MarketApplicationsTest, EventBoothsTest, EventPickupTest, MarketManagementTest and OrganizerDashboardTest. The two application tables are additive and preserved across a code rollback. Changes to the encrypted shop policy and paid terms use existing storage.
