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

The server uses the curriculum and section defaults exported from the checked-in catalog with `node scripts/export-schedule-catalog.mjs`. Section adjustments and headcounts belong to the selected term. Subject definition changes take effect from the edited term forward. First and second semesters start with unassigned standard class drafts in **Loaded Faculty Cards**. Their venue defaults to **Internal** and placement starts empty. Set `SCHEDFLOW_STANDARD_CARDS=false` in a local fixture to skip automatic provisioning. [Standard class cards](FUNCTIONAL-SPEC.md#standard-class-cards)

The public timetable uses `GET /schedules/terms` and `GET /schedules/terms/{term}/weekly?mode=all`. The bundled response includes Class Schedule and Reserved Schedule from the same release. Existing `mode=schedule` and `mode=exam` reads are supported. The optional assessment `week` starts on a Monday and requires `mode=exam`. Public rows carry subject or event, section, venue, and meeting time. An unreleased term has an empty timetable.

`GET /schedules/terms/{term}/versions` returns the public release identity and availability. A verified registrar also receives the working revision and current term flags. The visible workspace checks the active term at most once per minute during normal browsing, including when returning after that interval. It loads a full snapshot when the version changes. The selected term’s published rows and registrar draft are held separately in page memory. Logout and session expiry clear private data. These endpoints retain `Cache-Control: private, no-store`.

The protected editor endpoints are `GET /schedules/terms/{term}/editor` and `POST /schedules/terms/{term}/commands`. Schedule Builder shows placement changes immediately and saves the draft when the registrar closes it. This applies to Class Schedule and Reserved Schedule in Internal and External. Class Builder saves section and program changes on close. Closing either builder without changes, including when edits have been reversed, sends no save. The dialog displays a centered **Saving…** card during the save. A failed save keeps the builder open with the pending changes. The guest timetable continues to use the approved publication.

A single change uses its existing command. A mixed edit uses `action: "schedule-builder"` with `input.changes`, an ordered list of `{ action, input }` commands limited to `schedule`, `suspension`, `lock`, and `external-lock`. The request uses the original `expectedRevision`. All changes share one transaction and one resulting draft revision. A rejected or stale request writes none of them. A successful response returns the saved draft and its revision.

Reserved Schedule derives available subjects and sections from fully placed class cards with an active instructor in the selected term. Assessments can use recurring class slots on valid dates in the confirmed semester. Each timetable checks conflicts among its own bookings.

To remove a class with linked assessments, unplace and remove the assessment cards, then unplace every meeting for the class and its lab groups. Remove the class from Loaded Faculty Cards after saving those placement changes. A linked assessment may keep an alternative fully placed class for the same section, subject component, and instructor. Existing assessments with a missing class stay visible and can be repaired by restoring the matching class or by unplacing and removing the assessment. The editor rejects changes that would break an existing link with `422`.

Class Builder protects programs and sections referenced by built cards or bookings in the selected term. Custom subject deletion and removal of its lab component also check later term drafts, since subject changes take effect from the selected term onward.

## Registrar review and approval

1. Sign in as `registrar1@cisc.schedflow`, select the term in Editor Mode, and click **Publish** beside **Finalize**. The status at the top shows whether publishing can proceed and lists any server blockers. Guest changes are grouped by timetable with removals first. Changed bookings compare **Currently public** and **After publishing**. Unplaced cards appear under **Stays private**. **Cancel** closes the review and keeps the draft.
2. **Confirm publish** approves the reviewed revision for both Class Schedule and Reserved Schedule. A newer revision can be published even when its guest timetable stays the same. The release records the registrar and approval time. If the draft changes during review, check the refreshed comparison and confirm again. **Finalize** closes editing, and the registrar can still publish the frozen revision.
3. **Clear edits** requires a separate confirmation. It restores the most recently published private checkpoint for the selected term’s cards, placements, and suspensions. The server revalidates the checkpoint against current records and honors schedule locks. Catalog, headcounts, term settings, and the public timetable stay in place. Releases created before the checkpoint migration still appear in the guest timetable. Publish a newer revision to enable clearing for that term.

The registrar-only `GET /schedules/terms/{term}/release` response includes the candidate `revision`, `entries`, `unplacedCards`, and `blockers`, plus the `published` revision, `changes` with `before` and `after` meeting details, and the clear-edits flags. `POST /schedules/terms/{term}/release` accepts `{"expectedRevision":12}` and the Laravel CSRF token. First approval returns `201`. Repeating approval of the same current revision returns `200` with the same release ID. A stale revision returns `409`. Release blockers return `422`. The editor’s `clear-unpublished` command also requires `input.publishedReleaseId` so concurrent publications cannot change the checkpoint between review and confirmation.

Guests read the latest approved release. The private checkpoint is written with the release and excluded from guest responses. The current release check validates any assigned internal proctor and allows an unassigned proctor.

## Local verification

The full migration chain passed on empty PostgreSQL 17 and a legacy-shaped upgrade database. An isolated browser run with PostgreSQL, a local Auth stub, and synthetic data verified the next-year term picker, saved Class Builder section settings, internal and off-site class placement, and assessment creation and dated placement. It also verified the external lock, a stale revision rejection, invalid assessment pairing, a dated conflict and suspension, and the published timetable on a phone. The hosted account and database are outside this verification.

The release rehearsal used the verified local registrar session to approve a class timetable and its dated assessment. Moving an off-site block in Schedule Builder saved a new revision immediately. Guests saw the previous timetable until the registrar approved the correction. Stale approval, an invalid teaching source, and an injected database write failure all preserved the prior release.

## Supabase development pilot

The development project has the Stage 1 migrations for terms, releases, drafts, registrar approval, and release checkpoints. Laravel connected over verified TLS and loaded AY 2026–2027 First semester with the repository's August through December planning window and 12 default BSIT sections. Six existing faculty accounts are linked to fictional names in the pilot roster. Their sample assignments use the same editor as other terms. The migration verification counted all 33 legacy bookings and found the scheduling schema inaccessible to browser database roles.

The official Compose app at `http://127.0.0.1:8080` uses the development project. Its credentials are in the ignored `.env.docker` file. The machine-local `compose.override.yaml` mounts the Supabase CA read-only. Use `docker compose up --build --detach --wait app` from the repository root to rebuild it. The registrar rehearsal used the separate Docker workspace at `http://127.0.0.1:8116`.

The registrar approved revision 3 with a sample IT 95 class and quiz for BSIT 3A in CISC Room 3. A class placement edit saved to the draft immediately. The intended Monday 10:00 AM–1:00 PM time was saved and read back through the registrar command endpoint as revision 6. A signed-out guest on port 8080 still saw Monday 9:00 AM–noon until the registrar approved revision 6. After approval, the guest saw the corrected class and the quiz on December 2, 2026, from 10:00–11:00 AM. Supabase retained both release snapshots and all 33 legacy bookings.

The Development draft later lost the class while the quiz remained placed. Revision 13 restored the original IT 95 class card and Monday meeting using the approved release and the quiz's active instructor. Laravel rejected removal of the placed class, unplacement while the quiz exists, and removal of an already unplaced source while the quiz exists. The restored draft passed release review and the guest timetable still served approved revision 6.

The in-app rehearsal moved IT 95 to Monday 10:30 AM–1:30 PM and saved draft revision 14. The guest timetable still showed 10:00 AM–1:00 PM until the registrar selected **Confirm publish**. The guest class then moved to 10:30 AM and its quiz kept the December 2 slot. **Clear edits** restored that published placement after another draft move without creating a release. The registrar republished the original Monday 10:00 AM–1:00 PM placement as revision 17 and verified both the class and quiz through the guest endpoints.

## Rollout work

- Collect the approved pilot calendar and active roster in a private seed manifest. Record actual sections and optional headcounts in Class Builder, and confirm the external venue labels and commitments for that term.
- Confirm the production target and verify the legacy backup before applying the reviewed cutover migrations. Track the approved term, revision, and result without committing school records or credentials.
