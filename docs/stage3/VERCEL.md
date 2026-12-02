# Vercel deployment

SchedFlow runs as one container using FrankenPHP. Vercel terminates public HTTPS and the container serves Laravel and the built assets from `public/`. Laravel connects to Supabase Auth and PostgreSQL. The private PostgreSQL schema also holds sessions and cache entries so sign-in, import review, and login rate limiting work across container instances.

## Prepare Supabase

1. Use the Supabase environment approved for the deployed site. For a new database, apply the repository's SQL migrations through [the web runtime migration](../../supabase/migrations/20261202173646_stage3_web_runtime.sql). On a database with earlier SchedFlow migrations, apply only the pending reviewed migrations using the project's Supabase workflow. The three runtime tables have RLS and no browser-role grants. The Laravel database role needs access to the private scheduling schema and runtime tables.
2. Provision an open term and the intended roster through the [Stage 1 setup](../stage1/LOCAL-WORKSPACE.md). Use fictional records for a presentation. Configure the confirmed registrar account and the [faculty Auth bindings](../stage2/LOCAL-WORKSPACE.md). Pin the registrar's Auth UUID with `SCHEDFLOW_REGISTRAR_ID`.
3. In Supabase **Connect**, copy the **Session pooler** settings and the project URL and publishable key. Download the project's database CA certificate from **Database Settings**. In Vercel, enter the full PEM text, including its first and last lines, as the value of `SUPABASE_DB_CA_CERT`. The container writes the CA to temporary storage and sets `PGSSLROOTCERT` at startup. A local Docker setup can continue to mount the CA and set `PGSSLROOTCERT` directly. [Supabase connection guide](https://supabase.com/docs/guides/database/connecting-to-postgres)

## Configure Vercel

Import the release branch or merge it into the configured production branch. Use the **Container** preset, repository root `./`, and default build and output settings. For a protected Preview, select that environment for the variables and use its own Supabase target. For Production, set these variables with the values for that environment. Set a stable Laravel `APP_KEY` and store it and the database password as sensitive values. Replace every example value before deploying.

```dotenv
PORT=8000
APP_NAME="CISC SchedFlow"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-host.vercel.app
ASSET_URL=/
LOG_CHANNEL=stderr

SESSION_DRIVER=database
SESSION_TABLE=scheduling.web_sessions
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
DB_CACHE_TABLE=scheduling.web_cache
DB_CACHE_LOCK_TABLE=scheduling.web_cache_locks

DB_CONNECTION=pgsql
DB_HOST=YOUR_SESSION_POOLER_HOST
DB_PORT=5432
DB_DATABASE=postgres
DB_USERNAME=YOUR_SESSION_POOLER_USERNAME
DB_SSLMODE=verify-full

SUPABASE_URL=https://YOUR_PROJECT_REF.supabase.co
SUPABASE_PUBLISHABLE_KEY=YOUR_PUBLISHABLE_KEY
SCHEDFLOW_REGISTRAR_ID=YOUR_REGISTRAR_AUTH_UUID
SCHEDFLOW_SCHEDULING_ENABLED=true
SCHEDFLOW_FACULTY_ENABLED=true
SCHEDFLOW_TUKI_ENABLED=false
```

Add `APP_KEY`, `DB_PASSWORD`, and `SUPABASE_DB_CA_CERT` as separate rows so you can paste their full values. The app's existing `ASSET_URL=/` setting serves assets on the HTTPS deployment origin. [Vercel Container Runtime](https://vercel.com/docs/functions/runtimes/container) · [Laravel on Vercel](https://vercel.com/kb/guide/laravel-php-with-docker)

The three-role deployment uses the scheduling and transfer services. [Tuki attachment processing](../stage4/README.md) also requires a separately deployed worker and shared private file storage.

## Verify the hosted release

1. Open `/up` and `/explore` on the deployed URL. Sign in as registrar at desktop width. Open **Import / Export**, download a blank template, import a small fictional workbook, review it, and apply it to the draft. Download the draft as editable Excel or CSV and download a timetable as Excel or `.ics`. Check that the guest window still shows the previous release.
2. Approve publication. In a signed-out window, confirm the updated timetable by room and section, and use **Print timetable** to save it as a PDF.
3. In a separate session, sign in as a bound faculty user. Confirm the published teaching schedule and print it. In an eligible term, save teaching preferences and request an assessment for a published class assigned to that faculty account. Verify the request appears in the registrar workspace.

Keep demo uploads below 4 MB to allow for multipart overhead on the default 4.5 MB Vercel Function request limit. Use the [Stage 3 workspace guide](WORKSPACE.md) for supported formats and role access. Imports parse temporary files and keep review rows and receipts in PostgreSQL. [Vercel Function limits](https://vercel.com/docs/functions/limitations#request-body-size)
