# Teams provider read transport

Operations provider GET requests reuse only Guzzle's underlying transport within
one Laravel request or queue job. The container's scoped binding is discarded
between requests/jobs. Each call builds a new Laravel PendingRequest and retains
its fresh token, source generation, allowed HTTPS host, timeout, retry cooldown
and response checks. Calling source services still requires their existing actor,
area, tenant and financial admission. No response or authorization cache is added.
Cookies are disabled for shared reads. OAuth and provider writes keep their
existing separate request path and serialization.

Attach the low-level callable through `PendingRequest::setHandler`. Laravel then
builds its normal per-call fake, recorder and middleware wrappers. Passing a
Guzzle `handler` request option can bypass those wrappers and is not the supported
application path. Guzzle retains its stream fallback when cURL is unavailable.

The read-only production prototype completed one eleven-page Asana inventory in
1.58 seconds (1.75 seconds including access checks), with one observed connection
and ten reused transfers. This is one diagnostic sample, not a p95 result or a
full reporting acceptance measurement. Run the normal protected release flow and
measure the deployed reporting views before claiming their responsiveness target.

Regression coverage includes actual loopback connection reuse, independent
credentials and cookie isolation, scoped lifecycle reset, Laravel fake interception,
credential rotation, source revocation, rate limits and existing actor/tenant gates.

## Asana page storage

Teams keeps the last two complete Asana scans for each connected source. An
encrypted manifest in `team_source_snapshots` records the ordered page IDs in
each scan and the pending run. Unchanged pages can belong to both scans. The
payload includes the project, ordered tasks, pagination flags, connection and
generation. Rotating offsets and observation times do not create versions.

Save an Asana page and its checkpoint in the same transaction. Publish the
manifest under the connection lock with the cursor and sync status. A
partial or failed run cannot replace either finished scan. When an expired
cursor forces a restart, release only the abandoned checkpoint's pages that
neither finished scan nor the new start still uses. A legacy checkpoint without its matching
manifest starts from the first page. After successful reconciliation, only
unreferenced rows for the same tenant, connection and new Asana page key
are removed. Event revisions, source records, Gmail, Sheets, financial
backups and legacy raw pages are outside this automatic cleanup.

For rollout, verify that two distinct runs completed with the current
generation, all referenced pages are present and readable, and repeated
reads of unchanged tasks reuse IDs. Never prune old rows by timestamp.
Historical reclamation is separate, operator-approved maintenance. Protect
other sources byte-for-byte and verify the complete replacement before
retiring the old storage. Check free disk space and a subsequent scheduled
sync. The standard release must restart workers.

Run `php vendor/bin/pest tests/Feature/Team/TeamOperationsTest.php` with a
disposable test database to exercise cursor rotation, retries, multi-project
scans and retention.
