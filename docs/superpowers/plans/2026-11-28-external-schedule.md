# External Schedule frontend plan

This records the earlier editor design. The [external faculty loading plan](2026-11-28-external-faculty-loading.md) defines the current authoring and sidebar workflow.

Replace the CISC Coverage entry with a desktop Class Schedule editor that follows the three-column room editor. Use the existing term's in-memory placements for both editors.

1. In `class-schedule/ExternalScheduleEditor.vue`, use the left panel to select a CISC section, instructor, or room. Show that resource's week in the center and the custom card editor on the right. Hide the selected resource from the form. Use directory suggestions and allow manual entries for external resources. Support room-only holds.
2. Use `class-schedule/external-schedule.ts` for resource matching, venue names, and timetable warnings. Use one placement record per scheduled piece. External Schedule rejects any shared room, instructor, or section conflict across the full duration. The standard room editor can still place a CISC draft with a warning when it overlaps a previously recorded tentative commitment. Highlight existing drafts if the tentative commitment is confirmed.
3. Reuse the weekly grid for drag-and-drop placement and direct slot selection by pointer or keyboard. Show blocked targets before placement. Verify the three input paths, split cards, room holds, shared warnings, confirmation, removal, focus, and supported layouts with Playwright.

Scope is the current frontend prototype. Public viewing continues to use its existing sample snapshot. The [Schedule assistant](../specs/2026-11-28-class-scheduler-assistant-design.md) is deferred.

The left panel now uses a term-specific shortlist. The type dropdown and search filter one combined list. **Add an Entry** lets the registrar choose a resource type and then a resource from the existing directory. **Delete Entry** removes the selected resource from the shortlist. It keeps the underlying bookings available if the resource is added again.
