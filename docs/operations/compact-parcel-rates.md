# Compare rates at the packing desk

Open a parcel from Shipping → Orders. The compact 4 × 6 label view shows the lowest quoted price for each comparable carrier service, including all tied providers. Expand **More services** to see the rest or **View sources and quote details** for the provider's exact name, transit estimate, known fees and checked time. The most recent package measurements take precedence over an earlier order comparison. Operators review or reprint the carrier-issued label through the original shipment. Getting rates alone does not buy postage.

Shopify Shipping and Pirate Ship estimates are captured from their respective review screens. EasyPost can return account rates directly using the ZIP pair, outer carton dimensions and packed weight in the rate-only API. Some carriers require additional address information. The order view labels source coverage and distinguishes recorded offers from current quotes. A provider's active offers expire after 15 minutes. Changes to the box, route, ship date or delivery type begin a new comparison. [EasyPost rate API](https://docs.easypost.com/docs/shipments/rates) · [Pirate Ship integration availability](https://support.pirateship.com/en/articles/2309246-does-pirate-ship-have-an-api)

## Platform and workspace accounts

The landlord's tenant directory shows EasyPost status. A workspace's most recent saved carrier connection takes precedence. If the workspace has no saved connection, a configured Evergrove account can supply benchmark rates. Its key is used only for packing comparisons. Actual purchases, webhooks, tracking and reprints continue to use the originating merchant account.

An authorized deployment operator can run `php artisan shipping:connect-platform-rates` in the active release to enter a production key at a hidden prompt. A secret manager can instead pipe it to `php artisan shipping:connect-platform-rates --stdin`. Use an EasyPost key dedicated to Everbranch. The key is encrypted with the application key in shared private server storage and can be rotated using the same command. Revoke replaced keys in EasyPost after verifying a new quote. [EasyPost API keys](https://support.easypost.com/hc/en-us/articles/360004588571-API-Keys)

## Recorded comparisons

Use `shipping:record-packing-rates` with a workspace slug, local order ID, verified Shopify store domain and Shopify order ID. Pass a JSON comparison on standard input containing the absolute recording timestamp, parcel details and provider quote rows. The command checks the order and store binding before storing it. Each row records its provider, service, postage cents, and known additional fees, account context or delivery estimate. A recorded comparison is dated and is superseded on screen when a new rate request begins. Freight, pickup, digital-only orders and unrelated workspaces do not use this parcel workflow.
