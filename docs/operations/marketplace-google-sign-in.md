# Markets & Makers Google sign-in

Start at [maker sign-in](https://marketsandmakers.com/account?role=maker). The account chooser asks which Google account to use. The marketplace stores the destination and the PKCE verifier in its own browser session. A first connection requires an email confirmation. Returning users still complete any enrolled authenticator challenge.

The default Google client returns through Everbranch’s registered callback. A marketplace state prefix tells that callback to forward the request to the marketplace before checking for a staff session. Only the originating marketplace session can complete the exchange. Seeing Everbranch on Google's consent screen can reflect the shared client.

## Direct return to Markets & Makers

1. In the [Google Cloud client settings](https://console.cloud.google.com/auth/clients), add `https://marketsandmakers.com/account/auth/google/callback` to the chosen web client’s authorized redirect URIs. Keep the existing Everbranch URI in place. [Google requires an exact match](https://developers.google.com/identity/protocols/oauth2/web-server). Use the verified marketplace host for each environment.
2. To reuse the existing client, leave both `MARKETPLACE_GOOGLE_CLIENT_ID` and `MARKETPLACE_GOOGLE_CLIENT_SECRET` empty. To use a separately branded Google app, set both values from its web client in the deployment secret manager. A partial pair disables marketplace Google sign-in in direct mode.
3. Enable `MARKETPLACE_GOOGLE_DIRECT=true` and refresh the application configuration through the normal release process. Leave the staff `GOOGLE_REDIRECT_URI` unchanged.
4. From maker sign-in, select Google and confirm the requested redirect points to the marketplace. A cancellation should return to the marketplace account page. A linked owner with one shop should reach that shop after sign-in. Repeat with an existing staff browser session. Keep codes, state, and full authorization URLs out of logs and screenshots.

To restore the shared callback, disable `MARKETPLACE_GOOGLE_DIRECT` and refresh the application configuration. Start a new sign-in after changing client settings.

## Password recovery

An active market member can [request a single-use sign-in link](https://marketsandmakers.com/account?access=email&role=maker) or [set or reset a password](https://marketsandmakers.com/account?access=reset&role=maker). A link expires after 15 minutes. Confirm the email and complete any authenticator challenge. A password reset is available even when no marketplace password has been set. The application stores only a password hash. Neither flow grants ownership of an unlinked shop.
