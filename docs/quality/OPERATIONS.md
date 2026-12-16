# Operational Branches

## Verified locally on December 16, 2026

Eight Pest suites passed together with 48 tests and 445 assertions. Four touched PHP files passed syntax checks and Pint. The [operational journeys](../../tests/Feature/Operations/OperationalBranchJourneyTest.php) used fictional workspaces, a dedicated compiled view directory and private local storage. The full pass used SQLite in memory with `TEST_TOKEN=eb_ops_new`. Both journeys also passed with 65 assertions on the clean file-backed SQLite schema created by 401 migrations. After rollback there were zero tenants, users, jobs, assets, classes, enrollments or reminders.

### Classes

The combined run exposed a shared rate-limit counter. Class browsing and confirmation redirects consumed the ten signup attempts. The two limits now have separate keys. A regression test checks that the first ten submissions reach the controller and the eleventh is throttled while browsing remains available.

A generic studio published a two-seat class through the merchant routes. A repeated email with changed capitalization did not duplicate an enrollment. A second student took the last seat, saw confirmation and received no reminder when email was unchecked. The full signup closed. A second tenant could neither read nor change the roster. After a session reset the studio saw both enrollments and cancelled the class.

The final reservation now redirects to a confirmation on the class list instead of a closed form. An omitted email checkbox no longer opts a customer into reminders. Cancelling or completing a class closes registration and cancels unsent scheduled reminders. The web and mobile endpoints reject new reminders for cancelled classes and unconfirmed enrollments.

### Field service and documents

An administrator created a dated job with a new customer, task and material. The test uploaded a private PNG, reset the authenticated session and filesystem adapter, retried the attachment twice and confirmed one job link. Preview and download returned the original bytes. A neighboring workspace could not read the job or preview, download or delete the file. The originating workspace found the file through search, deleted it and verified the file and database record were gone.

### Workflow automation

The existing [workflow command](../../tests/Feature/AutomationRunWorkflowsCommandTest.php) and [studio](../../tests/Feature/WorkflowStudioV2EndToEndTest.php) suites exercised simulated calendar operations, unchanged-source retries, version-pinned receipts, scheduled execution, rollback and cross-tenant denial. Field-service, material, resource, document and class scheduling suites rounded out the run.

## Limits

The sessions were reset inside Laravel tests. Browser login, physical phones, persistent cloud storage, live reminder delivery and provider calendar readback remain outside this pass. No production tenants, provider credentials or real sends were used.
