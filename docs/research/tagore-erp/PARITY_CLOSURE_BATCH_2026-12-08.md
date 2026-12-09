# MultiSchoolERP parity closure batch — 8 December 2026

This batch extends PR #183 beyond the operational-audit foundation. It is a single integrated application change set on `work/erp-audit-closure-integration`; it does not claim that the full MultiSchoolERP programme is complete.

## Implemented in this batch

### Finance and reconciliation
- Institution-scoped chart of accounts with account type and normal-balance validation.
- Double-entry journal drafts with per-line debit/credit exclusivity and exact debit/credit balance checks.
- Posting locks journal content; corrections use a compensating reversal rather than mutating posted lines.
- Finance periods cannot overlap. Closed periods block posting and depreciation; period close is blocked by draft journals or unmatched imported bank statement lines.
- Bank statement lines can be recorded and matched only to a posted journal line for the same institution/account, with bank-side debit/credit mapped to the opposite ledger-side direction and exact amount matching.
- Posted-entry trial-balance movements and account-type financial summary are displayed.
- Budget plans are institution/account/period scoped, saved as drafts, independently approved/rejected, and compared against posted ledger actuals.
- Posted journal lines can be exported as a formula-injection-safe Tally ledger CSV for a selected institution/date range.

### Fixed assets
- Serial number and straight-line depreciation policy fields.
- Custodian/department assignment history.
- Monthly straight-line depreciation is capped at salvage value and recorded as an asset event; rerunning the same month is idempotent.
- Maintenance records have independent approval/rejection.
- Disposal requests have independent approval/rejection; a requester cannot approve their own request.

### Hostel operations
- Institution-scoped mess stock items and append-only receipts, consumption, wastage and positive adjustment movements.
- Stock cannot be driven below zero; duplicate item names are rejected.

### Academics
- Timetable slots are scoped to the institution's active academic year and class.
- Teacher, room, class-period and class-time overlaps are rejected.
- Substitution requests require an active same-institution teacher, matching weekday, no regular timetable conflict and no approved substitution overlap; Principal/Owner decision is recorded.

### Library
- Institution-mapped reservations against the existing library catalogue.
- Fine assessment against a returned lending record and partial/full fine settlement with overpayment prevention.
- Student/parent reservations are limited to the signed-in account.

### Website editor
- Page revision history is visible in the website workspace.
- A prior revision can be restored into a draft; the current live page remains unchanged until the restored draft is reviewed and published.

## Added acceptance coverage
- Balanced/unbalanced journal posting, reversal immutability and duplicate reversal prevention.
- Budget draft creation, independent approval (self-approval blocked), posted-ledger actual/variance and formula-injection-safe CSV export.
- Closed-period posting rejection and period-close rejection with unmatched bank statement lines.
- Bank statement-to-ledger matching.
- Negative mess-stock prevention.
- Idempotent, salvage-capped asset depreciation.
- Website revision restoration without changing the live page before republishing.
- Device HMAC signature/replay validation, same-key conflict rejection, natural punch dedupe, GPS vehicle mapping and institution-scoped HR reconciliation.

### Secure device ingestion foundation
- Owner-managed device registration, one-time secret provisioning, secret rotation and revocation.
- HMAC-SHA256 signatures over timestamp + exact raw JSON bytes, a five-minute replay window, 16 KB payload limit and API rate limiting.
- Per-device idempotency keys, payload-conflict rejection and natural biometric-punch / GPS-location duplicate suppression.
- Biometric punches are retained in a pending reconciliation queue and can only be mapped by Owner/HR to an active employee in the same institution.
- GPS locations are accepted only when the registration number maps to an active vehicle in the device's institution.
- A local gateway can normalize proprietary clock/tracker output and sign the canonical JSON request; the device itself need not implement HMAC if the gateway is on a trusted local network.

Example gateway signing logic (Node.js):

```js
const body = JSON.stringify(payload);
const timestamp = Math.floor(Date.now() / 1000).toString();
const signature = crypto.createHmac('sha256', deviceSecret)
  .update(`${timestamp}.${body}`)
  .digest('hex');
// POST the exact same body bytes with X-Tagore-Timestamp,
// X-Tagore-Signature and Idempotency-Key headers.
```

## Remaining software acceptance not yet closed
- Student 360 document timeline, bulk import, transfer/withdrawal/re-admission and audited undo still need complete role-by-role acceptance.
- Attendance register corrections/approvals, parent alerts, QR flows and application of reconciled biometric punches to daily attendance remain.
- Homework assignment → student/parent submission → grading/feedback needs full acceptance.
- Payroll/HR lifecycle, statutory deductions, attendance-to-payroll, payslip approvals and payroll close need end-to-end validation.
- Inventory PO approval, goods receipt (GRN), issue/return, reorder alerts and stock valuation need workflow closure.
- Library barcode/ISBN, issue/return and reservation fulfillment remain beyond the new reservation/fine workflow.
- Hostel parent portal, hostel-fee ledger automation and mess procurement remain beyond the new stock movement ledger.
- Visitor QR presentation, emergency contact capture and incident evidence workflow remain beyond existing OTP and gate-pass token checks.
- Dashboard drill-downs, surveys/PTM/alumni and full mobile offline conflict handling still need role-specific acceptance.
- AI assistant permission-filtered retrieval, citations, PII controls and tenant-isolation tests remain.

## Still gated / not claimed complete
- Payment gateway and bank APIs require the chosen provider, merchant credentials, webhook signing details and settlement sample files.
- RealTime T304F biometric ingestion requires the exact model/firmware/protocol and a real punch export for adapter validation.
- Live transport GPS requires the tracking provider/API credentials and vehicle-device mapping.
- SMS/WhatsApp DLT delivery receipts and retry behaviour require the selected provider account and registered templates.
- Mobile offline sync and AI assistant governance still require full role-by-role acceptance, including tenant-isolation and permission tests.
- No production migration or deployment is authorized by this batch. Exact-head ERP CI, full acceptance, backup/restore verification and production smoke remain release gates.
