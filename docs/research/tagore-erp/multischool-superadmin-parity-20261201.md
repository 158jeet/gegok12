# MultiSchoolERP Superadmin parity audit — 1 December 2026

Reference inspected: `https://demo.multischoolerp.com/superadmin/dashboard` using the demo Superadmin session. The sidebar exposed 57 Superadmin destinations across platform operations, reports, settings, communications, websites/content, AI, and infrastructure.

This is a parity register, not a claim that the Tagore ERP is complete. MultiSchoolERP is a multi-tenant SaaS product; features tied to selling subscriptions to unrelated schools are adapted to Tagore Group's internal multi-institution model rather than copied literally.

| Reference area | Existing Tagore implementation | State | Remaining parity work |
|---|---|---|---|
| Superadmin dashboard and profile | Owner group control centre, institution portfolio, finance KPIs, operational alerts, audit summary, profile/password controls | Partial | Add freshness timestamps and drill-down for each KPI; improve global command navigation |
| Schools and team | Institution registry, academic years, departments, staff creation, role assignments, user status and password reset | Implemented foundation | Add bulk onboarding, invitation workflow and per-institution usage analytics |
| Platform roles and permissions | Owner-protected RBAC catalogue and permission matrix | Implemented foundation | Add a safe visual menu/permission designer and effective-permission preview |
| Plans, add-ons, invoices and orders | Fee structures, demands, cashier, fee wallet, payment initiation, reconciliation, receipts and refunds | Adapted | Do not introduce SaaS subscriptions; add internal module entitlement and inter-institution cost allocation only where useful |
| Reports | Group and institution reporting, finance/fee reports, audit and operational dashboards | Partial | Add login analytics, institution usage trends, communication delivery analytics and saved report schedules |
| Support | Dedicated staff support-ticket queue with institution scope, ticket references, priority/SLA targets, assignees, replies and private internal notes | Implemented foundation | Add automated SLA escalation, notification templates and support workload analytics |
| Tenant communications | Campaigns, scheduled sends, automation, notification devices and messaging workflows | Partial | Add delivery-cost ledger, communication wallet/rates, reusable broadcast templates and compliant DLT/SMS template management |
| Payment and messaging gateways | Razorpay/payment integration and existing mail/SMS connector settings | Partial | Centralise health/configuration screens; verify provider credentials and delivery webhooks end-to-end |
| Global settings, master menu and theme | Group/institution settings and role-scoped navigation | Partial | Add visual menu builder, theme/branding settings and institution-specific appearance controls |
| Face vectors and device operations | Biometric device registry and T304F integration foundation | Partial | Hardware validation, device sync monitoring and verified attendance reconciliation; no face-recognition claim |
| System health and infrastructure | `PlatformHealthService`, Owner health cards, performance monitor and deployment diagnostics | Implemented foundation | Add detailed storage/queue/scheduler views and alert history; keep sensitive host controls out of ordinary web UI |
| Storage and backups | Backup/restore scripts, backup manifest checks and production backup documentation | Partial | Show verified backup age/restore-test status; keep backup execution and restore as controlled operator actions |
| Cron and software updates | Laravel scheduled commands, GitHub workflows and Windows deployment scripts | Implemented foundation | Add scheduler heartbeat and release/deployment status visibility; do not add unsafe self-updating production actions |
| Website builder and pages | Institution website CMS with draft preview/publish; draggable/up-down visual section canvas, starter layouts and hero, text, stats, feature, image, gallery, testimonial, contact, CTA and FAQ blocks | Partial | Add media library, custom navigation/footer, sitemap and domain management |
| Website templates, blog and knowledge base | CMS pages and reusable section starters | Partial | Add full-site templates, blog posts/categories and searchable internal knowledge-base articles |
| AI settings, analytics and content safety | Rate-limited AI test-plan generation and AI-related platform hooks | Partial | Add provider/model configuration, usage/cost telemetry, audit controls and content-safety review before enabling wider AI actions |
| Onboarding templates and import presets | Admission workflow, fee imports, legacy student mapping, field/form builder | Partial | Add reusable institution onboarding packs, validated import presets and dry-run reports |
| API documentation and app distribution | API routes, integration endpoints, mobile code and CI package workflows | Partial | Publish authenticated, versioned API docs and a controlled mobile release/distribution console |

## Current implementation evidence

- The Tagore route group contains the operational modules for admissions, CRM/calling, finance, cashier, reports, communication, transport, inventory, payroll, CBT/examinations, learning, website CMS, platform integrations, security and documents.
- Operational assurance has versioned audit templates, idempotent daily instance generation, evidence classes, independent verification, alert escalation and a scheduled command. Daily generation now supports institution, department, hostel, room, class, section, transport-route and vehicle scopes with institution-bound scope validation; seeded hostel and transport roles receive their relevant scoped checks.
- Account password resets and status transitions advance an account security version, revoke matching file/database sessions, and reject stale or inactive web sessions; Sanctum tokens are revoked as part of reset/disable flows.
- Backup and restore remain operator-controlled scripts. The application reports health; it does not execute destructive restore actions from a browser session.
- Production was inspected read-only. Its worktree is on a different older branch; no candidate code or database changes were deployed during this audit.

## Release discipline

The candidate must pass backend, frontend, Docker smoke, browser E2E and full authenticated acceptance on the same commit. A green CI run does not itself authorise a production migration or deployment. Any production rollout must first reconcile the old production branch with the Git candidate and verify backup/restore readiness.
- The integrated Owner dashboard adds a group control centre with active-institution portfolio cards, student/staff counts, pending admissions leads, active tasks, fee collections, outstanding fees and a derived collection rate.
- The group control centre is Owner-only; Website CMS, CRM/calling and Communications shortcuts are separately role-gated so Teacher and Accounts dashboards do not expose inaccessible Owner links.
- Owner KPI cards now drill into the relevant finance, reports and institution workspaces. A source-freshness panel shows the latest persisted update for the institution registry, students, staff assignments, fee obligations, admissions, tasks, audits, alerts and communication deliveries; missing source records are labelled explicitly.
### Communication cost controls added in the release candidate

- Owner-managed global and institution-specific rate cards for SMTP, Twilio SMS/WhatsApp and Firebase push, with non-overlapping effective periods and deactivation controls
- Per-institution monthly messaging budgets and low-balance thresholds; Accounts can view group-wide spend analytics while only Owner can change provider rates and budgets
- Per-successful-delivery cost ledger with provider references, SMS segment estimation, idempotent delivery charging and an hourly reconciliation command for missing or previously unrated entries
- Campaign history now shows cost and unrated counts; empty audiences are blocked to prevent accidental all-user blasts
- This is an internal budget and cost-attribution layer, not a prepaid wallet or a live provider invoice reconciliation. DLT template approvals, consent receipts and provider delivery receipts remain open items