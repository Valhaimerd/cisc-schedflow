# Stage 1 local workspace

Stage 1 uses the existing map and scheduling panels. The workspace reads and writes PostgreSQL through Laravel when `SCHEDFLOW_SCHEDULING_ENABLED=true`. The default `false` keeps the prototype available. Faculty requirements remain a prototype in both modes.

In the live workspace, the **View Mode / Editor Mode** switch is available to the signed-in registrar on supported screen sizes. Other visitors can open the map and published timetable directly. The registrar signs in through **Log in**.

## Local setup

1. Point Laravel's PostgreSQL connection to an isolated local database. Use the runtime built from the project Dockerfile if the local PHP installation lacks `pdo_pgsql`. Apply the reviewed files in `supabase/migrations/` in version order using the local Supabase migration workflow. These are SQL migrations managed separately from Laravel's migration runner.
2. Enable `SCHEDFLOW_SCHEDULING_ENABLED` in the local application environment, then run `php artisan schedule:ensure-terms`. The deployment scheduler can run the same provisioning daily. The authenticated term picker includes all three terms of the next academic year. Repeat provisioning keeps existing term IDs, records, and confirmed dates.
3. To test registrar access, set `SUPABASE_URL` and `SUPABASE_PUBLISHABLE_KEY` for the isolated Auth provider. Laravel accepts the verified account `registrar1@cisc.schedflow`. `SCHEDFLOW_REGISTRAR_ID` can additionally pin its Auth UUID. Keep credentials and the deployment application key in local or service settings.
4. Run `php artisan schedule:seed <manifest>` to confirm dates and load the active instructor roster. Each item in `terms` contains `year`, `semester` (1, 2, or 3), `startsOn`, `endsOn`, `earlyCloseOn`, and `faculty`. Faculty records carry `id`, `name`, `cisc`, and `active`. Each term can also supply `nonTeachingDates`. Date values use `YYYY-MM-DD`. Omitting a faculty record leaves its existing status unchanged. Set `active` to `false` to retire an assignment. Use synthetic data for a local rehearsal.

## Stored records

The private `scheduling` schema holds terms, calendar exceptions, faculty rosters, effective subject revisions, working drafts, and public release snapshots. The working draft stores class and assessment cards, placements, suspensions, locks, and section settings as one JSONB record per term. Laravel reads the stored revision under a transaction lock, validates the whole proposed update, then saves the new draft and increments the revision together. This keeps related lecture, lab, and placement changes atomic with the current editor data model.

The server uses the existing curriculum and section defaults exported from the checked-in catalog with `node scripts/export-schedule-catalog.mjs`. The same defaults apply in each term. Section adjustments and headcounts belong to the selected term. Subject definition changes take effect from the edited term forward. Working cards, placements, and faculty assignments start empty in a newly provisioned term.

The public endpoints are `GET /schedules/terms` and `GET /schedules/terms/{term}/weekly`. Weekly Schedule reads the snapshot with the latest approved working revision for the term. The optional assessment `week` starts on a Monday. Public rows carry subject or event, section, venue, and meeting time. An unreleased term has an empty timetable.

The protected editor endpoints are `GET /schedules/terms/{term}/editor` and `POST /schedules/terms/{term}/commands`. Schedule Builder sends each place, move, swap, or unplace to the command endpoint immediately. The successful response carries the saved data and its revision. Reserved Schedule derives available subjects and sections from fully placed class cards with an active instructor in the selected term. The same term's class and assessment placements share conflict validation. A dated class suspension affects that occurrence.

## Registrar review and approval

1. Sign in as `registrar1@cisc.schedflow` and use the term UUID from `GET /schedules/terms`. Call `GET /schedules/terms/{term}/release` in the same authenticated session to review the exact `revision`, its candidate `entries`, the `unplacedCards` count, and any `blockers`.
2. Approve that revision with `POST /schedules/terms/{term}/release`, the same session and Laravel CSRF token, and JSON such as `{"expectedRevision":12}`. Send `Accept: application/json`. The first approval returns `201` and the release ID. Repeating approval of the same current revision returns `200` and the same ID. A newer saved revision requires a fresh review (`409`). Resolve validation blockers shown in the review before trying again (`422`).
3. Check the public class and assessment views. The approved snapshot records the authenticated registrar's ID and approval time. Later editor autosaves are private until the registrar approves a new revision. **Finalize** closes editing, and the registrar can still approve a frozen revision. For the pilot, confirm whether CISC requires a proctor for every released assessment. The current release check validates any assigned internal proctor and allows an unassigned proctor.

## Local verification

The full migration chain passed on empty PostgreSQL 17 and a legacy-shaped upgrade database. An isolated browser run with PostgreSQL, a local Auth stub, and synthetic data verified the next-year term picker, saved Class Builder section settings, internal and off-site class placement, and assessment creation and dated placement. It also verified the external lock, a stale revision rejection, invalid assessment pairing, a dated conflict and suspension, and the published timetable on a phone. The hosted account and database are outside this verification.

The release rehearsal used the verified local registrar session to approve a class timetable and its dated assessment. Moving an off-site block in Schedule Builder saved a new revision immediately. Guests saw the previous timetable until the registrar approved the correction. Stale approval, an invalid teaching source, and an injected database write failure all preserved the prior release.

## Supabase development pilot

The development project has the four additive Stage 1 migrations. Laravel connected over verified TLS and loaded AY 2026–2027 First semester with the repository's August through December planning window and 12 default BSIT sections. Six existing faculty accounts are linked to fictional names in the pilot roster. Their sample assignments use the same editor as other terms. The migration verification counted all 33 legacy bookings and found the scheduling schema inaccessible to browser database roles.

The official Compose app at `http://127.0.0.1:8080` uses the development project. Its credentials are in the ignored `.env.docker` file. The machine-local `compose.override.yaml` mounts the Supabase CA read-only. Use `docker compose up --build --detach --wait app` from the repository root to rebuild it. The registrar rehearsal used the separate Docker workspace at `http://127.0.0.1:8116`.

The registrar approved revision 3 with a sample IT 95 class and quiz for BSIT 3A in CISC Room 3. A class placement edit saved to the draft immediately. The intended Monday 10:00 AM–1:00 PM time was saved and read back through the registrar command endpoint as revision 6. A signed-out guest on port 8080 still saw Monday 9:00 AM–noon until the registrar approved revision 6. After approval, the guest saw the corrected class and the quiz on December 2, 2026, from 10:00–11:00 AM. Supabase retained both release snapshots and all 33 legacy bookings.

## Rollout work

- Collect the approved pilot calendar and active roster in a private seed manifest. Record actual sections and optional headcounts in Class Builder, and confirm the external venue labels and commitments for that term.
- Confirm the production target and verify the legacy backup before applying the reviewed cutover migrations. Track the approved term, revision, and result without committing school records or credentials.
