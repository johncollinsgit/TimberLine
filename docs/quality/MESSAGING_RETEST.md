# Store messaging retest

Reviewed the local build based on 27527cd5 with fictional businesses and shoppers. No real recipient, provider account, payment or public website was used.

## What reached a mailbox

Seven tests used the Laravel mailer with a real SMTP connection to a disposable listener on 127.0.0.1. It accepted only recipients at example.test and had no relay. The tests checked the SMTP envelope and captured message contents, including plain text, HTML, private links, identifiers and amounts.

| Journey | Local result |
| --- | --- |
| Public inquiry | Replaying a contact submission left one inquiry. An authorized Store reply went only to the original address, even when a different recipient was posted. Replaying the same request with a different UUID letter case produced no second reply. The fixture supplied paid eligibility and used RFC email validation without DNS. |
| Marketing opt-out | The unsubscribe page was safe to view. A confirmed POST and one-click replay kept the address opted out. The marketing gateway rejected campaign and direct marketing sends. The requested inquiry response remained transactional. SMS consent and the second business’s email preference stayed unchanged. |
| Receipt and pickup | One confirmation, one pickup invitation and one completion reached the original recipient. The confirmation showed $10.00 of items, $2.50 off, $2.00 shipping, $0.99 tax and $10.49 paid. All three messages had distinct identifiers and both versions of the private order link. |
| Shipping | The fixture supplied shipment transitions. Preparing, shipped, the current exception and delivered each produced one message. No premature handoff or superseded exception reached SMTP. |
| Retry after a local error | Missing plain-text templates left the direct reply editable and put the order update back in the retry queue. Restoring the templates and retrying produced one capture per message. |
| Lost response | The listener saved the completed message then disconnected before acknowledging it. The order worker recorded unknown acceptance and required operator evidence. The direct reply remained pending with its original message ID. Replays delivered no duplicate. |

## Changes and safeguards

- Native direct replies now have both plain-text and HTML versions, and retain a message ID for support. Plain-text receipts preserve product names and punctuation.
- Both views are checked before sending. Confirmed local preparation failures are separate from uncertain provider outcomes. A direct answer with uncertain acceptance still needs support review.
- A configured recipient override or legacy mail driver cannot silently bypass the approved named mailer. Private receipts and replies stay blocked until that configuration is corrected. Re-enabling a sender does not dispatch blocked history automatically.
- Shipping notices require handoff or acceptance evidence. A held label cannot generate a normal shipping update. A delayed exception must match the current incident.

## Verification and limits

The focused run passed 271 cases and 2,197 assertions across [WebsiteInboxTest](../../tests/Feature/ManagedWebsite/WebsiteInboxTest.php), [WebsiteOrderNotificationsTest](../../tests/Feature/ManagedWebsite/WebsiteOrderNotificationsTest.php), [AutomaticEmailUnsubscribeTest](../../tests/Feature/Marketing/AutomaticEmailUnsubscribeTest.php), [WebsiteShipmentLifecycleTest](../../tests/Feature/ManagedWebsite/WebsiteShipmentLifecycleTest.php) and [WebsitePaymentReliabilityTest](../../tests/Feature/ManagedWebsite/WebsitePaymentReliabilityTest.php). The inquiry case was then tightened to require paid Store access and reject both campaign and marketing direct-message sends. That case passed 33 assertions on rerun. Laravel Pint passed all eight changed PHP source and test files.

The tests use distinct TEST_TOKEN values, separate compiled views and in-memory SQLite databases. [WebsiteLoopbackMailbox](../../tests/Support/WebsiteLoopbackMailbox.php) stops the listener, removes the temporary capture and checks cleanup after every case. Both test view directories were verified empty after the run. Laravel fakes cover additional authorization, suppression, duplicate, handoff and failure paths. No billing or mail delivery rollout was enabled.

The SMTP exercise used a local connection without authentication or TLS. It establishes the message contents and application response to acceptance or disconnection. Public DNS, provider routing, domain authentication, delivery to an external inbox, spam placement, live queue operations and actual carrier events remain unverified.
