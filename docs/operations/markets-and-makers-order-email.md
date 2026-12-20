# Markets & Makers order email

Native Stripe orders can queue transactional email for the buyer and the original maker owners. This uses the existing marketplace order and identity records. It creates no customer, marketing profile, email subscription or SMS consent.

## Covered events

- A newly recorded captured payment queues one buyer confirmation and one notice per original maker owner, containing only that maker's items.
- A successful item or shipping refund queues the original amount and the affected maker's update. An authorization, pending refund or external refund awaiting allocation queues no refund confirmation.
- Confirmed pickup readiness, collection and shipment handoff queue buyer updates.
- A booth assignment, move or removal queues one update per affected buyer when order email is enabled. It links to current directions for the purchased item. Booth numbers can change, so the email omits the number and the private pickup code. The worker checks the order, buyer and active pickup again before sending.
- A delivery update requires the original label, matching tracking on this order and the recorded carrier confirmation.

The existing native payment, refund, fulfillment and label services queue these snapshots inside their transaction. The scheduler performs the mail transport separately. A rollback removes the pending snapshot. A payment reconciliation, a new maker owner or later enablement cannot backfill historical confirmations.

## What recipients see

- Buyers get one link to their order. Each maker receives only their own items and a link to the first relevant line in their order queue. The dashboard locates the current page within that maker’s own sales when the email opens. Before sending, the worker verifies ownership of every maker line again. It holds an unsent preparation notice if the items have been refunded, reassigned or fulfilled.
- Items use the recorded title, maker, quantity and discounted merchandise amount. A unit price appears when it is exact and useful. A partially refunded order shows the remaining units on fulfillment messages. The refund notice describes the units returned in that event. A shipping-only refund has no product photo, count or merchandise amount.
- Only a paid buyer receipt can show shipping and sales tax. Each charge must be positive to appear. The recorded line prices and discounts must reconcile to the merchandise subtotal, and that subtotal plus shipping and tax must match the captured amount. For instance, two $25 mugs and $4.10 in tax show $50 in merchandise, $4.10 in tax and $54.10 paid. If amounts cannot be reconciled, the receipt keeps its original total and omits the breakdown.
- The order snapshot supplies any product photo. The store, tenant, listing and approved maker must match, and the URL must be a trusted static HTTPS image. The email worker never downloads remote images. Missing photos, blocked images and previously queued receipts without prices still leave readable item details. The HTML embeds the Markets & Makers tent and Blue Ridge artwork. Plain text includes the same order information and support address without images.

## Sender and activation

All new delivery remains off unless MARKETPLACE_ORDER_EMAIL_ENABLED=true.

Configure a reviewed, provider-verified marketplace sender with MARKETPLACE_ORDER_EMAIL_FROM. An existing MARKETPLACE_SIGNIN_FROM_ADDRESS can supply the marketplace sender when appropriate. No other tenant's sending configuration is selected. MARKETPLACE_ORDER_EMAIL_REPLY_TO supplies the support reply address and otherwise uses the same marketplace sender.

The standard MAIL_MAILER supplies the existing application transport. The outbox does not create credentials, change providers, override provider suppression or use the event marketing sender. Validate real sending-domain ownership, the reply inbox and a delivery to an authorized test recipient before activation.

Check the received HTML, plain text, item prices, product photos and support reply address. A supervised SendGrid preview reached an authorized test inbox on December 19, 2026. The preview linked to the public product and created no order. Verify the authenticated order link, queued delivery and signed event handling independently.

The worker rejects log, failover and rotating transports. Array capture is permitted only in the testing environment. A change of store, sender, reply address, transport, buyer address or maker ownership holds a pending snapshot for review.

## Delivery and recovery

The command marketplace:order-emails --limit=50 handles a bounded batch of pending operations. The default-off schedule invokes it every minute when order email is enabled. It does not enable checkout, settlement, SMS or marketing.

Encrypted marketplace Operations retain the immutable event, recipient, line items, sender and link. A separate event marker freezes the complete recipient set. One durable claim changes a message from pending to sending before transport.

- Sent means the configured mail transport accepted the message. This alone does not prove delivery to the inbox.
- Superseded means collection, fulfillment or a full refund made a queued pickup notice unnecessary before dispatch. No send or retry is needed.
- Held means the current source or delivery configuration differs from the snapshot. For a partial refund or a change in pickup availability, verify the remaining quantity and handoff with the buyer before giving pickup directions.
- Sending or unknown requires reconciliation with the original provider using the opaque marketplace_order_delivery reference and message ID. An authenticated callback for that exact attempt can confirm acceptance. Do not reset attempts for automatic replay.
- Suppressed means a signed bounce, drop or spam report held this marketplace recipient. Later messages to the same address in this store remain held for review. Other tenants, marketing preferences and SMS are unchanged.
- A failed or incomplete operation never causes an automatic replacement send. The command reports review states with a nonzero exit status.

The authenticated order link keeps shipping addresses, pickup codes and conversations inside the application. Open and click tracking are disabled.

Transactional receipts are independent of marketing and SMS preferences. Existing delivery guards continue to apply. Test orders cannot enter this live outbox.

## Signed delivery evidence

The existing signed SendGrid event endpoint separates marketplace order events before marketing tracking. Its normal signature verification remains mandatory. Each SMTP claim receives an encrypted attempt reference bound to the original operation, recipient, store, tenant and message identity.

Authenticated processed, deferred and delivered events retain provider evidence. A terminal failure remains held even if an older or weaker event arrives later. Event identifiers are deduplicated. Conflicting reuse of an identifier requires review. Delivery proof that arrives before the SMTP acknowledgment survives the worker's final write and can resolve a lost response without another send.

SMTP acceptance and actual inbox delivery remain separate facts. A delivered provider event is visible in the operation's delivery evidence. The command reports suppressed attempts as requiring review.

## Replies

The email sends replies to the configured support mailbox and retains the original Message-ID for normal email threading. Automatic capture into the private order conversation remains a separate capability.

Choose a monitored marketplace support address and verify its forwarding or inbox before activation. The website reply subdomain has its own tenant approval and routing. Its existence does not establish a reply route for native marketplace orders.

## Local acceptance

Run `php -d memory_limit=1G vendor/bin/pest tests/Feature/Marketplace/OrderUpdateEmailsTest.php tests/Feature/Marketplace/OrderEmailItemsTest.php tests/Feature/Marketplace/MarketplaceOrderEmailRenderingTest.php` with an isolated test database. These tests use fictional orders, disable outbound HTTP and capture messages with Laravel's array transport. NativeMarketplaceTest also exercises the queue hooks through application capture and refund services using fictional provider responses.

Coverage includes mode and store isolation, pre-capture suppression, exact recipient/item scoping, frozen recipients and facts, ownership changes, enabling later, refund and capture replay, actual refund quantity and amount, shipping-only refunds, rollback, fulfillment and carrier evidence, changed sender/reply/transport, and ambiguous delivery without resending.

Local Chromium and WebKit checks covered 12 scenarios at 320, 390, 480 and 768 pixels. All 96 checks passed with one primary action at least 50 pixels high, inline brand artwork and no horizontal overflow. The scenarios included both tax-only and shipping-plus-tax receipts, all six event types, long names, missing photos and older snapshots.

The real Laravel SMTP transport also delivered fictional receipts to a loopback-only SMTP receiver. A synthetic client reply reached the captured support address with the matching In-Reply-To and References headers. Recipient rejection and loss of the DATA acknowledgment left one uncertain attempt and produced no automatic resend. These local probes cannot establish external delivery or inbox forwarding.

The deployed order template passed SendGrid's non-delivering sandbox_mode validation with HTTP 200 on December 19, 2026. Text, HTML and both inline image attachments were included. SendGrid sandbox mode validates request shape and generates no delivery events or actual email. See the [provider's sandbox documentation](https://www.twilio.com/docs/sendgrid/for-developers/sending-email/sandbox-mode).

No external customer email, production configuration change or activation was performed by this work.
