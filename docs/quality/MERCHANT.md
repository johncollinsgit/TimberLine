# First Store account and private product

## Local verification on December 16, 2026

Two fictional merchants started on the homepage in fresh browser sessions. WebKit at 390 × 844 with touch enabled took the direct **Start an online store** link. Chromium at 1280 × 844 opened **Pricing** and chose **Everbranch Store**. Each created an account, followed the signed link captured from the test notification, continued setup, entered a business name, confirmed a U.S. business and started a trial.

Each merchant typed a title immediately on opening the product form, added a description and entered $27.50. Both saved a private draft, reloaded the form, changed the title, saved again and opened the shop and product previews. Both previews showed the edited title. The forms retained the price and description.

The database check found two distinct private sites with one draft each, two verified test emails, no published versions, no orders and no billing receipts. The test removed the temporary directory containing SQLite, sessions and captured links and verified its removal.

## Fixes and regression checks

- The confirmation action looked blank on both screens because of its text color. The corrected **Continue setup** action uses the existing sign-in route. Both browsers passed the 4.5 to 1 contrast check and reached business setup without repeating sign-in. A different browser still requires sign-in.
- Account setup has less surrounding space. The verification buttons have consistent widths and spacing. **Create account** and **Start trial** fit the tested viewports. The browser check covers horizontal overflow.
- An early title edit could disappear while the product form initialized. The catalog fix passed the immediate typing and reload check.
- All 39 Pest tests passed across `SelfServiceEmailRecoveryTest`, `FirstPartySessionLaneTest` and `SelfServiceSignupTest` with 413 assertions. Pint passed for the three PHP files.

The browser journey also checks the responsive Store menu after the first product save. The mobile control opens by touch, identifies Products as current, hides ineligible order tools, and restores focus on Escape. Desktop keeps the eligible destinations visible. Link hit areas measure at least 44 CSS pixels high.

## Reproduction and limits

With the frontend built and Playwright Chromium and WebKit installed, run `node --test tests/e2e/store-merchant-journey.test.mjs`. The local run used a dedicated Vite build via `EVERBRANCH_MERCHANT_TEST_BUILD`.

Playwright routes the two fictional HTTPS hosts to a loopback Laravel server. It starts a new browser navigation for each server redirect and forwards only cookies accepted for the request URL. It blocks other destinations. Mail and notifications are faked, and publication and commerce are disabled. This covers local behavior. It does not measure human completion time or verify delivery, public DNS, a physical phone, payment or live publishing.
