# Markets & Makers support phone

The Markets & Makers support number is +1 864 689 2446. Confirm the owning Twilio account and its approved legal profile separately. The account display name alone is insufficient.

| Twilio number setting | Request |
| --- | --- |
| A message comes in | POST https://marketsandmakers.com/phone/texts |
| A call comes in | POST https://marketsandmakers.com/phone/voicemail |
| Staff inbox | https://app.theeverbranch.com/marketplace/operations/support |

Before assigning the two URLs, check the production release, verified marketplace store and tenant, and the number’s exact Twilio account and friendly name. Check that unsigned requests to the endpoints are rejected. Read the number resource back after updating and confirm both URLs, HTTP methods and absence of an overriding Voice or SMS application. Leave other numbers, voice applications, messaging services and outbound defaults alone.

Inbound texts from new and returning callers appear in the team inbox. Voicemail plays the recording notice, then records up to two minutes after the beep. Twilio’s signed completed-recording callback attaches the recording to the same inbox. The application checks the receiving number and Twilio account, binds a recording to its originating call and tenant, and stores each provider event once. Text, sender and attachment references are encrypted. Staff with verified marketplace operator membership can filter, read and play messages. Fetch attachments through the authorized inbox link.

A live carrier check consists of an inbound message and a short voicemail placed from a controlled phone, verifying their arrival, audio and read status in the staff inbox. Signed HTTP fixture checks cover the application and delivery retries. Keep those results distinct from a carrier-originated check. This route receives customer-initiated contact. Outbound application messages require the applicable messaging registration and recipient consent.

## Coordinating a number transfer

Keep the current number active until Twilio confirms the window and the destination is ready. Save the voice and SMS configuration above, checks on any sender pool and the current opt-out records. A transfer can reset routing, campaign associations and opt-outs. Preserve prior suppressions before authorizing a cutover. Keep outbound texts paused until the approved sender is ready. Do not release the number. See [Twilio’s transfer guidance](https://help.twilio.com/articles/223135327).

The number account may be isolated with `MARKETPLACE_PHONE_ACCOUNT_SID` and `MARKETPLACE_PHONE_AUTH_TOKEN`. Set both together using managed secrets. Signed inbound requests, member sends and media retrieval use this pair. If both are absent they use the existing marketing account. A partially configured pair disables that fallback. Test access to older recordings and attachments before changing accounts. Keep separate companies’ credentials and phone routing intact.

1. Verify the legal operator and campaign use cases with Twilio. The customer-facing name, public site, alert disclosures, sample messages and opt-in flow must agree with the registration. Keep support and market reminders separate from marketing.
2. Restore the two POST routes after cutover. In the Messaging Service, defer inbound messages to the number’s webhook. Enable Advanced Opt-Out and check STOP, START and HELP with the same account. Confirm the host points at the verified store. Confirm account, receiving number and request signature checks with fixtures, then verify inbound SMS and voicemail from a controlled phone with permission.
3. After the approved campaign includes this sender, set `MARKETPLACE_EVENT_MESSAGING_SERVICE_SID` and enable `MARKETPLACE_EVENT_SMS_ENABLED`. Set the sender to `MARKETPLACE_SUPPORT_PHONE`. The application pins the number within the service. Test only with a consenting recipient. Confirm a final delivery receipt for the same message and a successful STOP. An accepted API request alone does not prove delivery. Check the [registration error guide](https://www.twilio.com/docs/api/errors/30034) on carrier error 30034.
4. Staff texts require an independently authorized use case, an opted-in `MARKETPLACE_SUPPORT_ALERT_TO` and an approved `MARKETPLACE_SUPPORT_MESSAGING_SERVICE_SID`. If a dedicated sender is used, set the support Twilio account SID, auth token and alert From together. Otherwise the phone account and support number are used. Leave the service blank to use the staff inbox alone. A staff STOP for the configured destination suppresses the alert. Never treat a customer’s support message as permission to send reminders.
5. Rebuild app configuration and restart workers following the normal release process. Check that the scheduler and queue worker are running. New website, text and voicemail tickets share a private reference. Staff texts contain the reference only. The inbox shows the receipt state. Every five minutes the scheduler checks up to ten accepted receipts and revisits pending messages. Paused, stale, read or ambiguously accepted requests are never replayed automatically.

## Member choices

Members connect a phone by sending the single-use verification text within 15 minutes. Connecting starts with no topics selected. The first opt-in triggers a confirmation after consent is saved. With delivery paused, a confirmation waits for service to resume and requires the same active phone with current choices. A carrier handoff is distinct from a delivery receipt. A blank sender or unavailable verification path must not prompt customers to send a code. Changes require the current connection revision. STOP, disconnect and phone replacement clear the topic choices and SMS preferences for saved markets. START alone does not restore them. The signed-in member may opt into one date independently of account topics. The account page explains the distinction. Phone and consent data stay out of maker and organizer rosters.

Event and order workers run every five minutes. They recheck current relationships, phone verification, topic timestamps and recent activity. Day-before reminders run during the event’s local daytime. Order updates rely on confirmed platform records, including linked pickup changes and carrier delivery confirmations. A link to a seller’s own checkout does not provide that evidence. Do not transmit customer names, addresses, pickup codes, financial details, or message contents in order alerts. Provider failure leaves normal in-app order and market information available.
