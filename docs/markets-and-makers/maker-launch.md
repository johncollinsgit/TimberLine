# Shop launch

Open **Shop launch** on the maker dashboard or **Review launch** after confirming a product import. On the first visit after import, **Review launch** replaces **Add a product** as the main action. The regular Products layout returns on the next visit. Only the active owner of that pending or approved shop can open `/maker/{id}/start`. Guest email links return through sign-in. Once the owner signs in, shop access is checked again.

## What changes on its own

- A saved website or CSV selection resumes at the picker or review. Confirming the import creates private drafts. Selected options, saved options, public options and public options with stock are distinct counts.
- **Shop setup** also resumes a first saved selection before or after shop approval. When the owner confirms it, each option keeps its name, image and price. Setting pickup or shipping on one option leaves the others alone. Assigning stock requires the owner's confirmation.
- **Find a pickup market** opens the event finder. A saved date alone does not qualify. The organizer must confirm the maker and offer pickup. The platform team must verify a missing or incomplete pickup tax address. The owner can change delivery instead. A test requires an approved product with accepted terms, a delivery choice and stock. Event pickup also needs a current offer.
- The review highlights missing photos, unsupported prices, inconsistent option prices, known zero stock and existing catalog warnings. It never supplies missing inventory or changes the source website.
- The public shop uses eligible public imagery. Owners can choose a gallery photo, adjust the focal point and headline, and compare phone and desktop. A private preview may use a draft photo. New banners reuse the original image without persisting derivatives. Nood Clean keeps its staff-produced photography and Clips. A removed cover falls back to an available image.
- Launch steps consider the seller’s channel, shop approval, visibility, stock, delivery checks, agreement, payouts and platform enrollment. Public stock is only a stock count. A purchase still requires the normal checkout, fulfillment, tax and buyer eligibility checks.
- An editable introduction and up to three silent nine-second Clip previews use the maker’s own material. An existing editorial kit takes priority. Save video requires compatible recording support and photos that permit export. Media stays on the device. The maker chooses what to publish.
- **Email me a reminder tomorrow** requests a single message via the existing marketplace alerts schedule. Only the requesting active owner at the same email can receive it between 24 and 48 hours later. Cancellation, completion and lost access suppress it. Only an explicit rate limit can cause a second attempt.
- **Night Watch → Growth → Makers** shows unresolved import failures and 24-hour inactivity for recent shops and active imports, up to 100 shops. The owner can open the shop in operations. Only status, shop name and elapsed time are shown. Recovery stays with the maker or support. No automatic sales approval, public posts or outreach.

## Release checks

1. Use the isolated marketplace tests for MakerLaunchGuide, BringShop, MakerHome, MakerVideo, NightWatch, MarketReminders, MakerProfilesAndAdvertising, SellerLaunch and MarketManagement. Use disposable SQLite and simulated mail only.
2. Check the directory, public shop, product link, pending preview, framing controls and launch page in Chromium and WebKit at 320, 390, 768 and 1440 pixels. Verify each crop stays visible after switching layouts and that a draft photo never appears in the public response.
3. After protected deployment, confirm the active revision before and after visiting the directory, Nood Clean, its product section and a second maker. Test the owner workflow with isolated records. Keep production approvals, inventory, payments and messaging unchanged.
