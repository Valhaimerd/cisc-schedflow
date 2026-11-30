> **Historical plan.** See the [active map-baseline plan](../../../../superpowers/plans/2026-11-27-map-only-workspace.md).

# Remove Account MFA Implementation Plan

**Goal** Sign in to CISC SchedFlow with an email address and password, including for existing accounts that enabled an authenticator app, SMS codes, or both.

**Architecture** Laravel continues authenticating through Supabase Auth and sending the signed-in user's JWT to Supabase. A forward SQL migration removes the second-factor requirement from application authorization. The existing role and row-level access rules continue to govern what the account can do.

**Tech stack** Laravel 13, Inertia 3, React 19, Supabase Auth and PostgreSQL.

## Scope

- Remove TOTP and SMS enrollment, prompts, and verification from sign-in and account settings. Keep display-name editing, current-password verification for password changes, and sign-out.
- Keep existing Supabase accounts, passwords, roles, instructor links, and schedule records. Preserve Laravel's login throttle, CSRF checks, session rotation, encrypted session storage, and server-side token handling.
- Retire the MFA-only `ACCOUNT_SMS_SERVER_SECRET` after the rollback window. Schedule SMS was later retired separately in the [SMS retirement migration](../../../../../supabase/migrations/20261127091000_retire_schedule_sms.sql).
- This document is a proposal. Production account changes, Auth settings, and migrations belong to the implementation rollout.

## 1. Rehearse the access change

**Files** `supabase/migrations/`, `tests/academic-database.sql`, `tests/database.sql`.

- [ ] Confirm the authorized staging and production Supabase projects, whether either shares Auth with another app, and which SchedFlow users have native factors. Use representative test accounts with password only, TOTP only, SMS only, and both. Enable native TOTP temporarily on an isolated test target if needed. The checked-in local configuration already disables native TOTP and phone MFA.
- [x] Extend the existing academic SQL test with explicit `aal1` sessions and an enabled SMS MFA fixture. With the old policies, confirm that the enrolled user is denied. After the migration, assert that a registrar can save and publish, instructors can read only their own drafts and cannot schedule, administrators have setup access without implicit registrar privileges, and accounts without roles cannot read or write private schedules. Check anonymous published access and denial of draft reads and role changes.
- [x] Add a forward migration that restores `public.has_role(required_role text)` to checking the signed-in user's role in `public.account_roles`. Preserve its signature, security-definer settings, fixed search path, and execute grants. Remove the five MFA-only restrictive policies `roles_mfa`, `staff_mfa`, `instructors_mfa`, `bookings_mfa`, and `notifications_mfa`. Keep the underlying RLS policies, projections, booking constraints, and scheduling RPCs.
- [ ] Run the academic and general database SQL suites against the authorized staging target with transaction rollback for test fixtures. Rehearse reversing the policy migration while the old MFA RPCs and enrollment data are still available.

## 2. Remove MFA from Laravel and React

**Files** `app/Services/AccountSession.php`, `app/Http/Controllers/AccountController.php`, `app/Http/Controllers/ExploreController.php`, `app/Http/Controllers/SmsController.php`, `routes/web.php`, `resources/js/explore/account-ui.tsx`, `resources/js/explore/account-actions.ts`, `resources/js/explore/sms-actions.ts`, `resources/js/explore/workspace.tsx`, `resources/css/shared-controls.css`, `tests/Feature/LaravelMigrationTest.php`, `tests/browser/workspace.spec.ts`.

- [x] Add a Laravel regression case where a valid user response still contains an old verified factor. Assert that the authorized workspace loads without calls to `account_mfa_verified` or `account_sms_status`. Keep coverage for expired-token refresh, invalid credentials, logout, anonymous and unauthorized writes, and current-password verification using an isolated session.
- [x] Simplify `AccountSession::resolve()` to return the authenticated user and a sign-in error when needed. Keep `AccountSession::requireRole()` backed by Supabase. Remove `needsVerification`, `factors`, and the account-MFA `sms` field from Inertia profile props.
- [x] Remove the six internal `POST /actions/account/totp/*` and `POST /actions/account/sms/*` routes and their handlers. Keep the request and response contracts for login, logout, display name, password changes. Assert removed endpoints return 404 with a valid test session.
- [x] Remove the challenge dialog, enrollment controls, MFA-only client actions, and unused styles. Show account settings directly after a successful password login. Exercise the sign-in form, account menu, sign-out, and invalid-password feedback on desktop and mobile.
- [x] Run `composer test`, `npm run lint`, `npm test`, `npm run build`, and `npm run test:browser` with Vite stopped for the browser suite.

## 3. Roll out and retire existing enrollments

- [ ] On staging, cut over the Supabase authorization migration, Laravel release, and built assets together. Sign in with the enrolled test accounts and check the expected role tools, assignment visibility, and absence of code prompts or login SMS. Test from a fresh browser session and an explorer tab left open across the deployment.
- [ ] For enrolled SchedFlow accounts, use the supported Supabase Auth admin interface to remove their native factors. Rehearse with test users first, restrict the operation to the confirmed account list, and keep admin credentials outside the app. Verified-factor removal can end active sessions. Notify affected users to sign back in and verify they can change passwords at AAL1 afterward. Supabase Auth can still require AAL2 for password changes while a native factor is enrolled. [Supabase factor deletion](https://supabase.com/docs/reference/javascript/auth-admin-deletefactor) · [Supabase Auth password update implementation](https://github.com/supabase/auth/blob/master/internal/api/user.go)
- [ ] On a dedicated hosted project, disable native MFA enrollment during cutover and disable verification after existing factors are retired. For shared Auth, coordinate project-wide settings and changes to shared user factors with its owners before proceeding. [Supabase MFA settings](https://supabase.com/docs/guides/auth/auth-mfa)
- [ ] After staging passes, use the same sequence on the authorized production target. Coordinate a short cutover so the password-only app and old database gates are never served together. If smoke checks fail before factor removal, restore the old release and reverse the policy migration together. Deleted native factors require re-enrollment if MFA is restored later.
- [ ] After the rollout is accepted and its rollback window closes, remove the five account-SMS RPCs and the now-unused `account_mfa_verified()` in a follow-up migration. Remove `private.check_sms_server(text)` and the four `private.account_sms_*` tables after confirming dependencies and applicable retention requirements. Retain historical notice and instructor contact records. Remove the legacy SMS-MFA SQL test when its contract is retired and re-run the access suites against the final schema.
- [ ] Remove the retired authentication SMS secret from `config/schedflow.php`, `.env.example`, and deployment settings. Update `README.md`, `docs/ACCOUNT-SETTINGS.md`, and the current architecture and action-contract references. Date or archive old MFA verification evidence as historical.

## Release acceptance

A fresh email-and-password session works for existing and newly provisioned users and opens the workspace for their assigned role. Users can edit their display name, change passwords with their current password, and sign out. Anonymous and wrong-role access remains restricted. Sign-in uses a single password step. Record local, staging, and production verification separately.

## Local implementation record

The policy regression failed before the migration and passed afterward in isolated PostgreSQL 18 with Supabase Auth fixtures. The same instance passed the policy rollback rehearsal and the old SMS MFA suite under restored policies. The application check used a mocked provider for SMS delivery. Chromium sign-in smoke checks used a local Supabase stub on desktop, tablet, and mobile. The runtime configuration and environment template no longer reference the login SMS secret. Existing deployed environment values and legacy database objects remain available for rollback.

Staging and production checks are pending confirmation of the authorized Supabase target and the affected accounts.
