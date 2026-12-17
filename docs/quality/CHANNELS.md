# Additional Channels

## What an eligible merchant can do

An active, verified owner or admin whose workspace has `channels.additional` can open **Manage Shopify stores** in the Branch directory. The connection screen at `/sales-channels/shopify` uses the existing commerce OAuth service and encrypted integration records. The separate sales report remains at `/sales-channels`.

The merchant can authorize a Shopify store, verify its identity, reconnect it or remove that connection locally. New paid activation stays paused. The screen does not require a workflow subscription. Running automations still requires the relevant workflow permissions.

## How allowances and disconnect work

- One included Shopify domain plus one for an active Additional Channels entitlement gives two by default. A tenant's explicit `store_channel_allowance` sets the total. Adding above the included limit still requires the capability. A store with a connection error retains its place.
- An installed Shopify app and a workflow connection sharing a domain count once. Existing installations retain their credentials and can reconnect even if the allowance drops. Checks run before the redirect, before the exchange, and under the tenant lock when saving.
- A new additional connection needs explicit selection in a workflow. Existing workflows without a selected account keep their previous default. Disconnecting clears the selected local credentials and pauses active workflows that use that account. Existing Shopify app installations remain in place. Remote revocation and app uninstall are separate operations.

## Local verification

On December 16, 2026, 48 Pest cases passed with 563 assertions across 11 suites. The [nine channel cases](../../tests/Feature/Integrations/AdditionalShopifyChannelsTest.php) exercised real tenant routes and simulated Shopify responses. Two stores returned the same order ID. The order reader sent each store its own token and returned the selected store's data. The cases also exercised replay, incorrect identity, role and tenant denial, a reduced allowance during authorization, an old response after disconnect, slot reuse and legacy retail and wholesale connections.

Adjacent coverage included the sales report, Branch directory, Modern Forestry bootstrap, both scheduled Shopify imports, encrypted integrations, Square OAuth, workflow permissions, provider credentials and disconnect behavior. Eight PHP files passed Pint. The run used in-memory SQLite, `TEST_TOKEN=eb_channel_new` and a dedicated compiled view directory.

## Remaining verification

The Shopify app must allow the HTTPS callback at `/sales-channels/shopify/callback` on the configured Shopify automation callback host. Verify consent and scopes in an approved development store before offering activation. The local checks used fictional credentials and simulated timing changes. They did not contact Shopify, verify simultaneous MySQL transactions, charge an account or validate other providers as paid channels.
