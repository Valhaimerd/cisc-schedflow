# Map-first class scheduler implementation plan

> **Deferred production reference.** Use the current [map workspace](../../WORKSPACE-UI.md) as the design baseline for the live build. Follow the [assistant frontend implementation plan](2026-11-28-class-scheduler-assistant-frontend.md) for active preview work.

> **For future implementation sessions** Use `superpowers:executing-plans` after the production scope is revisited. Use delegation only when authorized under [AGENTS.md](../../../AGENTS.md). Record production evidence in the [pilot record](../../CLASS-SCHEDULE-PILOT.md).

**Goal** Let the registrar verify priority class timetables from other departments, then draft and publish the CISC class schedule from the map.

**Architecture** Retain the Vue map and weekly timetable as the scheduling workspace. Laravel owns staff access, file review, placement, and publication. PostgreSQL stores dated meetings and committed occupancy in a private schema, with approved room schedule data served through Laravel.

**Tech stack** Existing Laravel 13, PHP 8.4+, Inertia 3, Vue 3, TypeScript, Vite, Supabase/PostgreSQL 17 for local tests, PHPUnit, Playwright, and the pinned GSAP and Lenis packages. The lockfiles and local Supabase configuration determine versions at execution.

**Design inputs** [Class scheduler design](../specs/2026-11-28-class-scheduler-design.md) and [priority intake contract](../../CLASS-SCHEDULE-INTAKE.md).

## Global constraints

- Class scheduling is the release scope. Treat Reserved Schedule and exams as follow-on work. Keep fixture mode available for demonstrations with fictional data.
- Start with one CISC term and one priority-schedule issuer. The registrar verifies issuance, calendar, coverage, and mappings before publication. Unknown coverage remains waiting.
- Preserve the existing map geometry, room IDs, and public `/explore` entry point. Carry over term selection, guest Room / Venue and Section viewing, and the registrar's Internal and External placement workflows with faculty views in Schedule Builder. Phones remain viewing-only in portrait and landscape. Keep live editing on desktops and supported wide tablets behind verified staff access. Use reviewed migrations for schema changes and PostgreSQL transactions through Laravel for official writes.
- Store local times using the verified academic calendar and dated intervals using `timestamptz`. Use half-open intervals. Preserve minute precision in the UI and database. The current `Asia/Manila` default is an assumption to verify with the school.
- Keep source files, drafts, and staff data out of public payloads, Git, logs, and offline caches. Use synthetic fixtures in CI. Audit the retained database before adding any migration to the hosted environment.
- Mark progress against executed checks. A checkpoint ends with its implementation, tests, fixture or sample provenance, and run instructions. Use focused commits when branch integration is authorized.

## Code layout

Paths in this section are the intended production structure. Existing prototype code remains the visual reference. Extract shared UI only where the live editor and map both use it.

| Code area | Path and boundary |
| --- | --- |
| Staff identity and access | `app/ClassSchedule/Access/` maps a verified Supabase Auth subject to scoped grants. `app/Http/Controllers/ClassSchedule/` and `routes/class-scheduler.php` serve the staff UI and the projected public read. |
| Calendar and availability | `app/ClassSchedule/Calendar/` expands local weekly rules into dated intervals. `app/ClassSchedule/Availability/` classifies placement against resource coverage and committed claims. |
| Priority inputs | `app/ClassSchedule/Intake/` holds row validation, review, and activation. File adapters are in `Intake/Readers/`. Manual entry and parsers submit candidates through the same review command. |
| CISC planning | `app/ClassSchedule/Planning/` owns the draft and publication commands. The shared commitment checks are used by CISC publishing and priority activation. |
| Workspace UI | `resources/js/pages/ClassScheduler.vue` is the protected editor entry. `resources/js/class-scheduler/` owns its API types, intake and coverage views. The map, room picker, premade card UI, and timetable evolve from `Explore.vue` and `resources/js/explore/`. |
| Persistence and checks | Add a reviewed forward SQL migration under `supabase/migrations/`. Use `tests/class-schedule-database.sql`, `tests/Feature/ClassSchedule/`, `tests/Unit/ClassSchedule/`, `tests/fixtures/class-schedule/`, and `tests/browser/class-scheduler.spec.ts`. |

## Server contracts used by the checkpoints

Use independent IDs for room, faculty, section, and managing department. A meeting identifies one teaching date, one room, an offering where applicable, and collections of assigned instructor and section IDs. Author and publisher identities come from the verified session. Decode and validate transport data in Laravel request classes.

```ts
type ResourceRef = { kind: "room" | "faculty" | "section"; id: string }
type PlacementInput = {
  termId: string
  roomId: string
  offeringId: string
  startsAt: string // ISO 8601 with offset
  endsAt: string
  instructorIds: string[]
  sectionIds: string[]
}
type DraftInput = PlacementInput & {
  weekly?: { from: string; through: string } // inclusive campus-local dates
  expectedVersion?: number // required when updating an existing draft
}
type PlacementResult = {
  state: "available" | "waiting" | "blocked"
  issues: Array<{
    code: "ROOM_BUSY" | "FACULTY_BUSY" | "SECTION_BUSY" | "WAITING_FOR_SOURCE" | "OUTSIDE_POLICY"
    resource?: ResourceRef
    meetingId?: string // when the actor can view the meeting
    message: string
  }>
}
```

The update path supplies the draft ID. A weekly draft derives its weekday and local time from the supplied placement in the term's timezone. The server validates referenced resources against the selected offering, teaching assignments, term, and actor scope. The placement-check endpoint returns HTTP 200 with the verdict for valid inputs. An `available` draft can be published after a fresh check. A `waiting` draft can be saved as tentative. A `blocked` draft save returns 422 with structured issues. Return 422 for invalid data, 403 for missing permission, and 409 for a stale revision or a publication conflict, including coverage that is now waiting. Scope issue messages to fields the actor can view. Publication and source activation use expected revisions and return the previous success for an identical committed retry.

| Endpoint | Contract |
| --- | --- |
| `GET /class-scheduler` and `GET /class-scheduler/week` | Staff workspace and scoped JSON for a term, local Monday in `week_start`, `view=room\|faculty\|section`, and `resource_id`. Return dated meetings, scoped coverage, and the term revision. |
| `POST /class-scheduler/placement-check` | Return a `PlacementResult` for `PlacementInput`. Both drop and keyboard placement use this contract. |
| `GET /class-scheduler/directory`, `GET /class-scheduler/offerings`, `POST /class-scheduler/offerings` | Read the scoped directory, list term offerings, and create a term offering with its participants and required meeting minutes. An unplaced card comes from a teaching assignment in that offering. |
| `POST /class-scheduler/drafts`, `PATCH /class-scheduler/drafts/{draft}` | Save a dated placement or weekly draft with an explicit recurrence and expected version on update. Expand recurring rows using the term calendar and return all proposed occurrences and their issues. A blocked occurrence rejects the proposed draft save. Keep one authoritative draft revision for that ID. |
| `POST /class-scheduler/drafts/{draft}/publish`, `POST /class-scheduler/meetings/{meeting}/withdraw` | Check publisher scope and expected version. Commit or release claims in the same transaction as publication state. Withdrawal takes a reason. |
| `POST /class-scheduler/sources`, `PATCH /class-scheduler/sources/{revision}/review`, `POST /class-scheduler/sources/{revision}/activate` | Attach or register evidence, review rows and scope, and activate the reviewed source against its expected review version and previous active revision. Authorized source detail and file download use `GET /class-scheduler/sources/{revision}` and `GET /class-scheduler/sources/{revision}/file`. |
| `GET /class-scheduler/terms/{term}/coverage`, `PATCH /class-scheduler/terms/{term}/coverage` | Read verified and waiting scopes. Authorized coverage administrators can configure required source windows and explicit exemptions with the expected policy revision. Record an audit reason for changes. |
| `GET /class-schedule/rooms/{room}/week` | Published room timetable for a term and local Monday. Project only approved fields such as room, class title, start, and end. Include instructor or section labels only after approval. |

## Review focus

- A school file omits an expected room/time slice. The slot stays waiting after import unless verified coverage explicitly covers it. Checkpoints 3 and 5.
- A later priority release moves into a published class. Staff see the collision and the previous active source stays authoritative until reconciliation. Checkpoints 3 and 4.
- A source meeting starts at 9:15 AM. Calendar expansion, persisted intervals, and the timetable preserve 9:15 AM. Checkpoints 1, 4, and 5.
- A same-colored grid uses two blocks and one missing label. Stage the two distinct blocks and leave the unlabeled one unresolved. Checkpoint 6.
- Two staff publish overlapping classes from stale tabs. One transaction wins. A retry returns the correct result, and neither transaction exposes private data. Checkpoints 2 and 4.

## Checkpoint 0 — Confirm the pilot inputs and inspect the database

**Files:** Update the [pilot record](../../CLASS-SCHEDULE-PILOT.md) with actual evidence. Read `supabase/config.toml`, the scheduling and map-baseline migrations, `tests/map-baseline-database.sql`, `config/app.php`, and the current [architecture notes](../../ARCHITECTURE.md).

- [ ] Record one target term and issuer, when the issuer releases schedules, the source that counts as official, the registrar/issuer approval boundary, public fields, and a named contact for revisions. Record campus timezone, term dates, holidays and approved exceptions, resource identifiers, and which room/time windows require upstream coverage. Record open school decisions separately from agreed defaults.
- [ ] Obtain one redacted tabular workbook, one painted workbook, and one PDF when those formats are in use. Classify PDF pages as text or image and inventory the real sheets, axes, sample aliases, and whether unmarked cells are authoritative. Use synthetic fixtures while actual layouts are unavailable. The manual source path can be implemented and validated with those fixtures.
- [ ] Inspect isolated PostgreSQL on both a fresh replay and a copy with historical sample records. Identify existing room keys, committed data, cleanup history, grants, available extensions, and database version. Check whether and how any retained data should be migrated forward. Leave the historical migration files unchanged. Hosted assessment starts with read-only target and version verification, then a separately reviewed backup and migration decision.
- [ ] Record the reproduction commands and outputs in the pilot file. Confirm the target term and policies before promoting official data beyond the test environment.

## Checkpoint 1 — Establish dated meetings and database-enforced occupancy

**Files:** Add forward migration `supabase/migrations/20261128090000_class_schedule_foundation.sql` if that timestamp is still available when work starts. Create `app/ClassSchedule/Calendar/ExpandWeeklyMeeting.php`, `tests/Unit/ClassSchedule/ExpandWeeklyMeetingTest.php`, and `tests/class-schedule-database.sql`. Update `config/database.php`, `Dockerfile`, and the setup README for the dedicated PostgreSQL connection and `pdo_pgsql`.

**Interfaces:** `ExpandWeeklyMeeting::expand(WeeklyRule $rule, TermCalendar $calendar): array` returns sorted, dated `MeetingInterval` values. `WeeklyRule` uses ISO weekday, local start/end to the minute, and inclusive effective dates. `TermCalendar` holds timezone, term bounds, and excluded dates.

- [ ] Add failing tests for actual Tuesday dates, an excluded date, 9:15 AM preserved at timezone conversion, one-day recurrence, a reversed interval, and a weekday/date mismatch. Add SQL assertions for overlap on each resource kind, adjacent ranges accepted, unpublished drafts not consuming claims, and blocked access from the former browser roles.
- [ ] Run `php artisan test --compact --filter=ExpandWeeklyMeetingTest` and the SQL tests on isolated PostgreSQL. Confirm the new expectations fail against the starting baseline.
- [ ] Add a private `class_schedule` schema and restrict grants to the application and migration roles. Store departments, buildings, rooms with optional unique map keys, instructors, sections, terms and calendars, offerings, teaching assignments, and meeting revisions. Associate a meeting with instructors and sections using ID relations. Keep legacy tables and grants unchanged. A room-only priority block has a room and time with no offering or participant claims.
- [ ] Implement date expansion and committed resource claims. Store the term revision with the term. Each committed occurrence emits one claim per room, instructor, and section. Use a uniqueness check for one claim per occurrence/resource and a GiST exclusion on resource kind, resource ID, and overlapping time. Verify the existing `btree_gist` extension on the target before depending on it. Apply the exclusion across terms.

```sql
EXCLUDE USING gist (resource_kind WITH =, resource_id WITH =, during WITH &&)
```

- [ ] Re-run the unit and SQL checks on fresh and upgrade fixtures. Use `psql "$env:CLASS_SCHEDULE_TEST_URL" -v ON_ERROR_STOP=1 -f tests/class-schedule-database.sql` on Windows against the isolated database. Run `composer test` for the Laravel baseline. Record which isolated server and role ran each SQL check.
- [ ] Add a reproducible synthetic directory and term fixture under `tests/fixtures/class-schedule/`. Document a reviewed administrative load into the private schema for the pilot's real term and resource IDs. Verify unique codes and map links before intake. This load is separate from timetable activation.

## Checkpoint 2 — Add scoped staff access and safe read boundaries

**Files:** Create `app/ClassSchedule/Access/ScheduleAccess.php`, `app/Http/Controllers/ClassSchedule/SessionController.php`, `app/Http/Middleware/RequireClassScheduleStaff.php`, `routes/class-scheduler.php`, `config/class_schedule.php`, and `tests/Feature/ClassSchedule/AccessTest.php`. Modify `routes/web.php` to load the group. Add the grant tables in a forward SQL migration.

**Interfaces:** `ScheduleAccess::authorize(StaffActor $actor, string $ability, ScheduleScope $scope): void`. The verified actor has a Supabase Auth subject. Grants bind staff abilities to their allowed department or source stream and approved term. Use `schedule_classes`, `review_priority`, `configure_coverage`, and `publish_classes` as the pilot abilities.

- [ ] Add failing tests for anonymous access, a verified user with no grant, a scheduler outside the resource scope, expired or revoked access, and a scoped reviewer who cannot publish. Add a check that `/explore` retains public access and exposes no private source or draft props.
- [ ] Run `php artisan test --compact --filter=AccessTest` and confirm the expected missing protections or routes.
- [ ] Integrate verified Supabase Auth identity with the Laravel staff session and resolve grants on requests. Rotate session identity on sign-in, keep CSRF checks on mutations, and use an application-scoped database connection configured by `CLASS_SCHEDULE_DATABASE_URL`. Keep the private schema outside the Supabase Data API. Put live routes behind `CLASS_SCHEDULE_ENABLED`, disabled by default. Exercise local tests with synthetic users and grants.
- [ ] Re-run access tests, SQL grant checks, and Laravel regression tests. Verify private file reads and draft responses have no-store behavior when introduced. Keep historical route retirement assertions meaningful.

## Checkpoint 3 — Deliver manual and PDF-assisted priority intake

**Files:** Create `app/ClassSchedule/Intake/PriorityReview.php`, `app/ClassSchedule/Intake/ActivatePriorityRevision.php`, `app/ClassSchedule/Availability/CoveragePolicy.php`, `app/ClassSchedule/Availability/EvaluateCoverage.php`, `app/Http/Controllers/ClassSchedule/PrioritySourceController.php`, `app/Http/Controllers/ClassSchedule/CoverageController.php`, `resources/js/class-scheduler/PriorityIntake.vue`, and `tests/Feature/ClassSchedule/PriorityIntakeTest.php`. Add a forward SQL migration for source streams, revisions, staged rows, saved mappings, requirements, verified coverage windows, and audit events.

**Interfaces:** `PriorityReview::update(StaffActor $actor, ReviewRevisionInput $input): ReviewedRevision`. `ActivatePriorityRevision::activate(StaffActor $actor, ActivateRevisionInput $input): ActivationResult`. `ActivateRevisionInput` contains revision ID, expected review version, and expected active revision ID or null. `CoveragePolicy::replace(StaffActor $actor, UpdateCoverageInput $input): CoverageRevision` takes the term, expected policy revision, requirements, and an audit reason. `EvaluateCoverage::evaluate(string $termId, array $resources, MeetingInterval $during): CoverageResult` returns verified or waiting with unmet requirements. Use the source URLs in the [server contracts](#server-contracts-used-by-the-checkpoints).

- [ ] Add failing tests for private PDF upload/download, manual rows with page evidence, a room-only row, an ambiguous resource label, empty-but-unverified coverage, exact retry, equivalent content in a later upload, stale review version, a revision removing coverage, and a replacement blocked by a committed meeting. Confirm the route tests and SQL validations fail at baseline.
- [ ] Add the source review form and private file storage. Persist issuer, scope, dates, reviewer, and each candidate's source reference. Let staff open the PDF beside the form and transcribe the grid. Validate both evidence and canonical rows before enabling activation. Log sanitized state changes.
- [ ] Implement scoped policy edits under the term-row lock and validate coverage evaluation over each proposed interval. Split the timeline at requirement and accepted-coverage boundaries. Each segment needs an explicit exemption or coverage from all required streams. An official revision awaiting conflict resolution leaves its affected coverage waiting.
- [ ] Implement activation under a term-row lock. Compare the expected current version and normalized content. Check the delta and conflicts, swap the old stream's committed claims for the verified replacement, and audit the accepted version in one transaction. On conflict, retain the previous state and record the verified revision as awaiting resolution. Verify full replacement coverage against the prior scope.
- [ ] Run `php artisan test --compact --filter=PriorityIntakeTest` with the supported isolated database and `npm run build`. Confirm the verified manual/PDF path works with an image-only fixture and that an attachment or staged row alone creates zero committed claims.

## Checkpoint 4 — Connect the map to persistent CISC drafts and publication

**Files:** Create `app/ClassSchedule/Availability/CheckPlacement.php`, `app/ClassSchedule/Planning/TeachingAssignments.php`, `app/ClassSchedule/Planning/ClassDrafts.php`, `app/ClassSchedule/Planning/PublishClass.php`, `app/Http/Controllers/ClassSchedule/ClassScheduleController.php`, `app/Http/Controllers/ClassSchedule/PublishedScheduleController.php`, `resources/js/pages/ClassScheduler.vue`, `resources/js/class-scheduler/contracts.ts`, `tests/Feature/ClassSchedule/PublicationTest.php`, `tests/Feature/ClassSchedule/PublicationRaceTest.php`, and `tests/browser/class-scheduler.spec.ts`. Modify `Explore.vue` to link to the editor and share the map canvas. Extend `CardBuilderPanels.vue`, `RoomScheduleEditor.vue`, and `ScheduleWeekGrid.vue` where the existing interaction carries over.

**Interfaces:** `CheckPlacement::check(StaffActor $actor, PlacementInput $input): PlacementResult`. `TeachingAssignments::create(StaffActor $actor, CreateOfferingInput $input): TeachingAssignment`. `ClassDrafts::save(StaffActor $actor, SaveDraftInput $input): DraftVersion`, with the validated `DraftInput` and optional draft ID. `PublishClass::publish(StaffActor $actor, PublishDraftInput $input): PublicationResult`, with all committed meeting IDs. `PublishClass::withdraw(StaffActor $actor, WithdrawMeetingInput $input): void`. Publish/withdraw require IDs, expected version, and a reason for withdrawal. An official edit creates a single-occurrence draft referencing the current published meeting.

- [ ] Add failing tests for the Applied Mathematics overlap, all five cross-department projections, an empty waiting slot saved tentatively, a confirmed overlap rejected, exact adjacency, split meeting durations, a weekly draft skipping an excluded date, and a 9:15 AM block rendered at the correct offset. Assert publishing a weekly draft with one conflicting occurrence commits zero occurrences. For a two-client publication race, let both see the slot free, then submit overlapping committed writes against real PostgreSQL. Assert one accepted result, one 409, and one committed claim per resource.
- [ ] Run the targeted publication tests and Playwright case. Confirm the missing workflow is the reason they fail.
- [ ] Implement teaching assignment creation and server-side draft saving. Expand every weekly draft and return an occurrence preview. Check scope, stale versions, conflict and coverage state under the same term-row lock used by source activation before publishing. Commit the entire validated draft, or replace or withdraw one published occurrence, atomically with its claims. Keep historical rows and recompute affected draft placement state when the active source changes.
- [ ] Connect the desktop map editor to the real week API and the Priority schedules view. Preserve room, floor, and week when returning from intake. Emit identical server calls from drag-and-drop and the placement form. Preserve minute-level positioning using date/time offsets rather than rounding into half-hour rows. Show availability states and source text independently of map and library filters.
- [ ] Connect the public overlay to approved Room / Venue and Section timetable reads when the live scheduler is enabled. Add **Share timetable** links that reopen the selected section and term in the map viewer. Use the [Web Share API](https://developer.mozilla.org/en-US/docs/Web/API/Navigator/share) where supported and offer **Copy link** as a fallback. Verify a guest link to BSIT 1A opens its timetable with PE at the Tennis Yard and only returns approved public fields. Use fixture demonstrations in the prototype environment.
- [ ] Keep GSAP ScrollTrigger and Lenis on the welcome page. Use [GSAP Flip](https://gsap.com/docs/v3/Plugins/Flip/) after a successful timetable swap and [DrawSVG](https://gsap.com/docs/v3/Plugins/DrawSVGPlugin/) for a brief outline of the selected room. Keep map pan and zoom direct, preserve focus and placement feedback, and show the final position or room highlight immediately when reduced motion is enabled.
- [ ] Add [`@axe-core/playwright`](https://playwright.dev/docs/accessibility-testing) checks for the weekly viewer, room editor, and conflict dialogs. Verify phone browsing, wide-tablet editing, keyboard placement, reduced motion, share links, and the copy fallback in the browser. Add an end-to-end replay of withdraw, activate the revised priority timetable, and republish the affected CISC class in a valid slot.
- [ ] Run `npm run lint`, `npm test`, `composer test`, `npm run build`, and `npm run test:browser` with Vite stopped. Run the isolated SQL checks and the labeled concurrent test with the test-only PostgreSQL connection. Record the winning and rejected outcomes without sensitive record or credential data.

## Checkpoint 5 — Add the fixed CSV and tabular Excel adapters

**Files:** Create `app/ClassSchedule/Intake/Readers/CsvScheduleReader.php`, `app/ClassSchedule/Intake/Readers/TabularXlsxScheduleReader.php`, `tests/Unit/ClassSchedule/TableScheduleReaderTest.php`, and synthetic inputs under `tests/fixtures/class-schedule/`. Update `composer.json`, `composer.lock`, Docker extension setup, and intake form only as required by the verified reader choice.

**Interfaces:** Each reader implements `read(UploadedSchedule $file): CandidateReadResult`. The result contains candidate rows and errors with source locations. The intake service resolves resource IDs and validates the normalized dates and intervals through the manual-review contract.

- [ ] Add failing fixtures for an exact CSV/XLSX pair, file type mismatch, wrong sheet, row with delimiters inside a quoted title, unsupported formula, unmatched room alias, duplicate row keys, blank rows, invalid times, and bounds exceeded. Assert identical approved content yields the same active schedule.
- [ ] Run `php artisan test --compact --filter=TableScheduleReaderTest` and confirm the missing reader behavior fails.
- [ ] Parse CSV with native file reading. Use [PhpSpreadsheet](https://phpspreadsheet.readthedocs.io/en/latest/topics/reading-files/) for the verified Excel template. Pin a compatible version through Composer, verify PHP extensions in the Docker builder and runtime, read the named `Schedule` sheet within limits, and reject unsupported scheduling formulas. Stage candidates with exact sheet and row provenance.
- [ ] Re-run unit, review, and Docker checks against the same synthetic rows. Verify a failed adapter preserves the previous active revision and consumes no room time.

## Checkpoint 6 — Support one verified painted layout and rehearse the pilot

**Files:** Once the layout is identified, add `app/ClassSchedule/Intake/Readers/PaintedXlsxScheduleReader.php`, `tests/Unit/ClassSchedule/PaintedScheduleReaderTest.php`, fixtures under `tests/fixtures/class-schedule/`, and profile details in the [pilot record](../../CLASS-SCHEDULE-PILOT.md).

**Interfaces:** `PaintedXlsxScheduleReader::read(UploadedSchedule $file, GridProfile $profile): CandidateReadResult` uses the same normalized output as the fixed readers. The versioned profile fixes sheet selectors, explicit axes, grid extent, room mapping method, and supported block encodings.

- [ ] Record real sample evidence first. Write failing tests for adjacent same-fill blocks, an unlabeled block, a merged region spanning two weekdays, unexpected header order, and a missing or nonstandard time row. Use redacted or synthetic fixture reproductions of confirmed layouts.
- [ ] Run `php artisan test --compact --filter=PaintedScheduleReaderTest` and confirm the adapter still needs implementation.
- [ ] Implement the confirmed profile with bounded PhpSpreadsheet grid inspection. Retain cell fills, merged ranges, and explicit day and time axes. Attach the sheet name and exact cell range to each supported block or unresolved area. Route a novel layout to manual review. Confirm the PDF-assisted form remains usable with the school's actual PDF type. Future extraction or OCR is a separately scoped adapter using the same review workflow.
- [ ] Re-run affected tests. Rehearse one verified priority release, one late correction, and all five cross-department cases with the registrar on an isolated environment. Capture source coverage, screen state, publication, permissions, rejected concurrency, and the CISC scheduler's completion of the week in the app.
- [ ] Rehearse a recoverable backup and forward migration on the approved target shape before requesting production publication access. Record acceptance separately from deployment and enable production access only after the authorized school owner verifies roles, data, and retention.

## Follow-on integrations

- [ ] Offer [iCalendar (`.ics`) downloads](https://www.rfc-editor.org/rfc/rfc5545.html) by section once the approved timetable is published. Export the dated public occurrences with stable event IDs, campus times, and term exceptions. Include exams when Reserved Schedule publication is live. Evaluate the [Google Calendar API](https://developers.google.com/workspace/calendar/api/guides/create-events) if the school wants SchedFlow to update calendars it manages.
- [ ] Pilot [OR-Tools CP-SAT](https://developers.google.com/optimization/scheduling/job_shop) for placement suggestions once the live placement and coverage rules are verified. Hold verified upstream bookings fixed, enforce room, instructor, and section constraints, and leave unverified time windows waiting. Show unplaced cards for registrar review. Run selected suggestions through the current server-side checks before saving a draft or publishing.

## References

- [Laravel 13 transaction behavior](https://laravel.com/docs/13.x/database#database-transactions)
- [PostgreSQL 17 range and exclusion constraints](https://www.postgresql.org/docs/17/rangetypes.html#RANGETYPES-CONSTRAINT)
- [Project baseline SQL checks](../../../tests/map-baseline-database.sql)
