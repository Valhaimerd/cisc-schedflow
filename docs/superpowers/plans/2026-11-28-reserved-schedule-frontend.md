# Reserved Schedule frontend plan

This plan follows the [Reserved Schedule design brief](../../TASKS.md#reserved-schedule-design-brief). Use Vue, local fixtures, and the current map workspace. The preview keeps a separate exam plan for each term. Project deadlines and regular-class availability during exam weeks are deferred.

1. Store dated assessment drafts and placements in the existing term collections. Keep the selected exam week in the map editor. Reuse the room grid for placing, moving, and locating assessments. Interpret the existing exam fixtures as sessions in the sample week.
2. Add the Assessment builder and Exam plan overlays. Derive subject and section choices from the existing catalog and class records. Show pending and scheduled assessments, a source filter, and actions to open the grid. **Add external exam** opens the dated intake form. External exams use a confirmed source and participate in the same date, time, and resource checks. When a partner commitment overlaps an existing local draft, flag the affected draft for review.
3. Assign proctors from scheduled room bookings. Check proctor overlaps, including exam instructor assignments, and keep the schedule lock in force. Show unassigned proctors in the Exam plan.
4. Verify the builder, external intake, conflict feedback, next-week placement, proctor assignment, and Class Schedule compatibility in the browser suite. Update the workspace notes and delivery tracker.

## Unified exam cards

Replace the two intake modes with one **Exam Card Builder**. Build a card from type and duration, section and subject, venue, and proctor. Add each component by moving its card into the tray or choosing Add. Unknown custom subjects and sections count as external. An exam qualifies through a CISC subject, section, or venue. For a CISC venue, offer CISC faculty as proctors. For off-site venues, allow selection or manual entry. An unassigned proctor stays visible in the plan.

Save to **Exam Card Plans** and filter by venue location, type, or search. A card awaiting placement opens its chosen venue's week. Previously confirmed partner times can be recorded from the Venue component. Keep the existing date and collision checks and use the same proctor rules when changing a scheduled assignment.
