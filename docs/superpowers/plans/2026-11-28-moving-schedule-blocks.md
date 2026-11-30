# Moving scheduled blocks

1. Add a shared schedule lock for the active term in `Explore.vue`. Pass it to both editors and guard placement writes and card removal that would clear a placement.
2. Extend `ScheduleWeekGrid.vue` to start a move from an editable scheduled block and identify the target block on drop. Keep the existing drag and keyboard slot controls. A drop on a side panel unplaces a booking. A canceled drag leaves it in place.
3. Use one move planner for both editors. Preserve each booking's duration and venue. Validate the moved booking and any swap partner together before committing. Keep the editors' existing rules for tentative bookings. Leave partner reference entries under their existing read-only rules.
4. Mark placed card pieces with a dashed border and muted background. Verify blocked and successful swaps, unplacing, lock behavior, and both editors in Playwright.
