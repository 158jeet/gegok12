# MultiSchoolERP v3.8 — Live Demo Evidence Audit and Tagore ERP Gap Register

**Evidence captured:** 2026-12-04  
**Live source:** https://demo.multischoolerp.com  
**Evidence run:** GitHub Actions run 47326946517  
**Evidence artifact:** `multischoolerp-live-demo-audit-47326946517` (screenshots + structured JSON + Markdown)  
**Tagore baseline reviewed:** `main` at `8ae9fe0075a8804450303ed75526530ebacbe920`  
**Purpose:** Evidence-based parity and release-readiness review. This is not a claim of full product equivalence.

## 1. Executive finding

The automated Playwright crawl successfully entered all six public Quick Demo roles and captured 180 page visits (30 per role), including screenshots, page text, links, buttons, form controls, tables, console errors and failed HTTP responses. The crawl is read-only: no forms were submitted and no write actions were triggered.

This is materially stronger evidence than the earlier unauthenticated public-page review. It is still a bounded crawl: each role is capped at 30 pages, route discovery follows same-origin links, and screens requiring client-side menu expansion or deeper interaction may not all be represented. The same dashboard route can expose several selectable dashboard variants, and the crawler counts those as separate visits. Therefore 180 is a visit count, not 180 unique business workflows.

### Coverage summary

| Quick Demo role | Page visits | Console errors | HTTP failures | Notes |
|---|---:|---:|---:|---|
| Platform Owner | 30 | 1 | 0 | Reached platform settings, notification types, comms wallets/rates/templates, tenant comms, reports, health and face vectors; session returned to login near final route |
| Branch Admin | 30 | 5 | 0 | Branch overview, school analytics, school editing, payment history and cross-branch reports |
| School Admin | 30 | 11 | 10 | Dashboard variants, admission/staff/class/subject/exam/notice/library/session forms, notification center, import hub, undo center, fees |
| Teacher | 30 | 9 | 8 | Dashboard variants, timetable, student attendance, online exams/question bank, marks entry and marksheet |
| Accountant | 30 | 2 | 0 | Fee collection/due search/assignment/groups/types, income/expenses, loans, staff and notification workspace |
| Student / Parent | 30 | 0 | 0 | Parent dashboard, calendar, timetable, attendance, exams, PTM, online exams, homework, fees, history, wallet, notices, SMS/WhatsApp/email, transport, library, hostel, health and documents |

HTTP failures and console errors are observations from the demo session, not automatically product defects; they require route-level reproduction before being treated as bugs.

## 2. Visual evidence — what the reference actually looks like

The captured screenshots show a consistent, denser application shell than the current Tagore custom workspace:

- Persistent dark vertical navigation with grouped sections and clear active states.
- Light neutral page canvas, white content cards, restrained accent colours and compact data density.
- Consistent top utility bar with language, search, notifications, settings and profile actions.
- Dense operational tables with filters, export controls, column controls, pagination and row-level actions.
- Dedicated role navigation rather than a single generic module directory.
- Parent workspace uses a distinct portal navigation and child context, not the same administrative navigation.
- The Platform Owner home is a multi-panel command centre with live activity, quick tools, operational widgets and reporting—not merely a KPI strip.
- School Admin dashboard offers multiple dashboard/workspace layouts (Executive Pro X, Action Center, Workstation OS, Command Center and Analytics & Operations). These are distinct presentation modes exposed through the same dashboard route.
- Student admission is a guided multi-step form with a left-side step rail and right-side settings/shortcut panel.
- Accountant collection is a focused fee counter with class/section/due filters, student table, payment actions and export controls.
- Parent fee screen shows fee-head/period invoice rows, payment amounts and history, while parent home gives quick actions and academic calendar.

**Design direction for Tagore:** adopt the information hierarchy, role-specific shell, menu grouping, table density, filter patterns, workflow stepper, empty/loading/error states and command-centre composition. Do not copy ProjectWorlds branding, colours, logos, wording or source code.

## 3. Role-by-role observed capabilities

### 3.1 Platform Owner

Observed routes include:
- Platform dashboard and profile.
- Schools, plans, plan add-ons, team, invoices/billing and templates.
- API documentation and support tickets.
- Tenant communications.
- Login, school usage/health, global fee collection, income/expense, attendance, engagement and communications reports.
- Platform settings, menu builder, platform roles, payment gateways, SMS gateways, notification types and theme customizer.
- Face-vector management.
- Communications wallet oversight, rate cards and broadcast templates.
- Server health.

Important micro-details:
- Notification Types is a first-class platform settings page. It exposes event-specific enablement and separate custom Email, SMS, WhatsApp and Push templates, provider/template selection, language and variable payload configuration.
- Communications Wallet has credit/debit adjustments with mandatory notes, separate wallet oversight, rate cards and broadcast templates.
- Communications Report filters by school, channel (SMS/WhatsApp/Push/Email), status (sent/failed/pending), date range and recipient/subject/message.
- Server Health exposes multiple operational tables/health panels.
- Reports provide recipient/channel/status context, not merely a sent counter.

### 3.2 Branch Admin

Observed:
- Branch Overview.
- Schools list and school analytics.
- School edit/configuration.
- Payment history.
- Global login, usage, fees, finance, attendance, engagement and communications reports.
- Status filters for all/active/inactive/suspended/expiring schools.

The overview has branch/school cards and a comparison/summary layout. Tagore should adapt this to Owner's institution cards with real operational status, collection, attendance, staffing, pending audits and unresolved alerts. Our Owner is global; Branch Admin should not be added as a second Tagore global administrator.

### 3.3 School Admin

Observed:
- Multiple dashboard variants and action-centre/workstation modes.
- Guided student admission form (multi-step).
- Add staff, class, subject, exam, notice, event/holiday, library book, academic session and certificate template.
- System notifications.
- Explore/navigation catalogue.
- Import Hub and Undo Center.
- Fees Dashboard, Collect Fees and Due Fees.

The School Admin navigation is broad and grouped by functional areas. The student admission form is not a flat long form: it has step navigation and a contextual side panel. This is a meaningful visual/operational detail for Tagore's admission workflow.

### 3.4 Teacher

Observed:
- Multiple dashboard variants.
- Timetable.
- Student list and student attendance.
- Student health records.
- Leave requests and staff loans.
- Live classes.
- Online exam management and question bank.
- Offline exam management, marks entry and marksheet upload/generation.
- Notifications and staff profile.

Tagore must test whether Teacher pages are truly scoped to assigned classes/subjects, and whether marks/attendance are locked, submitted and audited through a complete lifecycle. Presence of the route is not proof of correct data scoping.

### 3.5 Accountant

Observed:
- Dedicated finance navigation with fee collection, due search, fee assignment, fee groups/types, income/expense and heads, wallet, loans, staff and notification areas.
- Due search includes class, optional section, due-period filters, custom demand date and late-fine inclusion.
- Tables include page-size controls, search and CSV/Excel/PDF export.
- Collection has student rows and explicit collect/view-collect actions.
- Finance is a focused workspace rather than a generic account login.

Tagore Accounts must retain wider approval/reconciliation controls; Tagore Cashier must remain a restricted counter role and should not inherit the Accountant's fee-master or finance setup privileges.

### 3.6 Student / Parent

Observed:
- Parent dashboard with child identity/context, quick actions, academic calendar and notice board.
- Calendar, timetable, attendance, exams/reports, PTM, evaluated papers, online exams, courses, homework, classwork/logbook, study centre and live classes.
- Fee payments and transaction history.
- Campus wallet.
- Notice board and separate SMS, WhatsApp and Email history.
- Transport, library, hostel, health, documents and gallery.

Parent fee detail is invoice-oriented, with assigned/paid/due totals and payment action for fee rows. Communication history is channel-specific. Tagore's family-level cross-institution identity and family checkout is a deliberate custom strength and should be preserved.

## 4. Notification and communication system — required target

The live reference demonstrates a multi-layer communication control plane:

1. **Event catalogue:** each business event has an enable/disable switch.
2. **Per-channel templates:** Email, SMS, WhatsApp and Push are configured separately, with template variables and provider-specific WhatsApp template IDs/languages/payloads.
3. **Recipient targeting:** role, school, class/section, student/guardian and event context determine the audience.
4. **Delivery queue:** every recipient/channel needs a durable delivery record and retry lifecycle.
5. **Provider response:** store provider message ID, accepted/rejected response, delivery/read/failure status and timestamps where the provider supports them.
6. **End-user inbox:** each parent/staff/student must have an in-app notification centre, unread count, mark-read/mark-all-read, links to relevant records, history and preferences.
7. **Broadcast/campaign:** draft, preview recipient count, schedule, approval where required, send, pause/cancel and final report.
8. **Governance:** consent/opt-out where legally/provider-required, quiet hours, deduplication, rate limits, per-school wallet/cost, failed-recipient queue and audit trail.
9. **Reports:** filter by institution, recipient, event, channel, provider, status and date; export and retry failures with authorisation.

### Current Tagore evidence and gap

- Legacy per-user notification listing/read endpoints exist in the original application.
- Tagore Cashier's current fee reminder dispatches a parent-app push event and writes an audit event.
- The cashier reminder is not equivalent to an end-to-end multi-channel delivery platform.
- The existing Tagore communication/campaign work must be tested for event-to-recipient mapping, queued dispatch, provider callbacks, retry, parent/staff inbox, preferences and message history.
- The active school dashboard/hostel PR #173 explicitly records the following as remaining gaps: recipient-friendly notification audience selection and parent/staff in-app inbox; scalable per-recipient queued delivery; provider delivery webhooks and retry controls.
- Therefore **notification system parity is not complete**. Do not describe scheduled campaign dispatch or a push event as a finished notification platform.

### Required acceptance scenarios

- A fee payment emits one receipt event to the correct linked guardian(s), never unrelated parents.
- A due-fee reminder selects one student, one class, one section, one institution or a verified family audience and previews recipient count before send.
- Attendance absence alert reaches the guardian linked to that child.
- Published exam result and homework notice reach the correct audience.
- Duplicate event retries do not create duplicate parent messages.
- Provider timeout/failure is visible and retryable without duplicate sends.
- Parent can view the message in the in-app inbox and open the relevant fee/attendance/result record.
- User preference/consent and channel fallback rules are honoured.
- Owner can inspect message cost, wallet balance, provider status and delivery failure rates.

## 5. Cashier — current Tagore gap assessment

The Tagore cashier roadmap and controller show real work, but the role is not yet a complete fee-counter operation.

### Implemented / evidenced in Tagore source
- Institution-scoped cashier workspace.
- Today/month collection totals and payment-mode breakdown.
- Searchable outstanding-student queue.
- Date, payment-mode and text-filtered transaction register.
- Paginated payment list and institution-scoped CSV export.
- Cash, UPI, card/POS, cheque, bank transfer and other modes.
- Approved fee-plan assignment and demand generation within institution scope.
- Parent-app push reminder for due fees with audit record.
- Printable/downloadable receipt path exists in fee service/UI.
- Existing payment ledger and partial-payment allocation.

### Explicit gaps documented in Tagore's own cashier roadmap
- Cash drawer / shift open and close.
- Opening float, denomination-wise close, expected-vs-actual cash, variance reason and finance approval.
- Parent/guardian lookup across siblings and one family counter checkout with child/installment-level allocations.
- Explicit installment selection and preview.
- Challan / due-slip generation in cashier workspace.
- Bank account selection and deposit-slip tracking.
- Backdated payment with date-safe, concurrency-safe receipt numbering.
- WhatsApp receipt share/resend and delivery status.
- Duplicate receipt marker and reprint audit.
- Cashier-facing activity/device audit.
- Keyboard-first rapid next-student counter mode.
- Complete reversal/refund workflow with reason, original receipt, approver and ledger reversal (must remain Owner/Accounts-controlled).
- SMS/email reminders and delivery tracking; the existing cashier reminder is app-push only.

### Non-negotiable cashier controls
- Cashier can collect and view only assigned institution/student balances.
- Cashier cannot edit fee masters, alter demands, approve concessions, approve refunds, delete payments or reconcile gateway settlements.
- Posted payment/receipt is immutable; correction creates compensating reversal and audit trail.
- Family payment must allocate to explicit child fee obligations, not untracked wallet credits.
- Never use real production fee transactions in acceptance.

## 6. Visual and usability comparison — Tagore

Tagore's current custom workspace has a clean lightweight shell and custom parent-family dashboard. It is not yet visually equivalent to the reference's dense role-specific interface.

### Improvements to implement
- One consistent application shell with compact persistent navigation, grouped sections, active states, breadcrumb/page title and contextual actions.
- Role-specific menus, not one generic all-module menu.
- Standard page header: title, description, institution/session context, primary action and quick filters.
- Reusable KPI cards with source timestamp and drill-through.
- Reusable table component with search, filters, page-size, pagination, column visibility, exports and row actions.
- Multi-step forms with progress, section validation, save draft, review and final confirmation.
- Global command/search palette and module navigator.
- Notifications bell with unread badge, grouped feed and deep links.
- Explicit loading, empty, permission-denied, validation, success, stale-data and service-failure states.
- Mobile breakpoints and keyboard navigation; test at 1440px, 1024px, 768px and 390px.
- Accessibility: labels, focus visibility, keyboard-only flow, contrast and semantic status messages.
- Avoid using multiple visually inconsistent dashboards as production defaults; pick one clear Owner command centre and one consistent dashboard per operational role.

### Dashboard target layouts
- **Owner:** institution health matrix, fee collection, attendance, admissions funnel, staffing/leave, audit exceptions, communication delivery, hostel/transport alerts, recent critical actions and drill-through by institution.
- **Principal:** academics, attendance, admissions, staff availability, discipline, parent escalations, timetable/substitution, fees snapshot and compliance.
- **Teacher:** today's timetable, attendance to submit, lesson/homework tasks, marks deadlines, assigned classes and parent/student alerts.
- **Accounts:** group finance, bank reconciliation, pending approvals, collections, dues, expenses and reports.
- **Cashier:** shift status, fast family/student search, amount due, installment allocation, payment modes, print/share receipt, queue and shift close.
- **Parent:** family child switcher, urgent notices, unread messages, attendance, results, homework, timetable, due fee and transaction history.
- **Student:** today's schedule, homework, attendance, results, exam calendar, learning resources and notices.

## 7. Release-readiness audit classification

Use these statuses consistently:
- **PASS — accepted:** implemented, permission-tested, workflow-tested and browser-accepted with synthetic data.
- **PARTIAL:** some workflow exists but one or more key paths/roles/states are absent.
- **UI ONLY / UNVERIFIED:** screen or route exists but full persistence, permissions, integration or exception handling is not proven.
- **GAP:** not implemented or explicitly missing.
- **EXTERNAL DEPENDENCY:** requires real provider credentials, device hardware or external approval; do not mark accepted from mocks.

### Initial classifications from inspected evidence

| Area | Status | Evidence-based assessment |
|---|---|---|
| Multi-role Tagore dashboard shell | PARTIAL | New dashboard directory and hostel workspace candidate passes CI, but visual parity and role-by-role screenshot review remain |
| Cashier counter | PARTIAL | Core collection and register exist; shift, family checkout, challans, receipt resend/reprint audit and close control remain |
| Parent family overview/checkout | PARTIAL | Family totals and multi-child online allocation exist; in-person cashier family checkout and comprehensive portal communications remain |
| Notifications | GAP / PARTIAL | Legacy inbox + push reminder/campaign foundations exist; full event/channel/delivery/inbox/retry system is not accepted |
| Owner command centre | PARTIAL | Role dashboard foundation exists; institution health/audit/delivery drill-down needs end-to-end acceptance |
| Admission workflow | PARTIAL | Student create form exists; compare multi-step form validation, draft, attachments and end-to-end admission conversion |
| Timetable/substitution | GAP / UNVERIFIED | Must verify real conflict checking, substitution assignment and teacher/parent communication |
| Library | PARTIAL / UNVERIFIED | Legacy and module foundations exist; complete issue/return/reservation/fines/guardian visibility needs acceptance |
| Website editor | GAP / PARTIAL | Basic website configuration is not equivalent to page builder, preview, publish/version rollback and analytics |
| Mobile parent/staff/driver | EXTERNAL / UNVERIFIED | Require installable builds, device acceptance and real push/location flows |
| Biometric | EXTERNAL / UNVERIFIED | Requires actual device protocol, ingestion, duplicate handling and attendance reconciliation test |
| Payment/WhatsApp/SMS/calling | EXTERNAL / UNVERIFIED | Requires production-like provider credentials, callbacks, retry, reconciliation and opt-out acceptance |

## 8. Immediate consolidated delivery order

### Release blocker A — notifications and communications
- Build event registry and recipient resolver.
- Add per-channel template editor and provider adapter interface.
- Add queued per-recipient delivery log with idempotency.
- Add parent/staff/student inbox, preferences and unread badge.
- Add provider webhook, retry, failure queue and delivery reports.
- Wire fee, attendance, results, homework, admissions, hostel, transport and notices to events.

### Release blocker B — cashier counter completion
- Shift/drawer lifecycle and reconciliation.
- Family/sibling counter checkout with explicit installment allocation.
- Challans/due slips and bank deposit references.
- Receipt reprint/resend audit and delivery status.
- Controlled reversal approval and cashier daily close report.

### Release blocker C — role-specific visual system
- Standard shell and component library.
- Owner/Principal/Teacher/Accounts/Cashier/Parent/Student role-specific dashboards.
- Table, filter, stepper, command search, notification and empty/error states.
- Responsive and accessibility acceptance at desktop/tablet/mobile sizes.

### Release blocker D — operational depth
- Timetable conflict/substitution.
- Library circulation.
- Hostel fee ledger, parent visibility, mess stock and maintenance.
- Inventory purchasing/GRN/stock issue/valuation.
- Asset lifecycle and depreciation.
- Admission CRM follow-up, visitor/complaint and conversion analytics.
- Website page builder and publishing workflow.
- Owner daily audit/exception centre.

### Release blocker E — real integration verification
- T304F/biometric device ingestion.
- Payment gateway settlement and webhook replay.
- WhatsApp/SMS/email delivery and failure callbacks.
- Calling/telephony integration.
- Parent/staff/driver mobile app flows and push delivery.

## 9. Acceptance rules before real data

No production student, parent or financial data until:
1. Every role has a role-specific login acceptance with denied-route tests.
2. Cashier/Accounts/Owner financial controls pass synthetic end-to-end scenarios.
3. Parent family identity and cross-institution child access pass isolation tests.
4. Notifications pass recipient correctness, duplicate suppression, provider failure and retry tests.
5. Every critical workflow has create → approve → complete → reverse/correct (where relevant) → audit trail.
6. Mobile/tablet/desktop visual regression and accessibility checks pass.
7. Backup/restore and disaster-recovery test passes.
8. Production deployment has health, queue, scheduler, storage and database checks.
9. Owner signs off the operational dashboard and daily audit alerts.
10. All known gaps are either closed or explicitly accepted as deferred with risk and owner.

## 10. Evidence files

The GitHub Actions artifact contains:
- `audit.json`: structured role/page evidence including headings, visible text, links, buttons, fields, select options, tables, forms, response failures and console errors.
- `audit-summary.md`: readable role coverage and page-by-page summary.
- `screenshots/`: full-page PNG evidence.

The artifact is the evidence source for this report. Screenshots are synthetic demo content and must not be mistaken for Tagore production data.
