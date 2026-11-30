> **Historical record.** This page describes the earlier workspace. See the [active map-baseline tasks](../../TASKS.md).

# Development status

## Password-only sign-in (27 November 2026)

The Laravel and React sign-in flow now uses email and password. The forward migration removes the Supabase MFA access policies and preserves role-based RLS. See [connected project rollout](ACCOUNT-SETTINGS.md#connected-project-rollout).

Local verification passed with 22 Laravel tests, seven Node tests, eight Playwright checks, lint, and the production build. A separate Chromium smoke test with a stubbed Supabase server exercised invalid credentials, sign-in with an existing factor, profile and password changes, notice retry with sending disabled, and sign-out at desktop, tablet, and mobile sizes. The SQL access tests and rollback rehearsal passed on an isolated PostgreSQL 18 instance with Supabase Auth fixtures. At the time of the sign-in changes, the hosted migration and native factor retirement still needed environment-specific verification.

Snapshot of the local checkout on 27 November 2026. See the [active backlog](TASKS.md) for remaining acceptance and the [archive](../2026-11/DEVELOPMENT-STATUS.md) for earlier recorded runs.

## Implementation

| Area | Current state |
| --- | --- |
| Public workspace | Implemented. Two floors, room selection by map or list, search, pan/zoom, daily published schedules and a demo mode. Room measurements and official capacities need confirmation. |
| Registrar scheduling | Implemented. Class and activity drafts, publication, single-occurrence edits, bounded weekly creation, and atomic room and instructor conflict checks. |
| Academic allocation | Implemented for the provisional catalog. Terms, sections, approved component selection, account-backed instructors and separate role permissions are in the source. Department curriculum approval and unresolved mappings remain open. |
| Account access | Email/password sign-in and personal settings are implemented in the local app. A forward migration supports access on Supabase targets that used MFA gates. Staging and production rollout remain unverified here. |
| Offline experience | A manifest and static offline fallback are implemented. Physical-device installation and updates remain open. |
| Planned modules | Weekly timetable, managed room inventory, exam rules, CSV/PDF exchange, approval, external integration API, and other proposal gaps remain in the [traceability reference](REQUIREMENTS-TRACEABILITY.md). |

## Verification

The following checks ran locally on 27 November 2026 after the schedule SMS removal.

| Command | Result | Scope |
| --- | --- | --- |
| `npm run lint` | Passed | Frontend and shared code lint. |
| `npm test` | 7 passed | Node schedule and catalog tests. |
| `composer test -- --colors=never` | 23 passed, 125 assertions | Laravel tests with mocked Supabase calls. Includes booking edits and retired notice routes. |
| `npm run build` | Passed | TypeScript and Vite build. Vite leaves the root-relative Manrope font URL for runtime resolution. The font is tracked under `public/fonts/`. |
| `npm run test:browser` | 8 passed | Desktop and mobile Chromium on an isolated Laravel demo server. Covers welcome, dated demo navigation, floors, room/keyboard selection, legacy redirects, CSRF rejection, and the manifest. |

The earlier migration and sign-in counts describe different recorded runs. Historical academic SQL, room-map checks, and former MFA tests remain in the [archived status](../2026-11/DEVELOPMENT-STATUS.md). The tools above used local, mocked, or demo services.

### SQL and live access

- The [SMS retirement migration](../../../supabase/migrations/20261127091000_retire_schedule_sms.sql) passed the booking and access-policy checks on isolated PostgreSQL with Auth fixtures. Hosted rollout is pending.
- Use `tests/database.sql` on an authorized, migrated test project. The psql entry point wraps the academic suite in a transaction and rolls it back. The suite uses synthetic records. The [MFA archive](../2026-11/ACCOUNT-MFA.md) records checks for the legacy account-code flow.
- The opt-in live access script (`tests/phase34-live.mjs`) uses Supabase directly and requires `RUN_LIVE_ACCESS_TESTS=true`, `E2E_STAFF_EMAIL`, and `E2E_STAFF_PASSWORD`. It reads project configuration from the environment and loads `.env` and `.env.local` if present. Use an authorized test target and a registrar account. The script deletes its temporary bookings.
- Confirm the [account access migration](ACCOUNT-SETTINGS.md#connected-project-rollout) and other migration versions on the intended target. Live role access, schedule constraints after rollout and hosting verification are pending in this snapshot.

## Release and submission

The PHP host, live URL, demo role accounts, official D1–D4 PDFs, and standalone license/attribution remain pending. Room validation, physical-device checks, and representative stakeholder acceptance also remain open. See the [release checklist](TASKS.md#release-verification-and-submission).
