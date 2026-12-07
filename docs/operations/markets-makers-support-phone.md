# Markets & Makers support phone

The Evergrove Software LLC Twilio account owns the Markets & Makers number, +1 864 689 2446. Its inbound destinations are the verified Markets & Makers storefront and the store’s operator inbox.

| Twilio number setting | Request |
| --- | --- |
| A message comes in | POST https://marketsandmakers.com/phone/texts |
| A call comes in | POST https://marketsandmakers.com/phone/voicemail |
| Staff inbox | https://app.theeverbranch.com/marketplace/operations/support |

Before assigning the two URLs, check the production release, verified marketplace store and tenant, and the number’s exact Twilio account and friendly name. Check that unsigned requests to the endpoints are rejected. Read the number resource back after updating and confirm both URLs, HTTP methods and absence of an overriding Voice or SMS application. Leave other numbers, voice applications, messaging services and outbound defaults alone.

Inbound texts from new and returning callers appear in the team inbox. Voicemail plays the recording notice, then records up to two minutes after the beep. Twilio’s signed completed-recording callback attaches the recording to the same inbox. The application checks the receiving number and Twilio account, binds a recording to its originating call and tenant, and stores each provider event once. Text, sender and attachment references are encrypted. Staff with verified marketplace operator membership can filter, read and play messages. Fetch attachments through the authorized inbox link.

A live carrier check consists of an inbound message and a short voicemail placed from a controlled phone, verifying their arrival, audio and read status in the staff inbox. Signed HTTP fixture checks cover the application and delivery retries. Keep those results distinct from a carrier-originated check. This route receives customer-initiated contact. Outbound application messages require the applicable messaging registration and recipient consent.
