# ITSD 85 deployment and recovery plan

The course deployment uses synthetic records and separate Docker storage. The existing Vercel site and its Supabase project continue to serve the live workspace.

1. Add an independent Compose project for the course demonstration with one public proxy, frontend and API containers, PostgreSQL on a named volume, a local identity service, and Tuki's worker. Bootstrap the current scheduling migrations and fictional roles, then verify both role logins, the public page, versioned health and a private workflow.
2. Run backend lint, Laravel tests and line coverage, frontend lint, tests and the production build in GitHub Actions. Gate the deployment job on both checks. Have a dedicated self-hosted deployment runner rebuild the course stack, preserve its database and check the running commit. Document runner registration, HTTPS and private-repository rules that need the team or school administrator.
3. Back up the synthetic current database, restore into a separate empty database, and compare scheduling records, migrations and integrity. Record the actual outcome.
4. Exercise the mobile offline-retry test in isolation and during the full suite. Record any reproduced failure before changing the application. Report measured coverage and release evidence separately from hosted, administrator or panel work.
