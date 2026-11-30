> **Historical record.** This page describes the earlier workspace. See the [active map-baseline tasks](../../TASKS.md).

# Account settings

Use **Sign in to your account** from the welcome page or `/explore?signin=1` and submit your email and password. The account button in the explorer opens **Account settings**, where you can change your display name and password or sign out. Password changes require the current password, 8–128 characters for the new password, and matching confirmation. Display-name changes affect the account profile. Official instructor names, codes, and roles are managed through [academic setup](ACADEMIC-SETUP.md).

## Sign-in and sessions

Laravel sends credentials to Supabase Auth, rotates its session on sign-in, and stores Supabase tokens on the server. The session guard (`app/Services/AccountSession.php`) validates the authenticated user and queries the Supabase role RPC for protected actions. Password changes verify the current password using an isolated authentication request. The browser uses the [internal action contract](ARCHITECTURE.md#internal-action-contract).

The current app uses email and password while MFA is being deferred for a redesign. See the [product scope](PRODUCT.md#other-planned-work) for the planned replacement and the [archived MFA guide](../2026-11/ACCOUNT-MFA.md) for the former authenticator and login SMS controls.

## Connected project rollout

For a project that used in-app MFA, verify the [forward access-policy migration](../../../supabase/migrations/20261127090000_remove_account_mfa_requirement.sql) on the intended Supabase target before deploying the current app. It removes the MFA gate from the role check and drops the MFA-only restrictive policies, while retaining the underlying role-based RLS. Test existing password-only and previously enrolled accounts on staging, including private access and password changes. Manage native factors and project Auth settings through the authorized rollout procedure.

For rollback before factor removal, restore the previous application release and reapply the role check and five restrictive policy definitions from the [original MFA migration](../../../supabase/migrations/20261112061524_optional_account_mfa.sql), starting at the replacement of `public.has_role`. Preserve any existing `ACCOUNT_SMS_SERVER_SECRET` in the deployment environment during the rollback window. Supabase can require a verified native factor for password changes until that factor is removed. Removing a verified factor ends the affected user's active sessions, so verify a fresh password sign-in and password change afterward. [Supabase password update rules](https://github.com/supabase/auth/blob/master/internal/api/user.go) · [Supabase factor removal](https://supabase.com/docs/reference/javascript/auth-admin-deletefactor)

The migration file records the intended policy change. [Development status](DEVELOPMENT-STATUS.md#verification) tracks local results and live rollout evidence separately.
