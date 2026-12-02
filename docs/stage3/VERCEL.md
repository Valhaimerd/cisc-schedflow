# Vercel deployment

SchedFlow runs as one container using FrankenPHP. Vercel terminates public HTTPS and the container serves Laravel and the built assets from `public/`. Laravel connects to Supabase Auth and PostgreSQL. The container runs in Tokyo (`hnd1`), the same region as the Development database. The private PostgreSQL schema also holds sessions and cache entries so sign-in, import review, and login rate limiting work across container instances.

## Prepare Supabase

1. Use the Supabase environment approved for the deployed site. For a new database, apply the repository's SQL migrations through [the web runtime migration](../../supabase/migrations/20261202175937_stage3_web_runtime.sql). On a database with earlier SchedFlow migrations, apply only the pending reviewed migrations using the project's Supabase workflow. The three runtime tables have RLS and no browser-role grants. The Laravel database role needs access to the private scheduling schema and runtime tables.
2. Provision an open term and the intended roster through the [Stage 1 setup](../stage1/LOCAL-WORKSPACE.md). Use fictional records for a presentation. Configure the confirmed registrar account and the [faculty Auth bindings](../stage2/LOCAL-WORKSPACE.md). Pin the registrar's Auth UUID with `SCHEDFLOW_REGISTRAR_ID`.
3. In Supabase **Connect**, copy the **Session pooler** settings and the project URL and publishable key. Download the project's database CA certificate from **Database Settings**. In Vercel, enter the full PEM text, including its first and last lines, as the value of `SUPABASE_DB_CA_CERT`. The container writes the CA to temporary storage and sets `PGSSLROOTCERT` at startup. A local Docker setup can continue to mount the CA and set `PGSSLROOTCERT` directly. [Supabase connection guide](https://supabase.com/docs/guides/database/connecting-to-postgres)

## Configure Vercel

Import the release branch or merge it into the configured production branch. Use the **Container** preset, repository root `./`, and default build and output settings. For a protected Preview, select that environment for the variables and use its own Supabase target. For Production, set these variables with the values for that environment. Set a stable Laravel `APP_KEY` and store it and the database password as sensitive values. Replace every example value before deploying.

[Copy the Vercel Production environment template](vercel.env.example).

Add `APP_KEY`, `DB_PASSWORD`, and `SUPABASE_DB_CA_CERT` as separate rows so you can paste their full values. For the Development project, the ignored `.env.docker` in the main checkout has the pooler, Auth settings, and registrar UUID used by the local app. The local `compose.override.yaml` points to the CA certificate. Use the existing Vercel `APP_KEY` for subsequent deployments. The app's existing `ASSET_URL=/` setting serves assets on the HTTPS deployment origin. [Vercel Container Runtime](https://vercel.com/docs/functions/runtimes/container) · [Laravel on Vercel](https://vercel.com/kb/guide/laravel-php-with-docker)

Set `SCHEDFLOW_TUKI_ENABLED=true` to give authenticated registrars access to Tuki. For a web-only deployment, set `TUKI_WORKER_AVAILABLE=false`. Card edits, slot checks, section plans and proposal review are available in this mode. [Tuki setup and file review](../stage4/README.md)

## Enable the on-demand Tuki worker

1. Apply the [intake storage migration](../../supabase/migrations/20261202233033_tuki_hosted_intake.sql), the [Supabase worker migration](../../supabase/migrations/20261202233213_tuki_supabase_worker.sql) and the [request signing migration](../../supabase/migrations/20261202233652_tuki_sign_worker_requests.sql) to the approved deployment database. These create the private `tuki-uploads` bucket and two Supabase Cron jobs. The application PostgreSQL role needs read access to Storage object metadata for the retention sweep.
2. In Vercel Production, set `TUKI_ATTACHMENT_STORAGE=supabase`. Save the same project's server-only Supabase secret API key in `TUKI_STORAGE_SECRET_KEY`. Generate two separate random 32-byte secrets. Save the Base64-encoded file encryption key in `TUKI_ATTACHMENT_KEY` and save the scheduler token in `TUKI_WORKER_TOKEN`. Mark all three as sensitive. Keep the file encryption key stable while earlier uploads are retained.
3. In Supabase Vault, set `schedflow_tuki_worker_token` to the same token and `schedflow_tuki_worker_origin` to the Vercel production origin without a trailing slash. The scheduler checks for work every 30 seconds and sends a short-lived signed request only when a job can run. Cleanup checks run every five minutes and invoke Laravel only when data is due for removal. [Supabase Cron](https://supabase.com/docs/guides/cron) · [Supabase API keys](https://supabase.com/docs/guides/getting-started/api-keys)
4. Test both sample files and whole-semester planning in an isolated registrar rehearsal. Check that each job reaches review and that the receipt shows the intended rows. Set `TUKI_WORKER_AVAILABLE=true` on the verified release and redeploy to expose hosted uploads and planning in Tuki. Pause new hosted submissions by setting it back to `false` and redeploying. Leave the scheduler and storage variables in place to finish outstanding jobs and expire existing files.

Vercel accepts attachments up to 4 MiB, leaving room for the multipart envelope. Docker keeps its 8 MiB file limit and private disk. Hosted uploads and jobs use a separate queue scope when the two deployments share a database. [Vercel request limits](https://vercel.com/docs/functions/limitations#request-body-size)

## Verify the hosted release

1. Open `/up` and `/explore` on the deployed URL. Sign in as registrar at desktop width. Open **Import / Export**, download a blank template, import a small fictional workbook, review it, and apply it to the draft. Download the draft as editable Excel or CSV and download a timetable as Excel or `.ics`. Check that the guest window still shows the previous release.
2. Approve publication. In a signed-out window, confirm the updated timetable by room and section, and use **Print timetable** to save it as a PDF.
3. In a separate session, sign in as a bound faculty user. Confirm the published teaching schedule and print it. In an eligible term, save teaching preferences and request an assessment for a published class assigned to that faculty account. Verify the request appears in the registrar workspace.

Keep demo uploads below 4 MB to allow for multipart overhead on the default 4.5 MB Vercel Function request limit. Use the [Stage 3 workspace guide](WORKSPACE.md) for supported formats and role access. Imports parse temporary files and keep review rows and receipts in PostgreSQL. [Vercel Function limits](https://vercel.com/docs/functions/limitations#request-body-size)
