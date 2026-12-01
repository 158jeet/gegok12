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
