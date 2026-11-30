# Stage 1 local workspace

Stage 1 uses the existing map and scheduling panels. The workspace reads and writes PostgreSQL through Laravel when `SCHEDFLOW_SCHEDULING_ENABLED=true`. The default `false` keeps the prototype available. Faculty requirements remain a prototype in both modes.

## Local setup

1. Point Laravel's PostgreSQL connection to an isolated local database. Use the runtime built from the project Dockerfile if the local PHP installation lacks `pdo_pgsql`. Apply the reviewed files in `supabase/migrations/` in version order using the local Supabase migration workflow. These are SQL migrations managed separately from Laravel's migration runner.
2. Enable `SCHEDFLOW_SCHEDULING_ENABLED` in the local application environment, then run `php artisan schedule:ensure-terms`. The deployment scheduler can run the same provisioning daily. The authenticated term picker includes all three terms of the next academic year. Repeat provisioning keeps existing term IDs, records, and confirmed dates.
3. To test registrar access, set `SUPABASE_URL` and `SUPABASE_PUBLISHABLE_KEY` for the isolated Auth provider. Laravel accepts the verified account `registrar1@cisc.schedflow`. `SCHEDFLOW_REGISTRAR_ID` can additionally pin its Auth UUID. Keep credentials and the deployment application key in local or service settings.
4. Run `php artisan schedule:seed <manifest>` to confirm dates and load the active instructor roster. Each item in `terms` contains `year`, `semester` (1, 2, or 3), `startsOn`, `endsOn`, `earlyCloseOn`, and `faculty`. Faculty records carry `id`, `name`, `cisc`, and `active`. Each term can also supply `nonTeachingDates`. Date values use `YYYY-MM-DD`. Omitting a faculty record leaves its existing status unchanged. Set `active` to `false` to retire an assignment. Use synthetic data for a local rehearsal.

## Stored records

The private `scheduling` schema holds terms, calendar exceptions, faculty rosters, effective subject revisions, working drafts, and public release snapshots. The working draft stores class and assessment cards, placements, suspensions, locks, and section settings as one JSONB record per term. Laravel reads the stored revision under a transaction lock, validates the whole proposed update, then saves the new draft and increments the revision together. This keeps related lecture, lab, and placement changes atomic with the current editor data model.

The server uses the existing curriculum and section defaults exported from the checked-in catalog with `node scripts/export-schedule-catalog.mjs`. The same defaults apply in each term. Section adjustments and headcounts belong to the selected term. Subject definition changes take effect from the edited term forward. Working cards, placements, and faculty assignments start empty in a newly provisioned term.

The public endpoints are `GET /schedules/terms` and `GET /schedules/terms/{term}/weekly`. Weekly Schedule reads the latest published snapshot for the term. The optional assessment `week` starts on a Monday. Public rows carry subject or event, section, venue, and meeting time. An unreleased term has an empty timetable. During local tests a synthetic release can exercise this path.

The protected editor endpoints are `GET /schedules/terms/{term}/editor` and `POST /schedules/terms/{term}/commands`. Commands include the expected revision. Reserved Schedule derives available subjects and sections from fully placed class cards with an active instructor in the selected term. The same term's class and assessment placements share conflict validation. A dated class suspension affects that occurrence.

## Local verification

The full migration chain passed on empty PostgreSQL 17 and a legacy-shaped upgrade database. An isolated browser run with PostgreSQL, a local Auth stub, and synthetic data verified the next-year term picker, saved Class Builder section settings, internal and off-site class placement, and assessment creation and dated placement. It also verified the external lock, a stale revision rejection, invalid assessment pairing, a dated conflict and suspension, and the published timetable on a phone. The hosted account and database are outside this verification.

## Rollout work

- Confirm the campus calendar, active faculty, sections, and external data for the first operational term.
- Confirm who can approve publication and how they do it. The current release reader has no publication action. The existing **Finalize** control closes editing.
- Keep hosted migration application, Auth verification, and publication rehearsal as separate deployment steps after the target environment and school data are confirmed.
