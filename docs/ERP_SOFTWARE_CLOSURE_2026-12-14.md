# Tagore ERP software closure evidence — 14 December 2026

## Production baseline

- Deployed source commit: `0e64a072d45b477470fb97025f88e34f91b6c53e`.
- Live Laravel: 12.74.0; PHP: 8.4.28; production debug mode is off; timezone is Asia/Kolkata.
- The production app, web, worker, scheduler, MySQL and Redis services were all running during verification.
- ERP CI, full acceptance convergence, testing release and backup-first production deployment workflows completed successfully.
- The public smoke check verified the generic ERP login and 30 public school/institution website routes; all returned HTTP 200.

## Reference-demo audit correction

The read-only MultiSchoolERP reference crawl (workflow run 49236891724) inspected 2,243 pages across six roles. Its raw 141 “audit errors” were instrumentation/navigation classifications, not 141 Tagore ERP defects:

- 113 normal PDF/template download navigations.
- 20 reference-demo session-expiry redirects.
- 2 crawler errors caused by reading a form's `method` property when a named form control shadowed it.
- 6 browser `net::ERR_ABORTED` navigation interruptions.

The audit crawler now:
- Reads the form method attribute safely.
- Skips download endpoints as page navigations while retaining their URLs in the report.
- Retries transient navigation timeouts and renews a demo session once per route.
- Separates JavaScript exceptions from resource-load errors.
- Records browser-aborted navigation as a warning, not an application exception.
- Excludes sensitive dotfile paths and supports role-scoped audit runs.
- Writes JPEG screenshots with matching file extensions.

A corrected six-role smoke crawl inspected 72 reference-demo pages (12 per role): zero crawl errors and zero page HTTP failures. One JavaScript exception remained on the reference demo's Accountant page: `ReferenceError: bsCustomFileInput is not defined`. That error belongs to the external benchmark site, not Tagore ERP. The full reference crawl also found some demo-specific broken/forbidden routes and mobile overflow; these must not be reported as Tagore application failures.

This is a corrected audit of the reference site, not proof of automatic screen-by-screen parity with Tagore ERP.

## Consolidated software addition in this closure

The dashboard also receives a consistent responsive visual system and a collapsible, role-scoped module directory so long module lists do not dominate the workspace. The shared stylesheet cache token is refreshed across 70 Blade views, and Laravel Mix copies the source stylesheet into the public asset during the production build.

Teacher fee-discount requests are now a separate, auditable workflow:

- Teachers can request discounts only for outstanding obligations of students in their active assigned classes.
- Pending requests cannot collectively exceed the obligation's outstanding balance.
- Owner, Principal and Accounts roles can independently approve or reject within their institution scope.
- A requester cannot approve or reject their own request.
- Managers can approve a lower amount than requested.
- Approval updates the fee obligation, fee-line balances and unpaid installments atomically.
- Request/decision events and the financial ledger action are recorded in audit history.
- In-app notifications go to authorised approvers when a request is submitted and back to the teacher when a decision is recorded.

Local verification on the seeded test database:
- Teacher discount workflow: 3 tests passed.
- Fee workflow suite: 24 tests passed.
- Cashier workflow suite: 16 tests passed.
- The three discount-request routes were registered and the page templates were included in view-cache verification.

## External integration gates

These are real device/provider/ownership dependencies, not missing PHP screens: T304F biometric protocol validation, live GPS provider credentials, payment-gateway refund/settlement credentials, SMS/WhatsApp credentials, native-app signing/distribution, custom DNS/TLS ownership, and an offsite backup destination with a witnessed restore. They require the relevant hardware, provider account or owner-controlled infrastructure to complete a live end-to-end verification.
