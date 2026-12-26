# MultiSchoolERP v3.8 → Tagore ERP direct screen comparison

**Date:** 17 December 2026  
**Candidate branch:** fix/global-sidebar-layout-20261217  
**PR:** #202  
**Benchmark run:** https://github.com/158jeet/gegok12/actions/runs/49967945213  
**Tagore baseline run:** https://github.com/158jeet/gegok12/actions/runs/50031141667

## Evidence and method

- Opened the benchmark artifact demo-audit.zip: 2,250 page visits, six role sessions, URL/title/headings, navigation, forms, fields, tables, visible controls/text and desktop/mobile screenshots.
- Compared matching role/module screenshots rather than comparing only dashboard names.
- Tagore's prior authenticated inventory covered 76 concrete static GET routes for nine roles at desktop and mobile. The route file contains 125 GET definitions, of which 46 are parameterised. The prior crawler excluded parameterised routes, so detail-page coverage was incomplete.
- The benchmark crawl is read-only. It proves the demo's visible screen surface, not successful business writes. Tagore workflow claims below are based on backend acceptance tests, not inferred from the demo crawler.

## Direct screen comparisons

| Benchmark screen | Tagore counterpart | Direct observation | Status / required work |
|---|---|---|---|
| School Admin Dashboard (/school/dashboard) | Owner / Principal dashboard (/tagore) | Both expose KPIs, attendance, collection/admissions trends and operational shortcuts. The demo's first screen prioritises compact summary cards, a visible module/action launcher and dense decision widgets. Tagore's dashboard contains substantial operational data but stretches it across a much longer vertical page, with repeated quick-link and module-directory sections and a darker hero. | **Partial visual parity; first launchpad fix implemented in the working tree.** The existing role-scoped Go to work module grid has been moved directly below dashboard KPIs and ahead of attendance/trend analytics, matching the demo sequence more closely. Further work remains on consolidating repeated module directories and surfacing the right live activity/class-wise signals.
| Fees Dashboard (/school/fees-dashboard) | Accounts & fee collection (/tagore/accounts/fees) plus general dashboard fee trend | Demo has a dedicated fee analytics surface: assigned/collected/outstanding KPIs, fee collection progress, fee/due analytics and a defaulter/dues list. Tagore's accounts screen is a strong operational workspace: gross/discount/concession/net/paid/outstanding, student collection forms, family balances, online settlement reconciliation and transactions. It does not present the same dedicated fee-analytics overview or class-wise due/paid comparison on that screen. | **Analytics parity implemented in the working tree.** The Accounts screen now adds a scoped collection trend, payment-mode mix, class-wise due vs paid, fee-head exposure, top outstanding balances and upcoming dues while retaining the existing collection, family balance and settlement workflows. Mobile KPI cards are arranged in two columns and the accounts hero is lightened to match the demo surface. Exact-head acceptance is pending. |
| Collect Fees (/school/collect-fees) | Cashier Desk (/tagore/cashier) | Demo's collection list exposes class/section/student filters and a clear per-student collect action. Tagore already has shift control, payment-mode mix, partial collection, family checkout, reminders, receipt register and independent refund approvals. Its quick-collect list previously filtered by student text only; dates/payment mode belonged to the payment register rather than class/section targeting. | **Workflow richer in Tagore; one direct filter gap fixed in commit f55c3a42.** Cashier quick collect now filters by current class and section, displays those values, uses the latest academic assignment, and remains institution-scoped. Added a feature test proving another class is excluded. Awaiting exact-head CI. |
| Student list / student profile / student fee statement | Admissions, student lifecycle, /tagore/child/{id}, /tagore/child/{id}/fees, /tagore/results/student/{id} | Tagore has a 360° student workflow, family links, staged import, lifecycle actions, documents and results. The prior page inventory did not visit parameterised detail URLs, so it did not verify the rendered detail pages. | **Detail-page audit gap addressed in commit f55c3a42 for seeded child, fee statement and results pages.** Expand representative records across more modules and roles. |
| Department / employee detail | /tagore/dashboard/department/{id} and task/employee workspaces | Department pages are parameterised and were excluded from the previous static crawl. | A seeded department detail route is now added to the authenticated audit manifest for Owner, Principal and Coordinator. Employee profiles still need a representative fixture-backed page in the next sweep. |

## Actual Tagore workflow evidence

The latest complete backend acceptance log for the preceding candidate reported **524 tests passed / 4,791 assertions**. The feature suite includes dedicated acceptance classes for:

- Admissions and CRM: TagoreAdmissionsTest, TagoreCrmGrowthTest, TagoreCrmTelephonyTest, fieldwork form workflows and website enquiry-to-CRM.
- Student lifecycle and access: TagoreStudent360WorkflowTest, TagoreStudentImportPreviewTest, TagoreStudentLifecycleTest, TagoreStudentLifecycleActionsTest, parent/student scope and role-matrix tests.
- Fees and cashier: TagoreFeeWorkflowAcceptanceTest, TagoreCashierWorkspaceTest, TagoreCashierFamilyCheckoutTest, TagoreCashierRefundWorkflowTest, TagoreCashierShiftTest, fee discount, due-slip, import and family online payment tests.
- Academics and assessment: examination, CBT management/attempt, Olympiad, homework, syllabus coverage and NEP report-card tests.
- Operations: hostel, mess procurement, inventory, transport, library, payroll, attendance, operational audits, offline security and campus workflows.

The previous browser acceptance run also reported 98 authenticated desktop/mobile browser tests passed. Those browser checks establish page reachability, responsive layout, safe visible-control behaviour and route access. They do not mean every workflow button was submitted in a browser; mutating workflows are verified separately with disposable test data.

## Audit harness corrections in this candidate

1. Desktop and mobile page screenshots previously shared the same filename. The mobile pass overwrote desktop evidence. Commit d71003bb makes screenshot names viewport-specific and stores page headings, navigation, tables, forms and visible body text alongside screenshots.
2. Commit f55c3a42 adds an authenticated test-only manifest that appends fixture-backed student, fee, result, child and department detail URLs. It does not add production routes.
3. Commit f55c3a42 adds cashier class/section filters and a feature test. Its backend acceptance completed with 525 tests passed / 4,797 assertions; browser and full acceptance still need exact-head confirmation.
4. Commit b6d305d7 adds the parent quick-action launcher and reduces the hero to two primary actions. A parent assertion exposed raw HTML ampersands; the current working-tree fix encodes those labels correctly.
5. Commit 85ff4cd5 moves the principal/owner Go to work module grid below KPIs and adds a dashboard contract asserting that it appears before attendance analytics.
6. Commit 0c824bd9 adds fee analytics panels and a test that seeds a partial payment, checks payment mode/fee-head visibility and exercises the scoped accounts page.
7. Commit b7b49efb adds a parent-only transport tracking page. Its query is restricted to the parent's active linked children and institution-matched assignments; the feature test checks GPS/boarding output and excludes an unlinked student. A real GPS provider is still an external dependency.
8. The current working tree adds a parent-only weekly timetable page using the existing timetable slots and approved substitution records. Its feature test seeds a real class period and a same-day approved substitute.
9. The first full browser run found the shared workspace mobile shell still laid out as a row: the navigation strip and content combined to a 707px document at a 390px viewport. The CSS now stacks the shared shell on mobile. The parent dashboard main route also regains its Family shortcuts grid (including Fee wallet and Daily diary), which was accidentally moved out of the parent role branch during the KPI launchpad relocation.

## Open parity gaps

- **P1 — Dashboard information hierarchy and operational density:** the 19 December live re-check of the demo School Admin dashboard confirmed that its first screen includes a six-KPI strip, ecosystem hub, live activity, class-wise attendance, top fee dues, timetable, transport status, fee collections, notices, exams, admissions, birthdays, library and staff snapshot. Tagore's first screen still has fewer live operational panels. This PR now adds institution-scoped class attendance, top outstanding fee balances, today's timetable, upcoming events and active transport trips to the manager dashboard, with teacher views restricted to assigned classes/timetable. These new panels require exact-head backend and browser acceptance before the gap can be closed.
- **P1 — Fee analytics dashboard:** the dedicated Accounts analytics panels now include class-wise due/paid, fee-head, payment-mode and collection trend comparisons, arrears ranking and upcoming dues. The dashboard's top-outstanding list is a separate compact operational summary.
- **P1 — Detail-page breadth:** four representative dynamic page families are now included, but the remaining parameterised GET patterns (documents, imports, admissions, exams/CBT, payroll, hostel, transport, website and evidence downloads) need fixture-backed routes or explicit non-HTML classifications.
- **P2 — Parent/student module comparison:** map demo timetable, transport tracking, communication history, library and digital-learning surfaces against the Tagore parent/student workspaces; mark provider-dependent items separately.
- **P2 — Hidden and modal interactions:** the read-only benchmark crawler cannot prove modal-only workflows. Exercise corresponding Tagore workflows with disposable records and add browser assertions for critical confirmations and error states.
- **External gates:** real T304F firmware/protocol, GPS provider, online payment settlement/refunds, SMS/WhatsApp credentials and native app distribution cannot be certified by repository tests alone.

## Release decision

This is a **partial direct comparison**, not a claim of complete MultiSchoolERP equivalence. The new audit and cashier changes are on PR #202 and must pass exact-head CI and full acceptance. Do not merge or deploy based only on the prior green run. Continue page mapping and implementation until the P1 gaps are closed and the remaining role/detail-page coverage is explicitly classified.

## 19 December exact-head verification

**Candidate SHA:** `d46059de1852f27c282bd54702199dd36b2b643f`  
**ERP CI run:** https://github.com/158jeet/gegok12/actions/runs/50469389605  
**Full acceptance run:** https://github.com/158jeet/gegok12/actions/runs/50469389587

The exact PR head completed both workflows successfully:

- Backend feature/unit suite: **535 passed (4,953 assertions)**.
- New ERP acceptance slices: **8 passed**.
- Focused Operations search/status acceptance: **5 passed**.
- Full authenticated browser suite: **98 passed**, desktop and mobile across Owner, Principal, Coordinator, Teacher, Parent, Student, Accounts, Fee Editor and Cashier.
- Public login responsive smoke: **2 passed**.
- All nine role/viewport inventories reported **zero findings, zero browser console errors and zero failed responses**.
- Production frontend build, Docker build/smoke, deployment-script syntax checks and release-blocking acceptance gate passed.

The role inventory rendered 350 role/viewport HTML page captures per viewport (700 desktop/mobile captures in total), while exercising 66 read-only search interactions. The 403 route probes recorded in the inventory are role-scope denials, not unexpected failures; the audit found no broken in-scope links.

This is strong exact-head implementation and regression evidence. It does **not** by itself close the remaining benchmark parity work: the static/detail route inventory still does not prove every parameterised detail family or every modal/mutating workflow against the benchmark, and visual equivalence still needs a complete matching-screen review. No claim of full parity or production cutover is made from these CI results alone.


## 19 December exact-head recheck — latest PR head

**Candidate SHA:** `45bbfc8d1b9cf7689754673f1c179d3a60d2cea0`
**ERP CI run:** https://github.com/158jeet/gegok12/actions/runs/50473620316
**Full acceptance run:** https://github.com/158jeet/gegok12/actions/runs/50473620329

Both workflows completed successfully on this exact candidate:

- Backend feature/unit suite: **535 passed (4,953 assertions)**.
- New ERP acceptance slices: **8 passed**.
- Focused Operations search/status acceptance: **5 passed**.
- Full authenticated browser suite: **98 passed** on desktop and mobile across Owner, Principal, Coordinator, Teacher, Parent, Student, Accounts, Fee Editor and Cashier.
- Public login responsive smoke: **2 passed**.
- All 18 role/viewport inventories (nine roles × two viewports) reported **zero findings, zero browser console errors and zero failed responses**.
- Production frontend build, production Docker build and HTTPS smoke, Laravel migration/cache checks, disposable database backup/restore round-trip, deployment-script syntax checks and the fail-closed acceptance gate passed.
- The exact-head acceptance artifact contains 724 files; the run did not modify production records.

The inventory now expands beyond static pages to representative institution-scoped parameterised records: admissions leads, student/fee import batches, document versions, Olympiad details, CBT analytics/results, exam admit-card/revaluation/marks pages, transport live trips, communication campaign delivery details, student profile/fees/results, approved NEP-HPC holistic report cards, department/employee details, fee due slips, payment receipts and payroll payslips where matching seeded records exist. This broadens coverage materially, but it is not proof that every parameterised route or every modal/mutating workflow is exercised.

A teacher Events & Gallery access defect was fixed in this candidate: teachers can now read their institution's gallery while upload/delete remain restricted to management roles, with a regression test for both permissions. The test-only detail inventory was also extended to discover an approved holistic report-card page for the correct student/institution when the fixture supports it.

**Remaining release blockers:** full matched-screen visual comparison against the live MultiSchoolERP demo, any remaining parameterised page families not represented by seeded fixtures, and browser-level validation of hidden/modal and mutating workflows beyond the current backend acceptance coverage. The green CI proves the tested Tagore behaviours and release smoke checks; it does not certify pixel-level or complete functional equivalence with the benchmark. Keep PR #202 open and do not describe software parity as complete until those benchmark gaps are closed. Production deployment remains separate and requires operational backup/cutover verification.

## 20 December exact-head recheck — fee-import detail audit extension

**PR head:** `ebf64974b676538a9fea9191c4d93f2e98571d74`  
**GitHub Actions merge candidate used by acceptance:** `f646d458437c5af1e909529bd3a60a5023559d31`  
**ERP CI:** https://github.com/158jeet/gegok12/actions/runs/50501392537  
**Full acceptance:** https://github.com/158jeet/gegok12/actions/runs/50501392543

Both workflows completed successfully for the PR head:

- Backend feature/unit suite: **535 passed (4,953 assertions)**.
- New ERP acceptance slices: **8 passed**.
- Focused Operations search/status checks: **5 passed** across desktop and mobile.
- Full authenticated browser suite: **98 passed; zero skipped, flaky or unexpected failures**.
- Public login responsive smoke: **2 passed**.
- All 18 role/viewport inventories: **zero findings, zero console errors, zero failed HTTP responses**.
- Production frontend, Docker and release-blocking checks passed.

The downloaded acceptance artifact was independently inspected. Across the nine roles and two viewports it records **1,602 route visits, 710 HTML screenshots and 66 search interactions**. The 854 access denials are intentional role-scope checks; four optional CCTV responses were classified as unconfigured integration states. No production records were changed.

### Fee-import mapping coverage limitation

The route manifest now knows about the two separate fee-import mapping pages and selects the latest institution-owned import batch when one exists. The current disposable seed database contains no fee-import batch, so neither mapping page appears in the browser inventory. The reconciliation page is also not confirmed as visited in this artifact. These are **not** counted as covered merely because the route-manifest code passed CI. Add a deterministic synthetic import-batch fixture and exercise mapping, suggestions, reconciliation and the safe match-preview workflow before closing this family.

### Current certification boundary

The successful exact-head workflows certify the tested code paths and responsive page inventory on this candidate. They do **not** certify complete MultiSchoolERP equivalence. Remaining work includes fixture-backed coverage for missing parameterised detail routes, browser-level coverage of critical mutating/modal workflows, and a full matched-screen visual comparison against the authenticated demo. No merge, production deployment or live-data cutover has occurred.


## 22 December exact-head verification — CSV, knowledge and survey access fixes

**PR head:** `53234013376e64e44df4274120816bbafbd22059`  
**ERP CI:** https://github.com/158jeet/gegok12/actions/runs/50957174148  
**Full acceptance:** https://github.com/158jeet/gegok12/actions/runs/50957174177  
**Windows pilot:** https://github.com/158jeet/gegok12/actions/runs/50957174184

All three exact-head workflows completed successfully.

- Backend feature/unit suite: **540 passed (5,011 assertions)**.
- Full authenticated Playwright suite: **98 passed; 0 skipped, 0 flaky, 0 unexpected**.
- Public login responsive smoke: **2 passed**.
- All 18 role/viewport inventories (nine roles × desktop/mobile): **1,694 route visits, 770 HTML screenshots and 82 successful search interactions**.
- Every role/viewport inventory reported **zero findings, zero browser console errors and zero failed HTTP responses**. The 854 role-scope denials are intentional access-control checks; four optional CCTV status responses were classified as an unavailable/unconfigured integration state.
- Frontend production build, production Docker/HTTPS smoke, release-blocking acceptance gate and Windows pilot image/package validation passed.
- The full acceptance artifact was downloaded and independently inspected: Playwright JSON records 98 expected, 98 passed, zero skipped, zero unexpected and zero flaky tests.

The fixes in this candidate:
1. Corrected the streamed CSV response class used by saved-report exports.
2. Allowed cashier and fee-editor roles to read public knowledge articles while retaining audience/institution scoping.
3. Hid private survey analytics links from finance-only roles rather than expanding access to survey responses.

### Certification boundary after this run

This run certifies the above code paths, role/viewport route inventories and release smoke checks on the exact candidate. It does **not** prove complete equivalence with MultiSchoolERP. The browser artifact contains Tagore screenshots and route inventories; it is not a matched-screen capture set from the authenticated MultiSchoolERP dashboard. The current direct visual comparison therefore remains incomplete.

The route manifest has fixture-backed coverage for the newly added survey analytics, public knowledge article, saved inventory report CSV, CBT analytics CSV, fee-import mapping/reconciliation and other representative parameterised pages. However, the source route file contains additional dynamic GET families that still need explicit safe fixture coverage or documented classification, including token/signed URLs, protected evidence/document downloads, homework attachments, student fee-vault, driver-trip detail, and several Olympiad/CBT player/result paths. Do not count a route as covered solely because its route definition or controller test exists.

**Release decision:** PR #202 remains open and unmerged. No production deployment or live-data cutover has occurred. Continue the remaining dynamic-route classification, modal/mutating workflow browser checks and authenticated benchmark matched-screen comparison before declaring software parity complete.


## Newly confirmed role-parity gap — Branch Admin

The public MultiSchoolERP v3.8 login page advertises a distinct **Branch Admin** quick-demo role alongside Platform Owner, School Admin, Teacher, Accountant and Student/Parent. Tagore's current `TagorePrototypeSeeder` role catalogue and the nine-account browser fixture do not define or test a `BRANCH_ADMIN` role. Coordinator is not evidence of Branch Admin equivalence: the benchmark describes Branch Admin as a head-office role spanning multiple schools.

This is an additional in-scope role gap, not an external integration. Implement a first-class, explicitly scoped Branch Admin role with multi-institution visibility, appropriate school-level administration permissions, role-specific navigation, and cross-institution isolation tests. Add it to the desktop/mobile authenticated inventory. Do not silently alias it to the global OWNER role or grant access to institutions outside its assigned branch scope.

Reference: MultiSchoolERP v3.8 login and quick-demo role list: https://demo.multischoolerp.com/login

## 22 December exact-head revalidation and Branch Admin authorization audit

**Exact PR head:** `7598078e0d67a325fa375945bb3cf1bed8c39eff`

The latest documentation-only update was revalidated on its exact PR head. All release workflows completed successfully:

- ERP CI run [50967373113](https://github.com/158jeet/gegok12/actions/runs/50967373113): backend, browser E2E, frontend, production Docker smoke and release-blocking acceptance gate all successful.
- Full acceptance run [50967373023](https://github.com/158jeet/gegok12/actions/runs/50967373023): successful.
- Windows pilot package run [50967373001](https://github.com/158jeet/gegok12/actions/runs/50967373001): successful.

This is a revalidation of the current head. The preceding code candidate `53234013376e64e44df4274120816bbafbd22059` had already passed the full acceptance suite (98 browser tests and 540 backend tests / 5,011 assertions). A green revalidation does not close the outstanding parity items below.

### Branch Admin: authorization implementation requirements

The role catalogue and demo account fixtures currently do not define `BRANCH_ADMIN`. The existing authorization architecture has two relevant properties:

1. `tagore_user_roles` supports multiple institution-specific role assignments for one user. Dashboard institution resolution derives the accessible institution IDs from those active assignments; it does not need a global-owner bypass.
2. Several controllers and views independently test explicit role-code allowlists. A Branch Admin role added only to the role seeder or dashboard would therefore produce inconsistent navigation and 403s, while granting `OWNER` would incorrectly expose group-wide administration and all institutions.

The implementation must therefore:
- Introduce a first-class `BRANCH_ADMIN` role with a deliberately defined school-administration permission set, not the Owner permission set.
- Permit multiple institution assignments for the same Branch Admin identity and derive all data queries from those active assigned institutions.
- Add a safe Owner-managed assignment workflow for adding/removing institution memberships, with audit history and effective-date/status handling.
- Audit and update each explicit role gate, navigation entry, dashboard capability flag, and institution-scoped query that should accept Branch Admin.
- Keep group-wide settings, global user administration, and unassigned institutions inaccessible.
- Add cross-institution isolation tests: assigned institution A and B are visible; unassigned institution C is denied for both list and detail routes; inactive/expired assignments stop granting access.
- Add a Branch Admin demo fixture and include it in desktop/mobile browser inventories before claiming role parity.

**Release status remains partial.** Branch Admin, remaining parameterised detail/download route families, critical browser-side modal/mutation coverage, and authenticated matched-screen comparison against the benchmark are still open. External provider/hardware integrations remain out of scope as agreed.

## 22 December exact-head verification — Branch Admin CBT analytics authorization

**PR head:** `a9e58e094aad6c7018c73a3c72c9776266ded927`  
**ERP CI:** https://github.com/158jeet/gegok12/actions/runs/51039581480  
**Full acceptance:** https://github.com/158jeet/gegok12/actions/runs/51039581427  
**Windows pilot:** https://github.com/158jeet/gegok12/actions/runs/51039581346

All three workflows completed successfully on the exact PR head.

- Full acceptance: 104 expected browser tests; zero skipped, unexpected or flaky tests.
- The downloaded acceptance artifact was independently inspected. Ten role fixtures (Owner, Principal, Branch Admin, Coordinator, Teacher, Accounts, Cashier, Fee Editor, Parent and Student) were exercised at desktop and mobile sizes.
- Across 20 role/viewport inventories: **1,878 route visits and 832 HTML screenshots**. No page inventory recorded a finding, browser console error or failed HTTP response.
- ERP CI backend, browser E2E, frontend production build, production Docker/HTTPS smoke and release-blocking acceptance gate passed.
- Windows pilot image/package validation passed.
- Branch Admin CBT analytics and CSV export now use an endpoint-specific role allowlist, allowing institution-scoped analytics without expanding general CBT management access.

### Remaining parity work — not certified complete

The successful run proves the tested Tagore code paths and release checks, not complete MultiSchoolERP equivalence. The following remain open and must be closed or explicitly classified with evidence:

1. **Branch-scoped administration:** provide Branch Admin with a safe institution-scoped staff/user administration and membership workflow where required by the benchmark. Do not expose global Owner user/role management. Add audit history and tests for assigned, unassigned, inactive and expired institution memberships.
2. **Dynamic detail/download route families:** add deterministic disposable fixtures and browser coverage, or document a security/route classification, for security incident evidence and gate-pass tokens; protected/student document downloads; payroll payslip downloads; driver trip detail; Olympiad exam/player/result and parent result routes; CBT attempt player/results; homework attachments; student fee-vault details; signed website preview/public pages; and other binary/token-gated endpoints.
3. **Critical modal and mutation workflows:** browser-test confirmation, validation, success and failure states for the high-impact actions, using disposable records only. Backend feature tests alone do not establish the complete browser interaction.
4. **Matched benchmark visual comparison:** compare corresponding authenticated MultiSchoolERP and Tagore pages at desktop and mobile. The current acceptance artifact contains Tagore screenshots only. The authenticated benchmark dashboard/screens are not included, so pixel/layout parity remains unverified.

**Release decision:** PR #202 remains open and unmerged. No production deployment or live-data cutover has occurred. External provider/hardware integrations remain deferred as agreed. Do not mark software parity complete until the four remaining areas above have evidence-based closure.


## 25 December continuation — parent workflows and calendar parity

**Candidate head:** \`7803c35cbff94fc4a75a67105b86df849973f7e1\`  
**PR:** #202 — still open and unmerged.

### Additional in-scope work

- Added a parent campus-visit workflow with linked-child and institution validation, pending-request cancellation, and approval/decline actions for Owner, Principal, Coordinator and Branch Admin. Manager queries are limited to active assigned institutions; parents cannot approve their own requests.
- Added the dedicated parent attendance-history route, reusing the existing attendance register and correction-request workflow.
- Reworked the parent calendar from an events-only table into a monthly date grid with previous/next month navigation, selected-day events and a list view. The full published-event/photo list remains available.
- Moved linked-child profile cards (attendance, outstanding fees and latest result) above the parent service shortcuts and exposed Campus Visit in Family Services.
- Added backend coverage for linked-child restrictions, foreign-institution denial, cancellation, owner approval, Branch Admin institution isolation and the no-linked-child empty state.

### Exact-head verification

On \`7803c35\`:
- Backend: **561 tests passed (5,164 assertions)**.
- Frontend production build: passed.
- Production Docker smoke, including migration, backup/restore, Laravel caches and HTTPS smoke: passed.
- Windows pilot package: passed.
- Browser E2E and full acceptance were still running when this note was prepared; the new parent-visit browser tests are part of the subsequent candidate.
- The expanded public MultiSchoolERP audit (500-page cap per role) was still running on its audit candidate. It is read-only and must be reviewed before final parity claims.

### Remaining certification work

1. Finish exact-head desktop/mobile browser acceptance for the parent calendar, visit navigation, visit booking/cancellation and school approval.
2. Inspect the expanded benchmark artifact and close or explicitly classify the remaining parameterised families: protected evidence/document downloads, homework attachments, student fee-vault detail, driver-trip detail, Olympiad/CBT player routes, and signed website preview/public pages.
3. Complete matched-screen visual comparisons for school/owner dashboard, parent dashboard/calendar, fees and cashier at desktop and mobile. Tagore-only screenshots are not proof of benchmark visual equivalence.
4. Exercise critical modal/mutating workflows in browser tests with disposable data; backend tests alone do not establish the full browser interaction.

Branch Admin is now a first-class seeded/tested role rather than an Owner alias; the new campus-visit approval test specifically verifies assigned-institution visibility and denial outside the Branch Admin scope. External provider/hardware integrations remain deferred as agreed.

**Release decision:** still partial. Do not merge, deploy or claim full MultiSchoolERP parity until the remaining benchmark and exact-head browser gates are closed. No production data or deployment has been changed.


## 25 December exact-head recheck — parent workflow and responsive acceptance

**Exact PR head:** `32bbdfa1a0e3dedcf82131693764fc5bda6c0ec9`  
**PR:** #202 — open, mergeable, unmerged.

### Exact-head verification

- ERP CI: all five jobs passed — backend, browser E2E, frontend build, production Docker smoke and release-blocking acceptance gate.
- Backend: **561 tests passed, 5,164 assertions**.
- Browser E2E: **108 passed**.
- Full desktop/mobile acceptance: **106 passed**, with the fail-closed workflow successful; the public-login desktop/mobile smoke also passed (2 tests).
- New ERP acceptance slices: **8 passed**.
- Authenticated inventory: ten roles (Owner, Principal, Branch Admin, Coordinator, Teacher, Parent, Student, Accounts, Fee Editor and Cashier), desktop and mobile. Each inventory reported zero layout findings, browser console errors and failed responses. The logs show 95–107 route visits per role/viewport; access denials are role-scope probes, not failed responses.
- Production Docker smoke and Windows pilot package validation passed. No production deployment or data cutover was performed.

### Expanded public benchmark audit — separate candidate

The read-only public MultiSchoolERP audit completed on candidate `f05c8015b44b0fb7db38763cb1ccce1c1be1c9c9`, not the exact PR head above. It inspected **1,141 pages** and recorded **1,142 distinct canonical route templates** across six public demo roles. Audit errors were zero. The School Admin role reached the 500-page cap with **266 additional pages queued**, so that role's crawl is incomplete. The Branch Admin quick-demo role yielded only 30 pages. The benchmark also recorded substantial mobile overflow, JavaScript errors and resource failures on its own pages; these are benchmark-site findings, not Tagore ERP defects.

The audit's parent route inventory confirms that dedicated parent visits, attendance, documents, gallery, calendar, timetable and transport surfaces exist in Tagore. The demo's online exam, OSM, knowledge-base, library/course and live-class pages need an explicit role/feature classification: some are student-only or provider-dependent, and must not be falsely marked as parent gaps solely because the demo's combined Student/Parent account exposes them.

### Remaining work — still not certified complete

1. Extend the benchmark crawl beyond the School Admin 500-page cap and expand Branch Admin coverage; the 1,141-page audit is broad but not exhaustive.
2. Close the remaining fixture-backed dynamic/detail/download route families documented above, or classify signed, token-gated, binary and provider-only endpoints with evidence. A route definition or controller test alone is not route-visit evidence.
3. Add browser-level tests for high-impact modal and mutating workflows beyond the current backend tests, including validation, confirmation, success and failure states with disposable data.
4. Complete matched-screen comparison using authenticated benchmark screens and Tagore screenshots at desktop and mobile. The public crawler's screenshots are not a matched visual comparison, and the benchmark audit was on a separate candidate.
5. Re-run the expanded benchmark audit on the final code head after remaining changes; keep all release checks green on that same final head.

**Release decision:** exact-head software tests and smoke checks pass, but full MultiSchoolERP parity is **not certified**. PR #202 remains open and unmerged. External provider/hardware integrations remain deferred as agreed; no production deployment or live-data cutover has occurred.
