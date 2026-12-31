# Parallel release validation

Protected CI chooses validation from the exact diff. Small, proven presentation
edits avoid unrelated regression matrices. Everything else retains full coverage
on parallel runners. Local verification remains proportional to the change.

## Pull requests

### Presentation validation

Only up-to-date PRs to `main` can qualify. The classifier is loaded from the
trusted base commit, so changing policy/tests/workflows in a PR cannot approve
that PR for the fast path. There is no manual label or agent override.

`scripts/ci/presentation-policy.py` is the executable allowlist. It accepts at
most 12 modified existing regular files and 200 changed lines in selected public
and Teams views/styles or allowlisted Marketplace media styles, optionally with `docs/ui/UI_CHANGELOG.md`. It proves:

- Blade edits change visible literal text or known visual/layout utility classes.
  Markup, links, handlers, other attributes, PHP/Blade expressions and directives
  stay identical. Numeric/currency copy and script/template content stay full.
- CSS edits keep selectors, rules, conditions, declaration order/property names
  and `!important` flags. Only listed visual values can change. Visibility,
  display, pointer handling, custom properties, imports and URL edits stay full.
- New/deleted/renamed files, JavaScript, routes, backend code, dependencies,
  configuration, permissions, payments, schema and uncertain edits stay full.

Presentation validation retains the production build for both frontends,
TypeScript and source/protocol checks, compiled Blade views, focused auth,
tenant isolation, IDOR and embedded-surface tests, plus desktop/mobile Chromium
and WebKit smoke for login, public navigation, Teams controls and guest denial.
Browser fixtures use disposable SQLite and fictional data; they perform no live
provider or Teams mutations. Failed smoke retains diagnostic artifacts.

### Affected Marketplace tests

A proven value-only edit to a stylesheet in `MEDIA_STYLES` also requires
the Community and Watch journeys. Both use the same player. The build runs
the Studio package check, MakerVideo and MarketManagement fixture suites,
then nine Playwright specs in Chromium and mobile WebKit, including the
public navigation and playback handoff. Both protected gates require that
step to succeed. The plan summary identifies this selection.

Run `python scripts/ci/presentation-policy.py --base <full-base-sha> --head <full-head-sha> --output plan.json`
to inspect a committed diff. CI uses the copy from the base commit. The
comparison includes the entire PR, so a CSS fix on top of a controller
change still runs all jobs. Shared styles outside the original allowlist,
Marketplace Blade, JS, fixture, test and workflow changes stay full.
The nightly run, deploy checks and individual job retries are unchanged.

For larger changes, the plan recognizes Marketplace, Trajectory, Team,
Rentals, Shopify and ManagedWebsite paths. Each PHP shard lists the affected
products first in its PHPUnit configuration. This is an ordering hint. It
never removes files or moves them between runners. Test runners can
schedule work concurrently, so earlier failure feedback is not guaranteed.

### Full validation

All other diffs, manual/reusable runs and the nightly 08:00 UTC schedule run:


- A single frontend build and shared source/protocol checks. Only public build
  outputs and the checksum-verified pinned label tracer are shared as artifacts
  within the same workflow run. PHP/Node dependencies and credentials are not
  bundled into artifacts.
  Input artifact names are scoped to the immutable workflow run rather than its
  attempt, so a failed-job retry can reuse a successful build. A full retry may
  overwrite that same run's inputs; it cannot consume another run's artifacts.
  Both `public/build` and `apps/enterprise/public/build` are retained and restored
  at their original paths. Workers verify both manifests and the Node image
  renderer before starting PHP tests, so missing inputs fail immediately.
- Six PHP 8.4 file partitions generated from every directory/file configured in
  `phpunit.xml`, each retaining Pest's `--parallel`. Explicit file discovery keeps
  legacy unnamespaced test classes in the suite. The generated configuration
  preserves the original bootstrap, environment and source settings. Together
  the partitions execute the unchanged default suite; new files are included
  automatically and unsupported discovery definitions fail closed.
  File cost includes a 70 KB equivalent per PosLiveTestCase example because each
  setup rebuilds the database. Pest distributes whole files to workers. Keep
  the register and owned-stock scenarios in focused files, with setup and API
  helpers in `tests/PosLive/Fixtures/`. The SQLite reset runs for every example.
  The disposable MySQL job still runs the entire directory. Compare names,
  datasets and counts with `php vendor/bin/pest --list-tests tests/PosLive`
  when regrouping tests. Measure the last shard before adjusting the weights.
  Each worker retains Node 22/npm dependencies, Ghostscript and the pinned
  tracer because PHP's real label-conversion tests invoke those tools.
  Within each priority, expensive files start first to avoid leaving one
  worker with a long file after all its peers have finished.
- Nine independent browser jobs cover Teams, commerce, shared workspace,
  Markets & Makers, Trajectory, websites and Fleet/property. Marketplace runs
  Chromium and WebKit separately with the full fixture setup in both jobs.
  Adding a Playwright project requires its own validated run. Trajectory startup
  runs separately from the other Trajectory scenarios in Chromium and WebKit.
  Each uses the same build artifact. Keep fixture generation with its consumer on the same
  runner. For a transient failure on an unchanged revision, rerun only the
  affected job and its dependent gate. A new commit requires fresh checks.
  Chromium and WebKit coverage, fixture-specific PHP checks, TypeScript checks, and Shopify
  Function validation remain in their original commands.
- Four MySQL 8.4 groups: schema/recovery, durable subscription workflows, platform
  email outbox, and concurrency. Each runner owns a separate disposable MySQL
  service. Durable subscription/concurrency groups initialize their own schema
  before running; they do not depend on the schema group. Tests inside a group remain sequential because many deliberately
  rebuild or modify their database and test real commit/concurrency semantics.

The stable required check `ci (8.4)` waits for the plan, build and PHP/browser
matrix; `mysql migration recovery` waits for the plan, build and MySQL matrix.
Both aggregate jobs always evaluate exact prerequisites through
`scripts/ci/require-release-results.py`. Full plans require every job to succeed.
Presentation plans require the trusted reason, matching head SHA and successful
build/safety smoke; only their deliberately unused full matrices may be skipped.
The summary explicitly reports that unchanged backend/schema did not need those
suites. Missing, failed, cancelled, unexpected skipped or malformed results fail
closed. Matrix fail-fast is disabled so other lanes retain useful evidence;
no validation lane uses continue-on-error.

Superseded revisions cancel within the same PR's validation group.
Nightly/manual CI and reusable production validation have separate cancellation
groups, so scheduled work cannot cancel a production release gate.
Enterprise browser checks retain all scenarios and their established twelve-runner limit.
They remain isolated from the main PHP/browser/MySQL jobs; the shared runner pool
and actual queue time determine overall capacity.
Production deployment remains serialized and is never cancelled by a newer push.

The coverage fixture `tests/Fixtures/ci/required-release-checks.json` records the
pre-split validation commands and safety environment flags. Contract tests ensure
these remain present, check all shard indexes and group admission, and exercise
aggregate failure behavior. They also keep the agent entry guide short and
linked from root instructions so historical append-only notes cannot silently
replace the scoped workflow. Do not remove checks merely to reduce runtime.

## Production

Package preparation on disposable build/PHP/browser runners uses two APT retries
and 20-second HTTP/HTTPS timeouts. APT updates fail on incomplete indexes rather
than silently accepting stale metadata. Fixed-host DNS and HTTPS probes log only
status codes, with bounded waits and no environment or response dumps. The PHP
Ghostscript step has a 12-minute limit; browser installation retains its existing
45-minute limit. If both canonical Ubuntu HTTPS probes fail, the runner checks
DNS and HTTPS for the known official `azure.archive.ubuntu.com` mirror, followed
by the Linux Kernel Archives' published Ubuntu mirror at `mirrors.edge.kernel.org`
if Azure is also unreachable. Only if both checks for a candidate succeed does it
select that HTTPS mirror for its Ubuntu URI fields
and mirror list, preserving suites, components, signing keys and unrelated fields.
Unknown source layouts fail closed. This fallback applies only to the disposable
runner; TLS/signature verification, test commands, matrices and required checks
remain intact. Failed fallback probes leave the normal sources in place and the
required package install still fails closed.

The independent-domain archive is published by its operator at
https://mirrors.edge.kernel.org/ (Ubuntu entry). Its signed Ubuntu metadata and
packages remain subject to the unchanged Ubuntu keyring and validity checks.

The release verification plan and serialized Forge activation retain their gates.
The hook now supplies an immutable custom release pin to the installed
`scripts/ops/forge-pinned-deploy.sh` script. That script checks out only the
approved SHA inside an inactive release and checks source integrity before
migration/activation. A stale workflow does not send a hook; a branch advancing
after admission cannot change the source built. Forge's commit-history label is
not source authority. See `forge-atomic-release-runbook.md` for installation.
Successful `quality`, `ci (8.4)`, and `mysql migration recovery` checks can be
reused only when the final merged tree matches the tested PR tree exactly.
Direct pushes and unverifiable releases run the parallel test/build pipeline
again. That reusable call omits its PR MySQL matrix only because deploy.yml runs
its separate mandatory production migration safety gate alongside it.

Schema, migration tooling, and CI workflow/action changes require the production
MySQL rehearsal even for a verified PR tree. The existing audited emergency path
still requires migration safety. Failed validation never triggers Forge.
Activation is followed by exact-SHA `/ready` verification; retained releases,
shared storage, provider/tenant permissions, and live acceptance remain intact.

## Measuring and extending

Compare workflow creation-to-completion time, not just the final Forge step.
The November 6 logo PR spent about 29 minutes validating and 85 seconds deploying;
the November 8 refresh fix spent about 32 minutes validating and 86 seconds
deploying. The former serial browser/setup prefix and long PHP/MySQL jobs were
the dominant delay. Parallel wall-clock time is determined by the slowest group
and available GitHub runner capacity; this is not a guaranteed deployment SLA.

Inspect actual job timings before increasing shard count. Preserve real commit,
partial migration, original-attempt, tenant-isolation, and provider safety tests.
Investigate slow fixtures separately instead of weakening assertions or moving
behavioral regression coverage behind an optional/nightly-only workflow.
Presentation eligibility is a narrow proof of unchanged behavior, not a label
that substitutes nightly tests for required checks.

Local checks for workflow changes:

```sh
python3 -m unittest discover -s tests/ci -p 'test_parallel_release.py' -v
python3 -m unittest discover -s tests/ci -p 'test_presentation_policy.py' -v
actionlint .github/workflows/tests.yml .github/workflows/deploy.yml
git diff --check
```

The Python contract tests need PyYAML 6.0.3 and tinycss2 1.4.0. A full protected PR run is required
before merging a workflow change. A live deploy must still report the exact
merged revision before it is described as complete.

### Dependency hints on larger releases

For PRs with PHP changes under app or tests, each shard searches the Git
index for direct and transitive App class references and literal controller
routes used by HTTP tests. Changed and linked files precede the broader
product matches. This is conservative ordering only. Dynamic bindings,
route prefixes and runtime-generated URLs can be missed. No test is dropped.

The trusted base policy also identifies product changes with independent
Node and pinned Rust setup. For full plans with up to 300 regular added or
modified application, resource, fixture or documentation files on the
allowlist, both commands run concurrently on the same build runner. Both
must succeed before the build proceeds. The artifact checksum, upload,
run-scoped downloads and all protected gates remain required. Unknown paths,
workflow changes, toolchain changes, deletes and missing hints use the
original sequential setup. No new runner or credential is required.

### Reusing the root npm install

The full build still runs an audited npm ci. Only a lockfile with integrity-pinned
public registry packages and their bundled dependencies qualifies. The clean
install is packed before project checks, outside the workspace. The temporary
Actions cache entry uses the workflow run ID and archive SHA-256, without
prefix restores. This does not publish a dependency artifact. Only the current
build job supplies the expected digest, Node runtime and lockfile fingerprint.
Workers check these before extraction. Packing is limited to 30 seconds. Missing entries or failed comparisons
fall back to npm ci. Extraction errors stop the job. Browser installations,
extension-specific installs, Composer and private credentials stay separate.
No deployment uses this cache as a release artifact.

Check cache hit rate, cache storage, build upload time and individual worker
restore duration when evaluating hosted results. A cache miss costs the normal
install plus cache overhead. Absolute timing improvements depend on other
queued work and on which job finishes last.
