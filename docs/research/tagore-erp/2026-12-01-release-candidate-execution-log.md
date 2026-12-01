# Tagore ERP — 2026-12-01 release-candidate execution log

Candidate branch: `feature/website-cms-foundation-20261128`

## Implemented in this candidate

- Bounded authenticated interaction-audit link probes to four concurrent requests; no safe-link coverage was removed.
- Removed Cashier access to CRM and cloud-telephony navigation while retaining authorized admissions and fee workflows.
- Corrected administration-page assertions to match literal Blade HTML rather than HTML-escaped text.
- Enforced active institution-role scope and effective dates before staff can apply a student to an institution-owned fee-finance plan; added a synthetic cross-institution denial test.
- Removed mutable client-IP matching as an OTP identity factor. Registration and recovery codes remain user-bound, expiring, attempt-limited where applicable, and one-time consumed; source IP remains audit metadata.
- Disabled public school-admin self-registration. Tagore accounts are created through Owner-managed administration.
- Added dedicated `HOSTEL`, `HOSTEL_SUPERINTENDENT`, `WARDEN`, `MESS_INCHARGE`, `TRANSPORT`, and `TRANSPORT_INCHARGE` role catalogue entries and permissions.
- Scoped hostel, mess, inventory and transport workspaces to their operational roles; exposed the corresponding dashboard navigation.

## Local validation performed

- PHP syntax checks passed for the changed controllers, seeder, route file and regression tests.
- The clean Windows release-candidate checkout was fast-forwarded to the branch head and verified clean.
- Windows Pilot Package passed on the preceding integrated candidate; exact-head acceptance is still required for this candidate.

## Release gates still open

- Exact-head backend, frontend, browser, production Docker/HTTPS and Windows acceptance must all pass together.
- Owner platform parity still needs real container/worker/scheduler health, disk/storage and TLS monitoring, backup freshness plus a verified disposable restore, login/security audit, institution engagement, attendance trends, communication delivery/cost analytics and deeper fee reconciliation.
- Website CMS still needs navigation/menu editing, safe media library/uploads, visual builder, custom-domain verification, sitemap/robots/canonical/social metadata, public enquiry-to-CRM flow, scheduled publishing, rollback UI and analytics.
- The full cross-role, cross-institution and cross-module acceptance programme remains release-blocking. Hardware/provider integrations remain gated on verified device models and Owner configuration.

## Safety

- Synthetic data only for acceptance.
- No production database, production containers, live data, merge or deployment was changed by this work.
- Deploy only the exact fully accepted SHA after Owner sign-off.

## Additional work completed — daily assurance and safe production bootstrap

- Added default daily audit templates for Owner, Principal, Coordinator, Teacher, Cashier, Accounts, HR, Hostel Superintendent, Warden, Mess Incharge and Transport Incharge.
- Added an idempotent `tagore:audits:generate` command, scheduled daily at 00:05, and `tagore:audits:escalate`, scheduled hourly. Overdue and failed audits create Owner-visible alerts; verified audits resolve those alerts.
- Audit submission now rejects incomplete checklists; required controls cannot be silently omitted.
- Production institution seeding now requires an explicit `TAGORE_SCHOOL_IDS` allowlist on first bootstrap (or reuses already-registered Tagore institutions) and does not create synthetic fallback students or parents.
- Added `tagore:owner:bootstrap`: it creates exactly one group-wide Owner, enforces a strong one-time password, refuses duplicate/disabled Owner assignments, and never prints or logs the password.
- Rebuilt `Server-Setup.ps1` from the clean deployment baseline. It runs only the production-safe Tagore seeders and Owner bootstrap, clears the one-time password from `.env.school`, and installs the existing Windows scheduler/certificate tasks when setup is approved.

## Verification update

- PHP syntax checks passed for all new commands, seeders, services and regression tests.
- PowerShell parser validation passed for `Server-Setup.ps1`.
- A local disposable MySQL test database did not complete its first-time InnoDB initialization within the bounded attempt; the test container and network were stopped and removed. No production database or service was used. Exact-head GitHub backend and Windows acceptance remain required.
- The Laravel scheduler task is not installed on the live server; it is installed by the deployment script only after the release is accepted and deployment is approved.

## Remaining MultiSchoolERP/platform parity gates

- Real container/worker/scheduler health telemetry, disk/storage/TLS monitoring, backup freshness and a verified disposable restore.
- Fee obligations, admissions pipeline, operational audits and operational alerts are now selectable in the custom report builder. Full payment-allocation/reconciliation exports, support-ticket workflow, API documentation and system-update controls remain.
- Website CMS visual builder, safe media library, navigation editor, custom-domain verification, SEO/social metadata, public enquiry-to-CRM flow, scheduled publishing, rollback and analytics.
- Full cross-role, cross-institution and cross-module acceptance remains release-blocking. Hardware/provider integrations remain gated on verified device models and Owner configuration.

## Platform runtime visibility added

- Replaced the Owner dashboard's static green “Connected” badge with live database, cache, queue, storage-writability, failed-job and debug-mode probes.
- Added explicit backup freshness, TLS certificate and Docker container-health rows. These remain `not_configured` until host-side manifests/certificate paths and container telemetry are safely exposed; the dashboard no longer claims success for checks it cannot perform.
- Added regression coverage for the health snapshot and honest unconfigured states.



## Custom report builder expansion

- Added fee-obligation, admissions-pipeline, operational-audit and operational-alert data sources to the Owner report builder.
- Corrected the payroll-item export tenant scope: payroll items have no institution_id, so exports now join their payroll run and constrain by that run's institution instead of issuing an invalid/unscoped query.
- Admission lead exports exclude soft-deleted leads. Existing role/institution access checks remain in force.
- PHP syntax checks passed for the report controller, platform health service, Owner dashboard controller and health regression test. Full exact-head CI remains the functional gate.
