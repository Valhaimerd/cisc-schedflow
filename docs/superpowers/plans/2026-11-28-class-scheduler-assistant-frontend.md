# Class Schedule frontend design implementation plan

The original coverage entry described here was replaced by [External Schedule](2026-11-28-external-schedule.md). This document records the initial designs and verification history. The assistant checkpoints are deferred and the viewing flow remains in use.

> **For implementation sessions** Start with [AGENTS.md](../../../AGENTS.md), the [coverage rule and PE walkthrough](../../CLASS-SCHEDULE-COVERAGE.md), the [viewing and access design](../../CLASS-SCHEDULE-VIEWING.md), and the [assistant design](../specs/2026-11-28-class-scheduler-assistant-design.md). Follow the current unchecked design checkpoint in the [delivery tracker](../../TASKS.md).

**Goal** Build the initial map-based Class Schedule screens and a click-through demonstration of CISC coverage, priority timetable review, card and placement review, and class timetable viewing.

**Architecture** Reuse the Vue map and the existing timetable presentation. Use prepared fictional fixtures, with transient UI state to navigate and compare outcomes. This pass focuses on visual design, copy, and interactions for reviewing screens. Working schedule changes, automatic placement and workload calculations, actual file reading, AI calls, persistence, and backend or Supabase integration belong to later work.

**Stack** Existing Vue, TypeScript, Vite, and Playwright. The current Laravel/Inertia page serves the frontend without changes to the server contract.

## Delivery phases

| Phase | Checkpoints | Review at the end of the phase |
| --- | --- | --- |
| 1. Coverage foundation | 0–1 | Trace a course through its CISC connection and open an off-map venue without changing the floor plan. |
| 2. Registrar assistant | 2–4 | Compare PDF and Excel results, preview a proposed card, and review the three Tennis Yard placement outcomes. |
| 3. Public and faculty viewing | 5–6 | Trace PE in a guest section timetable and the assigned faculty's week. Verify the entire walkthrough on desktop and the viewing flow on phones. |

Run the phases in order. The shared meeting fixture from Phase 1 supplies the venue, faculty, and section views in the later phases.

## Screen and code boundaries

| Area | Planned frontend work |
| --- | --- |
| Entry and presentation | In `resources/js/pages/Explore.vue`, add one entry for **CISC Coverage** in desktop Class Schedule Editor mode. Keep the map, floor selection, and room picker as the foundation for navigation. |
| Coverage workspace | Add `resources/js/explore/class-schedule/CoverageWorkspace.vue` for the sample worklist and **Needs placement**, **Waiting for confirmation**, and **Scheduled**. Display the subject, section, faculty, venue, and coverage reason. |
| Views | Reuse timetable and room picker presentation where possible. Render prepared **Room / Venue**, **Faculty**, and **Section** views. Group Tennis Yard and other off-map venues under **Other locations**. |
| Viewing overlay | Reuse `resources/js/explore/ScheduleOverlays.vue` and the weekly grid for the planned Class Schedule viewer. Use prepared **Room / Venue**, **Section**, and signed-in faculty **My schedule** states. |
| Assistant (deferred) | Build the three review screens and reuse existing schedule controls. |
| Fixture data | Start with `resources/js/explore/class-schedule/fixtures.ts`. Define sample meetings, coverage labels, resource checks, review rows, and ready or blocked mock outcomes. Use one ID for a meeting when it appears in more than one view. |
| Verification | Use `tests/browser/class-schedule-viewing.spec.ts` for viewing and editor entry checks. Add separate browser coverage when the assistant is implemented. |

Use a small view model tailored to display. Keep the assistant's mock state separate from the working demo's existing manual placement and card state. **Review result** and scenario controls display a prepared screen. They do not create or edit a booking.

```ts
type CoverageReason = "section" | "faculty" | "venue" | "managing-department"
type ResourceCheck = {
  resource: "section" | "faculty" | "venue"
  label: string
  state: "clear" | "occupied" | "waiting"
  detail: string
}
```

## Checkpoint 0 — Define the design fixtures

- [x] Prepare BSIT 1A PE at the Tennis Yard, a CISC instructor teaching off-map, and a partner class in a CISC room. Retain the Applied Mathematics overlap for the priority example.
- [x] Define the PE card's exact wording and the three sample outcomes in the [coverage walkthrough](../../CLASS-SCHEDULE-COVERAGE.md#walkthrough-fixture-for-pe). Use the same meeting identity in the ready Section, Faculty, and Room / Venue views.
- [x] Record the existing editor views and the prototype's initial screens in the delivery tracker.

## Checkpoint 1 — Show the CISC Coverage workspace

- [x] Add the coverage entry, worklist, and view choices. Show sample classes that qualify because of a section, faculty member, venue, and managing department.
- [x] Show **Tennis Yard** as a searchable off-map venue. Start from BSIT 1A's Section view, open its PE item in **Needs placement**, and navigate to the corresponding venue or faculty view.
- [x] Check that closing the prototype preserves map context and returns keyboard focus. Keep the existing public and phone viewing experience available.

## Checkpoint 2 — Design the priority timetable review

- [x] Show prepared PDF and painted Excel examples with page and cell evidence, a clear row, an ambiguous row, and room-only occupancy.
- [x] Design the priority review and reviewed-result screens, including a source revision that affects a CISC class. Use fixture controls to switch states.
- [x] Show the Applied Mathematics sample as an off-map section obligation even when the selected CISC room looks empty.

## Checkpoint 3 — Design the class card review

- [x] Show prepared suggestions with instructor, subject, section, required duration, and before-and-after faculty load.
- [x] Show an unstaffed need and explain the sample reason. Present selected cards in a prepared reviewed state so the registrar can see how they will look in Built cards.

## Checkpoint 4 — Design the placement review

- [x] Show PE at the Tennis Yard with separate faculty, section, and venue checks for Wednesday, 3:00–4:00 PM. Provide the occupied, waiting, and ready samples from the coverage walkthrough.
- [x] Show the reviewed PE block in all three timetable views with the same time and venue. Keep priority meetings visibly fixed beside the placement proposals.
- [x] Include a prepared unplaced sample that explains which slot or assignment still needs attention.

## Checkpoint 5 — Design guest and faculty viewing

- [x] Put **Room / Venue** and **Section** above the weekly grid in viewing mode. Preserve the active week and term on view changes. Show **BSIT 1A** with both on-map classes and PE at the Tennis Yard. Use the same sample meeting when viewing the venue.
- [x] Show an empty section week and full venue details for an off-map meeting. Check the guest section workflow on desktop and on the narrow overlay.
- [x] Render prepared guest and faculty states. In the faculty state, show **My schedule** scoped to that sample instructor's assignments. Review two faculty fixtures and the return to the guest state. Use fixture controls for the design walkthrough and keep real identity and authorization for production work.

## Checkpoint 6 — Review the click-through

- [x] Walk through the sample coverage, priority intake, card review, placement, and viewer screens in order. Confirm the registrar can tell why an off-map class belongs in CISC's schedule and where each resource constraint came from. Check that guests and the assigned faculty sample can see that meeting through their respective views.
- [x] Verify desktop and supported tablet layouts, keyboard navigation and focus, status text, and public mobile viewing. The assistant shows **Sample data · Simulated assistant** and uses only local fixtures.
- [x] Run `npm run lint`, `npm run build`, and the relevant `npm run test:browser` checks with Vite stopped. Record the verified screens in [TASKS.md](../../TASKS.md).

## Follow-on work

Revisit scheduling behavior, data storage, actual timetable imports, assistant providers, and Supabase only after reviewing the design. The [production plan](2026-11-28-class-scheduler-implementation.md) remains a deferred reference and should be reconciled with the accepted coverage workflow. Reserved Schedule is separate follow-on work.
