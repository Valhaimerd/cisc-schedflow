> **Archived history.** This describes the former in-app MFA workflow and the gates used by older Supabase targets. For the current account and notice workflow, see [Account Settings](../pre-map-baseline/ACCOUNT-SETTINGS.md).

# Account settings and optional MFA

Use **Sign in to your account** from the welcome page or `/explore?signin=1`. Open **Account settings** from the circular profile button to manage your display name, password, verification methods, or sign out. Password changes require the current password, at least eight characters for the new password, and matching confirmation. Sign-in email, official instructor name and code, and roles remain administrator-managed. See [academic setup](../pre-map-baseline/ACADEMIC-SETUP.md).

## Verification methods

MFA is optional for all roles. An enrolled account verifies one enabled method before private workspace access. Public published schedules remain available.

- **Authenticator app.** Scan the QR code or use the manual setup key, then submit a six-digit code. The factor becomes active after verification. Starting enrollment again replaces unfinished setup. Users with multiple verified factors may select one.
- **SMS.** Choose **Send login code** on a later sign-in, or enter a phone number and verify the enrollment code in settings. International formats and Philippine numbers beginning with `09` or `63` are supported. Users with both methods may select either.
- **Recovery.** Contact the administrator if a verification method is lost. Self-service recovery codes and email password reset are pending.

An SMS code expires after five minutes, allows up to five failed attempts, and becomes invalid after use or resend. A resend requires 60 seconds. The limit is ten requests per account per UTC day, including provider failures. Each challenge belongs to the requesting account and Supabase session ID. A delivered pending challenge can resume on refresh. Verified SMS access lasts up to 12 hours within its sign-in session. Disabling SMS or changing the verified number invalidates existing SMS verifications.

## Server configuration

In Laravel's `.env` or server configuration, the integration used an SMS provider credential and a cryptographically random `ACCOUNT_SMS_SERVER_SECRET` derived from at least 32 random bytes. The deployment provisioned the secret's SHA-256 hex digest in `private.account_sms_config.secret_hash`. The credential and secret were stored on the server.

The former integration configured schedule notice delivery separately from account codes, and notices included a public HTTPS schedule link. The app recorded provider acceptance as a queued message.

## Server and database contract

The former Laravel session guard checked `account_mfa_verified` and role access. The [historical MFA migrations](../../../supabase/migrations/) added restrictive policies to private data and extended the role check to recognize verified SMS sessions. Supabase Auth issued AAL2 after verified TOTP. SMS authorized the application's private workspace through its own session-bound database checks.

The `app/Http/Controllers/SmsController.php` uses PHP `random_int` for six-digit codes and binds an HMAC-SHA256 hash to the user and challenge ID. Browser responses expose a challenge ID and masked destination and keep the provider credential, code hash, and full destination server-side.

| Supabase RPC | Server behavior |
| --- | --- |
| `start_account_sms` | Starts a session-bound challenge. Handles cooldown, daily limit, verify-first, and disabled states. |
| `account_sms_delivery` | Marks a challenge delivered for verification after provider acceptance. |
| `verify_account_sms` | Checks the submitted hash for the current session. Wrong and expired codes return failure outcomes, so attempt counter updates can commit. |
| `disable_account_sms` | Removes the enabled SMS method and invalidates its verifications for the account. |
| `account_sms_status` | Returns the current account's SMS status, masked destination, and eligible pending challenge. |

Challenge mutation RPCs require the authenticated account/session and the server secret. Settings mutations require verification when MFA is enabled. See [browser action routes](../pre-map-baseline/ARCHITECTURE.md#internal-action-contract).

The `tests/sms-mfa-database.sql` exercises the credential, delivery gate, session binding, lockouts, expiry, limits, single-use verification, and disabling inside a rolled-back transaction. It sends no SMS. See [current verification](../pre-map-baseline/DEVELOPMENT-STATUS.md#verification) and [earlier live MFA evidence](DEVELOPMENT-STATUS.md#account-and-mfa-evidence-from-12-november-2026).
