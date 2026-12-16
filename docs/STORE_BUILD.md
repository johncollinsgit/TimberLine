# Everbranch Store rollout

The first release lets a merchant build and preview a private store. Subscription checkout and live Store sales each require separate activation. See [subscription and pilot controls](operations/self-service-standard-purchase.md) and the [Branch evidence by capability](STORE_BRANCH_EVIDENCE.md).

## What a merchant can try

1. Choose **Start an online store**. Register, verify the email address and name the store. A returning owner keeps the existing workspace. Private development requests go to a consultation.
2. Enter a title, save a draft and open **Preview store**. Use photos, prices and variants to turn it into a product. The trial allows 25 products and five collections, counting drafts and archived records. Website and catalog photos share the existing media allowance. Browser recovery is local to the tab. Saving commits the record to Everbranch.
3. Open the website editor. Save a design, download the ZIP and import it into the design library. Review conversion notes and select pages before applying a design. Only publish after checking the draft. Page address changes and removal take effect on publication.
4. Try **Customers**. The Store trial permits private records, without field jobs, the Documents library or paid outbound tools. The Store offer includes direct inquiries, replies and order updates. SMS, bulk marketing, provider costs and larger development projects have separate terms.
5. Open **Branches**. Public cards show Store inclusion. Workspace cards reflect the signed-in user's permissions, pricing and setup. Hiding a shortcut preserves access, data and billing. Subscription changes use the authorized billing flow.

## Implementation boundaries

| Rule | Authority | Boundary |
| --- | --- | --- |
| Account and offer | [Workspace provisioning](../app/Services/Onboarding/FirstLoginWorkspaceProvisioner.php), [offer lookup](../app/Services/Billing/SelfServiceOffer.php) | Link and session choices only affect fresh provisioning. The saved profile and frozen quote control fulfillment. |
| Private access | [Trial status](../app/Services/Onboarding/SelfServiceTrialService.php), [access resolver](../app/Services/Tenancy/TenantModuleAccessResolver.php), [route guard](../app/Http/Middleware/EnforceSelfServiceTrial.php) | Preserve the trial clock. An expired trial retains the drafts without permission to publish or transact. |
| Catalog | [Catalog service](../app/Services/ManagedWebsite/WebsiteCatalogService.php), [catalog rules](../app/Services/ManagedWebsite/WebsiteCatalogRules.php) | Edits and CSV handling retain tenant and site boundaries. The published storefront, preview, embedded Shopify and integrations serve different audiences. |
| Website | [Theme archive](../app/Services/ManagedWebsite/WebsiteThemeArchive.php), [Shopify conversion](../app/Services/ManagedWebsite/ShopifyThemeConversion.php), [page addresses](../app/Services/ManagedWebsite/WebsitePageAddresses.php) | Use licensed packages only. Supported Shopify homepage and informational JSON sections become editable drafts. Product and collection layouts stay native. The conversion report records unsupported sections and code. Files cannot import customers or inventory. |
| People | [Shopper identity](../app/Services/ManagedWebsite/WebsiteShopperIdentity.php), [inbox](../app/Services/ManagedWebsite/WebsiteInbox.php) | Store sign-in proves ownership of a site account. Customer history follows reviewed links to the business profile. A typed email alone cannot join records or imply marketing consent. |
| Sales | [Readiness](../app/Services/ManagedWebsite/StoreReadiness.php), [launch controller](../app/Http/Controllers/StoreLaunchController.php) | Publishing changes website visibility. Opening orders also requires eligibility, verified live providers, pilot approval, rehearsal and owner confirmation. An in-progress checkout can reuse its own valid reservation. |

## Local evidence and acceptance still required

- Browser checks covered public discovery, pricing, signup and the signed-in Branch directory in Chromium and WebKit. The public phone grid was exercised at 320, 360, 375, 390 and 430 CSS pixels. Workspace fixtures test presentation and navigation. Separate application tests cover permissions and saved state.
- The native MySQL exercise covered the trial clock, existing subscription quotes, private product creation, themes and draft history. Recovery tests rebuilt the two new tables for wishlists and product reviews, then checked the schema fingerprint.
- No real provider transaction or notification was used. Before inviting a pilot merchant, verify domain routing and certificates, variant selection, tax, stock holds, release and replay, shipping rates, fulfillment, refunds, notification delivery and sender permissions. The local practice order only rehearses the steps. Native reward earning and refund allocation still need an approved policy and matched end-to-end evidence. Leave automated Store awards disabled.
- Use the Branch evidence table for the outstanding cross-device and external checks. Keep each unverified capability out of availability claims until the saved results and failure cases pass. The complete customer import, duplicate review and archiving workflow also needs end-to-end acceptance.

## Measurement

Run `php artisan store:trial-report --days=30` to see aggregate activity for Store accounts created in the last 30 days. The report reads existing records and emits no contact or event details. Time to first product starts at trial provisioning and ends with the owner's first recorded product save. The report includes pending verification, current paid counts, verified purchase history and support tickets. A pending verification cannot establish abandonment. Trial conversion includes still-open trials. The figures do not measure pre-registration visits, ongoing retention or provider cost.

For the timed comparison, use fresh accounts, equivalent devices, the same product photo, description, price, two variants and stock quantities. Alternate which platform each participant sees first. Measure from arrival to a personal store preview and separately from workspace creation to the first save. Count taps, corrections, requests for help and completed previews. Record the initial ten-second comprehension answer before giving hints. Compare unassisted completion with the 90% target, first save with three minutes and preview with ten minutes. No comparative result has been established yet.
