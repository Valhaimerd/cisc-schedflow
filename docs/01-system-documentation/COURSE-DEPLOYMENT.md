# Course deployment, CI and recovery

The course stack runs the SchedFlow application, public API and Tuki worker against local PostgreSQL. The two sign-ins below are public demo credentials. Use fictional timetables in this environment. The existing Vercel deployment uses the application's configured Supabase identity and database services.

## Start the demonstration

Install Docker with Compose v2 and run the following from the repository root. The first build needs internet access to fetch images and locked dependencies.

```sh
docker compose -f compose.course.yaml up -d --build --wait
```

The local build marker defaults to `development`. To rehearse release stamping on a clean checkout, export `APP_VERSION=$(git rev-parse HEAD)` in Bash or set `$env:APP_VERSION = git rev-parse HEAD` in PowerShell before starting Compose. The deployment workflow supplies its checked-out SHA automatically.

Open the [building map](http://127.0.0.1:8185/explore), [interactive API reference](http://127.0.0.1:8185/api/docs) or [database health](http://127.0.0.1:8185/api/health). Choose First semester AY 2026–2027 for the supplied PDF and TXT samples. The seeded public release has a Tuesday class assigned to Bea Demo. The private draft has that class assigned to Ari Demo and awaiting placement.

| Session | Sign-in | Password |
| --- | --- | --- |
| Guest | Open the map | None |
| Registrar | `registrar1@cisc.schedflow` | `Course-Registrar-85` |
| Faculty | `faculty1@cisc.schedflow` | `Course-Faculty-85` |

The proxy binds loopback port 8185. It forwards `/api/*`, workspace data requests and health to Laravel. A separate frontend container serves Vite assets and delegates dynamic Inertia pages to Laravel. PostgreSQL, the two-account identity fixture and the worker are reachable on the internal Docker network. The application uses the existing session, CSRF, draft-authorization, proposal and publication logic. The course identity service accepts the password-grant request used by SchedFlow. It has no account administration or real Supabase tokens.

Compose generates database passwords and the Laravel encryption key on first startup. It keeps them in separate named volumes. The migration service applies each Stage 1–4 and Tuki scheduling migration once and checks its digest on the next run. In plain PostgreSQL the hosted storage/cron migrations detect that Supabase infrastructure is absent and exit normally. The seed service initializes the fictional fixture. API and worker share a named private-upload volume. Gemini is disabled in the course stack, and the worker processes the fixtures locally. The team's ordinary `docker compose up` command still starts its existing configuration. [Compose startup order](https://docs.docker.com/compose/how-tos/startup-order/)

```sh
docker compose -f compose.course.yaml ps --all
docker compose -f compose.course.yaml logs --tail 50 worker
docker compose -f compose.course.yaml stop
docker compose -f compose.course.yaml up -d --wait
```

For a parallel instance, set `COURSE_PORT` and `COURSE_PUBLIC_URL` to a different loopback port, then include `-p schedflow-course-proof` in each command for that instance. Each project has its own database, secrets and private originals.

## Automated checks and deployment

Pull requests to `main` run the GitHub Actions jobs `backend` and `frontend`. The backend lints PHP, runs PHPUnit, checks at least 60% executable-line coverage under `app/`, uploads Clover XML and boots the Compose stack for PostgreSQL-backed role and restore checks. The frontend lints, runs Node tests, typechecks and builds the application, then runs the desktop and mobile Playwright suite. Configure the two exact job names as required status checks under the repository's branch rule when the account supports it. [Workflow source](../../.github/workflows/ci-cd.yml)

On `main` the workflow waits for both jobs. It checks that the Git-connected Vercel production health endpoint reports the pushed SHA and a working database. Enable Vercel system environment variables so `VERCEL_GIT_COMMIT_SHA` is available at runtime. The separate course deployment job rebuilds the full Compose stack on the dedicated deploy runner and checks the public HTTPS health endpoint for that same SHA. A skipped deployment job means the course runner has not been enabled.

To activate the self-hosted course deployment on an approved machine:

1. Install Docker Engine and Compose v2, Git, Bash, curl and jq on an always-on Linux machine with room for the images and volumes. Use a separate machine or VM for the course deployment.
2. Have the repository administrator register a self-hosted Linux runner in **Settings → Actions → Runners**, add the label `deploy`, install its service and grant that runner access to Docker. Keep the generated registration token in the runner setup session. [GitHub runner registration](https://docs.github.com/en/actions/how-tos/manage-runners/self-hosted-runners/add-runners)
3. Configure the team's HTTPS reverse proxy or tunnel to reach `http://127.0.0.1:8185` on that host. Set the repository Actions variable `COURSE_PUBLIC_URL` to that stable HTTPS origin and `COURSE_DEPLOY_ENABLED` to `true`. The runner deploys only the main branch and sets secure session cookies. Keep the public demo isolated from live accounts, networks and records.
4. After a reviewed merge, open the workflow run, the HTTPS map and `/api/health`. Record the run URL, commit, response, public demo URL and both role checks for D7. Redeploy a previous known-good commit through a reviewed revert. Changes to database structure require compatible migrations or a verified restore.

## Rehearse and retain a backup

Run the following against the course project. It exports one repeatable-read snapshot, creates a custom PostgreSQL archive, restores it into a separate empty database in the same cluster and compares row counts and sorted row digests for every table in the scheduling, identity and migration schemas. Concurrent writes after the snapshot do not change the expected results. The drill removes its own scratch database and temporary archive. [PostgreSQL logical backup](https://www.postgresql.org/docs/17/app-pgdump.html)

```sh
docker compose -f compose.course.yaml run --rm --no-deps --entrypoint sh migrate /course/restore-test.sh
```

To retain the verified archive, create a private directory outside the repository and mount it at `/backup`. Substitute the absolute path to that directory. The command prints its generated filename and SHA-256.

```sh
docker compose -f compose.course.yaml run --rm --no-deps --volume "/absolute/private/backup-directory:/backup" --entrypoint sh migrate /course/restore-test.sh
```

The SQL archive contains assignments, releases, document metadata and sessions. For whole-host recovery also preserve the `originals`, `app-secrets` and `db-admin` volumes in restricted, encrypted backup storage. Quiesce API and worker for a coordinated filesystem/database backup when retaining uploaded files. The drill verifies SQL records only. Restore files and encryption keys to their corresponding volumes on a separate host, create the same roles, restore the database with `pg_restore --exit-on-error --single-transaction`, and verify sign-in, published timetable, and private file review there before changing traffic.

## Repeat the application rehearsal

Install the locked Node dependencies with `npm ci` and start the course stack. The smoke test verifies the public map, real API documentation assets, database health, both sign-ins and draft authorization. On a fresh December 2026 fixture, `--imports` adds two private chats, uploads the supplied files, waits for the real worker and checks the three review rows for each file. The test checks that the draft cards and the public release still match the state before either upload.

```sh
node tests/rehearsal/course-smoke.mjs
node tests/rehearsal/course-smoke.mjs --imports
```

Use `COURSE_TEST_URL` for a second loopback port and `APP_VERSION` when testing a tagged image. The packaged files name first semester AY 2026–2027. The PHP feature tests pin the scenario date and cover proposal approval, rejection, retry and closed-term rules throughout the year. [Verification record](COURSE-VERIFICATION.md)
