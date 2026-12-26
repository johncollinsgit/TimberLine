# Maker and organizer invitations

Use the role link for a new signup. The maker email opens `/join/maker?via=invite` and the organizer email opens `/join/organizer?via=invite` on the active marketplace host. Both use the same destinations as the share cards. A visit can count as an invitation open. It cannot create an account, grant access, enroll someone in marketing or claim a listing.

Use the separate Travelers Rest listing invitation when an owner needs to claim a specific business. Keep personal sign-in and password links out of shareable invitations.

## Check an invitation

Run either preview on the active release. These commands only display the subject, copy and links.

```sh
php artisan marketplace:invitation-preview maker
php artisan marketplace:invitation-preview organizer
```

For an authorized inbox test, add `--send-test` to one command. Enter one active marketplace test address at the prompt and confirm the displayed recipient. There is no contact import, public send endpoint or scheduled send. If delivery is uncertain, check the inbox, spam folder and provider activity before another attempt.

Check both the HTML and plain text in the received message. Confirm the sender and support reply address, direct signup link, current brand, and the founder welcome when the approved video is available. Open the button signed out on a phone and desktop. Verify the intended role and form before entering an email. Use an isolated test environment to complete a signup.

Run `php vendor/bin/pest tests/Feature/Marketplace/MakerWelcomeTest.php` with the disposable test database and array mailer for regression coverage.
