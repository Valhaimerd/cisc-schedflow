# Multi-program Class Builder implementation plan

> Use `superpowers:executing-plans` for inline execution after implementation is approved. Check off steps after their verification passes.

**Goal** Extend Class Builder, Faculty Loading Cards, and Assessment Card Builder to BSIT and eligible partner programs while preserving saved scheduling records.

**Architecture** Keep preview state in `resources/js/pages/Explore.vue`, keyed by the existing academic term order. Separate subject identity, the revision applicable to a term, and the term’s offerings. Both card builders read the same eligibility result, and the workspace validates writes against the current term and locks.

**Tech stack** Vue 3 with `<script setup lang="ts">`, TypeScript, in-memory preview state, and the existing Playwright suites.

**Inputs** [BSIT catalog](../../subject-catalog/BSIT.md) · [CISC service catalog](../../subject-catalog/CISC-SERVICE-SUBJECTS.md) · [Previous Class Builder plan](2026-11-29-class-builder.md) · [Scheduling coverage](../../CLASS-SCHEDULE-COVERAGE.md) · [Viewing and access](../../CLASS-SCHEDULE-VIEWING.md)

## Constraints and execution order

- Enable the reviewed catalog fixture for first semester, AY 2026–2027. Other terms follow their own setup. Keep production persistence, Supabase, backend communication, and file processing deferred.
- Keep the map as the workspace, editing on desktop and supported wide tablets, and phones viewing-only. Keep guest Room / Venue and Section access and the BS Biology omission from the weekly section picker. Faculty stays in Schedule Builder.
- Keep current card and booking identities, labels, times, and placement state across cutover. Use the existing lock, read-only Section and Faculty views, and external priority rules.
- Start with **1 → 2 → 3**. Then work through **4 → 5 → 6** before connecting cross-mode conflicts in **7**. **8** uses the saved lab identity from Task 5 and can follow Task 7 to avoid simultaneous changes in `Explore.vue`. Activate the reviewed fixture in **9** after Tasks 1–8 pass.
- For UI cases, stop Vite and build assets with `npm run build` before the red test and again before the green test. Playwright starts its own Laravel server. Data-only cases follow the existing Playwright pattern of importing TypeScript directly and asserting without a page. Use small in-memory cases for those tests and set up program/year/subject combinations through Class Builder for browser flows before fixture activation. Reuse `--project=desktop` for targeted runs, then run both projects in Task 9.

## Review focus

| Failure to prevent | Regression owner |
| --- | --- |
| A scoped retirement or exclusion falls through to a broader catalog default. | Tasks 2 and 4 |
| A historical booking, ambiguous title, or typed retired code silently creates current eligibility. | Tasks 2, 5, and 6 |
| A rejected edit loses lab-group assignments or partially updates an existing booking. | Task 5 |
| A suspension suppresses other bookings or frees the same recurring class on the wrong date. | Task 7 |
| A split or retired lab still has missing time when the registrar finalizes the term. | Task 8 |

## Task 1. Reconcile and stage the source catalogs

**Depends on** The checked-in BSIT and CISC service catalogs.

**Files**

- Create `resources/js/explore/subject-catalog-data.ts` for checked-in source data and its audit function.
- Modify `resources/js/explore/card-builder-catalog.ts` to carry subject origin, teaching ownership, and a linked component ID where available.
- Extend `tests/browser/prototype-term-data.spec.ts` with a data-only catalog audit.

**Interface** Export `subjectCatalogData` and `subjectCatalogIssues(data: SubjectCatalogData): string[]` from `subject-catalog-data.ts`. `SubjectCatalogData` carries definitions, source-backed program/year rules, explicit lab links, and provenance and availability status. Preserve `CatalogSubject` as the type consumed by the builders. Pass the reviewed offering rules to Task 2.

- [ ] Add **source catalog separates verified offerings and reference rows**. Reconcile 114 BSIT rows, including 38 zero-credit labs, and 17 service rows, including three historical rows and four linked labs across both service tables. Assert that normalized codes resolve to the intended identity, `GEE22A` links to `GEE 22` and adds zero credits, `ESC31` is CISC-owned, and `PE 31` is BSIT-origin and PE-owned. Assert that a dangling lab parent, a normalized code collision in the same eligible scope, and an overlapping conflicting rule each return an audit issue.
- [ ] Run `npm run test:browser -- --project=desktop tests/browser/prototype-term-data.spec.ts`. Expect the new audit case to fail against the current fixture data.
- [ ] Reconcile all BSIT rows and the current and historical service rows with the source files. Apply the normalized `IT` ownership default only to BSIT-source rows. Use the service catalog’s explicit CISC ownership for exceptions. Keep external teaching department names optional when unknown. Record GEE 13 year levels by program with ABPHILO unresolved, keep OA 80’s dated evidence separate, flag `TM` for formal code confirmation, and distinguish `ESC33A` as an assigned preview code. Classify first-year CWTS I and ROTC I under their respective teaching programs. Keep generic NSTP I and continuation codes reference-only, and enable the ROTC I choice only after its code is confirmed.
- [ ] Audit parent links, zero-credit labs, normalized duplicate codes, year, term, program, track and cohort evidence, credits, and placement durations. Mark unresolved rows reference-only with the reason. Enable provisional or observed timing only when explicitly approved for the preview term. Record proposed legacy mappings individually and preserve distinct identities for unconfirmed equivalents such as `ES 16` and `ESC33`.
- [ ] Rerun the Task 1 command. Expect the audit and existing fixture assertions to pass with the staged catalog and current active fixture.

## Task 2. Resolve eligibility and names from scoped term setup

**Depends on** Task 1 catalog identities, lab links, and offering evidence.

**Files**

- Modify `resources/js/explore/class-builder.ts` and `resources/js/explore/card-builder-catalog.ts`.
- Extend `tests/browser/prototype-term-data.spec.ts` with data-only resolver cases.

**Interfaces**

- Keep `classCatalogFor(term: PreviewTerm, setup: ClassSetup, definitions: readonly CatalogSubject[]): ClassCatalog`. Extend `ClassSetup` with stable program and section IDs, enabled years, term headcounts, and independently keyed `SubjectOffering` records. The `PreviewTerm` selects the setup and the applicable subject revision.
- Export `resolveClassOffering(catalog: ClassCatalog, subjectOrComponentId: string, sectionId: string): OfferingEligibility`. An eligible result returns the parent offering and resolved subject or lab component. Unavailable and conflicting results carry a reason. Keep reference and retired entries available to input recognition.
- Export `resolveCatalogInput(value: string, candidates: readonly CatalogItem[], eligibleIds: ReadonlySet<string>): CatalogInputMatch` from `card-builder-catalog.ts`. Return `eligible`, `ambiguous`, `unavailable`, or `unknown`. Both builders consume these functions in Tasks 5 and 6.

- [ ] Add **scoped offerings and exact matches resolve within the selected term**. With BSACCY 1A, BSIA 1A, and BSMA 1A active in first semester, assert lecture and required lab eligibility for all three. Assert `unavailable` for BSMA Year 2 and for a second-semester setup without the offering. Assert that an exact-section exclusion defeats a program default, tied contradictory rules produce a conflict, and retiring one row preserves the other programs’ rules. Assert that `GEE 22 A` resolves to the same component as `GEE22A`, a shared eligible title returns `ambiguous`, a recognized retired code returns `unavailable`, and unknown text returns `unknown`.
- [ ] Run `npm run test:browser -- --project=desktop tests/browser/prototype-term-data.spec.ts`. Expect the new resolver cases to fail against subject-only offering storage and first-match lookup.
- [ ] Store and resolve offerings by term, subject, program, and year. Within that scope, use exact-section rules first, program/year rules second, and explicit curriculum defaults third. Apply track and cohort constraints where documented. A narrower exclusion or retirement blocks fallback. Labs inherit the parent offering’s scope, including its exclusions. Use stable parent and component IDs. Normalize names and section labels for case and whitespace, ignore code spacing, and resolve an exact code before an exact name. Require an active section and an applicable offering for a new catalog-backed card.
- [ ] Keep the existing preview fixture path until Task 9. Rerun the Task 2 command and `npm run build`. Expect the resolver cases and existing fixture checks to pass.

## Task 3. Edit program and section setup

**Depends on** Task 2 program, section, and term identities.

**Files**

- Modify `resources/js/explore/ClassBuilderDialog.vue`, `resources/css/class-builder.css`, `resources/js/explore/class-builder.ts`, and `resources/js/pages/Explore.vue`.
- Extend `tests/browser/class-builder.spec.ts` and `tests/browser/academic-terms.spec.ts`.

**Interface** Extend the existing `sectionSettingsIssue(settings: SectionSettings, previous: ClassSetup, cards, entries, requests): string` and `saveClassSections` write path to validate the term’s program and section setup. Use `classCatalogFor` for the resulting active section list.

- [ ] Add **program setup is term-scoped and preserves section identity**. Verify BSIT A–C defaults. Select BSCE, enable Year 2, add 2A and 2B, store a blank and a zero headcount, then remove 2B and verify 2A’s ID and value are retained. Assert duplicate normalized program codes are rejected. Verify that a referenced section cannot be removed, the blocking record is shown, and a term switch isolates the setup. Replace the finalized-term slider assertion with disabled add/remove controls.
- [ ] Build and run `npm run test:browser -- --project=desktop tests/browser/class-builder.spec.ts tests/browser/academic-terms.spec.ts`. Expect the new interactions to fail with the existing BSIT-only sliders.
- [ ] Put BSIT above the Other program selector and use **+** and **−** on enabled year rows. **−** targets the last active section and reports its dependencies if removal is blocked. Keep labels stable. Add the program code/name form, the Year 1–4 checkboxes, and program removal. Let the registrar select documented program codes and use the reviewed section seeds at cutover. Accept blank or nonnegative whole-number headcounts, display blank as **—**, and keep zero distinct. Feed the saved count into current-term section details and keep lab group counts independent and optional. Block removal of a program, year, or section referenced by current-term offerings, cards, requests, or bookings. Keep historical records and revalidate open drafts when setup changes.
- [ ] Rebuild and rerun the Task 3 command. Expect the section, term, and read-only cases to pass.

## Task 4. Edit, revise, and retire subject offerings

**Depends on** Tasks 1–3. Task 2 owns resolution. This task owns scoped authoring and retirement.

**Files**

- Modify `resources/js/explore/ClassBuilderDialog.vue`, `resources/css/class-builder.css`, `resources/js/explore/class-builder.ts`, and `resources/js/pages/Explore.vue`.
- Extend `tests/browser/class-builder.spec.ts` for the dialog and `tests/browser/prototype-term-data.spec.ts` for retirement impact. Task 6 verifies both fully wired builders and pending requests.

**Interfaces** Keep independent writes for `saveClassSubject(term: number, subject: CatalogSubject)`, `saveClassOffering(term: number, offering: SubjectOffering)`, and `retireClassOffering(term: number, offeringId: string)` in `Explore.vue`. In `class-builder.ts`, use `offeringRetirementImpact(catalog: ClassCatalog, offeringId: string, cards: readonly PreviewCard[], entries: readonly ScheduledEntry[], requests: readonly AssessmentRequest[]): OfferingRetirementImpact` to identify the affected records for confirmation. Keep the offering ID when editing or reopening its scope.

- [ ] Add **offering edits keep term and program scope**. Save GEE 22 for BSACCY and BSMA, edit BSMA to **Selected sections**, and verify the independent BSACCY row and the inherited lab. Retire and reopen the BSMA row from the library. Verify a subject code revision starts at its selected term. Test custom subjects with 1.5, 2, and 3 units, and a change from 3 to 1.5 while **Has lab** is checked.
- [ ] Add **retirement identifies saved records and only closes the selected scope** with in-memory BSMA and BSACCY offerings, a placed card, an unplaced card, and pending request. Verify the impact lists the BSMA records and retirement retains their identities, booking details, and request. Assert the resolver rejects new cards for BSMA even with a wider default, and BSACCY remains eligible.
- [ ] Build and run `npm run test:browser -- --project=desktop tests/browser/class-builder.spec.ts tests/browser/prototype-term-data.spec.ts`. Expect the new cases to fail with the current single-offering save and reuse selector.
- [ ] Put the editor above the searchable custom and non-BSIT library. Show code, owner, scope, and lab status. Keep BSIT as its own reference. Save code, title, units, and **Has lab** through **Save subject**. Effective revisions apply from the selected term within the academic year. Save term, program, year, and section scope through **Save offering**. Default new program/year rules to **All active sections** and use **Selected sections** where evidence names a subset. Show inherited required labs on the offering. Keep unresolved definitions searchable with a reason.
- [ ] Gate custom **Has lab** to 2–3 units inclusive, and require an explicit correction if units leave that range with a lab checked. Keep imported linked labs and their recorded times. For custom lecture-only subjects, use one weekly lecture hour per unit. The proposed custom lab default allocates one course unit to three hours per lab group and uses the remaining units for lecture. Show the derived times before saving. Preserve the half-hour grid and separate credit totals from meeting duration and workload.
- [ ] Show affected cards, requests, and bookings before confirmation. Store retirement against the selected scope, keep existing cards placeable under current guards, and explain the state to pending requests. Reopening is explicit. Preserve saved IDs, code, title, times, component links, and locations through retirement and revisions.
- [ ] Rebuild and rerun the Task 4 command. Expect isolated saves, retirement, revision, and lab-unit validation to pass.

## Task 5. Wire Faculty Loading Cards and validate whole class saves

**Depends on** Tasks 2–4 for input resolution and testable active offerings.

**Files**

- Modify `resources/js/explore/CardBuilderPanels.vue`, `resources/js/explore/BuilderCatalog.vue`, and `resources/css/card-builder.css`.
- Modify `resources/js/pages/Explore.vue`, `resources/js/explore/preview-schedule.ts`, `resources/js/explore/card-placement.ts`, `resources/js/explore/faculty-load.ts`, `resources/js/explore/class-schedule/external-resources.ts`, and `resources/js/explore/schedule-sources.ts`.
- Extend `tests/browser/card-builder-labs.spec.ts`, `tests/browser/external-schedule.spec.ts`, `tests/browser/faculty-prototype-data.spec.ts`, and `tests/browser/class-schedule-viewing.spec.ts`. Update the typed-field helper in `tests/browser/external-card-helpers.ts` where exact catalog text promotes to a selection.

**Interfaces** Use Task 2’s two resolvers. Export `CardSaveResult = { ok: true } | { ok: false; reason: string }` from `preview-schedule.ts`. Pass `saveBuiltCards(term: number, cards: readonly PreviewCard[]): CardSaveResult` from `Explore.vue` so the builder can wait for the write outcome. Save the parent’s required lab component IDs and each group’s component and stable group identity on the card; Task 8 uses this snapshot.

- [ ] Add **ownership search and catalog colors have separate inputs**. Assert `ESC31` appears under **Internal** with **Other** styling and `PE 31` under **External** with **BSIT** styling. Verify search, **All**, and filter changes preserve draft and query. Place an off-map ESC31 card in External Schedule. Verify BSIT 1A PE remains visible at Tennis Yard, a listed partner program alone grants no CISC coverage, and a covered placement appears once in each applicable editor and weekly view.
- [ ] Add **class save preserves the entire lab draft when a placement fails**. Build GEE 22 via a typed eligible match, verify a required lab group and exact lab identity, then cover another group, a repeated blur, and a term change while the draft is open. Try a duplicate and an allowed edit that would collide in one group’s room. Assert the reason includes the group, resource, day/time, and other booking, the placements and draft are unchanged, and correction creates one complete save. Verify a full-section lecture conflicts with a lab group, and disjoint groups may overlap only when other resources are free. Assert faculty units count split lecture minutes once and each distinct lab group earns one unit per three hours.
- [ ] Build and run `npm run test:browser -- --project=desktop tests/browser/card-builder-labs.spec.ts tests/browser/external-schedule.spec.ts tests/browser/faculty-prototype-data.spec.ts tests/browser/class-schedule-viewing.spec.ts`. Expect the new filter, conversion, and rejected-write cases to fail.
- [ ] Add the ownership dropdown beside **Search catalog** on the Subject tab. Default to **All** and label two catalog treatments with **BSIT** and **Other**. Use catalog origin for subject color, program for section color, and teaching ownership for the dropdown. Compose search with current eligibility. Keep coverage based on the actual CISC connection and keep manual and partner source locks separate from eligibility and colors. Route blank or mapped venues to Internal Schedule and off-map venues to External Schedule.
- [ ] Use the same assignment path for eligible blur, keyboard, double-click, and drag-and-drop. Recheck the final field on Build. Keep a dirty draft bound to its originating term, show clear reasons for recognized ineligible or ambiguous entries, and preserve the existing unknown/manual path where allowed. When opening a saved card for editing, retain the provenance of its unchanged fields. In `Explore.vue`, guard new and changed bindings using Task 2. Validate editor and term state, locks, stable duplicates, at least one group per required lab component, and affected placements before committing once. Clear the form and select the card on success. Preserve saved identities and the draft on failure. Use stable subject/group IDs in load totals and keep legacy fallback for unresolved old records.
- [ ] Rebuild and rerun the Task 5 command. Expect passing keyboard, touch, data, placement, and atomic save cases. Retain the public section allowlist, existing conflict priorities, and partner-lock tests.

## Task 6. Use the same eligibility rules for assessments and requests

**Depends on** Tasks 2–5. Reuse the scoped setup, retirement state, resolvers, and `CardSaveResult`.

**Files**

- Modify `resources/js/explore/ExamCardBuilder.vue`, `resources/js/explore/ExamPlannerPanels.vue`, `resources/js/explore/FacultyAssessmentRequests.vue`, `resources/js/explore/assessment-requests.ts`, `resources/js/explore/card-placement.ts`, and `resources/js/pages/Explore.vue`.
- Extend `tests/browser/exam-card-builder.spec.ts`, `tests/browser/reserved-schedule.spec.ts`, and `tests/browser/faculty-prototype-data.spec.ts`.

**Interface** Pass `saveAssessmentDraft(term: number, card: PreviewCard): CardSaveResult` from `Explore.vue`. Keep placement and proctor changes on their existing write path. Persist the section and subject or lab component IDs when available. Extend `fulfilledAssessmentRequests` to prefer those IDs and use a unique legacy fallback for older records.

- [ ] Add **assessment eligibility matches the active section, term, and component**. Select `ESC31` in both orders for BSCE 2A and BSME 2A. Assert BSCE Year 1 and BSEE Year 2 are rejected in the catalog and through typed input. Build a GEE22A practical for BSMA 1A. Switch to a term without the offering and show the ineligible result while the old booking remains visible in its own term. Retire the offering and verify both builders reject new typed matches and still display the saved records. Verify a saved assessment retains its identity through an allowed proctor edit and a failed save keeps inputs.
- [ ] Add **request matching uses the correct course and component**. Verify one lab practical fulfills only the matching instructor, component, section, duration, and type. A quiz, same-title course with another ID, or alternate lab neither consumes nor fulfills that request. Assert the pending request stays visible for a retired offering.
- [ ] Build and run `npm run test:browser -- --project=desktop tests/browser/exam-card-builder.spec.ts tests/browser/reserved-schedule.spec.ts tests/browser/faculty-prototype-data.spec.ts`. Expect failure against the BSIT-prefix selection and historical booking fallback.
- [ ] Replace the prefix and booking-based checks with Task 2, including both selection orders and typed fields. Use parent eligibility for lab practicals and keep their lab IDs. Keep assessment duration, proctor, venue, and unplace-before-edit behavior. Revalidate a changed catalog binding and preserve unchanged saved bindings on independent edits. Apply assessment duplicate and request matching rules using stable IDs. Return the written outcome before clearing or switching panels.
- [ ] Rebuild and rerun the Task 6 command. Expect class-aligned eligibility, independent assessment behavior, and one-to-one request fulfillment to pass.

## Task 7. Check overlaps across recurring classes and dated assessments

**Depends on** Tasks 5 and 6. Both editors must share validated term placements.

**Files**

- Modify `resources/js/explore/class-schedule/external-schedule.ts`, `resources/js/explore/schedule-placement.ts`, and `resources/js/pages/Explore.vue`.
- Modify `resources/js/explore/RoomScheduleEditor.vue`, `resources/js/explore/class-schedule/ExternalScheduleEditor.vue`, and `resources/js/explore/AssessmentWeekControls.vue` for the shared date controls and conflict feedback.
- Extend `tests/browser/reserved-schedule.spec.ts`, `tests/browser/schedule-moves.spec.ts`, and `tests/browser/prototype-term-data.spec.ts`.

**Interface** Extend `scheduleConflicts(entry: PreviewEntry, timetable: readonly PreviewEntry[], context?: ScheduleConflictContext): Conflict[]`. The context carries the term order and a readonly list of `ClassSuspension` records. A suspension records its ISO date and covered recurring placement IDs in that term’s editor state. Route preflight checks, actual writes, and suspension edits through the same term-aware conflict calculation.

- [ ] Add **recurring conflicts respect only the recorded date and covered meetings**. Use a Wednesday class and assessment within the fixture term. Assert conflicts for the same room, intersecting section, and a proctor also teaching then. Record a suspension for one class occurrence and assert the targeted conflict clears, another class still blocks, and the same class still blocks the following Wednesday. Assert adjacent times do not conflict. Place or move a class into a dated assessment from the other direction and assert the same guard. Check that changing a suspension reports any existing bookings it affects.
- [ ] Build and run `npm run test:browser -- --project=desktop tests/browser/reserved-schedule.spec.ts tests/browser/schedule-moves.spec.ts tests/browser/prototype-term-data.spec.ts`. Expect the cross-mode conflict and suspension cases to fail with the current mode-specific check.
- [ ] Compare a dated assessment only to the recurring occurrence on its weekday inside the active term. Reuse the assessment date validator for term membership. Use actual overlapping times and the existing room, section/group, and instructor identity rules, including proctors. Assume classes continue unless a suspension covers that occurrence. Record and list suspensions from shared editor date controls and reuse existing term and schedule locks. Leave recurring placements and unrelated assessments in place. Apply the same validation to Internal and External placement and movement, and report the date, overlap, affected resource, and booking.
- [ ] Rebuild and rerun the Task 7 command. Expect each mode’s existing checks and cross-mode cases to pass. Leave any newly detected existing fixture conflict visible for Task 9 review.

## Task 8. Block manual Finalize while required lab time is unplaced

**Depends on** Task 5’s persisted requirements and the existing term placement state. Use Task 4’s retained cards when checking retired offerings.

**Files**

- Modify `resources/js/explore/card-placement.ts`, `resources/js/explore/TermLockControl.vue`, and `resources/js/pages/Explore.vue`.
- Extend `tests/browser/academic-terms.spec.ts` and `tests/browser/card-builder-labs.spec.ts`.

**Interface** Export `requiredLabPlacementIssues(cards: readonly PreviewCard[], entries: readonly ScheduledEntry[]): RequiredLabPlacementIssue[]` from `card-placement.ts`. Each issue identifies the course, section, group or missing component, and unplaced parts. Use the saved required component IDs and group identities from Task 5. Share the result between the confirmation and `lockTerm`.

- [ ] Add **manual finalization lists and blocks missing lab placements**. Set the page clock to `2026-12-15T10:00:00+08:00`. Place a lecture and leave a required group unplaced. Assert the course, section, and group appear and the confirmation’s **Finalize** is disabled. Retire the offering, place the saved lab through External Schedule, and assert the term can then become read-only. Complete any pre-existing required lab placements in the test setup before asserting success, including in the existing final-month confirmation test. Add a data-only assertion that a lab with one placed part out of two yields a blocker. Keep coverage of automatic calendar closure.
- [ ] Build and run `npm run test:browser -- --project=desktop tests/browser/academic-terms.spec.ts tests/browser/card-builder-labs.spec.ts`. Expect the confirmation to allow finalization with a missing lab today and the new assertion to fail.
- [ ] Count the distinct placed parts of each required lab group using the selected term’s shared entries. Report missing required groups and unplaced parts. Keep drafting available. Recheck in `lockTerm` before changing term state and dismiss the confirmation only after a successful write. Keep the existing confirmation window and automatic calendar behavior.
- [ ] Rebuild and rerun the Task 8 command. Expect the blocker and recovery cases, including retired cards and placements in either editor, to pass.

## Task 9. Activate the reviewed fixture and verify all views

**Depends on** Tasks 1–8 passing their targeted checks.

**Files**

- Modify `resources/js/explore/class-builder.ts`, `resources/js/explore/prototype-term-data.ts`, `resources/js/explore/subject-catalog-data.ts`, and `resources/js/pages/Explore.vue` at the fixture selection and audit boundaries.
- Extend `tests/browser/prototype-term-data.spec.ts`, `tests/browser/faculty-prototype-data.spec.ts`, `tests/browser/class-schedule-viewing.spec.ts`, and `tests/browser/workspace.spec.ts`.
- Update [workspace UI notes](../../WORKSPACE-UI.md) and the [delivery tracker](../../TASKS.md) from actual verification.

- [ ] Add **catalog cutover preserves reviewed term placements and scope**. Compare the pre-cutover card and booking IDs, labels, times, locations, and statuses with the activated fixture. Assert BSIT 1A PE at Tennis Yard, complete permitted weekly and editor views, stable request matches and faculty totals, and no cross-term leakage. Assert GEE 13, OA 80, and NSTP choices follow the reviewed scope. With a hand-authored conflicting test pair, verify the fixture audit reports the overlap and retains the original source records.
- [ ] Build and run `npm run test:browser -- --project=desktop tests/browser/prototype-term-data.spec.ts tests/browser/faculty-prototype-data.spec.ts tests/browser/class-schedule-viewing.spec.ts tests/browser/workspace.spec.ts`. Expect the new active catalog coverage case to fail before cutover.
- [ ] Activate the reviewed source data in AY 2026–2027 first semester. Reconcile report counts by source, lab link, and offering scope. Keep unresolved rows searchable for review and retain older cards and bookings as snapshots. Use the audit to list any data conflicts introduced by the newly shared rules. Record an intentional fixture correction or explicit approved suspension for each resolved conflict before changing the saved fixture.
- [ ] Rerun the Task 9 command after rebuilding. Expect matching historical records and correct eligibility in the reviewed fixture.
- [ ] Run `npm run lint`, `npm test`, `npm run build`, and `npm run test:browser` with Vite stopped for Playwright. Verify keyboard and drag/drop on desktop, touch on a supported wide tablet, and phone viewing-only in both orientations. Confirm Class Builder, both card builders, both schedule editors, and Weekly schedule read the same scoped data. Record test results and remaining source evidence gaps in the delivery tracker.
