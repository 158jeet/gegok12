# Tagore ERP — Final Completion Programme

**Created:** 6 December 2026  
**Production baseline:** `15cf1cec16e8a6333663577e5fa0eb327eb72f0c`  
**Benchmark register:** [MultiSchoolERP parity execution register](../MULTISCHOOLERP_PARITY_EXECUTION_REGISTER.md)

## Verified release baseline

The 6 December 2026 backup-first production deployment completed successfully. Its verified steps included preserving the server checkout, checking prerequisites, creating and verifying pre-deployment database/uploads backups, updating to the tested main commit, building production images, applying migrations, and running health/HTTPS smoke checks. The app, database, Redis, web and worker containers were reported up; the database was healthy. The separate internet-facing verification job passed for the ERP login and the listed TPS/TIER public routes (after transient retry timeouts).

The associated ERP CI, full acceptance convergence and testing-release workflows also passed. This establishes a successful release baseline, **not completion of every module or external integration**.

PR #180 (merged as the production baseline) delivered the inbox, safer communication audience resolution, Twilio callback handling, family counter checkout, fee due slips, parent hostel summary and transport boarding integrity.

## Remaining programme

### A. Owner command centre and compliance
- Institution health drill-downs and consolidated service/worker health.
- Independent verification of submitted audit evidence, including duplicate/replay and tamper checks.
- Overdue escalation acknowledgement, assignment, resolution and immutable audit history.
- Owner dashboard for unresolved risks with direct links to the underlying records.

### B. Finance and cashier
- Cash, cheque and UPI settlement plus bank deposit reconciliation.
- Consistent installment allocation across counter and family checkout flows.
- Refund/reversal and compensating-ledger workflow with approval segregation.
- Shift close, variance investigation, challans, scholarship/discount approvals and exports.

### C. Communications
- Class/section/guardian audience selector and recipient preview.
- Event catalogue and per-event templates; per-recipient fan-out.
- Consent/opt-out, quiet hours, provider retries and dead-letter handling.
- Channel-specific delivery/read analytics and callbacks beyond Twilio.
- Do not activate a provider until sender registration, credentials, callback URL and sandbox delivery are verified.

### D. Academics and library
- Timetable builder with teacher/room conflict detection.
- Approval-based teacher substitution.
- Homework lifecycle across teacher, student and parent: assign, submit, grade, late work and feedback.
- Library catalogue, barcode/ISBN, issue/return, reservations, fines and parent-visible history.

### E. Hostel, transport, inventory and assets
- Hostel fee ledger automation; mess stock consumption, wastage and procurement.
- Verified GPS device identity/freshness and parent trip/boarding alerts.
- Purchase approval through goods receipt, stock valuation and issue/return acceptance.
- Fixed-asset depreciation, maintenance, transfer and disposal approvals.

### F. Website, mobile and AI
- Safe visual page editor with scheduled publishing, version history/rollback, SEO and enquiry-to-CRM.
- Parent/teacher/student/driver mobile task acceptance, including offline conflict handling.
- Permission-filtered grounded assistant with source citations, PII controls, institution isolation and audit.

### G. External integration gates
- T304F biometric model/firmware/protocol confirmation, authenticated ingestion, replay protection, deduplication and punch reconciliation.
- Production-like payment, WhatsApp/SMS/email, telephony and GPS sandbox proofs.
- Keep integrations disabled until actual device/provider prerequisites are supplied and verified. These are external dependency gates, not code-only tasks.

## Delivery rules

1. Inspect existing legacy routes, tables and services before creating a duplicate module.
2. Implement bounded workstreams against shared contracts, then integrate through one tested candidate; do not create an unreviewable mega-commit.
3. Keep migrations additive and protect production records. Any deployment must remain backup-first.
4. Test least privilege and cross-institution denial for Owner, Accounts, Principal, Coordinator, Teacher, Parent, Student, Cashier, Fee Editor, Warden/Mess and Transport Incharge as applicable.
5. Each workflow must prove its lifecycle: create, update, approve/reject, cancel/reverse where applicable, export, audit and recovery.
6. Require responsive authenticated browser acceptance on desktop and mobile—not route existence or login-only checks.
7. Run exact-head backend tests, frontend build, browser acceptance, security/institution-isolation tests, production Docker build, deployment-script checks, backup-first release, migrations, health probes and public smoke.
8. Update the parity register only when evidence supports the status. Keep unavailable vendor/hardware integrations explicitly gated.

## Exit criteria

The programme is complete only when all in-scope software workflows pass backend, authorization, institution-isolation, responsive UI, audit and end-to-end acceptance. Every external dependency must either pass a real sandbox/device test or remain explicitly disabled and accepted by the Owner. Do not describe the ERP as fully feature-complete until these criteria are met.
