# Class Schedule assistant design

**Status** Deferred design. The assistant workflow and test examples are recorded here for future implementation.

## Recommendation

Give the registrar one **Schedule assistant** with three actions. Each action opens a prepared sample of the future draft and review experience. The map stays the entry point. Reviewed samples show one meeting in the Room / Venue, Faculty, and Section views.

The registrar must see all classes within [CISC scheduling coverage](../../CLASS-SCHEDULE-COVERAGE.md). A CISC section, faculty assignment, venue, or managing department can put a class in scope. Use **BSIT 1A PE at the Tennis Yard** to show why a class can need placement beyond the map.

Show the registrar's prepared meeting in [viewing mode](../../CLASS-SCHEDULE-VIEWING.md) as well. Guests can find it by room or section. The signed-in faculty sample can find it in My schedule when assigned to that class.

| Action | Input | Draft result |
| --- | --- | --- |
| **Read priority timetable** | A sample PDF or painted Excel grid from another department | Initial priority meetings, with source evidence, unresolved fields, and the scope the reviewer confirms |
| **Suggest class cards** | Unassigned teaching needs, the subject and section catalog, faculty eligibility and requirements, and existing assignments | Proposed instructor, subject, and section cards, with load changes and any teaching needs still unassigned |
| **Suggest placements** | Built cards and unplaced split pieces, accepted priority meetings, existing placements, and available rooms and times | A proposed week, with preserved bookings, placed pieces, and reasons for anything left unplaced |

The screens follow that order for the sample scheduling run. The registrar can return to any screen to review its evidence or inspect a different fixture. The reviewed screen illustrates what the eventual working draft would show.

```mermaid
flowchart LR
    A["Read sample PDF or Excel"] --> B["Review sample priority meetings"]
    B --> D["Suggest placements"]
    C["Review suggested cards or build them manually"] --> D
    D --> E["Review the sample placement states"]
    E --> F["Room / Venue · Faculty · Section"]
```

## 1. Read priority timetable

Start with a sample PDF and a sample painted Excel grid. The prototype displays prepared source evidence and its mock extraction review. Show how staff would choose the term and source, compare rows, and review names and time bounds. A sample first pass should include a clean Applied Mathematics row, an ambiguous painted block, and a room-only block. Display a PDF page and grid label or an Excel sheet and cell range beside each result.

- Show the review table after the simulated scan. Include a prepared reviewed state where the room-only block appears as occupancy and the faculty and section still show unknown coverage.
- Show **Occupied**, **Waiting for confirmation**, and **Ready to review** as distinct states. An empty venue grid in the waiting sample shows that availability is still unconfirmed.
- Show accepted priority meetings as fixed in the placement preview. A revised sample source illustrates additions, changes, removals, and an affected CISC draft that needs review.
- Keep the five existing cross-department examples. The Applied Mathematics fixture should demonstrate why the apparently empty Tuesday 10:00 AM CISC slot is unavailable for BSIT 2A.
- Use page 2 of the sample PDF and cells C8:C9 of the Minor Subjects worksheet as evidence for the initial Applied Mathematics block. The sample revision extends the block to 11:30 AM and changes the Excel range to C8:C10, overlapping the CISC draft at 11:00 AM.

## 2. Suggest class cards

Start from a list of **unassigned teaching needs** that says which subject and section must be covered and how many weekly minutes it needs. Faculty preferences and load targets help decide who should teach. The approved catalog and existing assignments determine what can actually be built.

- Show the proposed faculty member, subject, section, minutes, existing load, and proposed load. Use subject units for faculty load and minutes for room placement. Split pieces share the original card and do not add units.
- Show a sample proposal that follows eligibility and workload limits, plus a sample need with no eligible instructor. Use preferred subjects, preferred sections, and progress toward the minimum load to explain the recommended example.
- Use Jamie Lim's proposed Database Management assignment for BSIT 2A to show a load change from 9 to 12 units within a 15-unit maximum. Use Computer Networks Laboratory for BSIT 2B as the example where eligible instructors have already reached their lab load limits.
- Use **Preview selected cards** to show the prepared reviewed state and projected load. Represent the cards in the Built cards and Premade cards design without invoking the existing editor's write actions.

## 3. Suggest placements

Start with prepared examples for unplaced whole cards and split pieces. Keep priority meetings and existing placements visible. Show how the proposed week would account for room or venue, faculty, and section availability, including off-map commitments. When sample capacity, equipment, access, or faculty availability matters, show the reason next to the affected resource.

- Show venue, day, start, end, and card or part in each mock proposal. Use text to distinguish **Proposed**, **Waiting for confirmation**, and the reviewed sample.
- Offer fixture choices for a blocked slot, missing confirmation, and a ready placement. Keep blocked and waiting samples visible in **Needs placement** with their reasons.
- Switch to a prepared reviewed timetable to demonstrate how the same sample block appears across all three views. Use the [Tennis Yard walkthrough](../../CLASS-SCHEDULE-COVERAGE.md#walkthrough-fixture-for-pe) to compare venue occupancy, waiting, and a ready slot.

## Prototype behavior

- Open the assistant only in the desktop Class Schedule editor. Use the existing map and dialog patterns. Closing the assistant retains room, floor, and timetable context. The public map and phone viewing stay available.
- Show **Sample data · Simulated assistant** throughout. Offer fixture choices for success, partial results, failure, and waiting on a resource.
- Use transient UI state for selecting scenarios, switching views, and showing the prepared review outcome. The earlier working editor remains the visual and interaction reference. The assistant and coverage screens do not write into its schedule state.

## Recommendation for live AI later

Use a document-capable AI provider to propose timetable rows, with source evidence attached to each row. Preserve Excel values, styles, merges, and explicit day/time axes before asking a model to interpret a painted grid. For PDFs, compare native text and rendered page evidence on representative layouts. Benchmark candidate providers against the school's redacted originals, measuring correct room/day/time mapping, unresolved rows, and reviewer effort before choosing. Document-capable providers can assist with extraction, and reading an Excel file as values alone can omit important formatting. [Document processing reference](https://aistudio.google.com/docs/document-processing) · [Spreadsheet reader reference](https://phpspreadsheet.readthedocs.io/en/latest/topics/reading-files/#reading-only-data-from-a-spreadsheet-file)

Use explicit eligibility and workload rules for card generation, and a constraint-based engine for actual placement. AI can explain suggestions or help interpret preference notes. The same placement rules should validate every suggestion and manual edit. Compare candidates on whether they produce feasible schedules, show unresolved work, and preserve accepted priority bookings. [Constraint solver reference](https://developers.google.com/optimization/cp/cp_solver)

## Acceptance scenario

1. Start from BSIT 1A's PE class and identify the section, instructor, and off-map venue the placement must check.
2. Review a sample PDF or Excel timetable. Show that BSIT 2A's Tuesday 10:00 AM Applied Mathematics class occupies the section even while CISC Room 3 looks empty.
3. Open the sample card suggestions. Show at least one eligible assignment with the before-and-after load and one teaching need without an eligible match.
4. Review the three PE placement outcomes at the Tennis Yard. Show a venue conflict and a waiting state, then switch to the ready fixture and inspect the same PE block in its section, faculty, and venue timetables.

See the [frontend plan](../plans/2026-11-28-class-scheduler-assistant-frontend.md) for the design checkpoints and the [production design](2026-11-28-class-scheduler-design.md) for future integration.
