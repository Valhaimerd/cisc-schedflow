# Stage 1 implementation plan

**Status** This is the planning record. See the [local workspace](LOCAL-WORKSPACE.md) for the implemented contracts and remaining rollout work. The [functional specification](FUNCTIONAL-SPEC.md) and [data and release design](DATA-AND-RELEASE.md) describe the full Stage 1 target.

**Goal** Run the reviewed map and both scheduling workflows on real, term-scoped data and expose the approved timetable to guests.

**Architecture** Reuse the current Inertia/Vue workspace and map. Keep authorization, rules, and writes in Laravel and PostgreSQL. Stop using the prototype term store as the live source when the corresponding workflow switches to server reads and writes.

**Stack** Existing Laravel, PHP, Vue, TypeScript, Vite, Supabase PostgreSQL, PHPUnit, and Playwright. Follow the repository’s pinned versions.

## Implementation boundaries

- Keep the existing map and components. Split the overloaded `Explore.vue` scheduling state at the read and write boundary. Keep view selection, drag, focus, and editor drafts in Vue. Assemble pure display projections in the adapter. Keep confirmed data and permissions in Laravel. [Code evidence](CODE-AND-DATABASE-AUDIT.md#what-the-prototype-proves)
- Keep `ClassCatalog`, `AssessmentCatalog`, and `Placements` separate by responsibility. Use a single server resolver per ruleset and one transaction boundary for overlap checks and writes. The public reader uses its own projection. Fixture modules serve only explicit development fixtures and labeled requirement panels.
- Preserve the current buttons, fields, and panel flow. Reuse existing error and pending states for asynchronous saves. Confirm the release trigger before adding an entry point. Use the Supabase connector and local CLI for development and verification. The shipped application has no MCP dependency and requires `pdo_pgsql` in its runtime.

## Shared contracts

The following paths and interfaces are proposed implementation targets. Server responses use stable IDs. Use the existing `schedule` and `exam` mode values at the UI boundary.

| Interface | Result and caller |
| --- | --- |
| `GET /schedules/terms` | Public-safe `TermSummary[]` with ID, year, semester, dates, closure state, and visibility of a release. The viewer uses the server’s campus date and public term choices. The protected workspace supplies the editor’s additional choices. |
| `GET /schedules/terms/{term}/weekly` | Accept `mode=schedule` or `mode=exam` with an optional ISO Monday `week` for assessments. Return `PublishedWeek` with term ID, release ID or null, public meeting rows, picker options, and the latest released assessment week by scope when applicable. A valid unreleased term returns an empty projection. |
| `GET /schedules/terms/{term}/editor` | Return `EditorTerm` with selected term and revision, locks, permitted catalog, cards, placements, suspensions, and assessment eligibility after Task 7. The response includes only the requested term’s working records. |
| `POST /schedules/terms/{term}/commands` | Require `{ expectedRevision, action, input }`. Use a fixed action list and validate input by action. Success returns the updated `EditorTerm`. Obsolete revision returns `409` with current revision. A business rejection returns `422` with code, message, and authorized blocker details. Use `401` for expired or absent staff sessions and `403` for missing grants. |
| `POST /schedules/session`, `DELETE /schedules/session` | Create and end the named registrar’s Laravel session. The existing account dialog uses this flow. |

Define the browser types and shared read/write adapter in `resources/js/explore/schedule-workspace-api.ts`. Keep existing grid inputs through a narrow adapter that translates minutes and canonical IDs. Existing TypeScript schedule helpers can drive previews. Laravel owns the definitive validation. Every mutating HTTP action uses the term transaction from Task 1. The client preserves an unsaved draft when the server or network rejects a request.

## Task 1 — Term, calendar, and persistence foundation

**Files** Reconcile `supabase/migrations/20261112070104_schedule_csv_import.sql` with the hosted artifact. Add `supabase/migrations/20261127091500_close_retired_csv_imports.sql` ahead of the map-baseline migration and `supabase/migrations/20261201085000_retire_legacy_scheduler.sql` for table removal after the archive review. Add `supabase/migrations/20261201090000_stage1_foundation.sql`, `app/Scheduling/AcademicHorizon.php`, `app/Scheduling/TermCalendar.php`, `app/Scheduling/TermWrites.php`, `tests/stage1-database.sql`, `tests/stage1-legacy-retirement.sql`, and `tests/Feature/Scheduling/TermCalendarTest.php`. Update `routes/console.php` for horizon maintenance, `Dockerfile` for `pdo_pgsql`, and `.env.example` for the scoped connection and persistent session configuration.

**Produces** `AcademicHorizon::ensureThrough(DateTimeImmutable $campusDate): void` to idempotently provision the term range in `Asia/Manila`. `TermCalendar::teachingDates(string $termId, int $isoWeekday): array` returns campus ISO dates. `TermWrites::run(string $termId, int $expectedRevision, Closure $write): array` locks the term, checks the revision and closure, executes the write, increments once, and returns the committed editor projection. Task 2 supplies the public projection reader. Task 4 adds the editor projection reader before the first editor command is exposed.

- [x] Reconcile the recovered historical CSV SQL, handle the missing SMS trigger, then retire the CSV policies and write RPC before the map-baseline migration. The repository chain passed on fresh and archived data with the existing map-baseline checks and the new retirement fixture. [Local verification](CODE-AND-DATABASE-AUDIT.md#local-foundation-verification)
- [x] Enable `pdo_pgsql` in the Docker runtime. Boot Laravel in that image and verify a read/write transaction against isolated PostgreSQL.
- [ ] Add SQL checks for unique year and semester, disjoint confirmed teaching windows, and denial of browser-role access. Test campus cutoff, non-teaching dates, January semester selection, the August rollover from AY 2027–2028 to an AY 2028–2029 planning horizon, and repeated provisioning with no duplicates or overwritten dates. Confirm a stale revision cannot commit a second write.
- [ ] Add the private schema, term records, horizon scheduling, scoped database roles, and term write service. Run `psql -X -v ON_ERROR_STOP=1 -f tests/stage1-database.sql` with the local test connection and `php artisan test --filter=TermCalendarTest`.

## Task 2 — Public Weekly schedule reader

**Depends on** Task 1. **Files** Add `supabase/migrations/20261201091000_stage1_public_releases.sql`, `app/Scheduling/PublishedWeek.php`, `app/Http/Controllers/Scheduling/PublicScheduleController.php`, `resources/js/explore/schedule-workspace-api.ts`, `tests/Feature/Scheduling/PublicScheduleTest.php`, and `tests/browser/stage1-public-schedule.spec.ts`. Update `routes/web.php`, `resources/js/pages/Explore.vue`, and `resources/js/explore/ScheduleOverlays.vue`.

**Produces** `PublishedWeek::read(string $termId, string $mode, ?string $week): array` behind the public terms and weekly endpoints. Task 6 writes the release rows and pointer used here. Use synthetic released rows in the tests for this task.

- [ ] Test an unreleased term, a released room and an off-site venue, a filter-independent section view, and an exam week scoped to the selected term. Assert that a draft title and private fields are absent from the raw response. Test phone viewing and guest read-only behavior in both orientations.
- [ ] Implement the public read projection and use it in View Mode. Keep an explicit development fixture configuration. On a missing release, show the empty state. On transport failure, show that the schedule is unavailable. Run `php artisan test --filter=PublicScheduleTest`, `npm run build`, and `npm run test:browser -- tests/browser/stage1-public-schedule.spec.ts` against the isolated test server.

## Task 3 — Named registrar access

**Depends on** Task 1. **Files** Add `app/Http/Controllers/Scheduling/RegistrarSessionController.php`, `app/Http/Middleware/RequireRegistrar.php`, and `tests/Feature/Scheduling/RegistrarAccessTest.php`. Update `routes/web.php`, `config/services.php`, `.env.example`, `app/Http/Middleware/HandleInertiaRequests.php`, `resources/js/explore/WorkspaceInfo.vue`, and `resources/js/pages/Explore.vue`.

**Produces** Server-verified staff identity and actor context for Tasks 4–7. `RequireRegistrar` rechecks the verified actor’s active grant for each staff request. Guest browsing continues through Task 2’s routes.

- [ ] Test verified login, session rotation, invalid credentials, absent or revoked grant, logout, and rejected direct writes without a valid session or CSRF token. Test safe shared props without credentials or provider tokens. Fake the provider for tests.
- [ ] Wire the existing account dialog and Editor Mode to the protected session. Use a stable deployment application key and a server-managed session. Return to public viewing on session expiry without discarding an unsent current form. Run `php artisan test --filter=RegistrarAccessTest` and `npm run build`.

## Task 4 — Seeded catalogs, Class Builder, and class cards

**Depends on** Tasks 1 and 3. **Files** Add `supabase/migrations/20261201092000_stage1_class_cards.sql`, `app/Console/Commands/SeedSchedule.php`, `app/Scheduling/ClassCatalog.php`, `app/Scheduling/ClassCards.php`, `app/Scheduling/EditorTerm.php`, `app/Http/Controllers/Scheduling/EditorScheduleController.php`, `tests/Feature/Scheduling/ClassCatalogTest.php`, `tests/Feature/Scheduling/ClassCardsTest.php`, and `tests/browser/stage1-class-workflow.spec.ts`. Update `routes/web.php`, `resources/js/pages/Explore.vue`, `resources/js/explore/ClassBuilderDialog.vue`, `resources/js/explore/CardBuilderPanels.vue`, and the Task 2 browser adapter.

**Produces** `php artisan schedule:seed <manifest>` for reviewed data, `ClassCatalog::forTerm(string $termId): array`, `EditorTerm::read(string $termId): array`, and term commands `save-sections`, `save-subject`, `delete-subject`, `save-class-card`, and `remove-class-card`. Class card writes operate on the lecture package with its required lab groups. Class Builder’s program and section selections use `save-sections` with the complete affected scope.

- [ ] Test that seeding twice keeps the same keys and a registrar’s edited value. An invalid row rolls the batch back. Open all three terms in AY 2027–2028. Check the predefined subjects and section labels, distinct term section IDs, and no cloned schedules, headcounts, or staff assignments. Verify semester exceptions and scoped overrides take precedence. Test that a later subject revision leaves prior cards intact, a referenced section cannot be deleted, a blank headcount stays null, and typed choices cannot bypass the same offering rules used by the catalog.
- [ ] Test that a saved two-hour lecture with required three-hour lab survives reload, an invalid lab rolls the package back, and duplicate or cross-term bindings are rejected. Check that the same class cards appear in Loaded Faculty Cards and Premade cards with their saved IDs. Implement the catalog and card mutations under `TermWrites`. Run `php artisan test --filter 'ClassCatalogTest|ClassCardsTest'` and the card and Class Builder cases in `tests/browser/stage1-class-workflow.spec.ts` after building assets.

## Task 5 — Class placements and existing controls

**Depends on** Task 4. **Files** Add `supabase/migrations/20261201093000_stage1_class_placements.sql`, `app/Scheduling/PlacementConflicts.php`, `app/Scheduling/Placements.php`, and `tests/Feature/Scheduling/ClassPlacementsTest.php`. Extend `tests/stage1-database.sql` and `tests/browser/stage1-class-workflow.spec.ts`. Update `resources/js/pages/Explore.vue`, `resources/js/explore/ScheduleEditorDialog.vue`, `resources/js/explore/RoomScheduleEditor.vue`, `resources/js/explore/class-schedule/ExternalScheduleEditor.vue`, and `resources/js/explore/TermLockControl.vue`.

**Produces** `PlacementConflicts::forChange(string $termId, array $candidatePlacements, array $suspensions): array` and term commands `place`, `move`, `swap`, `unplace`, `split`, `merge`, `set-schedule-lock`, `set-external-lock`, and `finalize-term`. `place` and `move` take card or placement ID, part ID when needed, venue ID, start minute, and weekday or assessment date. Swap takes two placement IDs. The server derives durations, scope, and resource identities. Expand this engine for assessments in Task 7.

- [ ] Test collisions across hidden filters, partner venues, instructors, sections and groups. Check a shared end and start time, an invalid slot, a stale write from a second connection, and a failed swap that leaves both bookings intact. Add SQL checks for one placement per part and foreign-key term scope.
- [ ] Test that persisted locks protect both editors, manual finalization identifies unplaced required labs, calendar closure blocks direct writes, and Locate still reaches the correct slot after reload. Implement mutation and controls through the shared API. Run `php artisan test --filter=ClassPlacementsTest`, the updated SQL checks, and `npm run test:browser -- tests/browser/stage1-class-workflow.spec.ts` after building assets.

## Task 6 — Review and release Class Schedule

**Depends on** Tasks 2, 3, and 5. Confirm the approved release trigger from the [proposal](README.md#decisions-to-confirm) before wiring an entry point. **Files** Add `app/Scheduling/PublishTerm.php` and `tests/Feature/Scheduling/PublicationTest.php`. Extend `tests/browser/stage1-public-schedule.spec.ts`.

**Produces** `PublishTerm::review(string $termId): array` and `PublishTerm::publish(string $termId, int $expectedRevision, string $verifiedActorId): array`. The service checks the approved actor and revision and installs the public pointer after the projection validates. It can read a closed term’s frozen state. The approved release entry point calls this service. No new scheduling control is part of this task.

- [ ] Test review without a public change, release of fully placed class packages, private occupancy omission, stale or unapproved revision rejection, and a repeated publish that leaves exactly one release. Inject a failed release and assert the previous pointer and read response remain intact.
- [ ] Test that the public viewer preserves the old meeting while a registrar edits its draft and shows the correction after the reviewed release. Run `php artisan test --filter 'PublicationTest|PublicScheduleTest'` and the public browser checks after building assets. Complete the Class Schedule pilot checkpoint using the approved term or a staging rehearsal of that term.

## Task 7 — Reserved Schedule eligibility, cards, and placements

**Depends on** Tasks 4–6. **Files** Add `supabase/migrations/20261201094000_stage1_assessments.sql`, `app/Scheduling/AssessmentCatalog.php`, `app/Scheduling/AssessmentCards.php`, `tests/Feature/Scheduling/ReservedScheduleTest.php`, and `tests/browser/stage1-reserved-schedule.spec.ts`. Update the editor projection and commands, `Placements.php`, `PlacementConflicts.php`, `PublishTerm.php`, `resources/js/pages/Explore.vue`, `resources/js/explore/ExamCardBuilder.vue`, `resources/js/explore/ExamPlannerPanels.vue`, and the existing room and external editors.

**Produces** `AssessmentCatalog::forTerm(string $termId): array` with canonical `sections`, `subjects`, and `pairs`. Add commands `save-assessment-card`, `remove-assessment-card`, `set-proctor`, and `set-class-suspension`. Reuse Task 5 placement commands with a dated slot. Apply the approved proctor rule and released teaching-pair validation to Task 6’s candidate review.

- [ ] Test that fully placed classes for two sections yield one subject option and two bidirectional pairs. Include rejection for partial, inactive-instructor, cross-term, arbitrary typed, and duplicate-type choices. Test the Practical-only lab rule, the same pair with an alternative valid source, and an existing card whose source becomes ineligible.
- [ ] Test that a dated assessment blocks and is blocked by matching rooms, sections, instructors, and proctors. A recorded suspension releases only that occurrence. A conflicting restore rolls back. Test that a stale placed assessment blocks release and that the preceding public release remains readable. Verify card creation, staff reload, external placement, and public dated reading with a synthetic term. Run `php artisan test --filter 'ReservedScheduleTest|PublicationTest'` and `npm run test:browser -- tests/browser/stage1-reserved-schedule.spec.ts` after building assets.

## Task 8 — Integrated release check

**Depends on** Tasks 1–7. **Files** Update `docs/CLASS-SCHEDULE-PILOT.md` with evidence, `docs/WORKSPACE-UI.md` with the verified live behavior and any fixture-only notes, and the two Faculty requirements panels at `resources/js/explore/FacultyRequirementsPanel.vue` and `resources/js/explore/FacultyAssessmentRequests.vue` if needed for the demo label. Use the existing Playwright configuration and Stage 1 specs.

- [ ] Compare the existing controls and behaviors in both modes against the [acceptance scenarios](FUNCTIONAL-SPEC.md#acceptance-scenarios). Check a desktop, supported wide tablet, and both phone orientations. Ensure sample requirements and fixture records never change working or public live results.
- [ ] Rehearse the same class-to-assessment journey on clean and upgraded PostgreSQL test databases. Use synthetic, isolated term fixtures for tests that write. Run `npm run lint`, `npm test`, `composer test`, `npm run build`, and `npm run test:browser` with Vite stopped. Record historic browser failures separately if they reproduce and establish whether they affect a Stage 1 release scenario. Verify staging against the approved manifest and repeat the publish and correction checks before the live release.

## Implementation review focus

Treat a raw public response containing drafts, a server write from an unauthorized or closed term, double booking after a concurrent save, and a release with a stale teaching pair as release-blocking failures. The tasks above assign coverage for each failure. Confirm the school inputs and deployment permissions in the [data and release design](DATA-AND-RELEASE.md) before any hosted write or release.
