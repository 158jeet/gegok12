# MultiSchoolERP parity register — Tagore ERP

**Baseline:** `main` at `cab4c1180b5ac3f5a1d4a616af8d5c6afb9cecb3` (production release deployed 11 December 2026)
**Current parity candidate:** work/consolidated-parity-closure-20261211 (PR #191; consolidated asset depreciation, inventory stocktake and finance mappings, hostel mess procurement, library fine/renewal/finance, parent absence and late-arrival notices, syllabus coverage, website enquiry-to-CRM, examination admit cards/revaluation and HR recruitment pipeline).
**Production runtime last confirmed deployed:** `cab4c1180b5ac3f5a1d4a616af8d5c6afb9cecb3`
**Production deployment:** backup-first deployment, migrations, service restart and public route smoke all completed successfully on 11 December 2026. Exact-head ERP CI, full ERP acceptance and testing-release workflows also passed for this production SHA. This establishes the deployed release baseline, not exhaustive MultiSchoolERP parity.
**Benchmark:** MultiSchoolERP v3.8 school portal, public product pages and public documentation.  
**Purpose:** Track visual and operational parity without confusing a route, menu item, database table or generic CRUD screen with a finished business workflow.

## Non-negotiable Tagore architecture

- One global authority: Platform Owner (the business owner). Do not create additional global administrator accounts.
- Principals and all other staff remain institution-scoped through active role assignments.
- Accounts can have group-wide visibility where explicitly assigned; Cashier, Fee Editor, Teacher, Parent, Student, Warden, Mess Incharge and Transport roles retain least privilege.
- Keep the multi-institution Tagore Group model: CBSE school, RBSE senior secondary, RBSE primary, Vedant coaching, PG College and Hostel.
- Preserve legacy school data and identity mappings. Use synthetic data for acceptance; never run demo seeders against production.
- Provider and hardware integrations remain disabled until their real endpoint/model/firmware/credentials are configured and verified.
- A feature is **Complete** only after backend workflow, authorization, institution isolation, responsive UI, audit trail, negative tests and end-to-end acceptance pass.

## Benchmark evidence

- MultiSchoolERP product overview: https://demo.multischoolerp.com/
- School dashboard demo entry: https://demo.multischoolerp.com/school/dashboard
- Product modules and dashboard overview: https://multischoolerp.com/
- Module guide: https://docs.multischoolerp.com/guide/what-is-this
- Role permissions: https://docs.multischoolerp.com/school/roles-permissions
- Optional module setup: https://docs.multischoolerp.com/school/optional-modules

The six Quick Demo entry points below create role-specific authenticated sessions. Opening a dashboard URL cold, without first entering through its role link, can redirect to login; that redirect is not evidence that the role workspace is unavailable. The live-demo crawler uses these role entry points and captured screenshots rather than treating the login landing page as the benchmark.

- Platform Owner: https://demo.multischoolerp.com/demo-login/superadmin
- School Admin: https://demo.multischoolerp.com/demo-login/schooladmin
- Branch Admin: https://demo.multischoolerp.com/demo-login/branchadmin
- Teacher: https://demo.multischoolerp.com/demo-login/teacher
- Accountant: https://demo.multischoolerp.com/demo-login/accountant
- Student / Parent: https://demo.multischoolerp.com/demo-login/parent

Visual evidence: GitHub Actions run 47326946517, artifact `multischoolerp-live-demo-audit-47326946517` (role-specific screenshots and structured page evidence). The screenshots show multiple dashboard layouts and distinct role workspaces. A screenshot/route is visual reference evidence; operational parity still requires testing the workflow behind each interface.

## Current Tagore inventory

The main branch currently exposes authenticated routes for:
- Owner/group dashboard, institution administration, academic structure, role assignment and user administration.
- Admissions pipeline, CRM accounts/contacts/opportunities/campaigns/cases, click-to-call and call dispositions.
- Fee structures, demand generation, assignments, bulk generation, import/mapping/reconciliation, cashier counter, receipts, refunds, parent multi-child payments and fee wallet.
- Offline examination setup, marks entry, moderation, publishing, online CBT question banks/exams/attempts/analytics, Olympiad and daily diary.
- Learning centre, documents, payroll, inventory, transport/GPS, communication, security/visitors/gate passes, support tickets, usage/performance reports.
- Institution website workspaces, media upload, page drafts/publishing, navigation/footer/theme settings, signed preview and sitemap.
- Owner-managed biometric/GPS device registry, encrypted one-time secrets, HMAC-signed normalized event ingestion, replay protection, idempotency, natural deduplication and institution-scoped HR punch reconciliation; exact T304F protocol adapter remains gated.
- Dedicated hostel operations workspace in this candidate: room capacity, institution-bound resident allocation, check-out, morning/evening/night roll call, independently approved outpasses, mess menus and meal attendance, laundry tickets, incident handling, maintenance tracking and append-only activity events.
- Operational audit/alert foundations and generic operations records for payroll, inventory, expense, transport, hostel, alumni, visitor, gate pass, survey, notifications, documents, courses, content, custom reports, social, website, store, fee plans, integrations, automation and creatives.

**Important limitation:** the generic operations controller still models several areas as field lists and institution-scoped CRUD. The dedicated hostel workspace, mess stock ledger, linked-child parent hostel summary and recurring hostel-fee ledger cover core resident, daily hostel, parent visibility and monthly fee-demand workflows; parent monthly hostel-fee visibility and partial family checkout acceptance now have an exact-head feature test; PR #191 adds mess vendor purchase orders, independent approval, partial goods receipts, idempotent supplier references and weighted-average stock valuation. Device ingestion has a secure normalized-event gateway; exact T304F firmware/protocol compatibility and provider-backed GPS remain unverified. Inventory now has PO/GRN/valuation/stock-movement acceptance plus independent physical stocktakes with stale-snapshot protection and variance movements; inventory finance-ledger posting and stocktake valuation reports remain. Asset depreciation now posts an idempotent, balanced finance journal using institution-scoped expense and accumulated-depreciation mappings; full asset lifecycle reporting remains.

## Parity register

Status vocabulary:
- **Existing:** a dedicated route/controller/workflow is present; still requires end-to-end acceptance.
- **Partial:** foundation exists but the complete business lifecycle, integration, or UI is not yet proven.
- **Gap / verify:** no complete dedicated workflow was established from the inspected main-branch route/controller inventory. Search legacy routes before adding duplicate modules.

| Domain | Benchmark capability | Tagore status | Required completion / acceptance |
|---|---|---|---|
| Dashboard | Modern role-specific school dashboard, KPI cards, trends, quick actions, module directory | Partial — Owner group control centre, portfolio KPIs, audit/alert freshness, communication spend and attendance trend; current sweep scopes global Owner separately from institution-scoped Owner, gives Accounts group-wide institution visibility, and removes expired roles from dashboard scope | Remaining: school-specific quick actions and responsive desktop/tablet/mobile acceptance; role-gated fee collection, admissions and published-result trends with direct fee-ledger, admissions and examination drill-downs are added in this candidate |
| Multi-school | Multi-institution command centre, school-level data isolation | Existing — current sweep applies active role-date and active-institution filters to dashboard, learning and knowledge retrieval; global Owner is distinguished from scoped Owner; Accounts remains group-wide; parent/student scope follows linked children / own school | Exact-head negative-scope tests for dashboard, survey, knowledge, learning and department profiles; continue auditing every export and institution switch |
| Students | 360° profile, family links, history, imports, transfer, withdrawal, promotion/undo | Existing — 360° profile, family/guardian links, emergency contacts, document timeline/download, staged Excel preview/approval, duplicate checks, capacity gate, random credentials and atomic apply/rollback; lifecycle transfer, withdrawal, re-admission and audited undo have feature tests | Remaining: institution-by-institution role acceptance and full parent/student mobile experience |
| Admissions | Enquiries, pipeline, assignment, conversion, family/student linking | Existing — duplicate detection, source/campaign attribution, explainable lead scoring, call/meeting activity, follow-up queue, staff assignment, conversion to student credentials, family linking and teacher access denial have feature tests | Remaining: SLA/lead-aging dashboards and complete institution-by-institution admissions role acceptance; public enquiry-to-CRM attribution, consent separation, duplicate suppression and follow-up SLA are implemented and covered by feature tests |
| Academics | Academic structure, timetable, substitution, lesson plan, syllabus coverage | Partial — timetable conflict checks and substitution approval exist; lesson-plan create/edit/approve/reject/publish/list/show/print and teacher API routes share active school/year/teacher scope; the consolidated candidate adds institution/class/subject-bound syllabus units, planned teaching sessions, teacher-only class scope, append-only coverage events, full-coverage submission and independent Principal/Coordinator/Owner approval with exact-head feature tests | Remaining: full class/teacher acceptance and policy-specific attendance/co-curricular data completeness; configurable NEP-HPC templates, approved teacher competency evidence with independent review, parent/student holistic progress cards, published results, print-ready admit cards, independently decided revaluation with mark/result audit events and dashboard syllabus pacing by subject are implemented in this candidate |
| Attendance | Student/staff attendance, late/absence alerts, biometric and QR | Partial — student/staff registers, parent correction requests, staff/Owner review and approve/reject, parent notifications, dashboard trends and institution-scoped HR punch reconciliation have feature coverage; the consolidated candidate adds scheduled, idempotent in-app parent absence notices from active student attendance records | Remaining: punch-to-daily-register application acceptance and exact T304F adapter validation; scheduled, idempotent parent absence notices plus institution-scoped late-arrival capture, event audit and 15-minute in-app parent alerts are implemented in this candidate |
| Exams | Offline exams, marks, moderation, report publication, CBT | Existing — offline exam setup, marks entry, moderation/publication and online CBT question bank/attempt analytics have feature coverage | Remaining: bulk export acceptance and institution-specific policy sign-off; configurable NEP-HPC templates, independently approved competency assessments, holistic family report cards, print-ready admit cards and auditable parent/student revaluation requests with independent decision and mark/result updates are implemented in this candidate |
| Learning | Homework, assignment submission, digital resources, live classes, courses | Partial — homework/assignment create, institution/class/subject scoping, student submission, teacher grading/feedback, reopen attempts, course enrollment and progress scope have feature tests; syllabus planning and independently approved coverage tracking are added in the consolidated candidate | Remaining: richer digital resource workflow, live-class provider setup and full student/parent mobile acceptance |
| Fees | Fee setup, demand, collection, partial family checkout, refunds, reconciliation | Existing — fee demand/obligations, line-item discounts, partial allocation, atomic payment/receipt/ledger updates, overpayment rejection, imports and family multi-child checkout have feature coverage | Remaining: real gateway settlement after configuration, bank/UPI settlement, challans and institution-approved scholarship/discount policy acceptance |
| Cashier | Daily counter, due queue, partial payments, receipts, reminders | Existing — cashier workspace/authorization, shift open/close, cash denomination reconciliation, variance reason, audit events and multi-child family checkout are feature-tested | Remaining: non-cash payment-mode reconciliation, receipt reprint/void approval and full sibling split refund workflow |
| Accounts | Income/expense ledger, bank reconciliation, budget, financial statements | Partial — chart of accounts, balanced journals, immutable posting/reversal, bank statement matching, trial balance, independent budget approval/variance, posted-ledger CSV export and direct-method cash-flow classification/reconciliation with audited account mapping added | Remaining: statutory-format review/sign-off, cash-flow edge-case tests and finance role acceptance |
| Payroll / HR | Staff records, leave, attendance, payroll, payslips, recruitment, appraisals | Partial — effective-dated PF/ESI policies, TDS/other deductions, attendance proration, independent policy/run approval, paid/closed states and employee payslips have feature acceptance | Remaining: statutory configuration review and full institution-by-institution payroll/HR role acceptance; employee profile CRUD, manager performance reviews/follow-ups, attendance, policy-driven payroll and an institution-scoped recruitment pipeline (applied → screening → interview → offer → hire/reject) with audited stage transitions and link-to-existing-employee onboarding are implemented in this candidate |
| Library | Catalogue, barcode/ISBN, issue/return, fines, reservations, renewal, overdue notices | Existing - issue/return, card validity, unique barcode assignment, institution-scoped reservation queue/fulfillment, parent reserve, student issue denial, overdue fine policy, capped daily fine assessment on return, partial/final fine receipts, independently approved waiver, renewal limits and reservation-priority renewal blocks; scheduled daily in-app overdue reminders notify borrowers and linked parents once per day with idempotent delivery evidence; the consolidated candidate adds institution-scoped income/cash/non-cash mappings with change history and balanced journal posting for every partial/final fine receipt | Remaining: ISBN/barcode scanner hardware and full institution/role acceptance; hardware remains externally gated |
| Inventory | Vendors, purchase orders, goods receipt, stock movements, reorder | Partial — PO approval, partial/idempotent GRN, weighted-average unit-cost valuation, issue/return/adjustment ledger, negative-stock protection, low-stock alerts, physical stocktake drafts, independent second-person posting, stale-snapshot protection and variance movements; the consolidated candidate adds institution-scoped asset/expense account mapping with change history and balanced finance-journal posting for non-zero stocktake variances | Remaining: periodic stocktake valuation reports, procurement-to-ledger recognition for GRNs/issues and full role acceptance |
| Assets | Asset register, assignment, depreciation, maintenance, disposal | Partial — separate asset lifecycle fields, assignment history, salvage-capped depreciation, institution-mapped depreciation expense/contra-asset accounts, atomic balanced ledger journal posting with monthly idempotency, and independent maintenance/disposal approvals | Remaining: full lifecycle acceptance and asset lifecycle reports |
| Transport | Routes, vehicles, drivers, trips, GPS, boarding | Partial — secure normalized GPS ingestion plus PR #184 driver mobile web portal, assigned-trip access, serialized trip start, valid boarding/deboarding transitions and trip completion conflict checks | Remaining: real-device acceptance, guardian-facing live map, route attendance, vehicle compliance, breakdown/maintenance and trip event alerts, plus real tracker-provider mapping |
| Hostel | Rooms, capacity, allocation, resident lifecycle, attendance, outpass, mess, laundry, recurring fees | Existing core workflow - capacity-enforced room/bed allocation, resident lifecycle, three-session roll call, independently approved outpass, mess menus/meal attendance, laundry, incident/maintenance registers, append-only events, linked-child parent summary, recurring fee generation and parent partial family checkout acceptance; PR #191 adds vendor-linked mess POs, independent approval, partial goods receipts, idempotent supplier references and weighted-average stock valuation | Remaining: mess vendor payment/finance posting, hardware attendance, and full role acceptance |
| Campus safety | Visitors, gate passes, approvals, incident evidence | Existing — visitor OTP check-in/out, single-use gate-pass/QR tokens, emergency-contact capture, private incident evidence, SHA-256 verification, duplicate evidence flags, institution-scoped downloads and incident status review have feature coverage | Remaining: real guard-device QR scanning, offline guard workflow and hardware integration acceptance |
| Communications | Notice board, push, SMS/email/WhatsApp, delivery analytics | Partial — PR #184 adds institution/channel/purpose marketing consent, append-only preference events, self-service withdrawal, audience preview/suppression, retry backoff, idempotent delivered-state handling and mobile_no recipient projection | Exact-head CI/role acceptance; verify transactional notices remain independent of marketing consent; real provider-account/template/callback and delivery-cost acceptance remain externally gated |
| Parent / student apps | Fees, attendance, homework, marks, notices, chat, offline sync | Partial — responsive parent/student web workspaces, multi-child fee and hostel summaries, attendance, homework/marks/notices, partial payment flows and Windows offline attendance conflict resolution are present | Native Android parent/teacher/student apps, full mobile task parity, in-app chat/social feed and provider push delivery remain |
| Driver app | Driver login, trip status, GPS and route mapping | Partial — PR #184 adds a driver-only mobile web workspace, assigned-trip authorization, trip start/complete, boarding/deboarding, browser geolocation and licence/vehicle/route guards | Exact-head E2E on real mobile devices; guardian-facing route visibility and vendor GPS remain separate follow-up work |
| Biometric | ZKTeco/eSSL ADMS, two-way sync, agent and punch deduplication | Partial — signed normalized-event ingestion, five-minute replay protection, idempotency, natural deduplication and institution-scoped HR reconciliation added in this closure batch | Remaining: exact T304F model/firmware/protocol, local gateway adapter validation, employee sync, attendance application and disabled-by-default rollout |
| Website | Page builder, menus, media, SEO, forms, analytics, custom domain | Partial - institution website workspace, visual block builder for images/gallery/testimonials/contact/admission enquiry, signed preview, publishing, revision history/restore, public admission form posting directly into institution CRM with UTM/campaign attribution, separate contact/marketing consent, duplicate suppression and four-hour follow-up SLA | Remaining: deeper drag-and-drop editing, canonical/OG/SEO controls, analytics, scheduled publishing and domain/TLS verification |
| AI / knowledge | Grounded assistant, chatbot, predictive analytics, alert engine | Partial — institution/audience-filtered knowledge retrieval, student/parent/staff/leadership visibility, PII redaction and HMAC query audit exist; current sweep hardens active assignment windows and institution scope | Remaining: grounded generative/copilot answers with source citations, predictive analytics and alert engine; no fabricated AI answers |
| Surveys / engagement | Surveys, feedback, PTM, creatives, alumni | Partial — PR #184 adds institution-scoped aggregate analytics, anonymous participant handling, free-text suppression and single-use non-anonymous response submission | Exact-head role/tenant negative tests, PTM attendance role acceptance and alumni engagement remain; PTM meeting publication, capacity-controlled parent booking, cancellation and teacher/manager completed/no-show attendance decisions are implemented |
| Compliance | Daily audits, evidence, independent verification, alerts | Existing — role-specific daily templates and idempotent generation; SHA-256 event chain anchored to instance head; evidence uploads with hash/reuse flags; independent evidence accept/reject with re-hash; verification blocked on invalid chain/unaccepted evidence; alert acknowledgement/reassignment/resolution; backup-first bootstrap; six active audit assignment/scope combinations verified in the deployed release | Remaining: live scheduled-instance coverage and per-role submission/review acceptance across every institution; application-level recovery rehearsal and off-site backup copy |
| Platform services | Apps center, module registry, backups, server health, exports, integrations | Partial — module enable/disable registry, import/export hub, undo centre, backup/restore telemetry, TLS/disk/container/worker health and integration monitoring exist; exact-head CI now performs a disposable MySQL dump/restore round-trip and verifies restored table counts; the production backup archive passed SHA-256, database-manifest and uploaded-file integrity checks | Remaining: owner command-centre drill-down acceptance, off-site encrypted backup/provider configuration and operational recovery sign-off |

## Visual acceptance standard

1. Calm, consistent light design system; no legacy dark-panel remnants, random accent colors or fixed-width desktop-only layouts.
2. Persistent role-aware navigation with clear active state, global search, profile and logout.
3. Dashboard cards show actual source-backed values, time range and last refresh; never fabricate sample metrics in production.
4. Charts must have useful date ranges and drill-downs; empty states explain setup requirements.
5. Quick actions are task-oriented and role-scoped; hide neither authorization failures nor operational warnings.
6. Mobile layouts support the actual task, not only a compressed desktop menu.
7. Accessible contrast, keyboard navigation, visible validation, loading/error/success states and sensible table pagination.

## Cross-role operational acceptance

Test each module with synthetic records across at least two institutions:
- Owner: group-wide read/write and oversight, one global authority only.
- Accounts: approved group-wide finance scope, no unrestricted identity/security administration.
- Principal: own institution only, including negative tests against other institutions.
- Coordinator: assigned operational/academic scope.
- Teacher: assigned classes/students only; attendance, marks, homework, diary and leave.
- Parent: linked children only; multiple children, partial dues, payment history and notices.
- Student: own learning, timetable, homework, exams and results only.
- Cashier: collection, receipt and due workflows; cannot edit fee masters or approve own exceptions.
- Fee Editor: controlled adjustments with approval/audit.
- Warden / Hostel Superintendent / Mess Incharge: assigned hostel/boarding/mess scope, outpass approval, roll call, laundry, incident and maintenance responsibilities.
- Transport Incharge: assigned routes, vehicles, drivers and trip evidence.

## Delivery gates

- Gate A — Visual: dashboard and module directory responsive; no broken links; role-specific screenshots/Playwright acceptance.
- Gate B — Workflow: create, update, approve, reject, reverse/cancel where applicable, export, audit and recovery paths.
- Gate C — Security: institution isolation, least privilege, CSRF, throttling, safe uploads, audit, secrets and privacy checks.
- Gate D — Data: migrations additive, import preview/reconciliation, no destructive live data changes, backups and tested restore.
- Gate E — Integration: real provider/hardware configuration tested in a non-production environment before activation.
- Gate F — Release: exact-head ERP CI, full browser acceptance, production Docker build, backup-first deployment, migrations, health probes and public route smoke tests.

**Release rule:** do not mark the ERP complete based on a passing build or a dashboard screenshot. All critical workflows must pass Gates A–F. Hardware/provider items that require unavailable vendor specifications remain explicitly gated rather than falsely marked complete.


## Latest live benchmark evidence — 7 December 2026

- Audit run: https://github.com/158jeet/gegok12/actions/runs/47807052986
- Artifact: `multischoolerp-live-demo-audit-47807052986` (795 inspected page visits, 797 artifact files; 6 authenticated demo roles).
- Per-role results: Platform Owner 250 inspected / 491 queued (safety cap reached); Branch Admin 30 inspected / 0 queued; School Admin 250 inspected / 463 queued (safety cap reached); Teacher 125 inspected / 0 queued; Accountant 97 inspected / 0 queued; Student / Parent 43 inspected / 0 queued.
- The audit records page URLs, headings, links, buttons, forms/fields, tables, visible text, responsive overflow, HTTP failures, console errors and screenshots. It is read-only: it did not submit forms or click business write actions.
- The Platform Owner and School Admin results are explicitly **partial** because the 250-route-template safety cap was reached. The Branch Admin run also requires review: its captured page set contains repeated dashboard visits and only 18 distinct canonical path templates, so its zero-queue status is not proof of a complete branch workspace.
- The crawler reported session redirects and failed responses in some routes, plus download/PDF routes that were intentionally not followed. These are recorded as audit limitations, not silently treated as successful workflows.
- Follow-up audit is configured with a 600-route-template cap per role and a 180-minute job timeout. It remains a read-only navigation inventory; hidden tabs, modal-only flows and business actions still need controlled role-specific acceptance tests.

**Current evidence interpretation:** 795 page visits are not 795 completed workflows. Screenshots and forms prove interface surface area only. Workflow parity requires synthetic create/edit/approve/reject/reverse/export tests, tenant-isolation negatives, audit-trail checks and end-to-end assertions in Tagore ERP. The audit's route cap and role-specific coverage must be checked before any claim of exhaustive parity.


## Follow-up live benchmark evidence — 7 December 2026 (extended crawl)

- Audit run: https://github.com/158jeet/gegok12/actions/runs/47813088727
- Exact candidate head: `a1e22a49c96b5c4d4e26c948f50eb2aa7e8f1a92`.
- The extended read-only crawl completed **1,495 page visits** across all six Quick Demo roles. Per-role job log: Platform Owner 600 visits (18 audit errors, 9 console errors; 600-route cap reached); Branch Admin 30 (1 audit error, 5 console errors); School Admin 600 (59 audit errors, 36 console errors; 600-route cap reached); Teacher 125 (4 audit errors, 12 console errors); Accountant 97 (7 audit errors, 3 console errors); Student / Parent 43 (1 audit error, 0 console errors).
- Platform Owner and School Admin remain incomplete because each reached the 600-route-template cap. Branch Admin's low route count and repeated-dashboard behavior still need canonical redirect analysis. The errors are crawl observations requiring classification; they are not automatically proof of broken business workflows.
- The crawler uploaded its evidence artifact (1,497 files). The GitHub step-summary upload exceeded the 1 MiB summary limit (2.665 MiB), so the artifact succeeded but the job summary publication step emitted an error. The raw artifact remains the authoritative evidence; the workflow should truncate the inline summary while retaining the complete artifact.
- This remains a read-only route/interface inventory. No business mutations, approvals, payment settlements, reconciliation, role-isolation negatives or device integrations were exercised. Do not interpret the 1,495 visits as completed workflows or as exhaustive parity.

**Release decision — 11 December 2026:** production main `cab4c1180b5ac3f5a1d4a616af8d5c6afb9cecb3` is deployed. Its exact-head ERP CI, full ERP acceptance, testing-release and backup-first production deployment workflows all completed successfully; the acceptance job ran backend tests, scheduler/route checks, mutating administrator workflows, desktop/mobile authenticated browser acceptance, public login checks and production Docker build/deployment-script validation. This proves the deployed baseline is healthy against those suites; it does **not** prove every benchmark workflow or every role-specific visual detail is equivalent. The consolidated asset-depreciation-to-ledger change is under validation on `work/consolidated-parity-closure-20261211`; do not treat it as deployed until its exact-head checks and deployment succeed. Hardware and external provider integrations remain excluded by owner direction.

## Consolidated software closure batch — 13 December 2026

**Candidate base:** deployed main `08fd14c81b64e50b405626a9ffa7138c0c9b79f9` (PR #193, website canonical / Open Graph metadata). Work is being consolidated on `work/full-parity-closure-20261212`; no changes from this batch are deployed until PR checks and the backup-first release succeed.

### Implemented in the closure candidate

- **Cashier exceptions:** institution-scoped refund / void requests, independent Owner or Accounts approval, requester cannot approve their own request, amount reserved across pending and approved requests, per-fee-line reversal allocations, installment and obligation balances refreshed, partial / full refund status, audit trail and rejection workflow. Only offline counter payments are eligible for manual settlement; gateway refunds remain provider-gated.
- **Inventory finance:** received goods receipts post balanced inventory-asset / supplier-payable journals using institution mappings; stocktake variances post balanced journals; journal references are idempotent and linked to the source receipt / stocktake.
- **Hostel mess finance:** approved mess goods receipts update weighted-average stock and post balanced inventory / supplier-payable journals; stock receipt references are idempotent.
- **Supplier settlements:** new unified supplier-payment register for inventory and hostel-mess invoices. Amounts are capped at the received unpaid GRN balance, institution/vendor scope is enforced, payment references are idempotent, the payment account must be an active operating cash/bank asset, the payable account must be a credit-normal liability, closed finance periods are blocked, and a balanced debit-payable / credit-cash-bank journal plus audit event is posted.
- **Website publishing:** scheduled publish timestamp, scheduled command registered in the Laravel scheduler, safe publish transition, revision history and repeat-run idempotency. Canonical and Open Graph metadata remains covered by PR #193.
- **Campus safety:** offline incident capture queue persisted in IndexedDB, client-reference idempotency, payload-reuse conflict detection, institution-scoped sync, audit events and an offline guard screen.
- **Owner intelligence:** group-owner command centre adds a transparent, source-backed 30-day net-collection run-rate estimate (approved refunds deducted), 30+ day fee-arrears exposure, overdue admissions follow-ups and hostel-mess reorder signals with direct drill-down links. These are deterministic operational signals, not fabricated AI output.

### Focused local verification completed

- Inventory workflow test file completed successfully, including supplier-payment ledger posting and overpayment rejection.
- Hostel mess procurement test file completed successfully: 4 tests / 66 assertions, including mess supplier settlement and payable reduction.
- Cashier refund workflow test file completed successfully.
- Offline campus incident workflow test file completed successfully.
- Website CMS test file completed successfully, including scheduled publication and revision idempotency.
- The new Owner risk-signal test passed individually (1 test / 12 assertions). The full dashboard suite had one pre-existing fixture error (the test selected a student without an academic record); the fixture was corrected and the full suite is being rerun.
- `git diff --check` passed. Exact-head CI, full browser acceptance and production deployment remain release gates.

### Still not certifiable as complete

- The current live demo crawl is being rerun with a locally installed Chrome executable and the 600-route-template cap. Until the artifact is complete, Platform Owner and School Admin visual coverage is still not exhaustive; route discovery is not a substitute for role-specific create/edit/approve/reject/reverse tests.
- Generative answers from the Knowledge Assistant still require a configured model/provider and source-citation acceptance; the new dashboard forecasting is intentionally rule-based.
- Real T304F biometric protocol/device testing, GPS provider data, online payment gateway refunds/settlement, SMS/WhatsApp credentials, native-app signing/store distribution and custom DNS/TLS ownership remain external integration gates.
- Offsite backup destination and a witnessed restore/recovery rehearsal require the owner's selected storage destination and operational approval.

**Release rule remains unchanged:** merge only after exact-head CI and acceptance are green; deploy only through the backup-first production workflow; update this register with the merged SHA, deployed SHA and final benchmark artifact.
