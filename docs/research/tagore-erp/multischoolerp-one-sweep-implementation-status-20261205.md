# MultiSchoolERP parity — one-sweep implementation PR

**Baseline:** main commit `533bfc91834e4021244c8e74e3ebaa566c2df9bc` (2026-12-05)  
**Reference evidence:** `docs/research/tagore-erp/multischoolerp-live-demo-evidence-audit-20261204.md` and workflow run [47326946517](https://github.com/158jeet/gegok12/actions/runs/47326946517).  
**Delivery model:** one consolidated integration PR; no production data migration or live transaction acceptance.

## Implemented in this consolidated change

- Replace the communications campaign's raw JSON audience textarea with a recipient builder for explicit user IDs and user-group IDs.
- Add an authenticated, institution-scoped recipient preview endpoint. It reports the active matched recipient count and identifies requested user IDs excluded because they are inactive or outside the selected institution.
- Reject campaigns whose audience resolves to zero active users in the selected institution. Campaign creation and preview use the same institution scope, and the delivery service continues to apply the institution's school boundary.
- Add feature acceptance for positive audience preview, empty audience rejection, role scope and cross-institution recipient exclusion.
- Retain queued campaign dispatch and the existing approved-template / provider-cost governance.

## Consolidated parity work still requiring implementation or external proof

This list is intentionally explicit. A single PR does not make a multi-module ERP complete unless the code and acceptance prove it.

| Area | Remaining work / release evidence |
|---|---|
| Communication event control plane | Event catalogue and per-channel template activation; per-recipient delivery jobs; provider callback/webhook verification; idempotent delivery under worker crash; exponential retry/dead-letter review; opt-out, quiet hours, consent and delivery/read receipts |
| Parent/staff inbox | Unified in-app inbox, unread badge, mark read/all-read, deep links, parent acknowledgement and channel-specific history |
| Audience UX | Replace numeric ID entry with institution/class/section/role/student/guardian selectors sourced from the database; family-level recipient preview; saved segments and recipient-level audit |
| Finance / cashier | Family sibling checkout and installment allocation preview; challan/due slip; receipt resend/reprint audit; refund/reversal approval; bank deposit and UPI settlement; double-entry ledger, vouchers and period close |
| Academics | Timetable conflict engine and substitution approval; homework lifecycle with student submission, grading and parent visibility; library barcode circulation, reservations and fines |
| Hostel / transport | Parent hostel summary and fee ledger; mess stock consumption/wastage; transport boarding evidence, GPS and device acceptance |
| Owner / compliance | Institution health drill-down; scheduled daily audit templates, independent evidence checks, escalation, acknowledgement and resolution; integration and worker health |
| Digital services | Website block editor end-to-end; parent/teacher/driver mobile app offline sync; grounded permission-filtered AI assistant |
| Hardware / providers | Exact T304F model/firmware/protocol verification; signed/replay-protected biometric ingestion; real payment, WhatsApp/SMS, mail and telephony provider sandbox proof |

## Required acceptance before release

1. Run Laravel unit/feature tests and full Playwright acceptance on the exact PR head.
2. Add negative cross-institution tests for Owner, Accounts, Principal, Coordinator, Teacher, Parent, Student, Cashier and Fee Editor.
3. Verify desktop and 390px mobile task flows, including keyboard-only navigation and no horizontal overflow.
4. Use synthetic data only for payment, refund, communication, attendance, hostel, transport and audit workflows.
5. Run production Docker smoke and backup-first deployment workflow; verify exact deployed commit and public HTTPS routes.
6. Keep biometric, payment and external messaging integrations disabled until vendor credentials, webhook signatures and non-production end-to-end tests are available.

**Release status:** not production-complete until every applicable item above is either implemented and accepted or explicitly marked as an externally blocked integration with an Owner-approved operational fallback.
