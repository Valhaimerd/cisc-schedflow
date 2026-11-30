> **Historical record.** This page describes the earlier workspace. See the [active map-baseline tasks](../../TASKS.md).

# Decisions

Use [Product](PRODUCT.md) for current scope, [Architecture](ARCHITECTURE.md) for runtime contracts, and [Requirements Traceability](REQUIREMENTS-TRACEABILITY.md) for open submission requirements.

| Date | Decision | Status and rationale |
| --- | --- | --- |
| 27 Nov 2026 | Temporarily use email/password sign-in for the workspace | Current application code. The [MFA redesign](PRODUCT.md#other-planned-work) is future work. Verify the database policy transition and existing account enrollments before rollout. See [connected project rollout](ACCOUNT-SETTINGS.md#connected-project-rollout). |
| 27 Nov 2026 | Retire schedule SMS | The Laravel sender and registrar notice controls were removed. The forward migration stops the booking trigger and retains historical notice records for database administrators. See [scheduling and visibility](ARCHITECTURE.md#scheduling-and-visibility). |
| 17 Nov 2026 | Use Laravel with the existing React interface | Current. Laravel/Inertia own routes, session and actions. Supabase stays responsible for Auth, PostgreSQL, user-JWT RLS, and scheduling RPCs. Use Composer, npm and a PHP-capable host. See the [conversion record](../2026-11/LARAVEL-MIGRATION.md). |
| 17 Nov 2026 | Keep the welcome at `/` and workspace at `/explore` | Current. `/welcome` redirects to `/`, and `/staff` redirects to `/explore?signin=1`. This supersedes the 12 November workspace-at-root route decision. |
| 12 Nov 2026 | Keep scheduling in the map workspace | Current. Visitors, faculty and registrars share the map and receive role-appropriate controls. The early layout and rationale are in the [archived proposal](../2026-11/CLASS-SCHED-PROPOSAL.md#single-page-workspace). |
| 12 Nov 2026 | Use optional authenticator and SMS MFA | Superseded in the app by the password-only flow. See the [archived MFA guide](../2026-11/ACCOUNT-MFA.md). |
| 12 Nov 2026 | Use a fixed catalog and existing instructor accounts | Current baseline. Registrars allocate approved components and active instructors. Administrators handle instructor linking, and role combinations are explicit. Lecture and lab share an offering and may have separate instructors. Labs carry zero additional credits. Official curriculum approval and unresolved mappings remain open. |
| 12 Nov 2026 | Make full-week display the default room view | Confirmed direction, planned implementation. Keep day and time checks available and keep recurrence creation separate. See [weekly timetable requirements](PRODUCT.md#planned-weekly-room-timetable). |
| 12 Nov 2026 | Add CSV and PDF exchange to the working release scope | Confirmed direction, planned implementation. Review staff imports before saving drafts. Provide CSV first, then designed PDF export and supported PDF import. The provider and budget for optional assisted mappings or extraction are open. See [file exchange](IMPORT-EXPORT.md). |

## Database changes

Keep schema and policy changes in reviewed [Supabase migrations](../../../supabase/migrations/). Confirm the target and migration state before applying changes. The intended production branch is `main`. Verify any automatic migration integration before depending on it.
