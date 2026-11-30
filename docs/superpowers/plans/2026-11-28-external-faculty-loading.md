# External scheduling from Faculty Loading Cards

The current preview uses a single card authoring flow and assigns venues at placement. See [the current workspace workflow](../../WORKSPACE-UI.md#external-schedule).

Execute each phase in order and run its browser checks before completing the plan. See [CISC scheduling coverage](../../CLASS-SCHEDULE-COVERAGE.md) for the scenarios and [the workspace guide](../../WORKSPACE-UI.md) for the current prototype.

## Design

The registrar builds regular classes, external classes, and room-only holds in **Faculty Loading Cards**. External classes use the same catalog controls and accept typed values for outside instructors, sections, subjects, and venues. Duration and external status belong to the external card. Internal subjects and sections continue to use curriculum validation. External classes require a CISC connection through the section, faculty, or mapped room. A partner instructor and partner section using CISC Laboratory 25 qualify through the room alone.

**Loaded Faculty Cards** owns the selected term’s cards. **External Schedule** derives a unique entry per affected CISC resource from those cards, and shows the matching cards in its right-hand **Premade cards** panel. A card can appear under multiple entries and has one set of placements. The schedule and its conflict checks use the shared term timetable. Unplacing a part leaves it available in the library. Editing and removing cards are available through Faculty Loading Cards and Loaded Faculty Cards. Removing the last matching card removes its sidebar entry. The existing cross-department fixtures remain available as schedule references.

Keep this in the frontend preview. The plan uses Vue, TypeScript, the current catalogs, and existing in-memory term state.

## Phases

- [x] **Verify the new authoring flow.** Update `tests/browser/external-schedule.spec.ts` to build BSIT 1A PE at the Tennis Yard and a partner class in CISC Laboratory 25. Check that the affected entries and premade cards appear automatically. Run against the current build to observe the missing authoring mode.
- [x] **Add external cards to the shared term model.** Add external venue, status, and card type to `PreviewCard`. Resolve known and typed resources in `external-resources.ts`. Extend `CardBuilderPanels.vue` with external authoring, preserve catalog and lab behavior, and use `Explore.vue` to save through the existing card and placement handlers. Validate changes to placed external cards together across all parts before updating the term.
- [x] **Use premade cards in External Schedule.** Reuse `PremadeCardLibrary.vue`, the weekly grid, and `use-schedule-move.ts` for placement and recovery. Drop the independent card and sidebar state. Keep read-only reference bookings, conflict messages, booking details, and the term lock. Verify a placement is visible across all matching entries and in the room editor, and that edit, remove, and term changes keep the sidebar in sync.
- [x] **Review and verify.** Update the workspace guide and delivery tracker. Run lint, unit tests, production build, and the browser suite. Check desktop and supported tablet layouts, including keyboard placement and the empty sidebar. Rebuild the local preview.

Lint, the Node test, and the production build passed. Playwright passed 49 checks with 29 device-specific skips. The rebuilt local preview was verified at 1440 px and 900 px.
