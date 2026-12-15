# Markets & Makers for iPhone

This is an unsigned SwiftUI guest client for iOS 17 or newer. It uses the public Markets & Makers service. The app cannot sign in, administer a shop, submit a form, open a payment session or change a marketplace record. Opening a public page hands control to the browser.

## Local build

1. On a Mac with Xcode 16 or newer, open `MarketsAndMakers.xcodeproj` and select the shared MarketsAndMakers scheme.
2. Choose an iPhone simulator and run. A physical iPhone also requires your signing team and an available bundle ID. The project uses the provisional identifier `com.marketsandmakers.guest`.
3. The app expects `https://marketsandmakers.com/api/v1/browse`. Deploy the matching guest endpoint before testing against production. No keys or credentials belong in this project.

An unsigned simulator build from this directory can also run with

```sh
xcodebuild -project MarketsAndMakers.xcodeproj -scheme MarketsAndMakers -configuration Debug -destination 'generic/platform=iOS Simulator' CODE_SIGNING_ALLOWED=NO build
```

## Guest contract

`GET /api/v1/browse` accepts `section` (makers, products, markets or videos), `q`, `page` and optional video `format` (short or long). A response includes integer `version` 1, `section`, `page`, a nullable integer `next` and an array of `items`. Each item has a stable `id`, `title`, `subtitle` and site-relative `path`. Media, price in cents, coordinates and description fields are optional. The server checks visibility each time, including for the native playback endpoint.

Run `php vendor/bin/pest tests/Feature/Marketplace/GuestBrowseTest.php` from the repository root for the server contract. These tests use fictional data, fake video storage and blocked external HTTP.

## Guest link regression

On a Mac, run these checks from this directory. They exercise public page links, product anchors, poster and stream pairing, and rejection of account paths without contacting the service.

```sh
checkdir="$(mktemp -d)"
xcrun swiftc GuestCatalog.swift Tests/GuestLinks.swift -o "$checkdir/guest-links"
"$checkdir/guest-links"
```

The feed uses an ephemeral session without persistent cookies and refuses redirects. Public page links use the browser, which can have an independent signed-in account. The app does not import those credentials. Signed account actions, camera uploads and universal link registration remain separate work.

## Before device distribution

- Verify Xcode compilation and simulator interaction on a Mac. Check light and dark mode, text size, paginated search, empty shelves and retry after airplane mode.
- Open a maker, shop item and market pin. Confirm each browser handoff matches the selected item. A market without coordinates should still appear in the list.
- Play a long film and a Short, swipe between Shorts, dismiss and background the app. Confirm previous audio stops and sharing preserves the selected video. Comments and commerce open on the website.
- Open a Short while a shelf refresh is pending. Verify the selected clip and its neighbors remain in the same order. During a partial swipe, confirm Done remains reachable if the current page is temporarily unresolved.
- Confirm production hosting, signing, the final app icon, privacy disclosures and TestFlight distribution with the owner. This source project has no signing credentials or release archive.
