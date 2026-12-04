# Tagore ERP — Operations Readiness Evidence (4 December 2026)

## Executive status

The 2 December release is deployed and the production application is running. The ERP has substantial tested business logic, but **deployment success is not the same as operational certification**. The current evidence supports a controlled production rollout with owner oversight; it does not support calling every operational dependency fully verified.

## Production observations on 4 December 2026

- The production web, application and queue-worker containers were running.
- MySQL reported healthy; Redis was running.
- Docker reported no configured health check for the web, application or worker containers. A running container is not proof that PHP-FPM, the queue worker or scheduled tasks are processing work correctly.
- The application container did not expose `TAGORE_BACKUP_MANIFEST_PATH` or `TAGORE_TLS_CERT_PATH`; the default `storage/app/ops` manifest directory was not present.
- Consequently, the Owner health service cannot independently confirm backup freshness/restore rehearsal or certificate expiry from the application container. The deployment workflow's host-side pre-deployment backup is separate evidence and must not be represented as an in-app backup-health pass.

## Capabilities with automated test evidence

- **Operational audits:** idempotent daily generation; required controls; submitter cannot independently verify their own audit; only scoped Owner/Principal/Coordinator reviewers can verify; overdue audits create alerts; verified audits resolve those alerts.
- **Fees:** offline partial payment updates the payment, allocation, obligation balance, financial transaction and audit event atomically; overpayment is rejected without persisting a payment.
- **Family payments:** tests cover partial checkout across multiple children and institutions using a mocked payment gateway.
- **CRM calling:** tests cover encrypted provider credentials, click-to-call, provider webhook completion, lead timeline updates and idempotent missed-call follow-up tasks using a mocked Exotel API.
- **Access control:** Owner-only group console and institution-scoped role checks are covered by feature tests.

These tests demonstrate application behaviour under controlled fixtures. They do not prove live staff adoption, real payment settlement, real telephony delivery, or physical device connectivity.

## Release-blocking operational gaps

1. **Host/runtime health:** add host-side health evidence for Docker container state, app/web readiness, queue-worker heartbeat, scheduler heartbeat, disk/storage capacity and TLS expiry. Keep the Docker socket out of the PHP application container; publish a signed, read-only host health manifest instead.
2. **Backup and restore evidence:** have the backup-first deployment workflow publish a checksummed manifest with creation time, database/archive hashes and destination status; record disposable restore rehearsals against the exact archive hash. Mount or securely deliver the manifest to the Owner health service.
3. **Queue and scheduler liveness:** queue depth and failed-job count are useful but insufficient. Add recent-success timestamps for worker and scheduler heartbeats, with stale thresholds and alerts.
4. **Real integrations:** verify payment gateway settlement/webhooks, Exotel calls/webhooks, biometric hardware and transport/hostel devices in a non-production pilot using the exact provider/device models and credentials.
5. **Cross-role operational acceptance:** execute the critical journeys with dedicated staging accounts for Owner, Principal, Coordinator, Teacher, Parent, Student, Accounts and Fee Editor; include negative permission tests, persistence, audit history, duplicate/retry behaviour and institution isolation. Keep production acceptance read-only.

## Acceptance rule

Use explicit states: **PASS**, **FAIL**, **BLOCKED**, **PENDING** or **NOT CONFIGURED**. Never convert missing telemetry, an unconfigured provider, a running container, or a green deployment workflow into a PASS. Do not mark the ERP operationally certified until every critical journey has exact-commit test evidence and the live host/provider checks above have been completed.
