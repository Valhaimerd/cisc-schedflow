# Shared Prototype Schedule Data Implementation Plan

**Approved and implemented on November 29, 2026.** First semester, AY 2026–2027 has 26 fictional cards, 18 recurring class placements, five dated assessment placements, four faculty load targets, and seven assessment requests.

## Goal

Populate First semester, AY 2026–2027 with a consistent set of class and assessment cards, bookings, and faculty requirements. Loaded Faculty Cards, Built Assessment Card, Schedule Builder, and Weekly schedule should agree on the same records. Faculty requirements should update from the same assignments and assessment cards that the registrar works with.

## Architecture and scope

Use the existing Vue and TypeScript preview, the term state in `Explore.vue`, and the existing card and placement types in `preview-schedule.ts`. Each card is saved once for its term and schedule type. A placement references a card and a part. The calendar and list views filter those same records for their purpose. Seed data and registrar changes follow the same rules. Keep the existing Laravel routes and in-memory prototype lifecycle. Reloading restores the seed, and unpopulated terms start empty.

The [CISC coverage rules](../../CLASS-SCHEDULE-COVERAGE.md), [workspace UI notes](../../WORKSPACE-UI.md), and [dated assessment plan](2026-11-28-dated-assessment-placement.md) define the existing behavior to carry forward. The public weekly viewer remains read-only. Section and Faculty remain read-only views inside Schedule Builder. Phone verification covers viewing in portrait and landscape. Registrar editing stays on supported wide screens.

## Approved decisions

| Decision | Prototype behavior |
| --- | --- |
| Data source | Fictional records use the CISC catalog and mapped rooms. |
| Weekly schedule visibility | A valid placement, move, unplacement, or applicable edit updates Weekly schedule immediately in the same browser. Opening Schedule Builder preserves the selected weekly venue, including off-site venues. |
| Conflict scope | Recurring classes and dated assessments have separate conflict checks. Assessment placement dates must belong to the selected academic term. |

Teaching load starts counting when the registrar saves a valid class card. An assessment request is fulfilled by a built card for the requested teaching assignment, type, and duration. A different eligible proctor can supervise it. Repeated requests each have their own ID, and each built card satisfies at most one request. Science Building partner commitments stay visible and read-only.

## Data to prepare

| Record | Minimum data and checks |
| --- | --- |
| Faculty and targets | Stable faculty ID, display name, CISC affiliation, subject and unit target ranges, and optional preferences. Keep targets term-specific. |
| Subject and section | Stable subject ID and code, curriculum membership, lecture minutes, and lab minutes where applicable. Use full section IDs and retain lab group labels and their base section. |
| Class card | Term, stable card ID, subject, section or lab group, instructor, source details, venue requirement, and total minutes split into valid parts. A linked lab is its own card with its own instructor. |
| Assessment card and request | Term, assessment type, stable subject and section identities, duration, optional proctor, venue, and requester or teaching assignment where known. A request has its own ID. Scheduled assessments have explicit dates. |
| Placement | Stable booking ID, card ID, zero-based part index, recurring weekday or assessment date, start and end, and venue ID and name. Include external or priority source information where relevant. |

Use existing room IDs. Resolve catalog codes and normalized aliases before comparing records. Keep one ID per booking, even when a placement belongs to several timetables. Allow agreed, shareable external venue and partnering section information. Use section names and approved aggregate headcounts for the prototype. Omit student identities, rosters, and private source files from frontend fixtures. If actual records are used, keep source references in the intake review and check browser-visible fields before adding them to the preview.

## Implementation sequence

### 1. Reconcile one seed for the term

**Files** `preview-schedule.ts`, `class-schedule/fixtures.ts`, `class-schedule/external-resources.ts`, `card-builder-catalog.ts`, `assessment-requests.ts`, and a new `resources/js/explore/prototype-term-data.ts`.

- [x] Inventory existing class cards, placements, assessment requests, and catalog offerings. Resolve differences before choosing final rows. Today the viewer-only Tennis Yard PE does not exist among editor placements, several class cards lack `components`, and some booked assessments lack an `assessmentType`. Computer Programming and Web Development also have legacy 150-minute placements beside 120-minute lecture entries in the catalog.
- [x] Assemble one validated First-semester fixture with cards and linked placements in `prototype-term-data.ts`. Leave shared types and date utilities in `preview-schedule.ts` so the catalog can reuse them without importing its own seed. Derive approved CISC subject and section membership from the catalog and the agreed coverage data so an area's affiliation stays stable when a booking moves or is removed. Build explicit lecture and lab parts from the chosen durations. Give each seeded assessment its subject identity and assessment type so the built list and checklist can recognize it. Keep an existing event such as a workshop when it has a documented role in Reserved Schedule.
- [x] Keep cases for a partly placed lecture, a section with separate lab groups, an off-site CISC section booking, a CISC faculty member teaching off-site, a partner booking in a CISC room, and a built and an outstanding assessment request. Retain the BSIT 1A PE scenario and existing stable fixture IDs where the reconciled data supports them.
- [x] Verify seed integrity in a focused check. Report duplicate IDs, orphan bookings, duplicate card parts, mismatched durations, missing dates, curriculum mismatches, and conflicts with record IDs and explanations. Resolve errors before the seed goes into the UI. Keep any intentionally modeled conflict explicit and visible in the prototype.

### 2. Connect the lists and timetables

**Files** `Explore.vue`, `ScheduleOverlays.vue`, `CardBuilderPanels.vue`, `ExamPlannerPanels.vue`, `RoomScheduleEditor.vue`, `class-schedule/ExternalScheduleEditor.vue`, and relevant selectors in `class-schedule/`.

- [x] Feed built-card lists and Premade cards from the same selected-term card records. Class and assessment lists include equivalent seed and user-built cards. Derive placement labels and remaining parts from linked bookings. Deleting or unplacing a part updates availability immediately. Deleting a card removes all its placements in the same operation where existing locks permit it.
- [x] Replace the independent weekly fixtures with the selected-term placements and the agreed visibility rule. Remove **Preview as**, the fictional account choices, and the preview-only **My schedule** control from the shared viewer. The Faculty timetable remains in Schedule Builder. Point Section and Room / Venue at canonical matches, including lab groups under the base section and off-site bookings through their applicable section and venue. Include approved external venues in the viewer's venue picker so they are reachable directly.
- [x] Use the same placement IDs for internal rooms, external entries, read-only Section and Faculty, and Weekly schedule. Derive external directory entries from eligible off-site cards and confirmed commitments. Keep a mapped CISC room booking reachable from Internal even with typed or partner details. Distinguish source coverage from whether a record is movable. Apply filters as view selectors and pass the full relevant term placements to conflict checks.
- [x] In Reserved Schedule, keep actual dates and week controls. A booking remains available in its own week, and a live update preserves the week the viewer is browsing unless the user changes term or scope. Verify empty weeks, cleared filters, and a second term without fallback to AY 2026–2027. Preserve access to overlapping lab-group blocks through the shared grid's separate lanes.

### 3. Calculate faculty requirements from assignments

**Files** `FacultyRequirementsPanel.vue`, `FacultyAssessmentRequests.vue`, `assessment-requests.ts`, and the selected-term props in `Explore.vue`.

- [x] Resolve faculty and subjects by stable identities so valid seeded and subsequently built assignments both count. Compute distinct subjects per faculty member. Count separate section assignments for unit load. Sum lecture minutes once per assignment and lab minutes once per assigned lab group. Divide lecture minutes by 60 and lab minutes by 180 before adding them. Compare the unrounded total to the term's target. Format rounding for display only.
- [x] Verify a 120-minute lecture plus a 180-minute lab for the same instructor gives 3 units and one subject. Two 90-minute lecture pieces give 3 units total, and moving those pieces leaves the assigned load unchanged. A second lab group adds 1 unit for its assigned instructor. Reassigning or removing a card moves or removes its credit once. A non-teaching reservation gives no teaching load.
- [x] Match assessment requests to equivalent cards using term, offering, subject, section or group, assessment type, and duration. Consume each built card at most once. Derive the built checklist from cards so deleting the last matching card reopens the request and moving a booked assessment leaves the built mark in place. Keep the requester or course instructor distinct from the proctor.
- [x] Verify a quiz cannot complete an exam request for the same course, a different section cannot complete it, and one card cannot silently complete two identical requests. Verify that changing the proctor does not change which course request the card fulfills. Check one term with requests and another with no requests.

### 4. Enforce placement rules and verify the whole workflow

**Files** `Explore.vue`, `class-schedule/external-schedule.ts`, `exam-card-rules.ts`, the room and external editor handlers, and existing browser and fixture tests.

- [x] Reuse placement and move validation against the full eligible term schedule. Check the room or venue, instructor, section and lab membership, proctor for assessments, valid term and assessment date, time range, and part length. Preserve curriculum rules, external routing from the venue, term closure, schedule lock, and external sources lock. Apply the same scope and validation to click, keyboard, drag, move, swap, and direct card edits. Keep a failed change atomic and show the reason where the registrar is working.
- [x] Verify the same booking appears once in every applicable view after placing or moving it and disappears after unplacement. A conflicting record still blocks a placement when hidden by the current filters or located in a different room. Assessments on separate dates can use the same weekday and time. Adjacent bookings can meet at the boundary, independent lab groups can run in parallel with free resources, and a full-section class conflicts with its lab groups.
- [x] Adjust the existing Playwright workloads in `class-schedule-viewing.spec.ts`, `schedule-moves.spec.ts`, `card-builder-labs.spec.ts`, `reserved-schedule.spec.ts`, `exam-card-builder.spec.ts`, and `academic-terms.spec.ts`. Update expectations tied to superseded fixtures, such as a permanently empty loaded-card panel or an editor placement that never appears in Weekly schedule. Exercise class and exam round trips at desktop width, the shared editor on a supported tablet, and read-only weekly viewing on phones in portrait and landscape.
- [x] Run `npm run lint`, `npm test`, `npm run build`, and `npm run test:browser` with Vite stopped. Review the seed inventory against each visible directory and timetable. Update current workflow and viewing docs and the delivery tracker once the new behavior is verified.

## Review focus

- A seeded booking with missing builder metadata stays visible during reconciliation and gets a reported issue before entering the replacement seed.
- A section view includes its lab groups and outside commitments. A venue or date filter changes the display and never changes conflict detection.
- A locked placement remains visible in every applicable view, and an attempted move leaves the card and placement intact.
- Partly placed cards have one inventory item with accurate remaining pieces. The weekly timetable shows their placed pieces only.
- Switching semesters or years isolates data, readiness, requirements, and assessment requests. The bootstrap seed never leaks into empty terms.

## Verification

Lint, the Node geometry test, all three Laravel tests, and the production build passed. Playwright passed 74 checks with 52 device-specific skips. The rebuilt local Docker preview was checked at desktop and 900 px tablet widths and in phone portrait and landscape. The Manrope font URL returned HTTP 200.
