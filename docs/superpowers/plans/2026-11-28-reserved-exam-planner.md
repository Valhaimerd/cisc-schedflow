# Reserved Schedule Exam Planner Implementation Plan

> For agentic workers, use superpowers:executing-plans when implementation is requested. Use subagents only with authorization under AGENTS.md. Track progress with the checkboxes.

**Goal** · Make each exam card remain available through draft, scheduled, and withdrawn states, and derive dated timetable views from the selected term.

**Architecture** · Keep the exam workflow in the existing builder, plan panels, and room editor. Store one card per sitting and associate it with at most one booking through the current term collections. Use a separate exam helper only for rules shared between those surfaces.

**Tech stack** · Vue 3, TypeScript, Vite, and Playwright in the existing Laravel workspace.

**Spec** · [Reserved Schedule exam planner design](../specs/2026-11-28-reserved-exam-planner-design.md)

## Global constraints

- This is a follow-up to the [existing Reserved Schedule preview](2026-11-28-reserved-schedule-frontend.md). The current builder already supports mixed catalog and custom entries. Keep that workflow and reuse the dated week grid.
- Start implementation from the completed [Class Schedule card workflow](2026-11-28-external-faculty-loading.md) changes. Verify the current signatures in `Explore.vue`, `preview-schedule.ts`, and the resource helpers before editing. Preserve Class Schedule's coverage, placement behavior, and test fixtures. Reuse normalization, conflict checks, and common controls where their interfaces fit both modes.
- Use frontend fixtures and in-memory term state. There are no backend or persistence changes. Keep exam and regular-class availability separate pending the school's exam-week policy.
- Keep the existing desktop and supported tablet editor, compact tabs, keyboard alternatives, and map overlay layout. Viewing behavior stays available on phones.

## Review focus

- A confirmed booking and its source card stay linked when edited, withdrawn, or revisited in another term.
- A partner exam in a CISC room and a CISC proctor's off-site assignment both qualify for coverage.
- A confirmed time with a pending venue blocks the section and known participants and leaves room availability open.
- The same weekday in a later week and the exact end of a prior exam both allow placement.
- Locked terms and conflicting edits preserve the existing booking while keeping Locate available.

## File responsibilities

| File | Responsibility |
| --- | --- |
| `resources/js/explore/ExamCardBuilder.vue` | Assemble and re-open the exam card. Collect an official date and start when recording a partner booking. |
| `resources/js/explore/exam-card-rules.ts` | Resolve CISC scope and proctor eligibility. Derive exam resource options from cards and entries. |
| `resources/js/explore/ExamPlannerPanels.vue` | Show placement and staffing state, open the correct editor, and expose partner edit and withdrawal actions. |
| `resources/js/pages/Explore.vue` | Own term data mutations and the schedule lock. Route to the requested dated venue or resource view. |
| `resources/js/explore/RoomScheduleEditor.vue` | Reuse the grid for dated placement, booking details, resource views, and proctor edits. |
| `tests/browser/reserved-schedule.spec.ts`, `tests/browser/exam-card-builder.spec.ts` | Verify flows, scope, coverage, resource views, and date collisions. Reuse `tests/browser/exam-builder-workflow.ts`. |

## Phase 1 · Keep the card and dated booking together

- [x] Extend the intake test in `reserved-schedule.spec.ts` to record an Applied Mathematics exam for BSIT 2B at Science Building · Room 204 on December 2, 2026. Assert a single Scheduled item, **Locate** opening the week of November 30, and withdrawal returning the same card to **Needs placement** with its original duration, section, subject, and venue.
- [x] Build, then run `npm run test:browser -- reserved-schedule.spec.ts --project desktop`. Expect the new recovery assertions to fail with the current booking-only flow.
- [x] Change the builder's confirmed submission to emit `record: [card: PreviewCard, entry: ScheduledEntry]` and forward both through `ExamPlannerPanels.vue`. In `Explore.vue`, handle them together with `recordExternalExam(card: PreviewCard, entry: ScheduledEntry)`. Require an unlocked term and matching IDs and exam mode. Upsert the card and its single booking by card ID. Keep existing fixtures visible where a sample booking has no editable source card.
- [x] Add **Withdraw confirmed time** for recorded cards in `ExamPlannerPanels.vue`. In `Explore.vue`, remove only the booking while retaining its source card and fields. This action is unavailable while locked. A card with a pending venue can be edited immediately and the **Place on grid** action waits for a venue. Existing draft cards keep their current placement and removal behavior.
- [x] Rebuild and rerun the same browser file. Verify repeated renders and opening and closing the editor leave a single scheduled item. Switch to another term and back to confirm isolation.

## Phase 2 · Derive exam coverage and timetable selections

- [x] Add tests for a partner subject and **BS Biology 1A** in **CISC Laboratory 25**, and an off-site partner exam whose only CISC connection is its assigned CISC proctor. Assert that the former appears in the dated CISC room grid and that the latter appears in that faculty member's exam timetable. Assert that changing the proctor from CISC to external is rejected if it would remove the card's last CISC connection.
- [x] Build, then run `npm run test:browser -- exam-card-builder.spec.ts reserved-schedule.spec.ts --project desktop`. Expect the proctor-only design assertions to fail before the change.
- [x] Extend `examIsInScope(section: string, subject: string, roomId: string, instructor?: string, proctor?: string): boolean` in `exam-card-rules.ts`. Reuse normalized catalog matching. Pass the assembled instructor and proctor at save and recheck scope when changing an assignment on a placed exam. Keep CISC-venue proctor eligibility in `examProctorAllowed`.
- [x] Add a **Timetable view** control for Room / Venue, Section, and Faculty in the exam editor. Derive resource options from the term's exam cards and bookings. Keep mapped rooms reachable independently from the map. Include off-site venues from pending cards. Deduplicate normalized sections and faculty members. Update `RoomScheduleEditor.vue` so its dated faculty view matches either instructor or proctor and the same block renders once when both roles name the same person. Keep the currently chosen exam week when changing resources. Reset an invalid target if its last card is removed.
- [x] Add linked section and assigned-proctor actions in **Card details** using the existing `showResourceTimetable` path. When **Place on grid** opens a card with a known venue, focus the correct premade card. A confirmed exam with no venue still locates through its section. Rebuild and rerun both browser files, including the keyboard path and compact editor tabs.

## Phase 3 · Guard changes and make conflicts actionable

- [x] Add test coverage for editing December 2's confirmed booking without duplicating it, a rejected confirmed-to-confirmed overlap that preserves the original, and a late partner filing that flags an already placed CISC draft. Verify a booking can start at the previous exam's exact end, and verify no same-weekday blocking on December 9 from the December 2 exam.
- [x] Add matching coverage for an assigned proctor who is teaching another exam, a partner booking with no known venue, and the locked state. The pending venue still blocks its section, with no room occupancy. A locked term allows Locate and disables recording, withdrawal, moving, and assignment edits.
- [x] In `ExamPlannerPanels.vue`, expose **Edit** for confirmed bookings with a source card while unlocked. Extend `ExamCardBuilder.vue`'s existing edit entry point to accept the matching confirmed booking, load its official date and start, and retain its ID. Validate the proposed edit against other dated bookings with `scheduleConflicts`. Preserve the existing draft-warning policy and reject a confirmed partner or proctor conflict. Apply neither write if validation fails. Use the existing room-editor move, unplace, conflict highlighting, and focus behavior for CISC drafts.
- [x] Rebuild and rerun `npm run test:browser -- reserved-schedule.spec.ts exam-card-builder.spec.ts --project desktop`. All coverage from the three phases must pass together.

## Phase 4 · Review the preview

- [x] Run `npm run lint`, `npm test`, and `npm run build`. With Vite stopped, run `npm run test:browser` including the Class Schedule tests. Success is zero failures, with any device-specific skips accounted for.
- [x] Walk through the three design examples at 1440 px and 900 px. Verify keyboard assembly, placement, Locate, and withdrawal. Check the empty plan in another term and confirm both public viewing modes still open on a phone-sized viewport.
- [x] Update [workspace notes](../../WORKSPACE-UI.md#reserved-schedule) and the [delivery tracker](../../TASKS.md#reserved-schedule-design-brief) with implemented behavior and observed verification. Rebuild the local Docker preview if that is the active preview for review.
