# Maker Plus embedded Checkout sandbox

Maker Plus can render Stripe’s payment form inside the maker workspace. The pilot uses the existing versioned offer, sales tax, receipts and signed payment events to confirm access.

1. Run an isolated local or testing marketplace with the dedicated Stripe sandbox. Set the test publishable key and enable `MARKETPLACE_MAKER_PLUS_EMBEDDED_SANDBOX`.
2. Sign in as the approved owner of a test shop. Open Maker Plus, then choose **Continue to checkout**.
3. Pay with a test card and forward the signed Stripe events to the application host. The workspace shows access once Stripe confirms payment.
4. On a fresh test shop, open the payment form and choose **Use Stripe’s checkout page**. Confirm Stripe expires the original session before the hosted session opens.

Existing hosted checkouts keep their original session. If a payment already completed, the fallback returns the maker to the existing subscription status. Production activation requires a separate review. [Stripe Embedded Checkout](https://docs.stripe.com/checkout/embedded/quickstart)
